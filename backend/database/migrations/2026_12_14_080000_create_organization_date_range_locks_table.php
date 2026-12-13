<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_date_range_locks', function (Blueprint $table): void {
            $table->string('lock_key', 64)->primary();
        });

        DB::table('organization_date_range_locks')->insert([
            'lock_key' => 'financial_years',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_date_range_locks');
    }
};
