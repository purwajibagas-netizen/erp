# CHG-PUR-023 - Purchasing integrated regression checkpoint

Date: 2026-12-17

Status: FOCUSED SQLITE REGRESSION PASS / FULL PURCHASING ACCEPTANCE OPEN.

## Scope

Re-ran the existing Purchasing and downstream AP/Bank regression set as one focused checkpoint. The suite covers Purchase Request approval, RFQ/Supplier Quotation, Quotation Comparison, Purchase Invoice matching and posting, Purchase Return including FIFO serial quarantine and Supplier Return Dispatch, Supplier Credit Balance application/refund, Supplier Payment allocation/reversal, approval workflow and bank reconciliation audit/carry-forward.

The Purchase Invoice integration test exercises the actual approval request submission and approval decision before journal posting, AP Open Item creation, Supplier Payment and bank reconciliation. Other purchasing stages are covered by their respective API feature tests; this checkpoint does not claim one continuous PR-to-bank scenario.

## Verification

Command:

```bash
php artisan test --filter='PurchaseRequestApiTest|RfqSupplierQuotationApiTest|QuotationComparisonApiTest|PurchaseInvoiceApiTest|PurchaseReturnApiTest|SupplierCreditSettlementApiTest|SupplierPaymentApiTest|BankReconciliationAuditEventTest|BankReconciliationCarryForwardTest|ApprovalWorkflowApiTest'
```

Result: **57 passed / 669 assertions**, SQLite in-memory, exit code 0.

Frontend:
- `npm run build`: PASS, TypeScript + Vite, 287 modules transformed.
- `npm run lint`: 0 errors / 50 warnings. Warnings include React purity, effect dependency and set-state-in-effect findings across the existing frontend; they are not silently treated as resolved.

## Limitations

- This is a regression checkpoint, not final Purchasing acceptance or a full browser E2E/UAT.
- It does not prove a single continuous Purchase Request -> RFQ -> quotation award -> Purchase Order -> Goods Receipt -> Invoice -> AP -> Payment -> Bank Reconciliation scenario.
- MariaDB validation for CHG-ERP-037G did not complete: the focused PHPUnit process stalled during `RefreshDatabase` migration on isolated `erp_single_validation_20261217`. The identified test process was stopped; the temporary PHPUnit config was removed. The isolated validation schema is left intact for diagnosis. Operational `erp_single` was not targeted by that migration run.
- MariaDB 10.11, independent-process concurrency, populated upgrade/data preservation, full branch-isolation matrix, browser E2E, responsive/accessibility and business UAT remain open.
- Tax/FX/landed-cost policy and inventory valuation-to-GL acceptance remain separate unresolved dependencies.

## Repository safety

- No application source code, API contract, migration or operational database changed in this checkpoint.
- No commit, push, merge, branch switch, reset, clean or stash.
- Existing unrelated working-tree changes were preserved.
