<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountPostingMappingApiTest extends TestCase
{
    use RefreshDatabase;

    private function actor(): User
    {
        $user = User::create(['name' => 'Mapping Operator', 'email' => 'mapping@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'MAPPING_OPERATOR', 'name' => 'Mapping Operator']);
        foreach (['accounting.mappings.view', 'accounting.mappings.manage'] as $code) {
            $permission = Permission::create(['code' => $code, 'name' => $code, 'module' => 'accounting']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        return $user;
    }

    private function accounts(): array
    {
        return [
            ChartOfAccount::query()->create(['account_code' => '1100', 'account_name' => 'Kas', 'account_type' => 'ASSET', 'normal_balance' => 'DEBIT', 'is_active' => true]),
            ChartOfAccount::query()->create(['account_code' => '4100', 'account_name' => 'Pendapatan', 'account_type' => 'REVENUE', 'normal_balance' => 'CREDIT', 'is_active' => true]),
        ];
    }

    private function payload(array $accounts, array $override = []): array
    {
        return array_replace([
            'mapping_code' => 'SALES-INVOICE', 'mapping_name' => 'Invoice Recognition',
            'source_module' => 'sales', 'source_event_key' => 'sales.invoice.posted',
            'event_schema_version' => '1', 'effect_key' => 'invoice_recognition',
            'effective_from' => '2026-01-01', 'effective_to' => null,
            'legs' => [
                ['side' => 'DEBIT', 'account_id' => $accounts[0]->id, 'description' => 'Receivable'],
                ['side' => 'CREDIT', 'account_id' => $accounts[1]->id, 'description' => 'Revenue'],
            ],
        ], $override);
    }

    public function test_authorized_user_can_create_and_activate_a_mapping_draft(): void
    {
        $user = $this->actor();
        $accounts = $this->accounts();
        $response = $this->actingAs($user, 'web')->postJson('/api/v1/accounting/account-posting-mappings', $this->payload($accounts));
        $response->assertCreated()->assertJsonPath('data.version', 1)->assertJsonPath('data.status', 'draft');
        $id = $response->json('data.id');

        $this->postJson("/api/v1/accounting/account-posting-mappings/{$id}/activate")
            ->assertOk()->assertJsonPath('data.status', 'active');

        $this->postJson('/api/v1/accounting/account-posting-mappings/preview', [
            'source_event_key' => 'sales.invoice.posted', 'effect_key' => 'invoice_recognition', 'effective_date' => '2026-05-01',
        ])->assertOk()->assertJsonPath('data.matched', true)->assertJsonPath('data.legs.0.side', 'DEBIT');
    }

    public function test_active_mapping_overlap_is_rejected(): void
    {
        $user = $this->actor();
        $accounts = $this->accounts();
        $this->actingAs($user, 'web');
        $first = $this->postJson('/api/v1/accounting/account-posting-mappings', $this->payload($accounts))->assertCreated();
        $this->postJson('/api/v1/accounting/account-posting-mappings/'.$first->json('data.id').'/activate')->assertOk();

        $second = $this->postJson('/api/v1/accounting/account-posting-mappings', $this->payload($accounts, [
            'mapping_code' => 'SALES-INVOICE-ALT', 'mapping_name' => 'Alternative invoice mapping',
        ]))->assertCreated();
        $this->postJson('/api/v1/accounting/account-posting-mappings/'.$second->json('data.id').'/activate')
            ->assertUnprocessable()->assertJsonValidationErrors(['effective_from']);
    }

    public function test_mapping_rejects_parent_coa_account_and_preview_fails_closed_without_match(): void
    {
        $user = $this->actor();
        $parent = ChartOfAccount::query()->create(['account_code' => '1000', 'account_name' => 'Assets', 'account_type' => 'ASSET', 'normal_balance' => 'DEBIT', 'is_active' => true]);
        $child = ChartOfAccount::query()->create(['account_code' => '1100', 'account_name' => 'Cash', 'parent_id' => $parent->id, 'account_type' => 'ASSET', 'normal_balance' => 'DEBIT', 'is_active' => true]);
        $revenue = ChartOfAccount::query()->create(['account_code' => '4100', 'account_name' => 'Revenue', 'account_type' => 'REVENUE', 'normal_balance' => 'CREDIT', 'is_active' => true]);

        $this->actingAs($user, 'web')->postJson('/api/v1/accounting/account-posting-mappings', $this->payload([$parent, $revenue]))
            ->assertUnprocessable()->assertJsonValidationErrors(['legs']);
        $this->postJson('/api/v1/accounting/account-posting-mappings/preview', [
            'source_event_key' => 'inventory.adjustment.approved', 'effect_key' => 'inventory_adjustment', 'effective_date' => '2026-05-01',
        ])->assertOk()->assertJsonPath('data.matched', false);
    }

    public function test_user_without_mapping_permission_is_forbidden(): void
    {
        $user = User::create(['name' => 'No Mapping Access', 'email' => 'nomapping@example.test', 'password' => 'StrongPassword!123']);
        $this->actingAs($user, 'web')->getJson('/api/v1/accounting/account-posting-mappings')->assertForbidden();
    }
}