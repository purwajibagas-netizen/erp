<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\DocumentSequence;
use App\Services\DocumentNumberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DocumentNumberServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_allocates_numbers_using_the_configured_annual_format(): void
    {
        DocumentSequence::query()->create([
            'document_type' => 'journal',
            'prefix' => 'JRN',
            'period_format' => 'year',
            'reset_policy' => 'year',
            'next_number' => 1,
            'padding' => 6,
            'is_active' => true,
        ]);

        $number = DB::transaction(
            fn () => app(DocumentNumberService::class)->next('journal', null, Carbon::parse('2026-12-13'))
        );

        $this->assertSame('JRN/2026/000001', $number);
        $this->assertDatabaseHas('document_sequences', [
            'document_type' => 'journal',
            'next_number' => 2,
        ]);
    }

    public function test_branch_specific_sequence_takes_precedence_over_global_sequence(): void
    {
        $branch = Branch::query()->create(['code' => 'JKT', 'name' => 'Jakarta']);

        DocumentSequence::query()->create([
            'document_type' => 'journal',
            'branch_id' => null,
            'prefix' => 'JRN',
            'period_format' => 'year',
            'reset_policy' => 'year',
            'next_number' => 10,
            'padding' => 6,
            'is_active' => true,
        ]);
        DocumentSequence::query()->create([
            'document_type' => 'journal',
            'branch_id' => $branch->id,
            'prefix' => 'JKT-JRN',
            'period_format' => 'month',
            'reset_policy' => 'month',
            'next_number' => 4,
            'padding' => 4,
            'is_active' => true,
        ]);

        $number = DB::transaction(
            fn () => app(DocumentNumberService::class)->next('journal', $branch->id, Carbon::parse('2026-12-13'))
        );

        $this->assertSame('JKT-JRN/202612/0004', $number);
    }

    public function test_allocation_requires_the_callers_transaction(): void
    {
        DocumentSequence::query()->create([
            'document_type' => 'journal',
            'prefix' => 'JRN',
            'period_format' => 'year',
            'reset_policy' => 'year',
            'next_number' => 1,
            'padding' => 6,
            'is_active' => true,
        ]);

        $this->expectException(\RuntimeException::class);
        app(DocumentNumberService::class)->next('journal', null, Carbon::parse('2026-12-13'));
    }

    public function test_missing_sequence_fails_closed(): void
    {
        $this->expectException(\RuntimeException::class);
        DB::transaction(
            fn () => app(DocumentNumberService::class)->next('journal', null, Carbon::parse('2026-12-13'))
        );
    }
}
