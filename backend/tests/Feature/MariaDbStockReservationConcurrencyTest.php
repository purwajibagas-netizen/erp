<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Tests\TestCase;

#[Group('mariadb-concurrency')]
class MariaDbStockReservationConcurrencyTest extends TestCase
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


    public function test_competing_independent_workers_cannot_reserve_more_than_shared_on_hand_stock(): void
    {
        if (! in_array(config('database.default'), ['mysql', 'mariadb'], true) || ! function_exists('proc_open')) {
            $this->markTestSkipped('Requires MariaDB/MySQL and proc_open for independent application workers.');
        }

        $branch = Branch::create(['code' => 'RSV-CONC', 'name' => 'Reservation Concurrency Branch']);
        $warehouse = Warehouse::create([
            'branch_id' => $branch->id, 'code' => 'RSV-CONC-WH',
            'name' => 'Reservation Concurrency Warehouse',
        ]);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $unit = Unit::create(['code' => 'PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::create(['code' => 'RSV-CONC-CAT', 'name' => 'Reservation Concurrency']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'RSV-CONC-ITEM', 'name' => 'Concurrent Reservation Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $group = CustomerGroup::create(['code' => 'RSV-CONC-CG', 'name' => 'Concurrency Customer Group']);
        $customer = Customer::create([
            'code' => 'RSV-CONC-CUST', 'name' => 'Concurrency Customer', 'customer_group_id' => $group->id,
        ]);
        $user = User::create([
            'name' => 'Reservation Concurrency Operator',
            'email' => 'reservation-concurrency@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'RSV-CONC-ROLE', 'name' => 'Reservation Concurrency Operator']);
        foreach (['sales.orders.manage', 'inventory.stock.reserve', 'inventory.stock.view'] as $code) {
            $role->permissions()->attach(Permission::create([
                'code' => $code, 'name' => $code, 'module' => 'inventory',
            ]));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        $user->branchAccess()->attach($branch);
        $user->warehouseAccess()->attach($warehouse);

        $this->actingAs($user, 'web');

        $createOrder = function (string $key) use ($branch, $customer, $currency, $product, $unit): array {
            $response = $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/sales/orders', [
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'order_date' => '2026-12-12',
                'currency_id' => $currency->id,
                'items' => [[
                    'product_id' => $product->id,
                    'qty_ordered' => '4.000000',
                    'unit_id' => $unit->id,
                    'unit_price' => '10.0000',
                ]],
            ])->assertCreated();

            $orderId = (int) $response->json('data.sales_order.id');
            $lineId = (int) \App\Models\SalesOrderItem::query()
                ->where('sales_order_id', $orderId)->value('id');

            return [$orderId, $lineId];
        };

        [$firstOrderId, $firstLineId] = $createOrder('reservation-concurrency-order-0001');
        [$secondOrderId, $secondLineId] = $createOrder('reservation-concurrency-order-0002');

        $balance = $this->createStockBalance($warehouse, $product, $user->id, '5.000000');

        $barrier = tempnam(sys_get_temp_dir(), 'erp-reservation-barrier-');
        unlink($barrier);

        $payloads = [
            ['barrier' => $barrier, 'order_id' => $firstOrderId, 'line_id' => $firstLineId, 'warehouse_id' => $warehouse->id, 'actor_id' => $user->id],
            ['barrier' => $barrier, 'order_id' => $secondOrderId, 'line_id' => $secondLineId, 'warehouse_id' => $warehouse->id, 'actor_id' => $user->id],
        ];

        // Each worker boots a fresh Laravel application and opens its own DB connection.
        // The two processes are started before either result is collected.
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
    $reservation = app(App\Services\Inventory\StockReservationService::class)->reserveSalesOrderLine(
        (int) $input['order_id'],
        (int) $input['line_id'],
        (int) $input['warehouse_id'],
        '4.000000',
        (int) $input['actor_id'],
    );
    echo json_encode(['ok' => true, 'reservation_id' => $reservation->id], JSON_THROW_ON_ERROR);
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
        foreach ($payloads as $payload) {
            $pipes = [];
            $process = proc_open(
                [PHP_BINARY, '-r', $workerCode, base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                getcwd(),
            );
            $this->assertIsResource($process, 'Unable to start an independent reservation worker.');
            fclose($pipes[0]);
            $workers[] = ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
        }

        // Release both independently bootstrapped workers together so their DB transactions overlap.
        touch($barrier);

        $results = [];
        foreach ($workers as $worker) {
            $stdout = stream_get_contents($worker['stdout']);
            $stderr = stream_get_contents($worker['stderr']);
            fclose($worker['stdout']);
            fclose($worker['stderr']);
            $exitCode = proc_close($worker['process']);
            $this->assertSame('', trim($stderr), 'Reservation worker emitted an error: '.$stderr);
            $this->assertNotSame('', trim($stdout), 'Reservation worker returned no result.');
            $results[] = ['exit_code' => $exitCode, 'result' => json_decode($stdout, true, 512, JSON_THROW_ON_ERROR)];
        }

        @unlink($barrier);

        $successful = array_values(array_filter($results, fn (array $result): bool => $result['result']['ok'] === true));
        $rejected = array_values(array_filter($results, fn (array $result): bool => $result['result']['ok'] === false));

        $this->assertCount(1, $successful, json_encode($results, JSON_THROW_ON_ERROR));
        $this->assertCount(1, $rejected, json_encode($results, JSON_THROW_ON_ERROR));
        $this->assertSame(2, $rejected[0]['exit_code']);
        $this->assertSame(
            \Illuminate\Validation\ValidationException::class,
            $rejected[0]['result']['exception'],
            json_encode($results, JSON_THROW_ON_ERROR),
        );

        $this->assertSame('5.000000', $balance->fresh()->on_hand);
        $this->assertSame('4.000000', $balance->fresh()->reserved_quantity);
        $this->assertSame(1, \App\Models\StockReservation::query()->count());
        $this->assertSame('4.000000', \App\Models\SalesOrderItem::query()
            ->whereIn('sales_order_id', [$firstOrderId, $secondOrderId])->sum('qty_reserved'));
        $this->assertSame(0, \App\Models\StockLedger::query()->count());
    }
}
