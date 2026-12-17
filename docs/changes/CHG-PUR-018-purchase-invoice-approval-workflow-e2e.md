# CHG-PUR-018 — Approval workflow integrated into Purchase Invoice-to-Bank E2E

Date: 2026-12-16

Status: FOCUSED SQLITE API E2E PASS / ACCEPTANCE IN PROGRESS.

## Scope

Replaced the direct Purchase Invoice status mutation in the integrated API regression with the configured approval workflow lifecycle:

`Purchase Invoice create → three-way match → approval request submit → distinct approver decision → GL posting/AP Open Item → Supplier Payment → AP-vs-GL reconciliation → bank statement import → bank journal match → reconciliation close`.

## Implementation

File: `backend/tests/Feature/PurchaseInvoiceApiTest.php`

- Added the workflow submit permission to the invoice submitter fixture.
- Created a separate approver role/user with `workflow.requests.decide`, branch access and a separate workflow administrator with `workflow.definitions.manage`.
- Created and published a branch-scoped, serial `purchase_invoice` workflow with self-approval prevention.
- Submitted the matched invoice through `POST /api/v1/workflow/approval-requests`; asserted `pending_approval`.
- Approved through `POST /api/v1/workflow/approval-requests/{id}/approve` as the distinct approver; asserted invoice `approved` and no journal entry before posting.
- Restored the AP clerk authentication context before continuing the existing actual invoice journal posting, payment and bank reconciliation flow.
- No production application logic, schema, migration, API contract or permission catalog changed.

## Verification

Command:

```bash
php artisan test --filter='PurchaseInvoiceApiTest|SupplierPaymentApiTest|BankReconciliationAuditEventTest|BankReconciliationCarryForwardTest'
```

Result: **30 passed / 328 assertions**, SQLite in-memory, exit code 0.

The earlier syntax parse error from escaped namespace separators was corrected before the passing run.

## Limitations

- The bank statement remains a synthetic CSV fixture, not a live bank connector.
- MariaDB 10.11 fresh install, populated upgrade and independent-connection concurrency are not established by this run.
- Browser E2E, responsive/accessibility testing and business UAT remain pending.
- FX, tax, discount, landed cost, inventory valuation-to-GL and full reversal lifecycle remain outside this scenario.
- Purchasing/AP remains PARTIAL and is not production-ready.

## Repository safety

- Only the feature test and this change documentation plus changelog/registry/report records were edited in this change.
- No operational database was modified.
- Branch remains `feat/purchasing-ui-ux-credit-settlement`, HEAD remains `940074f`.
- No commit, push, merge, reset, clean, stash or branch switch.
