# CHG-CORE-OUTBOX-001 — Outbox retry regression coverage and delivery semantics audit

## Scope

This change adds a failure-path regression test and records the delivery guarantee observed in the current outbox publisher. No production command or schema behavior is changed.

## Test coverage added

File: `backend/tests/Feature/OutboxPublisherTest.php`

- Registers an event listener that throws a controlled exception.
- Invokes `outbox:publish`.
- Asserts command failure status.
- Asserts the outbox message remains unpublished.
- Asserts attempts increments, last_error is retained, and available_at is moved into the future.

## Static audit findings

- Publisher claims one pending row in a DB transaction, increments attempts, and advances available_at before dispatch.
- Event dispatch occurs outside that claim transaction.
- The publisher marks published_at only after dispatch returns.
- A process crash after dispatch but before the published_at update can cause a later retry to dispatch the event again. The observed delivery contract is therefore **at-least-once**, not exactly-once.
- Consumers should deduplicate by stable event_id. The notification consumer uses notification_outbox_receipts and inserts notifications in one transaction, so repeat consumption is guarded at the consumer boundary.

## Verification status

- Static source review performed.
- Automated tests: **not run**, per project instruction.
- MariaDB concurrency, lock contention, worker crash injection, and event listener retry timing remain unverified.

## Boundaries

This change does not add a generic consumer receipt framework, alter event handlers, or claim exactly-once delivery. Non-notification event consumers still require an idempotency audit.
