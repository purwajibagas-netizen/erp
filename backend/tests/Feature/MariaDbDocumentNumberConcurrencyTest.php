<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\DocumentSequence;
use App\Models\FinancialYear;
use App\Services\DocumentNumberService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;
use Throwable;

#[Group('mariadb-concurrency')]
class MariaDbDocumentNumberConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_independent_processes_allocate_distinct_numbers_from_the_same_sequence(): void
    {
        $this->requireMariaDbWorkers();

        $year = FinancialYear::query()->create([
            'name' => 'FY2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'open',
        ]);

        DocumentSequence::query()->create([
            'document_type' => 'sales_order',
            'branch_id' => null,
            'financial_year_id' => $year->id,
            'prefix' => 'SO',
            'period_format' => 'year',
            'reset_policy' => 'year',
            'next_number' => 1,
            'padding' => 4,
            'is_active' => true,
        ]);

        $workers = [
            $this->startAllocatorWorker('first'),
            $this->startAllocatorWorker('second'),
        ];

        try {
            foreach ($workers as $worker) {
                fwrite($worker['socket'], "GO\n");
                fflush($worker['socket']);
            }

            $results = [];
            foreach ($workers as $worker) {
                $line = fgets($worker['socket']);
                $this->assertNotFalse($line, 'Allocator worker did not return a result.');
                $results[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            }
        } finally {
            foreach ($workers as $worker) {
                fclose($worker['socket']);
            }
            foreach ($workers as $worker) {
                pcntl_waitpid($worker['pid'], $status);
                $this->assertTrue(pcntl_wifexited($status), 'Allocator worker terminated abnormally.');
                $this->assertSame(0, pcntl_wexitstatus($status), 'Allocator worker failed.');
            }
        }

        $numbers = array_column($results, 'number');
        sort($numbers);

        $this->assertSame(['SO/FY2026/0001', 'SO/FY2026/0002'], $numbers);
        $this->assertSame(3, (int) DocumentSequence::query()->sole()->next_number);
    }


    public function test_concurrent_duplicate_branch_sequence_creation_is_rejected_by_database_unique_index(): void
    {
        $this->requireMariaDbWorkers();

        $year = FinancialYear::query()->create([
            'name' => 'FY2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'open',
        ]);
        $branch = Branch::query()->create(['code' => 'RACE', 'name' => 'Race Branch']);

        $workers = [
            $this->startSequenceInsertWorker($year->id, $branch->id, 'first'),
            $this->startSequenceInsertWorker($year->id, $branch->id, 'second'),
        ];

        try {
            foreach ($workers as $worker) {
                fwrite($worker['socket'], "GO\n");
                fflush($worker['socket']);
            }

            $results = [];
            foreach ($workers as $worker) {
                $line = fgets($worker['socket']);
                $this->assertNotFalse($line, 'Sequence insert worker did not return a result.');
                $results[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            }
        } finally {
            foreach ($workers as $worker) {
                fclose($worker['socket']);
            }
            foreach ($workers as $worker) {
                pcntl_waitpid($worker['pid'], $status);
                $this->assertTrue(pcntl_wifexited($status), 'Sequence insert worker terminated abnormally.');
                $this->assertSame(0, pcntl_wexitstatus($status), 'Sequence insert worker failed.');
            }
        }

        $outcomes = array_column($results, 'outcome');
        sort($outcomes);

        $this->assertSame(['created', 'duplicate'], $outcomes);
        $this->assertSame(1, DocumentSequence::query()->where('document_type', 'sales_order')->count());
    }

    public function test_rolled_back_allocation_does_not_consume_a_sequence_number(): void
    {
        $this->requireMariaDbWorkers();

        $year = FinancialYear::query()->create([
            'name' => 'FY2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'open',
        ]);

        DocumentSequence::query()->create([
            'document_type' => 'sales_order',
            'branch_id' => null,
            'financial_year_id' => $year->id,
            'prefix' => 'SO',
            'period_format' => 'year',
            'reset_policy' => 'year',
            'next_number' => 7,
            'padding' => 4,
            'is_active' => true,
        ]);

        try {
            DB::transaction(function (): void {
                app(DocumentNumberService::class)->next(
                    'sales_order',
                    null,
                    Carbon::parse('2026-06-15')
                );

                throw new \RuntimeException('Force transaction rollback.');
            });
            $this->fail('Expected transaction rollback exception was not thrown.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Force transaction rollback.', $exception->getMessage());
        }

        $number = DB::transaction(
            fn () => app(DocumentNumberService::class)->next(
                'sales_order',
                null,
                Carbon::parse('2026-06-15')
            )
        );

        $this->assertSame('SO/FY2026/0007', $number);
        $this->assertSame(8, (int) DocumentSequence::query()->sole()->next_number);
    }

    private function requireMariaDbWorkers(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Document number concurrency proof requires MariaDB/MySQL row locking.');
        }

        if (! function_exists('pcntl_fork') || ! function_exists('pcntl_waitpid')) {
            $this->markTestSkipped('Document number concurrency proof requires pcntl.');
        }
    }


    private function startSequenceInsertWorker(int $financialYearId, int $branchId, string $name): array
    {
        [$parentSocket, $childSocket] = stream_socket_pair(
            STREAM_PF_UNIX,
            STREAM_SOCK_STREAM,
            STREAM_IPPROTO_IP
        );

        if ($parentSocket === false || $childSocket === false) {
            $this->fail('Unable to create sequence insert worker synchronization socket.');
        }

        $pid = pcntl_fork();
        if ($pid === -1) {
            fclose($parentSocket);
            fclose($childSocket);
            $this->fail('Unable to fork sequence insert worker.');
        }

        if ($pid === 0) {
            fclose($parentSocket);

            try {
                fgets($childSocket);
                DB::disconnect();
                DB::purge();
                DB::reconnect();

                DocumentSequence::query()->create([
                    'document_type' => 'sales_order',
                    'branch_id' => $branchId,
                    'financial_year_id' => $financialYearId,
                    'prefix' => 'SO-RACE',
                    'period_format' => 'year',
                    'reset_policy' => 'year',
                    'next_number' => 1,
                    'padding' => 4,
                    'is_active' => true,
                ]);

                $outcome = 'created';
            } catch (\Illuminate\Database\QueryException $exception) {
                $sqlState = $exception->errorInfo[0] ?? null;
                $vendorCode = (int) ($exception->errorInfo[1] ?? 0);

                if ($sqlState !== '23000' || $vendorCode !== 1062) {
                    throw $exception;
                }

                $outcome = 'duplicate';
            } catch (Throwable $exception) {
                fwrite($childSocket, json_encode([
                    'worker' => $name,
                    'error' => $exception::class.': '.$exception->getMessage(),
                ], JSON_THROW_ON_ERROR)."\n");
                fflush($childSocket);
                fclose($childSocket);
                exit(1);
            }

            fwrite($childSocket, json_encode([
                'worker' => $name,
                'outcome' => $outcome,
            ], JSON_THROW_ON_ERROR)."\n");
            fflush($childSocket);
            fclose($childSocket);
            exit(0);
        }

        fclose($childSocket);

        return ['pid' => $pid, 'socket' => $parentSocket];
    }

    private function startAllocatorWorker(string $name): array
    {
        [$parentSocket, $childSocket] = stream_socket_pair(
            STREAM_PF_UNIX,
            STREAM_SOCK_STREAM,
            STREAM_IPPROTO_IP
        );

        if ($parentSocket === false || $childSocket === false) {
            $this->fail('Unable to create allocator worker synchronization socket.');
        }

        $pid = pcntl_fork();
        if ($pid === -1) {
            fclose($parentSocket);
            fclose($childSocket);
            $this->fail('Unable to fork document number allocator worker.');
        }

        if ($pid === 0) {
            fclose($parentSocket);

            try {
                fgets($childSocket);

                // Each worker must use its own database connection after fork.
                DB::disconnect();
                DB::purge();
                DB::reconnect();

                $number = DB::transaction(
                    fn () => app(DocumentNumberService::class)->next(
                        'sales_order',
                        null,
                        Carbon::parse('2026-06-15')
                    )
                );

                fwrite($childSocket, json_encode([
                    'worker' => $name,
                    'number' => $number,
                ], JSON_THROW_ON_ERROR)."\n");
                fflush($childSocket);
                fclose($childSocket);
                exit(0);
            } catch (Throwable $exception) {
                fwrite($childSocket, json_encode([
                    'worker' => $name,
                    'error' => $exception::class.': '.$exception->getMessage(),
                ], JSON_THROW_ON_ERROR)."\n");
                fflush($childSocket);
                fclose($childSocket);
                exit(1);
            }
        }

        fclose($childSocket);

        return ['pid' => $pid, 'socket' => $parentSocket];
    }
}
