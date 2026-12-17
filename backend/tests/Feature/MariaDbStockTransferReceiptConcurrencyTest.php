<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\StockTransfer;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Tests\TestCase;

#[Group('mariadb-concurrency')]
class MariaDbStockTransferReceiptConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    private function createStockBalance(Warehouse $warehouse, Product $product, int $actorId, string $onHand, string $inTransit = '0.000000'): StockBalance
    {
        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate(
            $warehouse,
            (int) $product->id,
            null,
            $actorId,
        );

        return StockBalance::query()->create([
            'stock_dimension_id' => $dimension->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'variant_id' => null,
            'variant_key' => 0,
            'on_hand' => $onHand,
            'reserved_quantity' => '0.000000',
            'qty_in_transit' => $inTransit,
        ]);
    }

    public function test_competing_workers_cannot_receive_the_same_stock_transfer_twice(): void
    {
        if (! in_array(config('database.default'), ['mysql', 'mariadb'], true) || ! function_exists('proc_open')) {
            $this->markTestSkipped('Requires MariaDB/MySQL and proc_open for independent application workers.');
        }

        $user = User::create([
            'name' => 'Transfer Receipt Concurrency Operator',
            'email' => 'transfer-receipt-concurrency@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'TR-RECEIPT-CONC-ROLE', 'name' => 'Transfer Receipt Concurrency Operator']);
        foreach (['inventory.stock.view', 'inventory.transfers.view', 'inventory.transfers.manage'] as $code) {
            $role->permissions()->attach(Permission::create([
                'code' => $code, 'name' => $code, 'module' => 'inventory',
            ]));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $sourceBranch = Branch::create(['code' => 'TR-RCPT-A', 'name' => 'Transfer Receipt Source']);
        $destinationBranch = Branch::create(['code' => 'TR-RCPT-B', 'name' => 'Transfer Receipt Destination']);
        $source = Warehouse::create([
            'branch_id' => $sourceBranch->id, 'code' => 'TR-RCPT-WH-A', 'name' => 'Receipt Source Warehouse',
        ]);
        $destination = Warehouse::create([
            'branch_id' => $destinationBranch->id, 'code' => 'TR-RCPT-WH-B', 'name' => 'Receipt Destination Warehouse',
        ]);
        $user->branchAccess()->attach([$sourceBranch->id, $destinationBranch->id]);
        $user->warehouseAccess()->attach([$source->id, $destination->id]);

        $category = ProductCategory::create(['code' => 'TR-RCPT-CAT', 'name' => 'Transfer Receipt Concurrency']);
        $unit = Unit::create(['code' => 'TR-RCPT-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'TR-RCPT-ITEM', 'name' => 'Concurrent Receipt Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $this->createStockBalance($source, $product, $user->id, '10.000000');

        $this->actingAs($user, 'web');
        $created = $this->withHeader('Idempotency-Key', 'transfer-receipt-create-001')
            ->postJson('/api/v1/inventory/transfers', [
                'source_warehouse_id' => $source->id,
                'destination_warehouse_id' => $destination->id,
                'items' => [['product_id' => $product->id, 'quantity' => '7.000000']],
            ])->assertCreated()->assertJsonPath('data.stock_transfer.status', 'draft');
        $transferId = (int) $created->json('data.stock_transfer.id');

        $this->withHeader('Idempotency-Key', 'transfer-receipt-dispatch-001')
            ->postJson("/api/v1/inventory/transfers/{$transferId}/dispatch")
            ->assertOk()->assertJsonPath('data.stock_transfer.status', 'in_transit');

        $barrier = tempnam(sys_get_temp_dir(), 'erp-transfer-receipt-barrier-');
        if ($barrier === false) {
            $this->fail('Unable to allocate a worker start barrier.');
        }
        @unlink($barrier);

        $payloads = [
            ['barrier' => $barrier, 'transfer_id' => $transferId, 'actor_id' => $user->id],
            ['barrier' => $barrier, 'transfer_id' => $transferId, 'actor_id' => $user->id],
        ];
        $workerCode = <<<'PHP'
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$input = json_decode(base64_decode($argv[1]), true, 512, JSON_THROW_ON_ERROR);
$deadline = microtime(true) + 10;
while (! is_file($input['barrier'])) {
    if (microtime(true) >= $deadline) {
        fwrite(STDERR, 'Worker start barrier timed out.');
        exit(3);
    }
    usleep(10000);
}
try {
    Illuminate\Support\Facades\Auth::loginUsingId((int) $input['actor_id']);
    $request = Illuminate\Http\Request::create('/api/v1/inventory/transfers/'.$input['transfer_id'].'/receive', 'POST');
    $request->setUserResolver(fn () => Illuminate\Support\Facades\Auth::user());
    $document = App\Models\StockTransfer::query()->findOrFail($input['transfer_id']);
    $response = app(App\Http\Controllers\Api\V1\StockTransferController::class)->receive($request, $document);
    echo json_encode(['ok' => true, 'status' => $response->getStatusCode()], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'exception' => get_class($exception),
        'message' => $exception->getMessage(),
    ], JSON_THROW_ON_ERROR);
    exit(2);
}
PHP;

        $workers = [];
        $results = [];
        try {
            foreach ($payloads as $payload) {
                $pipes = [];
                $process = proc_open(
                    [PHP_BINARY, '-r', $workerCode, base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes,
                    getcwd(),
                );
                $this->assertIsResource($process, 'Unable to start an independent Stock Transfer receipt worker.');
                fclose($pipes[0]);
                $workers[] = ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
            }

            touch($barrier);
            foreach ($workers as $worker) {
                $stdout = stream_get_contents($worker['stdout']);
                $stderr = stream_get_contents($worker['stderr']);
                fclose($worker['stdout']);
                fclose($worker['stderr']);
                $exitCode = proc_close($worker['process']);
                $this->assertSame('', trim($stderr), 'Stock Transfer receipt worker emitted an error: '.$stderr);
                $this->assertNotSame('', trim($stdout), 'Stock Transfer receipt worker returned no result.');
                $results[] = ['exit_code' => $exitCode, 'result' => json_decode($stdout, true, 512, JSON_THROW_ON_ERROR)];
            }
        } finally {
            @unlink($barrier);
            foreach ($workers as $worker) {
                if (is_resource($worker['stdout'])) fclose($worker['stdout']);
                if (is_resource($worker['stderr'])) fclose($worker['stderr']);
                if (is_resource($worker['process'])) proc_terminate($worker['process']);
            }
        }

        $successful = array_values(array_filter($results, fn (array $result): bool => $result['result']['ok'] === true));
        $rejected = array_values(array_filter($results, fn (array $result): bool => $result['result']['ok'] === false));
        $this->assertCount(1, $successful, json_encode($results, JSON_THROW_ON_ERROR));
        $this->assertSame(200, $successful[0]['result']['status']);
        $this->assertCount(1, $rejected, json_encode($results, JSON_THROW_ON_ERROR));
        $this->assertSame(2, $rejected[0]['exit_code']);
        $this->assertSame(
            \Illuminate\Validation\ValidationException::class,
            $rejected[0]['result']['exception'],
            json_encode($results, JSON_THROW_ON_ERROR),
        );

        $this->assertDatabaseHas('stock_transfers', ['id' => $transferId, 'status' => 'received']);
        $this->assertDatabaseHas('stock_balances', [
            'warehouse_id' => $source->id,
            'product_id' => $product->id,
            'on_hand' => '3.000000',
            'reserved_quantity' => '0.000000',
            'qty_in_transit' => '0.000000',
        ]);
        $this->assertDatabaseHas('stock_balances', [
            'warehouse_id' => $destination->id,
            'product_id' => $product->id,
            'on_hand' => '7.000000',
            'reserved_quantity' => '0.000000',
            'qty_in_transit' => '0.000000',
        ]);
        $this->assertDatabaseCount('stock_ledger', 2);
        $this->assertDatabaseCount('stock_transfer_legs', 2);
        $this->assertDatabaseCount('outbox_messages', 2);
    }
}
