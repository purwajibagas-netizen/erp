# CHG-PUR-INV-003 — Purchase Invoice matching dispute test coverage

## Scope
- Extend service-level feature coverage for opening a dispute against a draft Purchase Invoice without an allocation.
- Verify persisted dispute ownership, optional allocation, reason code, open status, and variance detail.
- Verify a dispute cannot attach an allocation belonging to another Purchase Invoice.
- Verify a posted Purchase Invoice cannot receive a new dispute.

## Boundaries
- No production behavior, schema, API route, matching tolerance, dispute resolution workflow, or accounting behavior changed.
- These tests describe expected service behavior; they have not been executed.
- API HTTP authorization/payload integration and MariaDB concurrency remain separate verification gates.
