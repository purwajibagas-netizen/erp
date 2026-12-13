<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Permission;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseInvoiceMatchingApiAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function actorWithPermissions(array $permissions): User
    {
        $suffix = (string) (User::query()->count() + 1);
        $user = User::query()->create([
            'name' => 'Purchase Invoice API Operator',
            'email' => 'purchase-invoice-api-'.$suffix.'@example.test',
            'password' => 'StrongPassword!123',
        ]);

        $role = Role::query()->create([
            'code' => 'PI-API-OPERATOR-'.$suffix,
            'name' => 'Purchase Invoice API Operator',
        ]);

        foreach ($permissions as $code) {
            $permission = Permission::query()->create([
                'code' => $code,
                'name' => $code,
                'module' => 'purchasing',
            ]);
            $role->permissions()->attach($permission);
        }

        $user->roles()->attach($role, ['assigned_at' => now()]);

        return $user;
    }


    private function invoiceForBranch(Branch $branch, Supplier $supplier, Currency $currency, string $suffix): PurchaseInvoice
    {
        return PurchaseInvoice::query()->create([
            'document_no' => 'PI-AUTH-'.$suffix,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'supplier_invoice_no' => 'SUP-'.$suffix,
            'invoice_date' => '2026-12-12',
            'due_date' => '2027-01-11',
            'currency_id' => $currency->id,
            'exchange_rate' => '1.00000000',
            'status' => 'draft',
            'subtotal' => '100.0000',
            'tax_total' => '0.0000',
            'grand_total' => '100.0000',
            'matching_status' => 'unmatched',
        ]);
    }

    private function branchInvoiceScenario(): array
    {
        $allowedBranch = Branch::query()->create(['code' => 'AUTH-A', 'name' => 'Authorized Branch']);
        $restrictedBranch = Branch::query()->create(['code' => 'AUTH-B', 'name' => 'Restricted Branch']);
        $supplierGroup = SupplierGroup::query()->create(['code' => 'AUTH-SG', 'name' => 'Auth Supplier Group']);
        $supplier = Supplier::query()->create([
            'code' => 'AUTH-SUP',
            'name' => 'Authorization Supplier',
            'supplier_group_id' => $supplierGroup->id,
        ]);
        $currency = Currency::query()->create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $allowedInvoice = $this->invoiceForBranch($allowedBranch, $supplier, $currency, 'A');
        $restrictedInvoice = $this->invoiceForBranch($restrictedBranch, $supplier, $currency, 'B');

        $user = $this->actorWithPermissions(['purchasing.invoices.view']);
        $user->branchAccess()->attach($allowedBranch->id, [
            'is_default' => true,
            'assigned_at' => now(),
        ]);

        return compact('user', 'allowedInvoice', 'restrictedInvoice');
    }

    public function test_invoice_index_only_returns_invoices_from_accessible_branches(): void
    {
        $scenario = $this->branchInvoiceScenario();

        $this->actingAs($scenario['user'], 'web')
            ->getJson('/api/v1/purchasing/invoices')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $scenario['allowedInvoice']->id);
    }

    public function test_invoice_detail_denies_access_to_another_branch(): void
    {
        $scenario = $this->branchInvoiceScenario();

        $this->actingAs($scenario['user'], 'web')
            ->getJson('/api/v1/purchasing/invoices/'.$scenario['restrictedInvoice']->id)
            ->assertForbidden();
    }

    public function test_invoice_detail_allows_access_to_an_assigned_branch(): void
    {
        $scenario = $this->branchInvoiceScenario();

        $this->actingAs($scenario['user'], 'web')
            ->getJson('/api/v1/purchasing/invoices/'.$scenario['allowedInvoice']->id)
            ->assertOk()
            ->assertJsonPath('data.id', $scenario['allowedInvoice']->id);
    }


    public function test_matching_allocation_write_is_forbidden_for_invoice_in_unassigned_branch(): void
    {
        $scenario = $this->branchInvoiceScenario();
        $user = $this->actorWithPermissions(['purchasing.invoices.manage']);
        $user->branchAccess()->attach($scenario['user']->branchAccess()->first()->id, [
            'is_default' => true,
            'assigned_at' => now(),
        ]);

        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'branch-match-denied-001')
            ->postJson('/api/v1/purchasing/invoices/'.$scenario['restrictedInvoice']->id.'/match-allocations', [
                'purchase_invoice_item_id' => 1,
                'purchase_order_item_id' => 1,
                'goods_receipt_item_id' => 1,
                'matched_qty' => '1.000000',
                'matched_amount' => '100.0000',
            ])
            ->assertForbidden();
    }

    public function test_dispute_write_is_forbidden_for_invoice_in_unassigned_branch(): void
    {
        $scenario = $this->branchInvoiceScenario();
        $user = $this->actorWithPermissions(['purchasing.invoices.manage']);
        $user->branchAccess()->attach($scenario['user']->branchAccess()->first()->id, [
            'is_default' => true,
            'assigned_at' => now(),
        ]);

        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'branch-dispute-denied-001')
            ->postJson('/api/v1/purchasing/invoices/'.$scenario['restrictedInvoice']->id.'/disputes', [
                'reason_code' => 'PRICE_VARIANCE',
            ])
            ->assertForbidden();
    }

    public function test_invoice_index_requires_view_permission(): void
    {
        $this->actingAs($this->actorWithPermissions([]), 'web')
            ->getJson('/api/v1/purchasing/invoices')
            ->assertForbidden();
    }

    public function test_invoice_index_returns_paginated_empty_collection_for_authorized_user(): void
    {
        $this->actingAs($this->actorWithPermissions(['purchasing.invoices.view']), 'web')
            ->getJson('/api/v1/purchasing/invoices?per_page=10')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.pagination.per_page', 10)
            ->assertJsonPath('meta.pagination.total', 0);
    }

    public function test_invoice_index_rejects_invalid_pagination_and_supplier_filters(): void
    {
        $this->actingAs($this->actorWithPermissions(['purchasing.invoices.view']), 'web')
            ->getJson('/api/v1/purchasing/invoices?per_page=101&supplier_id=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page', 'supplier_id']);
    }
}
