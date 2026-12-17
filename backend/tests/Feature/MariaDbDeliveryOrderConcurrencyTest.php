<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DeliveryOrder;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\SalesOrderItem;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Tests\TestCase;

#[Group('mariadb-concurrency')]
class MariaDbDeliveryOrderConcurrencyTest extends TestCase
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


    public function test_competing_workers_can_post_a_delivery_order_only_once(): void
    {
        if (! in_array(config('database.default'), ['mysql', 'mariadb'], true) || ! function_exists('proc_open')) {
            $this->markTestSkipped('Requires MariaDB/MySQL and proc_open for independent application workers.');
        }

        $branch = Branch::create(['code' => 'DO-CONC', 'name' => 'Delivery Concurrency Branch']);
        $warehouse = Warehouse::create([
            'branch_id' => $branch->id, 'code' => 'DO-CONC-WH',
            'name' => 'Delivery Concurrency Warehouse',
        ]);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $unit = Unit::create(['code' => 'DO-CONC-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::create(['code' => 'DO-CONC-CAT', 'name' => 'Delivery Concurrency']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'DO-CONC-ITEM', 'name' => 'Concurrent Delivery Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $customerGroup = CustomerGroup::create(['code' => 'DO-CONC-CG', 'name' => 'Concurrency Customer Group']);
        $customer = Customer::create([
            'code' => 'DO-CONC-CUSTOMER', 'name' => 'Concurrency Customer', 'customer_group_id' => $customerGroup->id,
        ]);
        $user = User::create([
            'name' => 'Delivery Concurrency Operator',
            'email' => 'delivery-concurrency@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'DO-CONC-ROLE', 'name' => 'Delivery Concurrency Operator']);
        foreach (['sales.orders.manage', 'inventory.stock.reserve', 'sales.delivery-orders.view', 'sales.delivery-orders.manage'] as $code) {
            $role->permissions()->attach(Permission::create([
                'code' => $code, 'name' => $code, 'module' => 'sales',
            ]));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        $user->branchAccess()->attach($branch);
        $user->warehouseAccess()->attach($warehouse);

        $this->actingAs($user, 'web');
        $orderResponse = $this->withHeader('Idempotency-Key', 'do-concurrency-order-0001')
            ->postJson('/api/v1/sales/orders', [
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'order_date' => '2026-12-12',
                'currency_id' => $currency->id,
                'items' => [[
                    'product_id' => $product->id,
                    'qty_ordered' => '5.000000',
                    'unit_id' => $unit->id,
                    'unit_price' => '10.0000',
                ]],
            ])->assertCreated();
        $orderId = (int) $orderResponse->json('data.sales_order.id');
        $lineId = (int) SalesOrderItem::query()->where('sales_order_id', $orderId)->value('id');

        $this->createStockBalance($warehouse, $product, $user->id, '5.000000');
        $this->withHeader('Idempotency-Key', 'do-concurrency-reserve-0001')
            ->postJson("/api/v1/sales/orders/{$orderId}/reserve", [
                'sales_order_item_id' => $lineId,
                'warehouse_id' => $warehouse->id,
                'quantity' => '5.000000',
            ])->assertCreated();

        $draftResponse = $this->withHeader('Idempotency-Key', 'do-concurrency-draft-0001')
            ->postJson('/api/v1/sales/delivery-orders', [
                'sales_order_id' => $orderId,
                'warehouse_id' => $warehouse->id,
                'delivery_date' => '2026-12-12',
                'items' => [['sales_order_item_id' => $lineId, 'qty' => '5.000000']],
            ])->assertCreated()->assertJsonPath('data.delivery_order.status', 'draft');
        $deliveryOrderId = (int) $draftResponse->json('data.delivery_order.id');

        $barrier = tempnam(sys_get_temp_dir(), 'erp-do-barrier-');
        if ($barrier === false) {
            $this->fail('Unable to allocate a worker start barrier.');
        }
        @unlink($barrier);

        $payloads = [
            ['barrier' => $barrier, 'delivery_order_id' => $deliveryOrderId, 'actor_id' => $user->id],
            ['barrier' => $barrier, 'delivery_order_id' => $deliveryOrderId, 'actor_id' => $user->id],
        ];

        // Two fresh Laravel applications invoke the real controller concurrently.
        // This verifies document/stock transaction locking, not HTTP middleware concurrency.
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
    $request = Illuminate\Http\Request::create('/api/v1/sales/delivery-orders/'.$input['delivery_order_id'].'/post', 'POST');
    $request->setUserResolver(fn () => Illuminate\Support\Facades\Auth::user());
    $document = App\Models\DeliveryOrder::query()->findOrFail($input['delivery_order_id']);
    $response = app(App\Http\Controllers\Api\V1\DeliveryOrderController::class)->post($request, $document);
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
                $this->assertIsResource($process, 'Unable to start an independent Delivery Order worker.');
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
                $this->assertSame('', trim($stderr), 'Delivery Order worker emitted an error: '.$stderr);
                $this->assertNotSame('', trim($stdout), 'Delivery Order worker returned no result.');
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

        $this->assertDatabaseHas('delivery_orders', ['id' => $deliveryOrderId, 'status' => 'posted']);
        $this->assertDatabaseHas('stock_balances', [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'on_hand' => '0.000000',
            'reserved_quantity' => '0.000000',
        ]);
        $this->assertDatabaseHas('sales_order_items', [
            'id' => $lineId,
            'qty_reserved' => '0.000000',
            'qty_delivered' => '5.000000',
        ]);
        $this->assertDatabaseCount('stock_ledger', 1);
        $this->assertDatabaseCount('outbox_messages', 2); // SO draft-created + DO posted.
        $this->assertDatabaseCount('delivery_order_items', 1);
    }
}
