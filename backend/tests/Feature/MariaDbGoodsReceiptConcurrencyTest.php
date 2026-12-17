<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Tests\TestCase;

#[Group('mariadb-concurrency')]
class MariaDbGoodsReceiptConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_competing_workers_cannot_receive_more_than_purchase_order_quantity(): void
    {
        if (! in_array(config('database.default'), ['mysql', 'mariadb'], true) || ! function_exists('proc_open')) {
            $this->markTestSkipped('Requires MariaDB/MySQL and proc_open for independent application workers.');
        }

        $branch = Branch::create(['code' => 'GR-CONC', 'name' => 'Goods Receipt Concurrency Branch']);
        $warehouse = Warehouse::create([
            'branch_id' => $branch->id, 'code' => 'GR-CONC-WH',
            'name' => 'Goods Receipt Concurrency Warehouse',
        ]);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $unit = Unit::create(['code' => 'PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::create(['code' => 'GR-CONC-CAT', 'name' => 'Goods Receipt Concurrency']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'GR-CONC-ITEM', 'name' => 'Concurrent Receipt Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $supplierGroup = SupplierGroup::create(['code' => 'GR-CONC-SG', 'name' => 'Concurrency Supplier Group']);
        $supplier = Supplier::create([
            'code' => 'GR-CONC-SUP', 'name' => 'Concurrency Supplier', 'supplier_group_id' => $supplierGroup->id,
        ]);
        $user = User::create([
            'name' => 'Goods Receipt Concurrency Operator',
            'email' => 'goods-receipt-concurrency@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'GR-CONC-ROLE', 'name' => 'Goods Receipt Concurrency Operator']);
        foreach (['purchasing.receipts.view', 'purchasing.receipts.manage'] as $code) {
            $role->permissions()->attach(Permission::create([
                'code' => $code, 'name' => $code, 'module' => 'purchasing',
            ]));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        $user->branchAccess()->attach($branch);
        $user->warehouseAccess()->attach($warehouse);

        $order = PurchaseOrder::create([
            'document_no' => 'PO-GR-CONC-001', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'order_date' => '2026-12-12', 'expected_date' => '2026-12-12', 'currency_id' => $currency->id,
            'exchange_rate' => 1, 'status' => 'approved', 'subtotal' => 100, 'tax_total' => 0,
            'grand_total' => 100, 'created_by' => $user->id,
        ]);
        $line = PurchaseOrderItem::create([
            'purchase_order_id' => $order->id, 'line_no' => 1, 'product_id' => $product->id,
            'qty_ordered' => '10.000000', 'qty_received' => '0.000000', 'qty_invoiced' => '0.000000',
            'unit_id' => $unit->id, 'unit_price' => '10.0000', 'discount_rate' => '0.0000', 'line_total' => '100.0000',
        ]);

        $barrier = tempnam(sys_get_temp_dir(), 'erp-gr-barrier-');
        unlink($barrier);
        $payloads = [
            ['barrier' => $barrier, 'order_id' => $order->id, 'line_id' => $line->id, 'warehouse_id' => $warehouse->id, 'actor_id' => $user->id, 'quantity' => '7.000000', 'key' => 'gr-concurrent-a'],
            ['barrier' => $barrier, 'order_id' => $order->id, 'line_id' => $line->id, 'warehouse_id' => $warehouse->id, 'actor_id' => $user->id, 'quantity' => '7.000000', 'key' => 'gr-concurrent-b'],
        ];

        // Invoke the actual controller in two fresh Laravel application processes.
        // The test intentionally exercises the PO/line locks and posting transaction;
        // HTTP middleware/idempotency is covered by separate tests.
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
    $request = Illuminate\Http\Request::create('/api/v1/purchasing/goods-receipts', 'POST', [
        'purchase_order_id' => $input['order_id'],
        'warehouse_id' => $input['warehouse_id'],
        'received_at' => '2026-12-12',
        'items' => [[
            'purchase_order_item_id' => $input['line_id'],
            'qty_received' => $input['quantity'],
        ]],
    ]);
    $request->setUserResolver(fn () => Illuminate\Support\Facades\Auth::user());
    $response = app(App\Http\Controllers\Api\V1\GoodsReceiptController::class)->store($request);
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
        foreach ($payloads as $payload) {
            $pipes = [];
            $process = proc_open(
                [PHP_BINARY, '-r', $workerCode, base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                getcwd(),
            );
            $this->assertIsResource($process, 'Unable to start an independent Goods Receipt worker.');
            fclose($pipes[0]);
            $workers[] = ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
        }

        // Start both commands together; each process owns a fresh DB connection.
        touch($barrier);
        $results = [];
        foreach ($workers as $worker) {
            $stdout = stream_get_contents($worker['stdout']);
            $stderr = stream_get_contents($worker['stderr']);
            fclose($worker['stdout']);
            fclose($worker['stderr']);
            $exitCode = proc_close($worker['process']);
            $this->assertSame('', trim($stderr), 'Goods Receipt worker emitted an error: '.$stderr);
            $this->assertNotSame('', trim($stdout), 'Goods Receipt worker returned no result.');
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

        $this->assertSame('7.000000', $line->fresh()->qty_received);
        $this->assertSame('partially_received', $order->fresh()->status);
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('goods_receipt_items', 1);
        $this->assertDatabaseCount('stock_ledger', 1);
        $this->assertDatabaseCount('outbox_messages', 1);
        $this->assertDatabaseHas('stock_balances', [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'on_hand' => '7.000000',
        ]);
    }
}
