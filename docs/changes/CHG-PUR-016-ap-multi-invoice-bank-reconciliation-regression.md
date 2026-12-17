# CHG-PUR-016 — AP multi-invoice payment and bank reconciliation regression

Date: 2026-12-16

Status: FOCUSED SQLITE REGRESSION PASS / MARIADB 10.11 AND BROWSER ACCEPTANCE OPEN.

## Scope

- Fixed AP Subledger frontend pagination so Open Items and Supplier Payments load all pages through the existing standard ERP pagination helper.
- Added a multi-invoice partial-payment regression.
- Added a single feature-test path from supplier payment posting through bank statement import, journal candidate selection, match, and reconciliation close.
- No production backend logic, API contract, permission policy, database schema or migration changed.

## Implementation

### Frontend

File: `frontend/src/features/accounting/components/ApSubledgerPage.tsx`

- Reused `allCollectionRows` from Purchasing pagination utilities.
- Loads every page of `/api/v1/accounting/ap/open-items` and, when permitted, `/api/v1/accounting/supplier-payments`.
- Preserves parallel data loading and the existing permission-gated payment options request.
- Does not alter backend page size or API response envelope.

### Backend regression coverage

File: `backend/tests/Feature/SupplierPaymentApiTest.php`

- Added a second invoice with a balanced posted invoice-origin journal and AP Open Item fixture.
- First payment allocates 40 to invoice 1 and 20 to invoice 2. Outstanding balances become 60 and 80; both statuses remain `open`; AP-vs-GL reconciliation remains balanced at 140.
- Second payment allocates 60 and 80 respectively. Both Open Items become `paid` with zero outstanding; AP-vs-GL reconciliation remains balanced at zero.
- Added a separate integration test that posts a supplier payment, imports a bank statement CSV with a matching negative transaction and running balance, retrieves the matching bank journal candidate, matches it, closes the statement, and verifies audit event and AP reconciliation.
- The originating invoice journals in these tests are fixture-seeded. This is not a single full Purchase Invoice approval/posting-to-payment-to-bank end-to-end flow.

## Verification

Command:

```bash
php artisan test --filter='BankReconciliationAuditEventTest|BankReconciliationCarryForwardTest|SupplierPaymentApiTest'
```

Result: **6 passed / 73 assertions**, SQLite in-memory, exit code 0.

Additional checks:
- `php -l backend/tests/Feature/SupplierPaymentApiTest.php`: PASS.
- Frontend `npm run build`: PASS, TypeScript + Vite, 287 modules.
- Targeted Oxlint for `ApSubledgerPage.tsx`: 0 errors / 4 warnings (React set-state-in-effect and hook dependency warnings).
- `git diff --check` on touched code paths: PASS.

## Limitations and remaining acceptance

- Pagination has not been browser-tested with more than 100 real records; backend pagination metadata behavior is relied upon through the shared helper.
- The multi-invoice payment test seeds the second invoice journal/AP Open Item directly; it does not call Purchase Invoice posting API for both invoices.
- Bank reconciliation test exercises import → candidate → match → close for a posted supplier payment journal, but uses a synthetic CSV fixture and SQLite.
- MariaDB 10.11 fresh-install/upgrade/concurrency, duplicate-submit race, browser E2E, responsive/accessibility and business UAT remain open.
- Tax, FX, discount, landed cost and inventory valuation-to-GL remain separate blockers.
- AP/Purchasing remains PARTIAL and is not production-ready.

## Repository safety

- No branch switch, commit, push, merge, reset, clean or stash.
- No operational database was modified.
- Existing unrelated dirty working-tree changes were preserved.
