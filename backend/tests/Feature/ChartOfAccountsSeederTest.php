<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChartOfAccountsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_chart_of_accounts_seeder_creates_complete_hierarchy_and_investor_accounts_idempotently(): void
    {
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);

        $this->assertGreaterThan(80, ChartOfAccount::query()->count());

        $this->assertDatabaseHas('chart_of_accounts', [
            'account_code' => '3113',
            'account_name' => 'Setoran Modal Investor',
            'account_type' => 'EQUITY',
            'normal_balance' => 'CREDIT',
        ]);

        $this->assertDatabaseHas('chart_of_accounts', [
            'account_code' => '3310',
            'account_name' => 'Dividen Diumumkan',
            'account_type' => 'EQUITY',
            'normal_balance' => 'DEBIT',
        ]);

        $this->assertDatabaseHas('chart_of_accounts', [
            'account_code' => '2124',
            'account_name' => 'Utang Dividen',
            'account_type' => 'LIABILITY',
            'normal_balance' => 'CREDIT',
        ]);

        $this->assertDatabaseHas('chart_of_accounts', [
            'account_code' => '1222',
            'account_name' => 'Investasi pada Entitas Asosiasi',
            'account_type' => 'ASSET',
            'normal_balance' => 'DEBIT',
        ]);

        $investorCapital = ChartOfAccount::query()->where('account_code', '3113')->firstOrFail();
        $this->assertSame('3110', $investorCapital->parent?->account_code);

        $dividendPayable = ChartOfAccount::query()->where('account_code', '2124')->firstOrFail();
        $this->assertSame('2120', $dividendPayable->parent?->account_code);

        $count = ChartOfAccount::query()->count();
        $this->seed(\Database\Seeders\ChartOfAccountsSeeder::class);

        $this->assertSame($count, ChartOfAccount::query()->count());
    }
}
