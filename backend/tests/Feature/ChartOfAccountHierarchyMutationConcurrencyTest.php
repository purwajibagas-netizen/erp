<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\ChartOfAccountController;
use App\Models\ChartOfAccount;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;
use Throwable;

#[Group('mariadb-concurrency')]
class ChartOfAccountHierarchyMutationConcurrencyTest extends TestCase
{
    private const TRIGGER = 'coa_test_force_parent_update_failure';

    public function test_child_creation_racing_with_parent_move_preserves_both_edges(): void
    {
        $this->requireMariaDbWorkers();

        $suffix = bin2hex(random_bytes(5));
        $user = $this->createAuthorizedActor($suffix);
        $parent = $this->createAccount('RACE-PARENT-'.$suffix);
        $newParent = $this->createAccount('RACE-NEW-PARENT-'.$suffix);

        $creator = $this->startWorker('create', $user->id, $parent->id, null, 'RACE-CHILD-'.$suffix);
        $mover = $this->startWorker('move', $user->id, $parent->id, $newParent->id);

        try {
            fwrite($creator['socket'], "GO\n");
            fflush($creator['socket']);
            fwrite($mover['socket'], "GO\n");
            fflush($mover['socket']);

            $createResult = json_decode((string) fgets($creator['socket']), true, flags: JSON_THROW_ON_ERROR);
            $moveResult = json_decode((string) fgets($mover['socket']), true, flags: JSON_THROW_ON_ERROR);
        } finally {
            fclose($creator['socket']);
            fclose($mover['socket']);
            pcntl_waitpid($creator['pid'], $creatorStatus);
            pcntl_waitpid($mover['pid'], $moverStatus);
        }

        $this->assertSame(0, pcntl_wexitstatus($creatorStatus), 'Child creation worker exited abnormally.');
        $this->assertSame(0, pcntl_wexitstatus($moverStatus), 'Parent move worker exited abnormally.');
        $this->assertSame(201, $createResult['status'], $createResult['error'] ?? 'Child creation failed.');
        $this->assertSame(200, $moveResult['status'], $moveResult['error'] ?? 'Parent move failed.');

        $this->assertDatabaseHas('chart_of_accounts', [
            'id' => $parent->id,
            'parent_id' => $newParent->id,
        ]);
        $this->assertDatabaseHas('chart_of_accounts', [
            'account_code' => 'RACE-CHILD-'.$suffix,
            'parent_id' => $parent->id,
        ]);
    }

    public function test_failed_parent_update_rolls_back_and_releases_hierarchy_mutex(): void
    {
        $this->requireMariaDbWorkers();

        $suffix = bin2hex(random_bytes(5));
        $user = $this->createAuthorizedActor($suffix);
        $parent = $this->createAccount('ROLLBACK-PARENT-'.$suffix);
        $child = $this->createAccount('ROLLBACK-CHILD-'.$suffix);

        DB::unprepared('DROP TRIGGER IF EXISTS '.self::TRIGGER);
        DB::unprepared(
            'CREATE TRIGGER '.self::TRIGGER.' BEFORE UPDATE ON chart_of_accounts FOR EACH ROW '
            .'BEGIN IF NEW.parent_id IS NOT NULL THEN '
            ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Injected COA hierarchy failure'; "
            .'END IF; END'
        );

        try {
            Auth::guard('web')->setUser($user);
            $request = Request::create(
                '/api/v1/accounting/chart-of-accounts/'.$child->id,
                'PATCH',
                ['parent_id' => $parent->id],
                [],
                [],
                ['HTTP_ACCEPT' => 'application/json']
            );

            $response = $this->dispatchApiRequest($request);

            $this->assertSame(500, $response->getStatusCode(), 'Injected database failure must return an HTTP 500 response.');
            $this->assertDatabaseHas('chart_of_accounts', [
                'id' => $child->id,
                'parent_id' => null,
            ]);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::TRIGGER);
        }

