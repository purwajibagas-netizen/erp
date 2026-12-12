<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialMasterDataApiTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $user = User::create([
            'name' => 'System Admin',
            'email' => 'root@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create([
            'code' => 'SUPER_ADMIN',
            'name' => 'Super Administrator',
            'is_system' => true,
            'is_super_admin' => true,
        ]);
        $user->roles()->attach($role, ['assigned_at' => now()]);

        return $user;
    }

    public function test_currency_and_exchange_rate_endpoints_validate_master_data(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        $this->postJson('/api/v1/organization/currencies', [
            'code' => 'IDR',
            'name' => 'Rupiah',
            'decimal_places' => 0,
        ])->assertCreated()->assertJsonPath('data.code', 'IDR');

        $usd = Currency::create(['code' => 'USD', 'name' => 'US Dollar']);
        $idr = Currency::query()->where('code', 'IDR')->firstOrFail();

        $this->postJson('/api/v1/organization/exchange-rates', [
            'from_currency_id' => $usd->id,
            'to_currency_id' => $idr->id,
            'effective_date' => '2026-12-01',
            'rate' => '15800.12345678',
        ])->assertCreated()->assertJsonPath('data.exchange_rate.rate', '15800.12345678');

        $this->postJson('/api/v1/organization/exchange-rates', [
            'from_currency_id' => $usd->id,
            'to_currency_id' => $usd->id,
            'effective_date' => '2026-12-02',
            'rate' => '1',
        ])->assertUnprocessable();
    }

    public function test_financial_years_and_periods_reject_overlapping_date_ranges(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        $this->postJson('/api/v1/organization/financial-years', [
            'name' => 'FY2027',
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
        ])->assertCreated();

        $this->postJson('/api/v1/organization/financial-years', [
            'name' => 'FY2027-ALT',
            'start_date' => '2027-06-01',
            'end_date' => '2028-05-31',
        ])->assertUnprocessable();

        $year = \App\Models\FinancialYear::query()->where('name', 'FY2027')->firstOrFail();

        $this->postJson("/api/v1/organization/financial-years/{$year->id}/periods", [
            'period_code' => 'P01',
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-31',
        ])->assertCreated();

        $this->postJson("/api/v1/organization/financial-years/{$year->id}/periods", [
            'period_code' => 'P02',
            'start_date' => '2027-01-20',
            'end_date' => '2027-02-19',
        ])->assertUnprocessable();
    }

    public function test_financial_master_data_requires_permissions(): void
    {
        $user = User::create([
            'name' => 'Restricted',
            'email' => 'restricted@example.test',
            'password' => 'StrongPassword!123',
        ]);

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/organization/currencies')
            ->assertForbidden();
    }
}
