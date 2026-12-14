<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_of_account_hierarchy_locks', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('lock_name', 64)->unique();
            $table->timestamps();
        });

        DB::table('chart_of_account_hierarchy_locks')->insert([
            'id' => 1,
            'lock_name' => 'chart_of_accounts_parent_tree',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_of_account_hierarchy_locks');
    }
};
