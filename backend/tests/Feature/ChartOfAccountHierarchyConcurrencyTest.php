<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\ChartOfAccountController;
use App\Models\ChartOfAccount;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;
use Throwable;

/**
 * Runs only in the dedicated MariaDB concurrency CI step.
 *
 * Intentionally does not use RefreshDatabase: forked workers must see committed
 * fixtures and must establish their own independent PDO connections.
 */
#[Group('mariadb-concurrency')]
class ChartOfAccountHierarchyConcurrencyTest extends TestCase
{
    public function test_opposing_parent_moves_cannot_commit_a_cycle(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' && DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Hierarchy concurrency proof requires MariaDB/MySQL row locking.');
        }

        if (! function_exists('pcntl_fork') || ! function_exists('pcntl_waitpid')) {
            $this->markTestSkipped('Hierarchy concurrency proof requires pcntl.');
        }

        $suffix = bin2hex(random_bytes(5));
        $user = $this->createAuthorizedActor($suffix);
        $accountA = $this->createAccount('RACE-A-'.$suffix);
        $accountB = $this->createAccount('RACE-B-'.$suffix);

        $first = $this->startWorker($user->id, $accountA->id, $accountB->id);
        $second = $this->startWorker($user->id, $accountB->id, $accountA->id);

        try {
            fwrite($first['socket'], "GO\n");
            fflush($first['socket']);
            fwrite($second['socket'], "GO\n");
            fflush($second['socket']);

            $firstResult = json_decode((string) fgets($first['socket']), true, flags: JSON_THROW_ON_ERROR);
            $secondResult = json_decode((string) fgets($second['socket']), true, flags: JSON_THROW_ON_ERROR);
        } finally {
            fclose($first['socket']);
            fclose($second['socket']);
            pcntl_waitpid($first['pid'], $firstStatus);
            pcntl_waitpid($second['pid'], $secondStatus);
        }

        $this->assertSame(0, pcntl_wexitstatus($firstStatus), 'First worker exited abnormally.');
        $this->assertSame(0, pcntl_wexitstatus($secondStatus), 'Second worker exited abnormally.');

        $statuses = [$firstResult['status'], $secondResult['status']];
        sort($statuses);
        $this->assertSame([200, 422], $statuses, 'Exactly one opposing re-parent request must succeed.');

        $aParent = ChartOfAccount::query()->findOrFail($accountA->id)->parent_id;
        $bParent = ChartOfAccount::query()->findOrFail($accountB->id)->parent_id;

        $this->assertTrue(
            ((int) $aParent === (int) $accountB->id && $bParent === null)
            || ((int) $bParent === (int) $accountA->id && $aParent === null),
            'The committed hierarchy must contain exactly one edge and no cycle.'
        );
    }

    private function startWorker(int $userId, int $sourceId, int $targetId): array
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        if ($pair === false) {
            $this->fail('Unable to create worker synchronization socket.');
        }

        $pid = pcntl_fork();
        if ($pid === -1) {
            fclose($pair[0]);
            fclose($pair[1]);
            $this->fail('Unable to fork hierarchy concurrency worker.');
        }

        if ($pid === 0) {
            fclose($pair[0]);

            try {
                fgets($pair[1]);

                // Never use the PDO handle inherited from the parent process.
                DB::disconnect();
                DB::purge();
                DB::reconnect();

                Auth::guard('web')->setUser(User::query()->findOrFail($userId));

                $request = Request::create(
                    '/api/v1/accounting/chart-of-accounts/'.$sourceId,
                    'PATCH',
                    ['parent_id' => $targetId],
                    [],
                    [],
                    ['HTTP_ACCEPT' => 'application/json']
                );

                $response = app(ChartOfAccountController::class)->update(
                    $request,
                    ChartOfAccount::query()->findOrFail($sourceId)
                );

                $result = ['status' => $response->getStatusCode()];
            } catch (HttpExceptionInterface $exception) {
                $result = ['status' => $exception->getStatusCode()];
            } catch (Throwable $exception) {
                $result = ['status' => 500, 'error' => $exception::class.': '.$exception->getMessage()];
            }

            fwrite($pair[1], json_encode($result, JSON_THROW_ON_ERROR)."\n");
            fclose($pair[1]);
            exit(0);
        }

        fclose($pair[1]);

        return ['pid' => $pid, 'socket' => $pair[0]];
    }

    private function createAuthorizedActor(string $suffix): User
    {
        $user = User::query()->create([
            'name' => 'COA Concurrency Test',
            'email' => 'coa-race-'.$suffix.'@example.test',
            'password' => 'StrongPassword!123',
        ]);

        $role = Role::query()->create([
            'code' => 'COA_RACE_'.$suffix,
            'name' => 'COA Concurrency Test',
        ]);

        foreach (['accounting.coa.view', 'accounting.coa.manage'] as $code) {
            $permission = Permission::query()->firstOrCreate(
                ['code' => $code],
                ['name' => $code, 'module' => 'accounting']
            );
            $role->permissions()->attach($permission);
        }

        $user->roles()->attach($role, ['assigned_at' => now()]);

        return $user;
    }

    private function createAccount(string $code): ChartOfAccount
    {
        return ChartOfAccount::query()->create([
            'account_code' => $code,
            'account_name' => $code,
            'account_type' => 'ASSET',
            'normal_balance' => 'DEBIT',
        ]);
    }
}
