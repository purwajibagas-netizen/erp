# CHG-PUR-013 — Three-Way Matching multi-PO allocation

Date: 2026-12-16
Status: Multi-PO matching UI and backend regression implemented; dispute override remains blocked.

## Findings
The matching API already accepted multiple allocation rows with independent PO item and Goods Receipt item IDs. The UI constrained users to selecting one PO before adding allocations, so the UI did not expose the full backend capability.

## Implementation
- Matching workspace loads compatible Purchase Orders across all API pages.
- Loads posted Goods Receipts for each compatible PO across all pages.
- Each allocation row selects its own PO item, filtered by invoice product/unit, then selects a posted Goods Receipt item belonging to that PO item.
- Invoice line quantities can be split across multiple PO/GR allocations. Existing backend remains authoritative for quantity limits, supplier/branch/currency/rate checks, locks and serial validation.
- Added regression for one invoice line allocated across two distinct Purchase Orders.

## Decision and controls
- DEC-004 narrative in Master Execution Plan records owner-selected 0% price variance tolerance. Existing backend behavior treats any positive or negative price variance as an exception. The decision table still carries generic blocker wording and must be reconciled in documentation; no new tolerance was invented.
- Dispute override/resolution was not implemented. Existing schema supports status/resolved_by/resolved_at and immutable events, but no approved exception approval authority/override workflow was verified. Exception cannot be silently accepted or sent through AP.

## Verification
- PurchaseInvoiceApiTest: 23 passed / 218 assertions on local SQLite in-memory.
- Frontend npm run build: PASS; 287 modules transformed.
- Targeted Oxlint: 0 errors / 2 warnings.
- git diff --check: PASS for implementation/test files.
- Browser E2E, MariaDB concurrency, manual UAT, dispute approval lifecycle and AP/GL downstream integration not run.

## Files
- frontend/src/features/purchasing/components/PurchaseInvoiceWorkspace.tsx
- backend/tests/Feature/PurchaseInvoiceApiTest.php

No migration/schema/API contract/operational database change. No commit/push/merge/branch switch.
