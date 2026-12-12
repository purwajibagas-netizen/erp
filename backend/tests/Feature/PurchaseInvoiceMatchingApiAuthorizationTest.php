<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseInvoiceMatchingApiAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function actorWithPermissions(array $permissions): User
    {
        $user = User::query()->create([
            'name' => 'Purchase Invoice API Operator',
            'email' => 'purchase-invoice-api@example.test',
            'password' => 'StrongPassword!123',
        ]);

        $role = Role::query()->create([
            'code' => 'PI-API-OPERATOR',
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
