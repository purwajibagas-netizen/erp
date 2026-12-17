<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;
use App\Models\BankStatementImport;
use App\Models\BankStatementLine;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\CompanyProfile;
use App\Models\Currency;
use App\Models\FinancialPeriod;
use App\Models\FinancialYear;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

#[Group('mariadb-concurrency')]
class MariaDbBankReconciliationConcurrencyTest extends TestCase
{
    private static bool $schemaMigrated = false;

    private User $operator;

    private Branch $branch;

    private Currency $currency;

    private ChartOfAccount $bank;

    private ChartOfAccount $offset;

    private FinancialPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true) || ! function_exists('proc_open')) {
            $this->markTestSkipped('Bank reconciliation concurrency proof requires MariaDB/MySQL and proc_open.');
        }

        if (! self::$schemaMigrated) {
            Artisan::call('migrate:fresh', ['--force' => true]);
            self::$schemaMigrated = true;
        } else {
            $this->resetTestTables();
        }

        $this->operator = User::query()->create([
            'name' => 'Bank Reconciliation Concurrency Operator',
            'email' => 'bank-reconciliation-concurrency@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::query()->create(['code' => 'BANK_RECON_CONC', 'name' => 'Bank Reconciliation Concurrency']);
        foreach ([
            'accounting.bank-reconciliation.view',
            'accounting.bank-reconciliation.import',
            'accounting.bank-reconciliation.match',
            'accounting.bank-reconciliation.close',
        ] as $code) {
            $role->permissions()->attach(Permission::query()->create(['code' => $code, 'name' => $code, 'module' => 'accounting']));
        }
        $this->operator->roles()->attach($role, ['assigned_at' => now()]);

        $this->branch = Branch::query()->create(['code' => 'BRC', 'name' => 'Bank Recon Concurrency', 'is_active' => true]);
        $this->operator->branchAccess()->attach($this->branch);
        $this->currency = Currency::query()->create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 2]);
        CompanyProfile::query()->create(['legal_name' => 'Bank Recon Concurrency Company', 'base_currency_id' => $this->currency->id]);
        $year = FinancialYear::query()->create(['name' => 'FY-2026-BRC', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open']);
        $this->period = FinancialPeriod::query()->create([
            'financial_year_id' => $year->id, 'period_code' => '2026-12-BRC',
            'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'status' => 'open',
        ]);
        $this->bank = ChartOfAccount::query()->create([
            'account_code' => '1119-BRC', 'account_name' => 'Concurrency Test Bank',
            'account_type' => 'ASSET', 'normal_balance' => 'DEBIT', 'cash_bank_type' => 'BANK', 'is_active' => true,
        ]);
        $this->offset = ChartOfAccount::query()->create([
            'account_code' => '4109-BRC', 'account_name' => 'Concurrency Test Offset',
            'account_type' => 'REVENUE', 'normal_balance' => 'CREDIT', 'is_active' => true,
        ]);
    }

    public function test_concurrent_imports_cannot_create_overlapping_batches_for_one_bank_account(): void
    {
        $csv = $this->temporaryCsv("transaction_date,description,reference,amount\n2026-12-10,Concurrent import,REF-CONC,25.0000\n");
        try {
            $results = $this->runWorkers([
                $this->workerPayload('import', ['bank_account_id' => $this->bank->id, 'branch_id' => $this->branch->id, 'statement_start_date' => '2026-12-01', 'statement_end_date' => '2026-12-31', 'file_path' => $csv, 'file_name' => 'same.csv']),
                $this->workerPayload('import', ['bank_account_id' => $this->bank->id, 'branch_id' => $this->branch->id, 'statement_start_date' => '2026-12-01', 'statement_end_date' => '2026-12-31', 'file_path' => $csv, 'file_name' => 'same.csv']),
            ]);
        } finally {
            @unlink($csv);
        }

        $this->assertSame([201, 422], $this->sortedStatuses($results), json_encode($results, JSON_THROW_ON_ERROR));
        $this->assertSame(1, BankStatementImport::query()->where('bank_account_id', $this->bank->id)->count());
        $this->assertSame(1, BankStatementLine::query()->count());
    }

    public function test_concurrent_matching_cannot_attach_one_journal_line_to_two_statement_lines(): void
    {
        $entry = $this->postedBankEntry('2026-12-12', '45.0000', '0.0000');
        $batch = BankStatementImport::query()->create([
            'bank_account_id' => $this->bank->id, 'branch_id' => $this->branch->id,
            'statement_start_date' => '2026-12-01', 'statement_end_date' => '2026-12-31',
            'file_name' => 'match-race.csv', 'row_count' => 2, 'created_by' => $this->operator->id,
        ]);
        $lines = collect([1, 2])->map(fn (int $n) => BankStatementLine::query()->create([
            'bank_statement_import_id' => $batch->id, 'bank_account_id' => $this->bank->id,
            'transaction_date' => '2026-12-12', 'description' => 'Concurrent match '.$n,
            'reference' => 'MATCH-'.$n, 'amount' => '45.0000', 'fingerprint' => hash('sha256', 'match-race-'.$n),
        ]));

        $results = $this->runWorkers([
            $this->workerPayload('match', ['statement_line_id' => $lines[0]->id, 'journal_line_id' => $entry->id]),
            $this->workerPayload('match', ['statement_line_id' => $lines[1]->id, 'journal_line_id' => $entry->id]),
        ]);

        $this->assertSame([200, 422], $this->sortedStatuses($results), json_encode($results, JSON_THROW_ON_ERROR));
        $this->assertSame(1, BankStatementLine::query()->where('matched_journal_line_id', $entry->id)->count());
        $this->assertSame(1, DB::table('bank_reconciliation_audit_events')->where('event_type', 'matched')->where('bank_statement_import_id', $batch->id)->count());
    }

    public function test_concurrent_batch_close_and_match_leave_a_consistent_terminal_state(): void
    {
        $entry = $this->postedBankEntry('2026-12-18', '60.0000', '0.0000');
        $batch = BankStatementImport::query()->create([
            'bank_account_id' => $this->bank->id, 'branch_id' => $this->branch->id,
            'statement_start_date' => '2026-12-01', 'statement_end_date' => '2026-12-31',
            'file_name' => 'close-match-race.csv', 'row_count' => 1,
            'opening_balance' => '0.0000', 'closing_balance' => '60.0000', 'created_by' => $this->operator->id,
        ]);
        $line = BankStatementLine::query()->create([
            'bank_statement_import_id' => $batch->id, 'bank_account_id' => $this->bank->id,
            'transaction_date' => '2026-12-18', 'description' => 'Close versus match',
            'reference' => 'CLOSE-MATCH', 'amount' => '60.0000', 'running_balance' => '60.0000',
            'fingerprint' => hash('sha256', 'close-match-race'),
        ]);

        $results = $this->runWorkers([
            $this->workerPayload('match', ['statement_line_id' => $line->id, 'journal_line_id' => $entry->id]),
            $this->workerPayload('close', ['batch_id' => $batch->id]),
        ]);

        $line->refresh();
        $batch->refresh();
        $this->assertSame(200, collect($results)->firstWhere('action', 'match')['status'] ?? null, json_encode($results, JSON_THROW_ON_ERROR));
        $this->assertNotNull($line->matched_journal_line_id);
        $this->assertContains($batch->status, ['open', 'closed']);
        if ($batch->status === 'closed') {
            $this->assertNotNull($batch->closed_at);
            $this->assertSame(1, $batch->matched_count);
        } else {
            $closeResult = collect($results)->firstWhere('action', 'close');
            $this->assertSame(422, $closeResult['status'] ?? null, json_encode($results, JSON_THROW_ON_ERROR));
        }
    }


    private function resetTestTables(): void
    {
        $connection = DB::connection();
        $tables = $connection->select('SHOW TABLES');
        $databaseName = $connection->getDatabaseName();
        $tableKey = 'Tables_in_'.$databaseName;

        $connection->statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($tables as $table) {
                $name = $table->{$tableKey};
                if ($name !== 'migrations') {
                    $connection->statement('TRUNCATE TABLE `'.str_replace('`', '``', $name).'`');
                }
            }
        } finally {
            $connection->statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    private function postedBankEntry(string $date, string $debit, string $credit): JournalLine
    {
        $entry = JournalEntry::query()->create([
            'journal_no' => 'JRN-BRC-'.Str::upper(Str::random(8)), 'branch_id' => $this->branch->id,
            'period_id' => $this->period->id, 'journal_date' => $date, 'description' => 'Concurrency test journal',
            'currency_id' => $this->currency->id, 'exchange_rate' => '1.00000000', 'status' => 'posted',
            'posted_at' => now(), 'created_by' => $this->operator->id,
        ]);

        $bankLine = JournalLine::query()->create([
            'journal_entry_id' => $entry->id, 'line_no' => 1, 'account_id' => $this->bank->id,
            'branch_id' => $this->branch->id, 'currency_id' => $this->currency->id,
            'foreign_debit' => $debit, 'foreign_credit' => $credit,
            'base_debit' => $debit, 'base_credit' => $credit, 'created_by' => $this->operator->id,
        ]);
        JournalLine::query()->create([
            'journal_entry_id' => $entry->id, 'line_no' => 2, 'account_id' => $this->offset->id,
            'branch_id' => $this->branch->id, 'currency_id' => $this->currency->id,
            'foreign_debit' => $credit, 'foreign_credit' => $debit,
            'base_debit' => $credit, 'base_credit' => $debit, 'created_by' => $this->operator->id,
        ]);

        return $bankLine;
    }

    private function temporaryCsv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'erp-bank-recon-');
        if ($path === false) {
            $this->fail('Unable to allocate a bank reconciliation CSV fixture.');
        }
        file_put_contents($path, $contents);

        return $path;
    }

    private function workerPayload(string $action, array $data): array
    {
        return ['action' => $action, 'actor_id' => $this->operator->id] + $data;
    }

    private function runWorkers(array $payloads): array
    {
        $barrier = tempnam(sys_get_temp_dir(), 'erp-bank-recon-barrier-');
        if ($barrier === false) {
            $this->fail('Unable to allocate worker barrier.');
        }
        @unlink($barrier);

        $workerCode = <<<'PHP'
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$input = json_decode(base64_decode($argv[1]), true, 512, JSON_THROW_ON_ERROR);
$deadline = microtime(true) + 15;
while (! is_file($input['barrier'])) {
    if (microtime(true) >= $deadline) { fwrite(STDERR, 'Worker barrier timeout.'); exit(3); }
    usleep(10000);
}
try {
    Illuminate\Support\Facades\DB::purge();
    Illuminate\Support\Facades\DB::reconnect();
    Illuminate\Support\Facades\Auth::loginUsingId((int) $input['actor_id']);
    $requestData = $input;
    unset($requestData['barrier'], $requestData['actor_id'], $requestData['action']);
    $request = Illuminate\Http\Request::create('/', 'POST', $requestData);
    $request->setUserResolver(fn () => Illuminate\Support\Facades\Auth::user());
    if ($input['action'] === 'import') {
        $file = new Illuminate\Http\UploadedFile($input['file_path'], $input['file_name'], 'text/csv', null, true);
        $request = Illuminate\Http\Request::create('/', 'POST', array_diff_key($requestData, ['file_path' => true, 'file_name' => true]), [], ['file' => $file]);
        $request->setUserResolver(fn () => Illuminate\Support\Facades\Auth::user());
        $response = app(App\Http\Controllers\Api\V1\BankReconciliationController::class)->import($request);
    } elseif ($input['action'] === 'match') {
        $line = App\Models\BankStatementLine::query()->findOrFail((int) $input['statement_line_id']);
        $request->setUserResolver(fn () => Illuminate\Support\Facades\Auth::user());
        $response = app(App\Http\Controllers\Api\V1\BankReconciliationController::class)->match($request, $line);
    } elseif ($input['action'] === 'close') {
        $batch = App\Models\BankStatementImport::query()->findOrFail((int) $input['batch_id']);
        $request->setUserResolver(fn () => Illuminate\Support\Facades\Auth::user());
        $response = app(App\Http\Controllers\Api\V1\BankReconciliationController::class)->close($request, $batch);
    } else {
        throw new RuntimeException('Unknown concurrency worker action.');
    }
    echo json_encode(['action' => $input['action'], 'status' => $response->getStatusCode()], JSON_THROW_ON_ERROR);
} catch (Illuminate\Validation\ValidationException $exception) {
    echo json_encode(['action' => $input['action'], 'status' => 422, 'message' => $exception->getMessage()], JSON_THROW_ON_ERROR);
} catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
    echo json_encode(['action' => $input['action'], 'status' => $exception->getStatusCode(), 'message' => $exception->getMessage()], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage().' '.$exception->getTraceAsString());
    exit(2);
}
PHP;

        $workers = [];
        try {
            foreach ($payloads as $payload) {
                $payload['barrier'] = $barrier;
                $pipes = [];
                $process = proc_open(
                    [PHP_BINARY, '-r', $workerCode, base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes,
                    base_path(),
                );
                $this->assertIsResource($process, 'Unable to start an independent bank reconciliation worker.');
                fclose($pipes[0]);
                $workers[] = ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
            }

            touch($barrier);
            $results = [];
            foreach ($workers as $worker) {
                $stdout = stream_get_contents($worker['stdout']);
                $stderr = stream_get_contents($worker['stderr']);
                fclose($worker['stdout']);
                fclose($worker['stderr']);
                $exitCode = proc_close($worker['process']);
                $this->assertSame('', trim($stderr), 'Bank reconciliation worker failed: '.$stderr);
                $this->assertSame(0, $exitCode, 'Bank reconciliation worker exited unsuccessfully.');
                $results[] = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            @unlink($barrier);
            foreach ($workers as $worker) {
                foreach (['stdout', 'stderr'] as $pipe) {
                    if (is_resource($worker[$pipe])) {
                        fclose($worker[$pipe]);
                    }
                }
                if (is_resource($worker['process'])) {
                    proc_terminate($worker['process']);
                }
            }
        }
    }

    private function sortedStatuses(array $results): array
    {
        $statuses = array_column($results, 'status');
        sort($statuses);

        return $statuses;
    }
}
