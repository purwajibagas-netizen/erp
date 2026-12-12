# Shared Services — Current Implementation

## Scope

This increment establishes the first backend foundation for Stage 05 in the ERP Master Document:

- Request idempotency for Sales Order and Purchase Order creation, plus Inventory reserve/release commands.
- Transactional outbox recording for draft Sales Order/Purchase Order creation and Delivery Order posting.
- A CLI publisher that forwards due outbox messages to Laravel's event dispatcher.

Workflow approvals, user-facing notification delivery/preferences, and private attachment upload/preview/download authorization are not implemented by this increment.

## Idempotency contract

The following create endpoints require an `Idempotency-Key` header containing 8–128 characters:

- `POST /api/v1/sales/orders`
- `POST /api/v1/purchasing/orders`
- `POST /api/v1/sales/orders/{salesOrder}/reserve`
- `POST /api/v1/sales/delivery-orders`
- `POST /api/v1/sales/delivery-orders/{deliveryOrder}/post`
- `POST /api/v1/inventory/reservations`
- `POST /api/v1/inventory/reservations/{reservation}/release`

The key is scoped by authenticated user, HTTP method, and route path. The request body is fingerprinted using SHA-256.

Behavior:

- First successful request executes normally and stores its HTTP status, response body, and selected response headers for 24 hours.
- Repeating the same key with the same request body replays the stored response and does not create another order or outbox row.
- Reusing a key with a different request body returns HTTP 409.
- A request already being processed returns HTTP 409. If its five-minute processing lease expires without completion, the next matching retry can reclaim it.
- Failed responses are not cached; the key can be retried.
- Expired matching keys are removed when that key is used again. The `idempotency:prune` command removes expired records in bounded batches.

The Sales/Purchasing frontend generates a fresh `crypto.randomUUID()` key for each payload and retains it when retrying that same payload. Inventory reserve/release commands use the same middleware contract. Other API clients must follow the same contract.

## Transactional outbox

Sales Order and Purchase Order creation write their draft-created events into `outbox_messages` inside the same database transaction as the order header and items. Delivery Order posting writes `DeliveryOrderPosted` in the same transaction as the physical stock decrement, reservation fulfillment, Sales Order delivered quantity and stock ledger movements. A rolled-back business transaction therefore cannot leave its corresponding event row committed.

The payload contains identifiers and a small set of non-sensitive references only. Do not put credentials, secrets, or unnecessary personal data in outbox payloads.

Run the publisher with:

```bash
php artisan outbox:publish
php artisan outbox:publish --limit=250
php artisan idempotency:prune
php artisan idempotency:prune --limit=5000
```

The publisher claims due rows, dispatches the event name through Laravel's event dispatcher, and marks successful dispatches as published. Failures are retained with an error message and retried using exponential backoff (capped at one hour). A five-minute lease makes claimed rows eligible again if a publisher process exits unexpectedly.

Delivery is **at least once**, not exactly once: a process can fail after dispatch and before marking the row published. Event consumers must therefore deduplicate using the `event_id` included in the dispatched payload. Register listeners against the event names above before enabling the publisher in a production environment.

## Verification boundary

The current automated test suite covers idempotent replay, key/payload mismatch, expired-key pruning, transactional outbox row creation, outbox dispatch, and Delivery Order posting event persistence. Reservation and Delivery Order commands also use idempotency keys. MariaDB-specific migration behavior and production queue/worker operation still require environment-level verification.
