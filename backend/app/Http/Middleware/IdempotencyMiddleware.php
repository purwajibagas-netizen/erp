<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class IdempotencyMiddleware
{
    private const TTL_HOURS = 24;

    public function handle(Request $request, Closure $next): Response
    {
        $key = trim((string) $request->header('Idempotency-Key'));

        abort_if($key === '' || strlen($key) < 8 || strlen($key) > 128, 400, 'Header Idempotency-Key wajib diisi (8-128 karakter).');

        $actorId = $request->user()?->getAuthIdentifier();
        abort_if($actorId === null, 401);

        $scopeKey = implode(':', [
            (string) $actorId,
            $request->method(),
            (string) ($request->route()?->getName() ?? $request->path()),
        ]);
        $requestHash = hash('sha256', $request->getContent());

        /*
         * Keep the idempotency claim, downstream business transaction, and
         * successful response snapshot in one database transaction. The
         * business endpoints may open nested DB::transaction() blocks; on the
         * same connection Laravel uses savepoints, so their writes cannot
         * commit independently of this outer transaction.
         *
         * A competing insert for the same unique (scope_key, idempotency_key)
         * waits for this transaction to commit/rollback. It then either sees
         * the completed response or becomes the owner if this transaction
         * rolled back. This removes the old committed "processing" window.
         */
        return DB::transaction(function () use ($request, $next, $scopeKey, $key, $requestHash): Response {
            $now = now();

            $inserted = DB::table('idempotency_keys')->insertOrIgnore([
                'scope_key' => $scopeKey,
                'idempotency_key' => $key,
                'request_hash' => $requestHash,
                'processing_started_at' => $now,
                'expires_at' => $now->copy()->addHours(self::TTL_HOURS),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($inserted === 0) {
                $record = DB::table('idempotency_keys')
                    ->where('scope_key', $scopeKey)
                    ->where('idempotency_key', $key)
                    ->lockForUpdate()
                    ->first();

                abort_if($record === null, 409, 'Permintaan dengan Idempotency-Key sedang diproses.');

                // Reuse an expired row in place. Deleting a missing/expired
                // key before INSERT can take an InnoDB gap lock; two concurrent
                // first-time requests may then deadlock while both insert.
                if (Carbon::parse($record->expires_at)->lte($now)) {
                    DB::table('idempotency_keys')
                        ->where('scope_key', $scopeKey)
                        ->where('idempotency_key', $key)
                        ->update([
                            'request_hash' => $requestHash,
                            'response_status' => null,
                            'response_body' => null,
                            'response_headers' => null,
                            'processing_started_at' => $now,
                            'completed_at' => null,
                            'expires_at' => $now->copy()->addHours(self::TTL_HOURS),
                            'updated_at' => $now,
                        ]);
                } else {
                    if (! hash_equals($record->request_hash, $requestHash)) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Idempotency-Key sudah digunakan untuk payload yang berbeda.',
                        ], 409);
                    }

                    if ($record->completed_at !== null && $record->response_status !== null) {
                        return response(
                            $record->response_body ?? '',
                            (int) $record->response_status,
                            (array) ($record->response_headers ? json_decode($record->response_headers, true) : []),
                        );
                    }

                    // Compatibility recovery for incomplete records created by the
                    // previous middleware implementation. New requests cannot
                    // leave such a committed record behind.
                    $reclaimed = DB::table('idempotency_keys')
                        ->where('scope_key', $scopeKey)
                        ->where('idempotency_key', $key)
                        ->whereNull('completed_at')
                        ->where('processing_started_at', '<=', $now->copy()->subMinutes(5))
                        ->update([
                            'processing_started_at' => $now,
                            'expires_at' => $now->copy()->addHours(self::TTL_HOURS),
                            'updated_at' => $now,
                        ]);

                    if ($reclaimed === 0) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Permintaan dengan Idempotency-Key sedang diproses.',
                        ], 409);
                    }
                }
            }

            $response = $next($request);

            if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 400) {
                DB::table('idempotency_keys')
                    ->where('scope_key', $scopeKey)
                    ->where('idempotency_key', $key)
                    ->delete();

                return $response;
            }

            $headers = [];
            foreach (['content-type', 'location', 'etag'] as $header) {
                if ($response->headers->has($header)) {
                    $headers[$header] = $response->headers->get($header);
                }
            }

            DB::table('idempotency_keys')
                ->where('scope_key', $scopeKey)
                ->where('idempotency_key', $key)
                ->update([
                    'response_status' => $response->getStatusCode(),
                    'response_body' => $response->getContent(),
                    'response_headers' => json_encode($headers, JSON_THROW_ON_ERROR),
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);

            return $response;
        }, 1);
    }
}
