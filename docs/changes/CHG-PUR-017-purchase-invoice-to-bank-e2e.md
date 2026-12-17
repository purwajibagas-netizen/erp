# CHG-PUR-017 — Purchase Invoice posting to AP payment and bank reconciliation E2E

Date: 2026-12-16

Status: FOCUSED SQLITE API E2E PASS / MARIADB 10.11 AND BUSINESS ACCEPTANCE OPEN.

## Scope

Extended the Purchase Invoice posting regression so one test exercises the operational API chain:

`Purchase Invoice create → three-way match → approval state → GL posting/AP Open Item → Supplier Payment → AP-vs-GL reconciliation → bank statement import → bank journal matching → reconciliation close`.

The test uses the actual Purchase Invoice journal posting endpoint, Supplier Payment API, and Bank Reconciliation import/candidates/match/close endpoints.

## Implementation

File: `backend/tests/Feature/PurchaseInvoiceApiTest.php`

- Added accounting permission fixtures for invoice journal posting, AP viewing, payment posting, and bank reconciliation.
- Added a leaf BANK cash/bank account fixture and supplier-payment document sequence.
- Preserved existing Purchase Invoice match and journal-posting assertions, including inventory debit, AP control credit, AP Open Item, outbox event and duplicate-post rejection.
- After invoice posting, retrieves the resulting AP Open Item and posts a supplier payment for its full outstanding amount through the API.
- Verifies AP subledger and AP control GL reconcile to zero after payment.
- Uses the resulting payment journal's bank credit line as the reconciliation candidate.
- Imports a bank statement CSV with a matching negative amount and running balance, matches the statement line to the payment journal line, closes the reconciliation batch, and verifies the closed batch and immutable match audit event.
- No production application logic, schema, migration, API contract or permission catalog changed.

## Verification

Focused command:

```bash
php artisan test --filter='PurchaseInvoiceApiTest|SupplierPaymentApiTest|BankReconciliationAuditEventTest|BankReconciliationCarryForwardTest'
```

Result: **30 passed / 321 assertions**, SQLite in-memory, exit code 0.

Additional checks:
- `php -l backend/tests/Feature/PurchaseInvoiceApiTest.php`: PASS.
- Frontend `npm run build`: PASS, TypeScript + Vite, 287 modules.
- Prior CHG-PUR-016 focused AP/Bank suite: 6 passed / 73 assertions.

## Important limitations

- The test directly changes the matched Purchase Invoice status to `approved` before calling the actual journal posting endpoint. Approval workflow progression is covered by separate approval tests; this scenario does not call submit/approve APIs itself.
- Bank statement data is a synthetic CSV fixture; no live bank integration is implied.
- Verification is SQLite in-memory. MariaDB 10.11 fresh install, populated upgrade and concurrency are not established by this run.
- Browser E2E, responsive/accessibility testing and business UAT remain pending.
- Foreign-currency, tax, discount, landed-cost, inventory valuation-to-GL and reversal lifecycle are outside this test's scope.

Purchasing/AP remains PARTIAL and is not production-ready.

## Repository safety

- No production database was modified.
- No branch switch, commit, push, merge, reset, clean or stash.
- Existing unrelated dirty working-tree changes were preserved.
