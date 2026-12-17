<?php

namespace Tests\Feature;

use Database\Seeders\CurrencyBaseSeeder;
use App\Models\CompanyProfile;
use App\Models\Currency;
use App\Models\Branch;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

class PurchaseRequestApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_user_can_create_purchase_request_draft(): void
    {
        Artisan::call('db:seed', ['--class' => CurrencyBaseSeeder::class]);
        $baseCurrency = Currency::create(['code' => 'SGD', 'name' => 'Singapore Dollar', 'decimal_places' => 2]);
        CompanyProfile::create(['legal_name' => 'ERP Test Company', 'base_currency_id' => $baseCurrency->id]);

        $user = User::create([
            'name' => 'Requester',
            'email' => 'requester@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'PR_REQUESTER', 'name' => 'PR Requester']);
        foreach (['purchasing.requests.view', 'purchasing.requests.manage'] as $code) {
            $role->permissions()->attach(Permission::create([
                'code' => $code, 'name' => $code, 'module' => 'purchasing',
            ]));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $branch = Branch::create(['code' => 'PR-BR', 'name' => 'PR Branch']);
        $warehouse = Warehouse::create([
            'branch_id' => $branch->id, 'code' => 'PR-WH', 'name' => 'PR Warehouse',
        ]);
        $user->branchAccess()->attach($branch);

        $unit = Unit::create([
            'code' => 'PR-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0,
        ]);
        $category = ProductCategory::create(['code' => 'PR-CAT', 'name' => 'PR Category']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(),
            'code' => 'PR-ITEM',
            'name' => 'Purchase Request Item',
            'category_id' => $category->id,
            'product_type' => 'stock',
            'base_unit_id' => $unit->id,
            'tracking_type' => 'none',
            'is_stock_item' => true,
            'is_purchasable' => true,
            'is_sellable' => true,
        ]);

        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'purchase-request-create-001')
            ->postJson('/api/v1/purchasing/purchase-requests', [
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'request_date' => '2026-12-14',
                'required_date' => '2026-12-20',
                'justification' => 'Kebutuhan operasional.',
                'items' => [[
                    'product_id' => $product->id,
                    'qty' => '5.000000',
                    'unit_id' => $unit->id,
                    'estimated_price' => '12500.0000',
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.purchase_request.status', 'draft')
            ->assertJsonPath('data.purchase_request.items.0.qty', '5.000000')
            ->assertJsonPath('data.purchase_request.currency.code', 'SGD')
            ->assertJsonPath('data.purchase_request.estimated_total', '62500.0000');

        $this->assertDatabaseHas('purchase_requests', [
            'branch_id' => $branch->id,
            'requested_by' => $user->id,
            'status' => 'draft',
        ]);
        $this->assertDatabaseHas('purchase_request_items', [
            'product_id' => $product->id,
            'qty' => '5.000000',
        ]);
        $this->assertDatabaseHas('outbox_messages', [
            'event_type' => 'PurchaseRequestDraftCreated',
            'aggregate_type' => 'purchase_request',
        ]);

        $documentId = (int) \Illuminate\Support\Facades\DB::table('purchase_requests')->value('id');
        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'purchase-request-update-001')
            ->putJson("/api/v1/purchasing/purchase-requests/{$documentId}", [
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'request_date' => '2026-12-14',
                'required_date' => '2026-12-22',
                    'justification' => 'Kebutuhan operasional diperbarui.',
                'items' => [[
                    'product_id' => $product->id,
                    'qty' => '8.000000',
                    'unit_id' => $unit->id,
                    'estimated_price' => '13000.0000',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.purchase_request.items.0.qty', '8.000000');

        $this->assertDatabaseHas('purchase_requests', [
            'id' => $documentId,
            'justification' => 'Kebutuhan operasional diperbarui.',
            'status' => 'draft',
        ]);
        $this->assertDatabaseHas('purchase_request_items', [
            'purchase_request_id' => $documentId,
            'qty' => '8.000000',
            'estimated_price' => '13000.0000',
        ]);
        $this->assertDatabaseHas('outbox_messages', [
            'event_type' => 'PurchaseRequestDraftUpdated',
            'aggregate_id' => (string) $documentId,
        ]);

        \Illuminate\Support\Facades\DB::table('purchase_requests')->where('id', $documentId)->update(['status' => 'pending_approval']);
        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'purchase-request-update-002')
            ->putJson("/api/v1/purchasing/purchase-requests/{$documentId}", [
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'request_date' => '2026-12-14',
                'required_date' => '2026-12-22',
                    'justification' => 'Perubahan tidak boleh dilakukan.',
                'items' => [[
                    'product_id' => $product->id,
                    'qty' => '9.000000',
                    'unit_id' => $unit->id,
                    'estimated_price' => '13000.0000',
                ]],
            ])
            ->assertStatus(409);
    }
}
