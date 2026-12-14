<?php

namespace Tests\\Feature;

use App\\Models\\FinancialYear;
use App\\Services\\FinancialDateRangeService;
use Illuminate\\Foundation\\Testing\\DatabaseMigrations;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\ValidationException;
use PHPUnit\\Framework\\Attributes\\Group;
use Tests\\TestCase;
use Throwable;

#[Group('mariadb-concurrency')]
class MariaDbFinancialDateRangeConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_concurrent_overlapping_financial_year_creation_is_serialized(): void
    {
        $this->requireMariaDbWorkers();

        $results = $this->runWorkers([
            ['operation' => 'year', 'name' => 'FY-RACE-A'],
            ['operation' => 'year', 'name' => 'FY-RACE-B'],
        ]);

        $outcomes = array_column($results, 'outcome');
        sort($outcomes);

        $this->assertSame(['created', 'overlap'], $outcomes);
        $this->assertSame(1, FinancialYear::query()
            ->whereDate('start_date', '2027-01-01')
            ->whereDate('end_date', '2027-12-31')
            ->count());
    }

    public function test_concurrent_overlapping_period_creation_is_serialized_by_parent_year_lock(): void
    {
        $this->requireMariaDbWorkers();

        $year = FinancialYear::query()->create([
            'name' => 'FY-PERIOD-RACE',
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'status' => 'open',
        ]);

        $results = $this->runWorkers([
            ['operation' => 'period', 'financial_year_id' => $year->id, 'period_code' => 'P-RACE-A'],
            ['operation' => 'period', 'financial_year_id' => $year->id, 'period_code' => 'P-RACE-B'],
        ]);

        $outcomes = array_column($results, 'outcome');
        sort($outcomes);

        $this->assertSame(['created', 'overlap'], $outcomes);
        $this->assertSame(1, $year->periods()
            ->whereDate('start_date', '2027-01-01')
            ->whereDate('end_date', '2027-01-31')
            ->count());
    }

    private function requireMariaDbWorkers(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Financial date-range concurrency proof requires MariaDB/MySQL row locking.');
        }

        if (! function_exists('pcntl_fork') || ! function_exists('pcntl_waitpid')) {
            $this->markTestSkipped('Financial date-range concurrency proof requires pcntl.');
        }
    }

    private function runWorkers(array $payloads): array
    {
        $workers = [];

        foreach ($payloads as $index => $payload) {
            [$parentSocket, $childSocket] = stream_socket_pair(
                STREAM_PF_UNIX,
                STREAM_SOCK_STREAM,
                STREAM_IPPROTO_IP
            );

            if ($parentSocket === false || $childSocket === false) {
                $this->fail('Unable to create financial date-range worker synchronization socket.');
            }

            $pid = pcntl_fork();
            if ($pid === -1) {
                fclose($parentSocket);
                fclose($childSocket);
                $this->fail('Unable to fork financial date-range worker.');
            }

            if ($pid === 0) {
                fclose($parentSocket);

                try {
                    fgets($childSocket);
                    DB::disconnect();
                    DB::purge();
                    DB::reconnect();

                    $service = app(FinancialDateRangeService::class);

                    if ($payload['operation'] === 'year') {
                        $service->createYear([
                            'name' => $payload['name'],
                            'start_date' => '2027-01-01',
                            'end_date' => '2027-12-31',
                            'status' => 'open',
                        ]);
                    } else {
                        $year = FinancialYear::query()->findOrFail($payload['financial_year_id']);
                        $service->createPeriod($year, [
                            'period_code' => $payload['period_code'],
                            'start_date' => '2027-01-01',
                            'end_date' => '2027-01-31',
                        ]);
                    }

                    $result = ['worker' => $index, 'outcome' => 'created'];
                } catch (ValidationException $exception) {
                    $result = ['worker' => $index, 'outcome' => 'overlap'];
                } catch (Throwable $exception) {
                    $result = [
                        'worker' => $index,
                        'error' => $exception::class.': '.$exception->getMessage(),
                    ];
                    fwrite($childSocket, json_encode($result, JSON_THROW_ON_ERROR)."\n");
                    fflush($childSocket);
                    fclose($childSocket);
                    exit(1);
                }

                fwrite($childSocket, json_encode($result, JSON_THROW_ON_ERROR)."\n");
                fflush($childSocket);
                fclose($childSocket);
                exit(0);
            }

            fclose($childSocket);
            $workers[] = ['pid' => $pid, 'socket' => $parentSocket];
        }

        try {
            foreach ($workers as $worker) {
                fwrite($worker['socket'], "GO\n");
                fflush($worker['socket']);
            }

            $results = [];
            foreach ($workers as $worker) {
                $line = fgets($worker['socket']);
                $this->assertNotFalse($line, 'Financial date-range worker did not return a result.');
                $result = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                $this->assertArrayNotHasKey('error', $result);
                $results[] = $result;
            }
        } finally {
            foreach ($workers as $worker) {
                fclose($worker['socket']);
            }
            foreach ($workers as $worker) {
                pcntl_waitpid($worker['pid'], $status);
                $this->assertTrue(pcntl_wifexited($status), 'Financial date-range worker terminated abnormally.');
                $this->assertSame(0, pcntl_wexitstatus($status), 'Financial date-range worker failed.');
            }
        }

        return $results;
    }
}
