# CHG-ERP-036 - Inventory valuation integrity audit (2026-12-16)

## Status

**AUDIT COMPLETE / IMPLEMENTATION NOT STARTED / INVENTORY ACCEPTANCE REMAINS PARTIAL**

This change records a read-only source audit and focused regression run. No application code, migration, database, route, permission, branch, commit, or remote ref was changed.

## Repository baseline

- Branch: `feat/purchasing-ui-ux-credit-settlement`
- HEAD: `940074f6fbe8115f15e5e0271375580f1200935f5dd681c212039dd83ead05b4`
- Working tree was already dirty before this audit, including Inventory/Purchasing/Accounting files and untracked valuation services/migrations. Existing changes are not attributed to CHG-ERP-036.
- No branch switch, commit, push, merge, reset, stash, or clean was performed.

## Scope inspected

- FIFO: `FifoCostLayerConsumptionService`, `FifoTransferCostService`
- MWA: `MwaValuationService`
- Receipt cost: `ReceiptCostResolver`, `PurchaseInvoiceController::resolveReceiptCosts`
- Transaction paths: Goods Receipt, Purchase Invoice, Delivery Order, manual Stock Adjustment, Stock Transfer, Purchase Return, Stock Opname
- Models/migrations for FIFO layers, consumptions, MWA balances/movements, transfer allocations and valuation audit events
- Existing tests in PurchaseInvoice, DeliveryOrder, StockTransfer, StockOpname and PurchaseReturn feature suites

## Verified implementation

1. FIFO outbound locks open cost layers ordered by layer date and ID, allocates quantity, persists immutable consumption and layer movement evidence, and rejects insufficient valued layers.
2. FIFO transfer records source layer allocations as in-transit and creates destination child layers on receipt, preserving source unit cost.
3. MWA balance is scoped by warehouse/product, locked for update, and stores quantity, inventory value and average unit cost. Outbound movements record immutable balance-after evidence.
4. Goods Receipt posts stock quantity/ledger first. Receipt cost resolution is a separate action requiring a posted Purchase Invoice, matched status, base currency and valid exchange-rate snapshot. Tax-bearing invoices are explicitly blocked; unsupported/serial FIFO allocations remain pending.
5. Manual adjustment, Delivery Order, Stock Transfer, Purchase Return and Stock Opname have valuation-specific branches for FIFO/MWA, with corresponding focused regression tests.
6. Valuation reconciliation API reports FIFO valued quantity/value and pending receipt quantity, plus MWA warehouse/product balances. This is not yet evidence of reconciliation to GL.

## Findings and risks

### F036-F01 - Receipt stock ledger is not linked to subsequent cost resolution

Goods Receipt creates its Stock Ledger row with no resolved valuation cost. Later, `ReceiptCostResolver` creates FIFO layer movements without a `stock_ledger_id`; MWA receipt resolution calls `receive()` without passing the original receipt ledger, so the MWA movement also has a null `stock_ledger_id`.

**Impact:** source receipt quantity and subsequent cost evidence are split across records without a direct stock-ledger link. This weakens traceability and makes ledger-to-valuation reconciliation more complex. The deferred-cost design may be intentional; the missing linkage still requires an explicit decision and acceptance.

### F036-F02 - Inventory valuation to GL posting was not found in inspected transaction paths

The inspected Inventory transaction controllers and valuation services create Stock Ledger and valuation records. The searched call paths did not reveal a corresponding inventory valuation journal posting for receipt, issue/COGS, transfer, adjustment, return or opname.

**Impact:** cannot currently claim inventory subledger-to-GL reconciliation. Complete a route/service/mapping audit before designing posting events; do not invent account mappings or accounting timing.

### F036-F03 - Cost resolution is deliberately incomplete for tax/landed-cost cases

Resolver rejects non-zero invoice tax totals and currently records zero discount, tax, recoverable/nonrecoverable tax and landed-cost components. Serial FIFO lines are left pending. These are explicit guardrails, not accepted valuation support.

**Impact:** affected invoices/products remain partially or wholly unvalued until approved allocation rules and serial-specific costing are implemented.

### F036-F04 - Reversal and historical correction lifecycle remains unproven

The inspected costing services persist immutable movements and decrement/update balances, but no complete inventory valuation reversal/re-costing workflow was evidenced in the inspected paths.

**Impact:** cancellation/reversal, invoice price adjustment after resolution, backdated receipt/issue and correction of historical valuation need explicit rules, audit and regression coverage.

### F036-F05 - Existing focused tests cover important slices, not the complete accounting reconciliation

Tests cover FIFO/MWA receipt resolution, outbound, transfer, adjustment, return and opname examples. The selected suite does not establish MariaDB 10.11 independent-connection concurrency, tax/landed cost, serial FIFO, full subledger-to-GL reconciliation, production upgrade safety or browser/business UAT.

## Verification performed

Command from `backend`:

```powershell
php artisan test --filter='PurchaseInvoiceApiTest|StockTransferApiTest|StockOpnameApiTest|PurchaseReturnApiTest|DeliveryOrderApiTest'
```

Result: **44 passed, 447 assertions, exit code 0, 19.47 seconds test duration**.

The local PHPUnit configuration uses SQLite in-memory by default. This result is focused regression evidence only; it is not MariaDB 10.11 concurrency or GL/UAT acceptance.

## Recommended implementation sequence

1. Decide/define cost resolution linkage to original Goods Receipt Stock Ledger, including partial invoice allocations and multiple invoice allocations.
2. Define approved accounting events, posting timing, account mapping ownership, branch/currency/base-currency behavior, and reversal policy from project decisions; do not infer GL rules.
3. Add an auditable valuation reconciliation covering Stock Balance quantity, Stock Ledger quantity/cost, FIFO layers/consumptions or MWA movements/balances, transfer-in-transit, pending/unvalued receipts, and GL balances once posting rules are approved.
4. Close FIFO/MWA coverage for tax/landed cost, serial/batch/location dimensions, purchase return, opname, backdating, rounding and method-transition constraints.
5. Add reversal/correction/idempotency and independent-connection MariaDB concurrency tests.
6. Run MariaDB 10.11 CI, browser E2E, business UAT and reconciliation sign-off.

## Acceptance gates still open

- [ ] Receipt Stock Ledger ↔ FIFO/MWA receipt valuation linkage and partial-resolution reconciliation.
- [ ] Approved inventory accounting event/mapping design and posting implementation.
- [ ] Inventory valuation subledger ↔ GL reconciliation with zero unexplained variance.
- [ ] Reversal, correction, idempotency and backdated transaction acceptance.
- [ ] Tax, discount, landed-cost and serial FIFO policies and tests.
- [ ] MariaDB 10.11 fresh/upgrade and independent-connection concurrency.
- [ ] Browser E2E, responsive/accessibility checks and business UAT.

**Conclusion:** CHG-ERP-036 audit is complete, but implementation has not started. Inventory & Warehouse remains PARTIAL. Do not mark the module or valuation feature SELESAI.


## Implementation follow-up — CHG-INV-005 (2026-12-16)

The audit above remains a historical read-only snapshot of the code at the time it was performed. A limited Stock Disposal backend API slice has since been implemented in `CHG-INV-005-stock-disposal-api-workflow.md`: damaged-stock reservation, inspection/SoD approval, FIFO/MWA valuation consumption and immutable stock ledger posting. This follow-up does not close the audit's GL reconciliation, condition-aware stock dimension, reversal, MariaDB concurrency/upgrade, browser E2E or UAT gates. Inventory remains PARTIAL.
