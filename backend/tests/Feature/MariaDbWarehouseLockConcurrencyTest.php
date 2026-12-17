<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

#[Group('mariadb-concurrency')]
class MariaDbWarehouseLockConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_independent_connection_waits_for_warehouse_row_lock_until_first_transaction_commits(): void
    {
        $driver = DB::connection()->getDriverName();
        if (!in_array($driver, ['mysql', 'mariadb'], true) || !function_exists('pcntl_fork')) {
            $this->markTestSkipped('Requires MariaDB/MySQL and pcntl for a real multi-process lock test.');
        }

        $branchId = DB::table('branches')->insertGetId([
            'code' => 'LOCK-TEST',
            'name' => 'Lock Test Branch',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $warehouseId = DB::table('warehouses')->insertGetId([
            'branch_id' => $branchId,
            'code' => 'LOCK-WH',
            'name' => 'Lock Test Warehouse',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $config = DB::connection()->getConfig();
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $config['host'] ?? '127.0.0.1',
            $config['port'] ?? 3306,
            $config['database'],
            $config['charset'] ?? 'utf8mb4',
        );
        $pdoOptions = [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ];
        $parent = new \PDO($dsn, $config['username'], $config['password'], $pdoOptions);
        $parent->beginTransaction();
        $lock = $parent->prepare('SELECT id FROM warehouses WHERE id = ? FOR UPDATE');
        $lock->execute([$warehouseId]);
        $lock->fetch();

        [$reader, $writer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $pid = pcntl_fork();

        if ($pid === -1) {
            $parent->rollBack();
            fclose($reader);
            fclose($writer);
            $this->fail('Unable to fork the concurrent database worker.');
        }

        if ($pid === 0) {
            fclose($reader);
            try {
                $child = new \PDO($dsn, $config['username'], $config['password'], $pdoOptions);
                fwrite($writer, "started\n");
                $statement = $child->prepare('SELECT id FROM warehouses WHERE id = ? FOR UPDATE');
                $statement->execute([$warehouseId]);
                $statement->fetch();
                fwrite($writer, "acquired\n");
                exit(0);
            } catch (\Throwable $exception) {
                fwrite($writer, 'error: '.$exception->getMessage()."\n");
                exit(1);
            }
        }

        fclose($writer);
        stream_set_blocking($reader, true);
        $this->assertSame("started\n", fgets($reader));

        // The child has started its independent transaction/query but must remain blocked.
        $read = [$reader];
        $write = $except = [];
        $ready = stream_select($read, $write, $except, 0, 300000);
        $this->assertSame(0, $ready, 'The second connection unexpectedly acquired a locked warehouse row.');

        $parent->commit();
        $this->assertSame("acquired\n", fgets($reader));

        pcntl_waitpid($pid, $status);
        fclose($reader);
        $this->assertTrue(pcntl_wifexited($status));
        $this->assertSame(0, pcntl_wexitstatus($status));
    }
}
