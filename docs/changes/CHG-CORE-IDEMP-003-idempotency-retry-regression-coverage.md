# CHG-CORE-IDEMP-003 — Idempotency retry and request-key validation regression coverage

## Scope

This change adds regression tests for the existing API idempotency middleware contract. It does not alter production middleware or route behavior.

## Covered behavior

- A downstream HTTP 422 response releases the idempotency claim.
- A corrected request can reuse the same key after the failed request.
- The corrected request creates one business effect.
- Missing, shorter-than-8-character, and longer-than-128-character keys are rejected before the downstream handler executes.
- Invalid-key requests do not create idempotency records or business effects.

## Files

- `backend/tests/Feature/IdempotencyMiddlewareTest.php`
- `docs/DEVELOPMENT_REGISTRY.md`

## Verification

- Static review only.
- Automated tests: **not run** (project instruction).
- SQLite and MariaDB runtime behavior, including concurrent requests, remains unverified.

## Boundaries

This change does not redefine payload fingerprinting, expiry, actor/method/route scoping, response snapshot headers, or transaction semantics. It does not establish production concurrency guarantees.
