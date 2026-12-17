<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_statement_imports', function (Blueprint $table): void {
            $table->decimal('opening_balance', 20, 4)->nullable()->after('row_count');
            $table->decimal('closing_balance', 20, 4)->nullable()->after('opening_balance');
        });
    }

    public function down(): void
    {
        Schema::table('bank_statement_imports', function (Blueprint $table): void {
            $table->dropColumn(['opening_balance', 'closing_balance']);
        });
    }
};
