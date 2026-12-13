<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_transfers', function (Blueprint $table): void {
            $table->dropUnique('bank_transfer_external_reference_unique');
        });
    }

    public function down(): void
    {
        Schema::table('bank_transfers', function (Blueprint $table): void {
            $table->unique(
                ['from_account_id', 'external_bank_reference'],
                'bank_transfer_external_reference_unique'
            );
        });
    }
};
