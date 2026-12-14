<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The currency master is provisioned by CurrencyBaseSeeder.
        // Migrations must not pre-create IDR because test fixtures and deployments
        // may provision currency records through their own controlled seed process.
        $currencyId = DB::table('currencies')->where('code', 'IDR')->value('id');
        if (! $currencyId) {
            return;
        }

        DB::table('company_profile')->where('singleton_key', 1)->update([
            'base_currency_id' => $currencyId,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Do not revert company configuration or delete a currency used by transactions.
    }
};
