<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CompanyProfile;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\FinancialPeriod;
use App\Models\FinancialYear;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class CoreOrganizationSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_profile_supports_a_singleton_and_optional_base_currency(): void
    {
        $profile = CompanyProfile::create(['legal_name' => 'PT Contoh']);

        $this->assertNull($profile->base_currency_id);
        $this->assertDatabaseHas('company_profile', [
            'id' => $profile->id,
            'singleton_key' => 1,
        ]);

        $this->expectException(QueryException::class);
        CompanyProfile::create(['legal_name' => 'PT Duplikat']);
    }

    public function test_warehouse_is_scoped_to_a_branch_and_code_is_unique_within_branch(): void
    {
        $branch = Branch::create(['code' => 'JKT', 'name' => 'Jakarta']);
        $warehouse = Warehouse::create([
            'branch_id' => $branch->id,
            'code' => 'MAIN',
            'name' => 'Gudang Utama',
        ]);

        $this->assertSame($branch->id, $warehouse->branch->id);

        $this->expectException(QueryException::class);
        Warehouse::create([
            'branch_id' => $branch->id,
            'code' => 'MAIN',
            'name' => 'Gudang Duplikat',
        ]);
    }

    public function test_currency_pair_rate_and_financial_period_relationships_are_persisted(): void
    {
        $idr = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $usd = Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'decimal_places' => 2]);

        $rate = ExchangeRate::create([
            'from_currency_id' => $usd->id,
            'to_currency_id' => $idr->id,
            'effective_date' => '2026-12-11',
            'rate' => '16000.00000000',
            'source' => 'test fixture',
        ]);

        $year = FinancialYear::create([
            'name' => 'FY-2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
        ]);

        $period = FinancialPeriod::create([
            'financial_year_id' => $year->id,
            'period_code' => '2026-12',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);

        $this->assertSame('16000.00000000', $rate->rate);
        $this->assertSame($idr->id, $rate->toCurrency->id);
        $this->assertSame($year->id, $period->financialYear->id);
        $this->assertDatabaseHas('financial_periods', ['id' => $period->id, 'status' => 'open']);
    }

    public function test_branch_codes_are_unique_company_wide(): void
    {
        Branch::create(['code' => 'SBY', 'name' => 'Surabaya']);

        $this->expectException(QueryException::class);
        Branch::create(['code' => 'SBY', 'name' => 'Surabaya 2']);
    }
}
