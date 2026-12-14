<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\Currency;
use App\Models\Permission;
use Database\Seeders\CurrencyBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class CurrencyBaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_seeder_registers_idr_as_company_base_currency_and_purchasing_quotation_permissions(): void
    {
        Artisan::call('db:seed');

        $idr = Currency::query()->where('code', 'IDR')->firstOrFail();
        $this->assertSame('Rp', $idr->symbol);
        $this->assertTrue($idr->is_active);
        $this->assertDatabaseHas('permissions', ['code' => 'purchasing.quotations.view']);
        $this->assertDatabaseHas('permissions', ['code' => 'purchasing.quotations.manage']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_currency_base_seeder_is_idempotent_and_updates_existing_company_profile(): void
    {
        $profile = CompanyProfile::query()->create(['legal_name' => 'Test Company']);
        Artisan::call('db:seed', ['--class' => CurrencyBaseSeeder::class]);
        Artisan::call('db:seed', ['--class' => CurrencyBaseSeeder::class]);

        $idr = Currency::query()->where('code', 'IDR')->firstOrFail();
        $this->assertDatabaseCount('currencies', 1);
        $this->assertSame($idr->id, $profile->fresh()->base_currency_id);
    }
}
