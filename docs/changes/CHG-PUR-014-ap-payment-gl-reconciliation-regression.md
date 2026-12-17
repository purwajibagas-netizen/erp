# CHG-PUR-014 — AP payment, GL reconciliation and reversal regression

**Date:** 2026-12-16  
**Status:** FOCUSED PAYMENT/REVERSAL INTEGRATION REGRESSION ADDED; FULL PURCHASING-TO-GL ACCEPTANCE REMAINS OPEN.

## Scope

- Added `backend/tests/Feature/SupplierPaymentApiTest.php` to exercise the existing Supplier Payment API against a posted AP balance and its corresponding posted invoice journal.
- The test posts a supplier payment, allocates it to an AP Open Item, verifies the AP balance becomes zero, and verifies the AP-vs-GL reconciliation endpoint remains reconciled.
- The test reverses the payment, verifies the AP outstanding balance is restored, verifies the reversal journal is posted, verifies AP-vs-GL reconciliation returns to the original balance, and verifies a second reversal is rejected.
- Fixtures create an invoice-origin journal and AP Open Item directly to isolate the payment subledger flow. This test does **not** execute the Purchase Invoice approval, journal-preview or `post-journal` endpoint; invoice posting integration is still separately covered only by source inspection and existing focused tests, not by this new end-to-end test.

## Verification

- `php -l backend/tests/Feature/SupplierPaymentApiTest.php` — PASS.
- `php artisan test --filter=SupplierPaymentApiTest` — **1 passed / 17 assertions**.
- `php artisan test --filter='PurchaseInvoiceApiTest|SupplierPaymentApiTest|JournalEntryApiTest|ProductCategoryAccountMappingApiTest|ApprovalWorkflowApiTest'` — **39 passed / 329 assertions**, SQLite in-memory, exit code 0.

## Remaining gaps

- Full API scenario from Purchase Invoice matching/approval through actual `post-journal`, generated AP Open Item, partial/multiple supplier payments, bank reconciliation and reversal remains open.
- Payment concurrency/idempotency and reversal concurrency must be verified on MariaDB 10.11; SQLite does not prove row-lock behavior.
- Tax, foreign currency, discounts, landed costs and inventory valuation-to-GL remain blocked or unproven as recorded in their respective change records.
- Browser E2E, responsive/accessibility checks and Finance/Purchasing UAT were not run.

No production application logic, API contract, schema or operational database was changed. No branch switch, commit or push was made. Existing unrelated working-tree changes were preserved.
