<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;
use App\Models\Branch;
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
class MariaDbStockOpnameConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_opname_snapshot_and_manual_adjustment_are_serialized_by_warehouse_lock(): void
    {
        if (! in_array(config('database.default'), ['mysql', 'mariadb'], true) || ! function_exists('proc_open')) {
            $this->markTestSkipped('Requires MariaDB/MySQL and proc_open for independent application workers.');
        }

        $user = User::create([
            'name' => 'Stock Opname Concurrency Operator',
            'email' => 'stock-opname-concurrency@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'SO-CONC-ROLE', 'name' => 'Stock Opname Concurrency Operator']);
        foreach ([
            'inventory.stock.view',
            'inventory.stock.manage',
            'inventory.opname.view',
            'inventory.opname.manage',
            'inventory.opname.count',
            'inventory.opname.approve',
            'inventory.opname.post',
        ] as $code) {
            $role->permissions()->attach(Permission::create([
                'code' => $code, 'name' => $code, 'module' => 'inventory',
            ]));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $branch = Branch::create(['code' => 'SO-CONC-BR', 'name' => 'Stock Opname Concurrency Branch']);
        $warehouse = Warehouse::create([
            'branch_id' => $branch->id, 'code' => 'SO-CONC-WH',
            'name' => 'Stock Opname Concurrency Warehouse',
        ]);
        $user->branchAccess()->attach($branch);
        $user->warehouseAccess()->attach($warehouse);

        $category = ProductCategory::create(['code' => 'SO-CONC-CAT', 'name' => 'Stock Opname Concurrency']);
        $unit = Unit::create(['code' => 'SO-CONC-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'SO-CONC-ITEM', 'name' => 'Stock Opname Concurrency Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate(
            $warehouse, (int) $product->id, null, (int) $user->id,
        );
        $balance = StockBalance::query()->create([
            'stock_dimension_id' => $dimension->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'variant_id' => null,
            'variant_key' => 0,
            'on_hand' => '10.000000',
        ]);

        $barrier = tempnam(sys_get_temp_dir(), 'erp-stock-opname-barrier-');
        if ($barrier === false) {
            $this->fail('Unable to allocate a worker start barrier.');
        }
        @unlink($barrier);

        $payloads = [
            ['kind' => 'opname', 'barrier' => $barrier, 'actor_id' => $user->id, 'warehouse_id' => $warehouse->id, 'dimension_id' => $dimension->id],
            ['kind' => 'adjustment', 'barrier' => $barrier, 'actor_id' => $user->id, 'warehouse_id' => $warehouse->id, 'product_id' => $product->id],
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
    if ($input['kind'] === 'opname') {
        $request = Illuminate\Http\Request::create('/api/v1/inventory/opnames', 'POST', [
            'warehouse_id' => $input['warehouse_id'],
            'stock_dimension_ids' => [$input['dimension_id']],
            'count_date' => '2026-12-16',
        ]);
        $request->setUserResolver(fn () => Illuminate\Support\Facades\Auth::user());
        $response = app(App\Http\Controllers\Api\V1\StockOpnameController::class)->store($request);
        echo json_encode(['ok' => true, 'kind' => 'opname', 'status' => $response->getStatusCode()], JSON_THROW_ON_ERROR);
    } else {
        $request = Illuminate\Http\Request::create('/api/v1/inventory/adjustments', 'POST', [
            'warehouse_id' => $input['warehouse_id'],
            'product_id' => $input['product_id'],
            'direction' => 'in',
            'quantity' => '1.000000',
            'reason' => 'Concurrency race test',
        ]);
        $request->setUserResolver(fn () => Illuminate\Support\Facades\Auth::user());
        $response = app(App\Http\Controllers\Api\V1\InventoryController::class)->adjust($request);
        echo json_encode(['ok' => true, 'kind' => 'adjustment', 'status' => $response->getStatusCode()], JSON_THROW_ON_ERROR);
    }
} catch (Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'kind' => $input['kind'],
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
                $this->assertIsResource($process, 'Unable to start an independent Stock Opname worker.');
                fclose($pipes[0]);
                $workers[] = ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
            }

            touch($barrier);

            // Never block indefinitely on a worker pipe: retain diagnostics and enforce a hard deadline.
            foreach ($workers as &$worker) {
                stream_set_blocking($worker['stdout'], false);
                stream_set_blocking($worker['stderr'], false);
                $worker['stdout_buffer'] = '';
                $worker['stderr_buffer'] = '';
                $worker['exit_code'] = null;
            }
            unset($worker);

            $deadline = microtime(true) + 60;
            do {
                $allExited = true;
                foreach ($workers as &$worker) {
                    $worker['stdout_buffer'] .= stream_get_contents($worker['stdout']);
                    $worker['stderr_buffer'] .= stream_get_contents($worker['stderr']);
                    $status = proc_get_status($worker['process']);
                    if ($status['running']) {
                        $allExited = false;
                    } elseif ($worker['exit_code'] === null) {
                        $worker['exit_code'] = $status['exitcode'];
                    }
                }
                unset($worker);
                if ($allExited) {
                    break;
                }
                usleep(100000);
            } while (microtime(true) < $deadline);

            foreach ($workers as $worker) {
                if ($worker['exit_code'] === null) {
                    proc_terminate($worker['process']);
                    $this->fail('Stock Opname worker timed out after 60 seconds. stdout='.$worker['stdout_buffer'].' stderr='.$worker['stderr_buffer']);
                }
                $worker['stdout_buffer'] .= stream_get_contents($worker['stdout']);
                $worker['stderr_buffer'] .= stream_get_contents($worker['stderr']);
                fclose($worker['stdout']);
                fclose($worker['stderr']);
                $closeCode = proc_close($worker['process']);
                $exitCode = $worker['exit_code'] >= 0 ? $worker['exit_code'] : $closeCode;
                $stdout = trim($worker['stdout_buffer']);
                $stderr = trim($worker['stderr_buffer']);
                $this->assertSame('', $stderr, 'Stock Opname worker emitted an error: '.$stderr);
                $this->assertNotSame('', $stdout, 'Stock Opname worker returned no result. exit='.$exitCode);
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

        $opnameResult = collect($results)->firstWhere('result.kind', 'opname');
        $adjustmentResult = collect($results)->firstWhere('result.kind', 'adjustment');
        $this->assertNotNull($opnameResult, json_encode($results, JSON_THROW_ON_ERROR));
        $this->assertNotNull($adjustmentResult, json_encode($results, JSON_THROW_ON_ERROR));
        $this->assertTrue($opnameResult['result']['ok'], json_encode($results, JSON_THROW_ON_ERROR));
        $this->assertSame(201, $opnameResult['result']['status']);

        if ($adjustmentResult['result']['ok']) {
            $this->assertSame(201, $adjustmentResult['result']['status']);
            $this->assertSame('11.000000', $balance->fresh()->on_hand);
            $this->assertDatabaseHas('stock_opname_items', [
                'opname_id' => \App\Models\StockOpname::query()->value('id'),
                'stock_dimension_id' => $dimension->id,
                'system_qty' => '11.000000',
            ]);
            $this->assertDatabaseCount('stock_ledger', 1);
        } else {
            $this->assertSame(2, $adjustmentResult['exit_code']);
            $this->assertSame(\Illuminate\Validation\ValidationException::class, $adjustmentResult['result']['exception']);
            $this->assertSame('10.000000', $balance->fresh()->on_hand);
            $this->assertDatabaseHas('stock_opname_items', [
                'opname_id' => \App\Models\StockOpname::query()->value('id'),
                'stock_dimension_id' => $dimension->id,
                'system_qty' => '10.000000',
            ]);
            $this->assertDatabaseCount('stock_ledger', 0);
        }
    }
}
