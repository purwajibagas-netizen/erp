<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

#[Group('mariadb-concurrency')]
class MariaDbIdempotencyClaimConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_second_independent_connection_waits_and_observes_completed_response_for_same_key(): void
    {
        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true) || ! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Requires MariaDB/MySQL and pcntl for an independent-process concurrency test.');
        }

        $config = DB::connection()->getConfig();
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $config['host'] ?? '127.0.0.1',
            $config['port'] ?? 3306,
            $config['database'],
            $config['charset'] ?? 'utf8mb4',
        );
        $options = [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ];
        $parent = new \PDO($dsn, $config['username'], $config['password'], $options);
        $parent->exec('SET SESSION innodb_lock_wait_timeout = 10');
        $parent->beginTransaction();

        $scope = '42:POST:concurrency-probe';
        $key = 'same-key-concurrency-0001';
        $hash = hash('sha256', '{"value":"same"}');
        $insert = $parent->prepare(
            'INSERT INTO idempotency_keys (scope_key, idempotency_key, request_hash, processing_started_at, expires_at, created_at, updated_at) VALUES (?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW(), NOW())'
        );
        $insert->execute([$scope, $key, $hash]);

        [$reader, $writer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $pid = pcntl_fork();

        if ($pid === -1) {
            $parent->rollBack();
            fclose($reader);
            fclose($writer);
            $this->fail('Unable to fork idempotency concurrency worker.');
        }

        if ($pid === 0) {
            fclose($reader);
            try {
                $child = new \PDO($dsn, $config['username'], $config['password'], $options);
                $child->exec('SET SESSION innodb_lock_wait_timeout = 10');
                fwrite($writer, "started\n");

                $child->beginTransaction();
                $statement = $child->prepare(
                    'INSERT IGNORE INTO idempotency_keys (scope_key, idempotency_key, request_hash, processing_started_at, expires_at, created_at, updated_at) VALUES (?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW(), NOW())'
                );
                $statement->execute([$scope, $key, $hash]);
                $inserted = $statement->rowCount();

                $select = $child->prepare(
                    'SELECT request_hash, response_status, response_body, completed_at FROM idempotency_keys WHERE scope_key = ? AND idempotency_key = ? FOR UPDATE'
                );
                $select->execute([$scope, $key]);
                $record = $select->fetch(\PDO::FETCH_ASSOC);
                $child->commit();

                fwrite($writer, json_encode([
                    'inserted' => $inserted,
                    'request_hash_matches' => $record && hash_equals($record['request_hash'], $hash),
                    'response_status' => $record['response_status'] ?? null,
                    'response_body' => $record['response_body'] ?? null,
                    'completed' => ! empty($record['completed_at']),
                ], JSON_THROW_ON_ERROR)."\n");
                exit(0);
            } catch (\Throwable $exception) {
                fwrite($writer, json_encode(['error' => $exception->getMessage()])."\n");
                exit(1);
            }
        }

        fclose($writer);
        stream_set_blocking($reader, true);
        $this->assertSame("started\n", fgets($reader));

        // The second connection has begun the competing unique-key insert.
        // It must wait until the first transaction publishes its terminal response.
        $read = [$reader];
        $write = $except = [];
        $ready = stream_select($read, $write, $except, 0, 300000);
        $this->assertSame(0, $ready, 'The competing idempotency insert did not wait for the uncommitted key.');

        $update = $parent->prepare(
            'UPDATE idempotency_keys SET response_status = 201, response_body = ?, response_headers = ?, completed_at = NOW(), updated_at = NOW() WHERE scope_key = ? AND idempotency_key = ?'
        );
        $update->execute(['{"success":true,"id":123}', '{"content-type":"application/json"}', $scope, $key]);
        $parent->commit();

        $result = json_decode((string) fgets($reader), true, 512, JSON_THROW_ON_ERROR);
        pcntl_waitpid($pid, $status);
        fclose($reader);

        $this->assertTrue(pcntl_wifexited($status));
        $this->assertSame(0, pcntl_wexitstatus($status), json_encode($result));
        $this->assertSame(0, $result['inserted']);
        $this->assertTrue($result['request_hash_matches']);
        $this->assertSame(201, (int) $result['response_status']);
        $this->assertSame('{"success":true,"id":123}', $result['response_body']);
        $this->assertTrue($result['completed']);
    }

    public function test_process_termination_rolls_back_uncommitted_idempotency_and_business_writes(): void
    {
        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true) || ! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
            $this->markTestSkipped('Requires MariaDB/MySQL, pcntl, and posix signals.');
        }

        $config = DB::connection()->getConfig();
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $config['host'] ?? '127.0.0.1',
            $config['port'] ?? 3306,
            $config['database'],
            $config['charset'] ?? 'utf8mb4',
        );
        $options = [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ];

        [$reader, $writer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $pid = pcntl_fork();

        if ($pid === -1) {
            fclose($reader);
            fclose($writer);
            $this->fail('Unable to fork process-termination worker.');
        }

        if ($pid === 0) {
            fclose($reader);
            try {
                $worker = new \PDO($dsn, $config['username'], $config['password'], $options);
                $worker->beginTransaction();
                $key = 'killed-process-key-0001';
                $worker->prepare(
                    'INSERT INTO idempotency_keys (scope_key, idempotency_key, request_hash, processing_started_at, expires_at, created_at, updated_at) VALUES (?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW(), NOW())'
                )->execute(['42:POST:process-kill-probe', $key, hash('sha256', 'same-request')]);
                $worker->prepare(
                    'INSERT INTO outbox_messages (event_id, event_type, aggregate_type, aggregate_id, payload, occurred_at, available_at, attempts, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW(), 0, NOW(), NOW())'
                )->execute([
                    (string) \Illuminate\Support\Str::uuid(),
                    'ProcessKillProbe',
                    'test',
                    'process-kill-aggregate',
                    json_encode(['written' => true], JSON_THROW_ON_ERROR),
                ]);

                // Signal only after both writes are present but still uncommitted.
                fwrite($writer, "writes-uncommitted\n");
                fflush($writer);
                while (true) {
                    usleep(100000);
                }
            } catch (\Throwable $exception) {
                fwrite($writer, json_encode(['error' => $exception->getMessage()])."\n");
                exit(1);
            }
        }

        fclose($writer);
        stream_set_blocking($reader, true);
        $this->assertSame("writes-uncommitted\n", fgets($reader));

        // Kill the worker without allowing PHP destructors or an explicit rollback.
        posix_kill($pid, SIGKILL);
        pcntl_waitpid($pid, $status);
        fclose($reader);

        $this->assertTrue(pcntl_wifsignaled($status));
        $this->assertSame(SIGKILL, pcntl_wtermsig($status));

        $observer = new \PDO($dsn, $config['username'], $config['password'], $options);
        $keyCount = $observer->prepare(
            'SELECT COUNT(*) FROM idempotency_keys WHERE scope_key = ? AND idempotency_key = ?'
        );
        $keyCount->execute(['42:POST:process-kill-probe', 'killed-process-key-0001']);
        $outboxCount = $observer->query(
            "SELECT COUNT(*) FROM outbox_messages WHERE aggregate_id = 'process-kill-aggregate'"
        )->fetchColumn();

        $this->assertSame(0, (int) $keyCount->fetchColumn());
        $this->assertSame(0, (int) $outboxCount);
    }

}
