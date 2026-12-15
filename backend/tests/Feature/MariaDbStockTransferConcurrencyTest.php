<?php

namespace Tests\Feature;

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

class MariaDbStockTransferConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    private function createStockBalance(Warehouse $warehouse, Product $product, int $actorId, string $onHand, string $reserved = '0.000000', string $inTransit = '0.000000'): StockBalance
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
            'reserved_quantity' => $reserved,
            'qty_in_transit' => $inTransit,
        ]);
    }


    public function test_competing_workers_cannot_dispatch_the_same_stock_transfer_twice(): void
    {
        if (! in_array(config('database.default'), ['mysql', 'mariadb'], true) || ! function_exists('proc_open')) {
            $this->markTestSkipped('Requires MariaDB/MySQL and proc_open for independent application workers.');
        }

        $user = User::create([
            'name' => 'Transfer Concurrency Operator',
            'email' => 'transfer-concurrency@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'TRANSFER-CONC-ROLE', 'name' => 'Transfer Concurrency Operator']);
        foreach (['inventory.stock.view', 'inventory.transfers.view', 'inventory.transfers.manage'] as $code) {
            $role->permissions()->attach(Permission::create([
                'code' => $code, 'name' => $code, 'module' => 'inventory',
            ]));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $sourceBranch = Branch::create(['code' => 'TR-CONC-A', 'name' => 'Transfer Concurrency Source']);
        $destinationBranch = Branch::create(['code' => 'TR-CONC-B', 'name' => 'Transfer Concurrency Destination']);
        $source = Warehouse::create([
            'branch_id' => $sourceBranch->id, 'code' => 'TR-CONC-WH-A', 'name' => 'Source Warehouse',
        ]);
        $destination = Warehouse::create([
            'branch_id' => $destinationBranch->id, 'code' => 'TR-CONC-WH-B', 'name' => 'Destination Warehouse',
        ]);
        $user->branchAccess()->attach([$sourceBranch->id, $destinationBranch->id]);
        $user->warehouseAccess()->attach([$source->id, $destination->id]);

        $category = ProductCategory::create(['code' => 'TR-CONC-CAT', 'name' => 'Transfer Concurrency']);
        $unit = Unit::create(['code' => 'TR-CONC-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'TR-CONC-ITEM', 'name' => 'Concurrent Transfer Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $this->createStockBalance($source, $product, $user->id, '10.000000');

        $this->actingAs($user, 'web');
        $created = $this->withHeader('Idempotency-Key', 'transfer-concurrency-create-001')
            ->postJson('/api/v1/inventory/transfers', [
                'source_warehouse_id' => $source->id,
                'destination_warehouse_id' => $destination->id,
                'items' => [['product_id' => $product->id, 'quantity' => '7.000000']],
            ])->assertCreated()->assertJsonPath('data.stock_transfer.status', 'draft');
        $transferId = (int) $created->json('data.stock_transfer.id');

        $barrier = tempnam(sys_get_temp_dir(), 'erp-transfer-barrier-');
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
    $request = Illuminate\Http\Request::create('/api/v1/inventory/transfers/'.$input['transfer_id'].'/dispatch', 'POST');
    $request->setUserResolver(fn () => Illuminate\Support\Facades\Auth::user());
    $document = App\Models\StockTransfer::query()->findOrFail($input['transfer_id']);
    $response = app(App\Http\Controllers\Api\V1\StockTransferController::class)->dispatch($request, $document);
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
        try {
            foreach ($payloads as $payload) {
                $pipes = [];
                $process = proc_open(
                    [PHP_BINARY, '-r', $workerCode, base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes,
                    getcwd(),
                );
                $this->assertIsResource($process, 'Unable to start an independent Stock Transfer worker.');
                fclose($pipes[0]);
                $workers[] = ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
            }

            touch($barrier);
            $results = [];
            foreach ($workers as $worker) {
                $stdout = stream_get_contents($worker['stdout']);
                $stderr = stream_get_contents($worker['stderr']);
                fclose($worker['stdout']);
                fclose($worker['stderr']);
                $exitCode = proc_close($worker['process']);
                $this->assertSame('', trim($stderr), 'Stock Transfer worker emitted an error: '.$stderr);
                $this->assertNotSame('', trim($stdout), 'Stock Transfer worker returned no result.');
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

        $this->assertDatabaseHas('stock_transfers', ['id' => $transferId, 'status' => 'in_transit']);
        $this->assertDatabaseHas('stock_balances', [
            'warehouse_id' => $source->id,
            'product_id' => $product->id,
            'on_hand' => '3.000000',
            'reserved_quantity' => '0.000000',
            'qty_in_transit' => '7.000000',
        ]);
        $this->assertDatabaseCount('stock_ledger', 1);
        $this->assertDatabaseCount('stock_transfer_legs', 1);
        $this->assertDatabaseCount('outbox_messages', 1);
    }

    /** @group mariadb-concurrency */
    public function test_opposing_transfer_receipts_complete_with_deterministic_warehouse_lock_order(): void
    {
        if (! in_array(config('database.default'), ['mysql', 'mariadb'], true) || ! function_exists('proc_open')) {
            $this->markTestSkipped('Requires MariaDB/MySQL and proc_open for independent application workers.');
        }

        $user = User::create([
            'name' => 'Opposing Transfer Operator',
            'email' => 'opposing-transfer@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'TRANSFER-OPPOSING-ROLE', 'name' => 'Opposing Transfer Operator']);
        foreach (['inventory.stock.view', 'inventory.transfers.view', 'inventory.transfers.manage'] as $code) {
            $role->permissions()->attach(Permission::create([
                'code' => $code, 'name' => $code, 'module' => 'inventory',
            ]));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $branchA = Branch::create(['code' => 'TR-OP-A', 'name' => 'Opposing Transfer A']);
        $branchB = Branch::create(['code' => 'TR-OP-B', 'name' => 'Opposing Transfer B']);
        $warehouseA = Warehouse::create(['branch_id' => $branchA->id, 'code' => 'TR-OP-WH-A', 'name' => 'Opposing Warehouse A']);
        $warehouseB = Warehouse::create(['branch_id' => $branchB->id, 'code' => 'TR-OP-WH-B', 'name' => 'Opposing Warehouse B']);
        $user->branchAccess()->attach([$branchA->id, $branchB->id]);
        $user->warehouseAccess()->attach([$warehouseA->id, $warehouseB->id]);

        $category = ProductCategory::create(['code' => 'TR-OP-CAT', 'name' => 'Opposing Transfer']);
        $unit = Unit::create(['code' => 'TR-OP-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'TR-OP-ITEM', 'name' => 'Opposing Transfer Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $this->createStockBalance($warehouseA, $product, $user->id, '10.000000');
        $this->createStockBalance($warehouseB, $product, $user->id, '10.000000');

        $this->actingAs($user, 'web');
        $transferAB = $this->withHeader('Idempotency-Key', 'opposing-transfer-create-ab')
            ->postJson('/api/v1/inventory/transfers', [
                'source_warehouse_id' => $warehouseA->id,
                'destination_warehouse_id' => $warehouseB->id,
                'items' => [['product_id' => $product->id, 'quantity' => '1.000000']],
            ])->assertCreated()->json('data.stock_transfer.id');
        $transferBA = $this->withHeader('Idempotency-Key', 'opposing-transfer-create-ba')
            ->postJson('/api/v1/inventory/transfers', [
                'source_warehouse_id' => $warehouseB->id,
                'destination_warehouse_id' => $warehouseA->id,
                'items' => [['product_id' => $product->id, 'quantity' => '1.000000']],
            ])->assertCreated()->json('data.stock_transfer.id');

        $this->withHeader('Idempotency-Key', 'opposing-transfer-dispatch-ab')
            ->postJson("/api/v1/inventory/transfers/{$transferAB}/dispatch")->assertOk();
        $this->withHeader('Idempotency-Key', 'opposing-transfer-dispatch-ba')
            ->postJson("/api/v1/inventory/transfers/{$transferBA}/dispatch")->assertOk();

        $barrier = tempnam(sys_get_temp_dir(), 'erp-opposing-receipt-');
        if ($barrier === false) {
            $this->fail('Unable to allocate a worker start barrier.');
        }
        @unlink($barrier);

        $workerCode = <<<'PHP'
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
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
    Illuminate\\Support\\Facades\\Auth::loginUsingId((int) $input['actor_id']);
    $request = Illuminate\\Http\\Request::create('/api/v1/inventory/transfers/'.$input['transfer_id'].'/receive', 'POST');
    $request->setUserResolver(fn () => Illuminate\\Support\\Facades\\Auth::user());
    $document = App\\Models\\StockTransfer::query()->findOrFail($input['transfer_id']);
    $response = app(App\\Http\\Controllers\\Api\\V1\\StockTransferController::class)->receive($request, $document);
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
            foreach ([$transferAB, $transferBA] as $transferId) {
                $pipes = [];
                $process = proc_open(
                    [PHP_BINARY, '-r', $workerCode, base64_encode(json_encode([
                        'barrier' => $barrier,
                        'transfer_id' => (int) $transferId,
                        'actor_id' => $user->id,
                    ], JSON_THROW_ON_ERROR))],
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
                $this->assertSame('', trim($stderr), 'Receipt worker emitted an error: '.$stderr);
                $this->assertNotSame('', trim($stdout), 'Receipt worker returned no result.');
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

        $this->assertCount(2, array_filter($results, fn (array $result): bool => $result['result']['ok'] === true), json_encode($results, JSON_THROW_ON_ERROR));
        $this->assertSame([200, 200], array_column(array_column($results, 'result'), 'status'));
        $this->assertDatabaseHas('stock_transfers', ['id' => $transferAB, 'status' => 'received']);
        $this->assertDatabaseHas('stock_transfers', ['id' => $transferBA, 'status' => 'received']);
        $this->assertDatabaseCount('stock_ledger', 4);
        $this->assertDatabaseCount('stock_transfer_legs', 4);
        $this->assertDatabaseCount('outbox_messages', 4);
        $this->assertDatabaseHas('stock_balances', [
            'warehouse_id' => $warehouseA->id, 'product_id' => $product->id,
            'on_hand' => '10.000000', 'qty_in_transit' => '0.000000',
        ]);
        $this->assertDatabaseHas('stock_balances', [
            'warehouse_id' => $warehouseB->id, 'product_id' => $product->id,
            'on_hand' => '10.000000', 'qty_in_transit' => '0.000000',
        ]);
    }

}
