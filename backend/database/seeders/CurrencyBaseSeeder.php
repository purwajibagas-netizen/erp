<?php

namespace Database\Seeders;

use App\Models\CompanyProfile;
use App\Models\Currency;
use Illuminate\Database\Seeder;

class CurrencyBaseSeeder extends Seeder
{
    public function run(): void
    {
        $idr = Currency::query()->updateOrCreate(
            ['code' => 'IDR'],
            ['name' => 'Indonesian Rupiah', 'symbol' => 'Rp', 'decimal_places' => 2, 'is_active' => true]
        );

        CompanyProfile::query()->where('singleton_key', 1)->update([
            'base_currency_id' => $idr->id,
        ]);
    }
}
