# CHG-PUR-019 — Reverse supplier payment after closed bank reconciliation

Date: 2026-12-16

Status: FOCUSED SQLITE API E2E PASS / ACCEPTANCE IN PROGRESS.

## Scope

Extended the integrated Purchase Invoice-to-Bank scenario to reverse a supplier payment only after the original bank statement batch has been matched and closed, then reconcile the reversal in the following statement period.

## Implementation

File: `backend/tests/Feature/PurchaseInvoiceApiTest.php`

- Added `accounting.payments.reverse` to the AP test actor's permissions.
- Added an open 2027 financial year/January period and journal sequence fixture for a post-close reversal date.
- Captured the December batch's immutable `closing_snapshot` and original matched journal-line reference.
- Called the actual `POST /api/v1/accounting/supplier-payments/{supplierPayment}/reverse` endpoint dated 2027-01-05.
- Verified the reversal journal is posted with the opposite bank debit, the AP Open Item is restored to open/outstanding 50.0000, and AP subledger reconciles to the GL at 50.0000.
- Verified the original December bank statement line remains matched and the closed batch's `closing_snapshot` is unchanged.
- Imported a synthetic January bank statement for the reversal cash inflow, matched it to the reversal journal bank line, and closed the January reconciliation batch.

## Verification

Focused command:

```bash
php artisan test --filter='PurchaseInvoiceApiTest|SupplierPaymentApiTest|BankReconciliationAuditEventTest|BankReconciliationCarryForwardTest'
```

Result: **30 passed / 349 assertions**, SQLite in-memory, exit code 0.

The integrated scenario alone: **1 passed / 58 assertions**.

## Findings and limitations

- The existing reversal endpoint creates a separate posted reversal journal and restores AP allocations; it does not mutate the original payment journal or the closed bank statement batch.
- The scenario demonstrates a reversal dated in a subsequent open financial period and reconciled against a subsequent synthetic bank statement. It does not establish policy for reversing a payment that has not cleared the bank, a reversal in the same closed period, voiding a bank transaction, chargebacks, or real bank-feed integration.
- No production application logic, schema, migration, API contract or permission catalog changed.
- MariaDB 10.11 fresh install/populated upgrade/concurrency, browser E2E, responsive/accessibility and business UAT remain open.
- FX/tax/discount/landed-cost, inventory valuation-to-GL and broader invoice reversal lifecycle remain outside scope. Purchasing/AP remains PARTIAL and is not production-ready.

## Repository safety

- Test and documentation changes only.
- No operational database modified.
- No branch switch, commit, push, merge, reset, clean or stash.
