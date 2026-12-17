# CHG-PUR-015 � Purchase Invoice GL posting and AP creation regression

**Date:** 2026-12-16  
**Status:** ACTUAL POST-JOURNAL ENDPOINT REGRESSION ADDED; FULL PURCHASING-TO-GL ACCEPTANCE REMAINS OPEN.

## Scope

- Added a focused test in `backend/tests/Feature/PurchaseInvoiceApiTest.php` that configures active product-category inventory mapping, active AP control posting mapping, an open financial period and journal sequence.
- Creates a Purchase Invoice using the existing API, matches it against a posted Goods Receipt, marks it approved, and calls the actual `POST /api/v1/purchasing/purchase-invoices/{id}/post-journal` endpoint.
- Verifies posted journal source, inventory debit, AP control credit, generated AP Open Item, `PurchaseInvoicePosted` outbox event, and duplicate-post rejection.
- The test changes the invoice status to `approved` directly to isolate the posting endpoint. Approval workflow progression is separately covered by `ApprovalWorkflowApiTest`; the new test does not itself execute the approval workflow API.

## Verification

- `php -l backend/tests/Feature/PurchaseInvoiceApiTest.php` � PASS.
- `php artisan test --filter='PurchaseInvoiceApiTest|SupplierPaymentApiTest|JournalEntryApiTest|ProductCategoryAccountMappingApiTest|ApprovalWorkflowApiTest'` � **40 passed / 342 assertions**, SQLite in-memory, exit code 0.
- CHG-PUR-014 independently covers supplier payment allocation, AP-vs-GL reconciliation, reversal, AP restoration, reversal journal and duplicate-reversal rejection (**1 passed / 17 assertions**).

## Remaining gaps

- A single continuous scenario from actual invoice posting through payment allocation and reversal is not yet implemented; the invoice-post and payment/reversal tests currently use separate fixtures.
- Approval workflow is tested separately; browser E2E and Finance/Purchasing UAT remain pending.
- Partial/multiple invoice payments, multiple invoice allocations, bank reconciliation and MariaDB 10.11 concurrency remain open.
- Tax, foreign currency, discount, landed-cost and inventory valuation-to-GL policies/integration remain blocked or unproven.

No production application logic, API/schema/migration or operational database changed. No branch switch, commit or push was made.