        // A successful retry proves that the failed transaction released the mutex.
        $retry = Request::create(
            '/api/v1/accounting/chart-of-accounts/'.$child->id,
            'PATCH',
            ['parent_id' => $parent->id],
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json']
        );
        $response = $this->dispatchApiRequest($retry);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertDatabaseHas('chart_of_accounts', [
            'id' => $child->id,
            'parent_id' => $parent->id,
        ]);
    }

    public function test_missing_hierarchy_mutex_fails_closed_without_creating_child(): void
    {
        $this->requireMariaDbWorkers();

        $suffix = bin2hex(random_bytes(5));
        $user = $this->createAuthorizedActor($suffix);
        $parent = $this->createAccount('NO-MUTEX-PARENT-'.$suffix);

        DB::table('chart_of_account_hierarchy_locks')->where('id', 1)->delete();

        Auth::guard('web')->setUser($user);
        $request = Request::create('/api/v1/accounting/chart-of-accounts', 'POST', [
            'account_code' => 'NO-MUTEX-CHILD-'.$suffix,
            'account_name' => 'No mutex child',
            'parent_id' => $parent->id,
            'account_type' => 'ASSET',
            'normal_balance' => 'DEBIT',
        ], [], [], ['HTTP_ACCEPT' => 'application/json']);

        try {
            $response = $this->dispatchApiRequest($request);
            $this->assertSame(500, $response->getStatusCode(), 'Missing mutex must fail the API request closed.');
        } finally {
            // Keep the shared MariaDB schema valid for other tests in this group.
            DB::table('chart_of_account_hierarchy_locks')->insert([
                'id' => 1,
                'lock_name' => 'chart_of_accounts_parent_tree',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->assertDatabaseMissing('chart_of_accounts', [
            'account_code' => 'NO-MUTEX-CHILD-'.$suffix,
        ]);
    }

    private function dispatchApiRequest(Request $request): \\Symfony\\Component\\HttpFoundation\\Response
    {
        $kernel = app(\\Illuminate\\Contracts\\Http\\Kernel::class);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return $response;
    }

    private function requireMariaDbWorkers(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('COA hierarchy mutation proof requires MariaDB/MySQL row locking.');
        }

        if (! function_exists('pcntl_fork') || ! function_exists('pcntl_waitpid')) {
            $this->markTestSkipped('COA hierarchy mutation proof requires pcntl.');
        }
    }

    private function startWorker(string $operation, int $userId, int $accountId, ?int $parentId, ?string $newCode = null): array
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
                DB::disconnect();
                DB::purge();
                DB::reconnect();

                Auth::guard('web')->setUser(User::query()->findOrFail($userId));
                $isCreate = $operation === 'create';
                $uri = $isCreate
                    ? '/api/v1/accounting/chart-of-accounts'
                    : '/api/v1/accounting/chart-of-accounts/'.$accountId;
                $payload = $isCreate
                    ? [
                        'account_code' => $newCode,
                        'account_name' => $newCode,
                        'parent_id' => $accountId,
                        'account_type' => 'ASSET',
                        'normal_balance' => 'DEBIT',
                    ]
                    : ['parent_id' => $parentId];

                $request = Request::create(
                    $uri,
                    $isCreate ? 'POST' : 'PATCH',
                    $payload,
                    [],
                    [],
                    ['HTTP_ACCEPT' => 'application/json']
                );

                // Exercise the real API route, auth:sanctum middleware, route model binding,
                // and controller instead of bypassing the HTTP pipeline.
                $kernel = app(\Illuminate\Contracts\Http\Kernel::class);
                $response = $kernel->handle($request);
                $kernel->terminate($request, $response);

                $result = ['status' => $response->getStatusCode()];
            } catch (HttpExceptionInterface $exception) {
                $result = ['status' => $exception->getStatusCode(), 'error' => $exception->getMessage()];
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
            'name' => 'COA Mutation Concurrency Test',
            'email' => 'coa-mutation-'.$suffix.'@example.test',
            'password' => 'StrongPassword!123',
        ]);

        $role = Role::query()->create([
            'code' => 'COA_MUTATION_'.$suffix,
            'name' => 'COA Mutation Concurrency Test',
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
