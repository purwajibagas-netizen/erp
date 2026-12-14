<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaxConfigurationApiTest extends TestCase
{
    use RefreshDatabase;

    private function actor(array $permissions = ['accounting.taxes.view', 'accounting.taxes.manage']): User
    {
        $user = User::create(['name' => 'Tax Operator', 'email' => 'tax-operator@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'TAX_OPERATOR', 'name' => 'Tax Operator']);
        foreach ($permissions as $code) {
            $permission = Permission::create(['code' => $code, 'name' => $code, 'module' => 'accounting']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        return $user;
    }

    private function createType(): int
    {
        return (int) $this->postJson('/api/v1/accounting/tax/types', [
            'code' => 'VAT-IN', 'name' => 'Input VAT', 'category' => 'VAT',
            'is_withholding' => false, 'is_active' => true,
        ])->assertCreated()->json('data.id');
    }

    private function createCode(int $typeId): int
    {
        return (int) $this->postJson('/api/v1/accounting/tax/codes', [
            'tax_type_id' => $typeId, 'code' => 'VAT-IN-GEN', 'name' => 'Input VAT General',
            'calculation_method' => 'percentage', 'application_scope' => 'purchase_line',
            'price_mode' => 'exclusive', 'recoverability' => 'recoverable',
            'is_active' => true, 'effective_from' => '2026-01-01',
        ])->assertCreated()->json('data.id');
    }

    public function test_authorized_user_can_create_tax_type_code_and_effective_rate(): void
    {
        $this->actingAs($this->actor(), 'web');
        $typeId = $this->createType();
        $codeId = $this->createCode($typeId);

        $this->postJson("/api/v1/accounting/tax/codes/{$codeId}/rates", [
            'rate' => '11.000000', 'effective_from' => '2026-01-01',
            'effective_to' => '2026-12-31', 'source_reference' => 'Approved tax policy reference',
        ])->assertCreated()->assertJsonPath('data.rate', '11.000000');

        $this->getJson('/api/v1/accounting/tax/codes')->assertOk()->assertJsonPath('data.data.0.code', 'VAT-IN-GEN');
    }

    public function test_overlapping_tax_rate_period_is_rejected(): void
    {
        $this->actingAs($this->actor(), 'web');
        $codeId = $this->createCode($this->createType());

        $this->postJson("/api/v1/accounting/tax/codes/{$codeId}/rates", [
            'rate' => '11', 'effective_from' => '2026-01-01', 'effective_to' => '2026-06-30',
        ])->assertCreated();

        $this->postJson("/api/v1/accounting/tax/codes/{$codeId}/rates", [
            'rate' => '12', 'effective_from' => '2026-06-01', 'effective_to' => '2026-12-31',
        ])->assertUnprocessable()->assertJsonValidationErrors(['effective_from']);
    }

    public function test_withholding_type_cannot_be_configured_as_recoverable_input_tax(): void
    {
        $this->actingAs($this->actor(), 'web');
        $typeId = (int) $this->postJson('/api/v1/accounting/tax/types', [
            'code' => 'WHT-23', 'name' => 'Withholding Tax', 'category' => 'WITHHOLDING',
            'is_withholding' => true, 'is_active' => true,
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/v1/accounting/tax/codes', [
            'tax_type_id' => $typeId, 'code' => 'WHT-23-SVC', 'name' => 'Service Withholding',
            'calculation_method' => 'percentage', 'application_scope' => 'payment',
            'price_mode' => 'exclusive', 'recoverability' => 'recoverable',
            'is_active' => true, 'effective_from' => '2026-01-01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['recoverability']);
    }

    public function test_tax_configuration_requires_explicit_permission(): void
    {
        $this->actingAs($this->actor(['accounting.taxes.view']), 'web');
        $this->postJson('/api/v1/accounting/tax/types', [
            'code' => 'VAT-IN', 'name' => 'Input VAT', 'category' => 'VAT',
            'is_withholding' => false,
        ])->assertForbidden();
    }

    public function test_tax_preview_resolves_effective_rate_and_calculates_line_amount(): void
    {
        $this->actingAs($this->actor(), 'web');
        $codeId = $this->createCode($this->createType());
        $this->postJson("/api/v1/accounting/tax/codes/{$codeId}/rates", [
            'rate' => '11.000000', 'effective_from' => '2026-01-01',
            'effective_to' => '2026-12-31',
        ])->assertCreated();

        $this->postJson("/api/v1/accounting/tax/codes/{$codeId}/preview", [
            'transaction_date' => '2026-06-01', 'amount' => '100.0000',
        ])->assertOk()
            ->assertJsonPath('data.calculation.taxable_base', '100.0000')
            ->assertJsonPath('data.calculation.tax_amount', '11.0000')
            ->assertJsonPath('data.calculation.gross_amount', '111.0000');
    }

    public function test_tax_preview_rejects_transaction_outside_tax_code_validity(): void
    {
        $this->actingAs($this->actor(), 'web');
        $codeId = $this->createCode($this->createType());

        $this->postJson("/api/v1/accounting/tax/codes/{$codeId}/preview", [
            'transaction_date' => '2025-12-31', 'amount' => '100.0000',
        ])->assertUnprocessable()->assertJsonValidationErrors(['tax_code_id']);
    }
}
