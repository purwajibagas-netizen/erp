<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\DocumentSequence;
use App\Models\FinancialYear;
use App\Services\DocumentNumberService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DocumentNumberServiceTest extends TestCase
{
    use RefreshDatabase;

    private function createFinancialYear(string $name, string $start, string $end): FinancialYear
    {
        return FinancialYear::query()->create([
            'name' => $name,
            'start_date' => $start,
            'end_date' => $end,
            'status' => 'open',
        ]);
    }

    private function createSequence(
        string $documentType,
        int $financialYearId,
        ?int $branchId = null,
        int $nextNumber = 1,
        string $prefix = 'JRN',
        int $padding = 6,
    ): DocumentSequence {
        return DocumentSequence::query()->create([
            'document_type' => $documentType,
            'branch_id' => $branchId,
            'financial_year_id' => $financialYearId,
            'prefix' => $prefix,
            'period_format' => 'year',
            'reset_policy' => 'year',
            'next_number' => $nextNumber,
            'padding' => $padding,
            'is_active' => true,
        ]);
    }

    public function test_allocates_numbers_within_the_financial_year(): void
    {
        $financialYear = $this->createFinancialYear('FY2026/2027', '2026-04-01', '2027-03-31');
        $this->createSequence('journal', $financialYear->id);

        $number = DB::transaction(
            fn () => app(DocumentNumberService::class)->next('journal', null, Carbon::parse('2026-12-13'))
        );

        $this->assertSame('JRN/FY2026/2027/000001', $number);
        $this->assertDatabaseHas('document_sequences', [
            'document_type' => 'journal',
            'financial_year_id' => $financialYear->id,
            'next_number' => 2,
        ]);
    }

    public function test_database_rejects_duplicate_global_sequence_for_the_same_financial_year_scope(): void
    {
        $financialYear = $this->createFinancialYear('FY2026', '2026-01-01', '2026-12-31');
        $this->createSequence('journal', $financialYear->id);

        $this->expectException(QueryException::class);
        $this->createSequence('journal', $financialYear->id);
    }

    public function test_each_financial_year_has_an_independent_counter(): void
    {
        $firstYear = $this->createFinancialYear('FY2025/2026', '2025-04-01', '2026-03-31');
        $secondYear = $this->createFinancialYear('FY2026/2027', '2026-04-01', '2027-03-31');
        $this->createSequence('journal', $firstYear->id, nextNumber: 9);
        $this->createSequence('journal', $secondYear->id, nextNumber: 1);

        $first = DB::transaction(
            fn () => app(DocumentNumberService::class)->next('journal', null, Carbon::parse('2026-03-31'))
        );
        $second = DB::transaction(
            fn () => app(DocumentNumberService::class)->next('journal', null, Carbon::parse('2026-04-01'))
        );

        $this->assertSame('JRN/FY2025/2026/000009', $first);
        $this->assertSame('JRN/FY2026/2027/000001', $second);
    }

    public function test_backdated_document_uses_the_financial_year_of_its_document_date(): void
    {
        $oldYear = $this->createFinancialYear('FY2025/2026', '2025-04-01', '2026-03-31');
        $currentYear = $this->createFinancialYear('FY2026/2027', '2026-04-01', '2027-03-31');
        $this->createSequence('journal', $oldYear->id, nextNumber: 12);
        $this->createSequence('journal', $currentYear->id, nextNumber: 4);

        $number = DB::transaction(
            fn () => app(DocumentNumberService::class)->next('journal', null, Carbon::parse('2026-03-15'))
        );

        $this->assertSame('JRN/FY2025/2026/000012', $number);
    }

    public function test_branch_specific_sequence_takes_precedence_over_global_sequence(): void
    {
        $financialYear = $this->createFinancialYear('FY2026', '2026-01-01', '2026-12-31');
        $branch = Branch::query()->create(['code' => 'JKT', 'name' => 'Jakarta']);
        $this->createSequence('journal', $financialYear->id, nextNumber: 10, prefix: 'JRN');
        $this->createSequence('journal', $financialYear->id, $branch->id, 4, 'JKT-JRN', 4);

        $number = DB::transaction(
            fn () => app(DocumentNumberService::class)->next('journal', $branch->id, Carbon::parse('2026-12-13'))
        );

        $this->assertSame('JKT-JRN/FY2026/0004', $number);
    }

    public function test_document_date_must_belong_to_exactly_one_financial_year(): void
    {
        $this->expectException(\RuntimeException::class);

        DB::transaction(
            fn () => app(DocumentNumberService::class)->next('journal', null, Carbon::parse('2026-12-13'))
        );
    }

    public function test_allocation_requires_the_callers_transaction(): void
    {
        $financialYear = $this->createFinancialYear('FY2026', '2026-01-01', '2026-12-31');
        $this->createSequence('journal', $financialYear->id);

        // RefreshDatabase wraps every test in an open transaction, so the
        // no-transaction context cannot be reached naturally in this suite.
        // Simulate the connection transaction level instead of opening a real
        // non-transactional connection against the shared test database.
        DB::shouldReceive('transactionLevel')->once()->andReturn(0);

        $this->expectException(\RuntimeException::class);
        app(DocumentNumberService::class)->next('journal', null, Carbon::parse('2026-12-13'));
    }

    public function test_missing_sequence_fails_closed(): void
    {
        $financialYear = $this->createFinancialYear('FY2026', '2026-01-01', '2026-12-31');

        $this->expectException(\RuntimeException::class);
        DB::transaction(
            fn () => app(DocumentNumberService::class)->next('journal', null, Carbon::parse('2026-12-13'))
        );
    }

    public function test_global_sequence_is_used_when_branch_specific_sequence_is_missing(): void
    {
        $financialYear = $this->createFinancialYear('FY2026', '2026-01-01', '2026-12-31');
        $branch = Branch::query()->create(['code' => 'SBY', 'name' => 'Surabaya']);
        $this->createSequence('journal', $financialYear->id, nextNumber: 7, prefix: 'JRN');

        $number = DB::transaction(
            fn () => app(DocumentNumberService::class)->next('journal', $branch->id, Carbon::parse('2026-12-13'))
        );

        $this->assertSame('JRN/FY2026/000007', $number);
    }

    public function test_document_date_in_overlapping_financial_years_is_rejected(): void
    {
        $this->createFinancialYear('FY2026-A', '2026-01-01', '2026-12-31');
        $this->createFinancialYear('FY2026-B', '2026-07-01', '2027-06-30');

        $this->expectException(\RuntimeException::class);

        DB::transaction(
            fn () => app(DocumentNumberService::class)->next('journal', null, Carbon::parse('2026-12-13'))
        );
    }
}
