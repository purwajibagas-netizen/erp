<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

#[Group('mariadb-concurrency')]
class MariaDbIdempotencyHttpConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_concurrent_http_requests_replay_one_committed_business_response(): void
    {
        if (! in_array(config('database.default'), ['mysql', 'mariadb'], true) || ! function_exists('proc_open')) {
            $this->markTestSkipped('Requires MariaDB/MySQL and proc_open for independent HTTP workers.');
        }

        $user = User::create([
            'name' => 'HTTP Idempotency Operator',
            'email' => 'http-idempotency@example.test',
            'password' => 'StrongPassword!123',
        ]);

        $barrier = tempnam(sys_get_temp_dir(), 'erp-idem-http-');
        if ($barrier === false) {
            $this->fail('Unable to allocate an HTTP worker start barrier.');
        }
        @unlink($barrier);

        $workerFile = tempnam(sys_get_temp_dir(), 'erp-idem-http-worker-');
        if ($workerFile === false) {
            @unlink($barrier);
            $this->fail('Unable to allocate the HTTP worker script.');
        }

        $payloads = [
            ['barrier' => $barrier, 'actor_id' => $user->id, 'key' => 'http-idempotency-concurrent-0001'],
            ['barrier' => $barrier, 'actor_id' => $user->id, 'key' => 'http-idempotency-concurrent-0001'],
        ];

        $workerCode = <<<'PHP'
<?php

require getcwd().'/vendor/autoload.php';

$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$input = json_decode(base64_decode($argv[1]), true, 512, JSON_THROW_ON_ERROR);
$deadline = microtime(true) + 10;

while (! is_file($input['barrier'])) {
    if (microtime(true) >= $deadline) {
        fwrite(STDERR, 'HTTP worker start barrier timed out.');
        exit(3);
    }

    usleep(10000);
}

try {
    Illuminate\Support\Facades\Auth::loginUsingId((int) $input['actor_id']);

    Illuminate\Support\Facades\Route::post('/__test/idempotency-http-concurrency', function () {
        Illuminate\Support\Facades\DB::table('outbox_messages')->insert([
            'event_id' => (string) Illuminate\Support\Str::uuid(),
            'event_type' => 'HttpIdempotencyProbe',
            'aggregate_type' => 'test',
            'aggregate_id' => 'http-idempotency-concurrency',
            'payload' => json_encode(['created' => true], JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
            'available_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        usleep(500000);

        return response()->json(['success' => true, 'document_id' => 731], 201);
    })->middleware('idempotency');

    $request = Illuminate\Http\Request::create(
        '/__test/idempotency-http-concurrency',
        'POST',
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_IDEMPOTENCY_KEY' => $input['key'],
        ],
        json_encode(['document' => 'same'], JSON_THROW_ON_ERROR),
    );
    $request->setUserResolver(fn () => Illuminate\Support\Facades\Auth::user());

    $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    echo json_encode([
        'status' => $response->getStatusCode(),
        'body' => $response->getContent(),
    ], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage().' '.$exception->getTraceAsString());
    exit(2);
}
PHP;

        $workers = [];
        $results = [];

        try {
            file_put_contents($workerFile, $workerCode);

            foreach ($payloads as $payload) {
                $pipes = [];
                $process = proc_open(
                    [PHP_BINARY, $workerFile, base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes,
                    getcwd(),
                );
                $this->assertIsResource($process, 'Unable to start an independent HTTP worker.');
                fclose($pipes[0]);
                $workers[] = ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
            }

            touch($barrier);

            foreach ($workers as $worker) {
                $stdout = stream_get_contents($worker['stdout']);
                $stderr = stream_get_contents($worker['stderr']);
                fclose($worker['stdout']);
                fclose($worker['stderr']);
                $exitCode = proc_close($worker['process']);

                $this->assertSame('', trim($stderr), 'HTTP worker emitted an error: '.$stderr);
                $this->assertSame(0, $exitCode, 'HTTP worker exited unsuccessfully.');
                $this->assertNotSame('', trim($stdout), 'HTTP worker returned no response.');
                $results[] = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
            }
        } finally {
            @unlink($barrier);
            @unlink($workerFile);

            foreach ($workers as $worker) {
                if (is_resource($worker['stdout'])) {
                    fclose($worker['stdout']);
                }
                if (is_resource($worker['stderr'])) {
                    fclose($worker['stderr']);
                }
                if (is_resource($worker['process'])) {
                    proc_terminate($worker['process']);
                }
            }
        }

        $this->assertCount(2, $results);
        $this->assertSame([201, 201], array_column($results, 'status'), 'Concurrent HTTP responses: '.json_encode($results, JSON_THROW_ON_ERROR));
        $this->assertSame($results[0]['body'], $results[1]['body']);
        $this->assertSame(
            ['success' => true, 'document_id' => 731],
            json_decode($results[0]['body'], true, 512, JSON_THROW_ON_ERROR),
        );

        $this->assertDatabaseCount('outbox_messages', 1);
        $this->assertDatabaseCount('idempotency_keys', 1);
        $this->assertDatabaseHas('idempotency_keys', [
            'idempotency_key' => 'http-idempotency-concurrent-0001',
            'response_status' => 201,
        ]);
        $this->assertNotNull(
            DB::table('idempotency_keys')
                ->where('idempotency_key', 'http-idempotency-concurrent-0001')
                ->value('completed_at'),
        );
    }
}
