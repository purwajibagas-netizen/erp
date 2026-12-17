<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;

use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\SupplierProduct;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Tests\TestCase;

#[Group('mariadb-concurrency')]
class MariaDbPreferredSupplierConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_concurrent_preferred_supplier_updates_leave_exactly_one_preferred_supplier_per_product(): void
    {
        if (! in_array(config('database.default'), ['mysql', 'mariadb'], true) || ! function_exists('proc_open')) {
            $this->markTestSkipped('Requires MariaDB/MySQL and proc_open for independent application workers.');
        }

        $user = User::create([
            'name' => 'Preferred Supplier Concurrency Operator',
            'email' => 'preferred-supplier-concurrency@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'PREF-SUP-CONC', 'name' => 'Preferred Supplier Concurrency']);
        $role->permissions()->attach(Permission::create([
            'code' => 'master-data.suppliers.manage',
            'name' => 'Manage suppliers',
            'module' => 'master-data',
        ]));
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $group = SupplierGroup::create(['code' => 'PREF-SUP-GRP', 'name' => 'Preferred Supplier Group']);
        $supplierOne = Supplier::create([
            'code' => 'PREF-SUP-ONE', 'name' => 'Preferred Supplier One',
            'supplier_group_id' => $group->id,
        ]);
        $supplierTwo = Supplier::create([
            'code' => 'PREF-SUP-TWO', 'name' => 'Preferred Supplier Two',
            'supplier_group_id' => $group->id,
        ]);
        $category = ProductCategory::create(['code' => 'PREF-SUP-CAT', 'name' => 'Preferred Supplier Category']);
        $unit = Unit::create(['code' => 'PREF-SUP-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(),
            'code' => 'PREF-SUP-PRODUCT',
            'name' => 'Preferred Supplier Product',
            'category_id' => $category->id,
            'product_type' => 'stock',
            'base_unit_id' => $unit->id,
            'tracking_type' => 'none',
            'is_stock_item' => true,
            'is_purchasable' => true,
            'is_sellable' => true,
        ]);
        $first = SupplierProduct::create([
            'supplier_id' => $supplierOne->id,
            'product_id' => $product->id,
            'supplier_sku' => 'PREF-SKU-ONE',
            'last_price' => '10.0000',
            'lead_time_days' => 2,
            'min_order_qty' => '1.000000',
            'is_preferred' => false,
        ]);
        $second = SupplierProduct::create([
            'supplier_id' => $supplierTwo->id,
            'product_id' => $product->id,
            'supplier_sku' => 'PREF-SKU-TWO',
            'last_price' => '12.0000',
            'lead_time_days' => 3,
            'min_order_qty' => '1.000000',
            'is_preferred' => false,
        ]);

        $barrier = tempnam(sys_get_temp_dir(), 'erp-preferred-supplier-');
        if ($barrier === false) {
            $this->fail('Unable to allocate a worker start barrier.');
        }
        @unlink($barrier);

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
    $request = Illuminate\Http\Request::create('/api/v1/master-data/supplier-products/'.$input['supplier_product_id'], 'PATCH', [
        'is_preferred' => true,
    ]);
    $request->setUserResolver(fn () => Illuminate\Support\Facades\Auth::user());
    $link = App\Models\SupplierProduct::query()->findOrFail($input['supplier_product_id']);
    $response = app(App\Http\Controllers\Api\V1\CommercialMasterDataController::class)
        ->updateSupplierProduct($request, $link);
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
            foreach ([$first, $second] as $link) {
                $pipes = [];
                $process = proc_open(
                    [PHP_BINARY, '-r', $workerCode, base64_encode(json_encode([
                        'barrier' => $barrier,
                        'actor_id' => $user->id,
                        'supplier_product_id' => $link->id,
                    ], JSON_THROW_ON_ERROR))],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes,
                    getcwd(),
                );
                $this->assertIsResource($process, 'Unable to start an independent preferred-supplier worker.');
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
                $this->assertSame('', trim($stderr), 'Preferred-supplier worker emitted an error: '.$stderr);
                $this->assertNotSame('', trim($stdout), 'Preferred-supplier worker returned no result.');
                $results[] = [
                    'exit_code' => $exitCode,
                    'result' => json_decode($stdout, true, 512, JSON_THROW_ON_ERROR),
                ];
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
        $this->assertCount(2, $successful, json_encode($results, JSON_THROW_ON_ERROR));
        $this->assertSame(1, SupplierProduct::query()
            ->where('product_id', $product->id)
            ->where('is_preferred', true)
            ->count());
        $this->assertDatabaseCount('supplier_products', 2);
    }
}
