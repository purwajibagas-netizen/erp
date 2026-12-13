# CHG-ERP-003 — Finance & Accounting Foundation Gap Audit

- Date: 2026-12-14
- Type: Repository implementation audit / documentation
- Audited ref: main
- Audited commit: dae1e33fb8efad169ef83e15a8a52e5830bd3b8871f53ed5c75e5948160d378f
- Business source: Dokumen Induk ERP Single Company Lengkap dengan Diagram Integrasi (received filename v1_2; document title page says Version 1.0, Draft, 11 December 2026).
- Scope: Finance & Accounting foundation and direct Purchasing/Receiving dependencies.

## 1. Executive result

Finance & Accounting transaction capabilities are not implemented in the audited main snapshot. The repository contains foundational organization finance masters (currencies, exchange rates, financial years and financial periods) but no discovered accounting ledger, chart of accounts, journal, AP/AR, cash/bank transaction or payment-allocation implementation.

Purchasing is partially implemented at Purchase Order and Goods Receipt level. Goods Receipt posts physical stock and emits an outbox event, but the inspected implementation does not create an accounting journal or AP open item. Purchase Invoice, three-way match, Supplier Payment and supplier Payment Allocation are not exposed by the inspected API routes or represented by discovered backend models/migrations/controllers.

This is a source-code audit, not runtime verification. Absence statements are bounded to the complete directory listings and route/migration/model/controller inventories inspected on the audited main commit.

## 2. Evidence-based capability matrix

| Capability | Repository evidence on audited main | Audit result |
|---|---|---|
| Currency master | currencies migration; CurrencyController; organization currency routes; FinancialMasterDataApiTest | IMPLEMENTED as master data |
| Exchange-rate master | exchange_rates migration; ExchangeRateController; organization routes; FinancialMasterDataApiTest | IMPLEMENTED as master data |
| Financial year / period master | financial_years and financial_periods migration; FinancialYearController; create/list routes; overlap validation tests | PARTIAL foundation; no period-close/posting enforcement API found in inspected routes |
| Chart of Accounts | no COA migration/model/controller/API route found in inspected backend inventories | NOT IMPLEMENTED |
| Journal header/lines | no journal_entries/journal_lines migration/model/controller/API route found | NOT IMPLEMENTED |
| Journal source links/reversals | no journal source/reversal implementation found | NOT IMPLEMENTED |
| Central posting service / account mapping | no accounting posting service or accounting_mappings implementation found | NOT IMPLEMENTED |
| General Ledger / Trial Balance / P&L / Balance Sheet / Cash Flow | no accounting query/report endpoints or models found | NOT IMPLEMENTED |
| AP / AR open items | no AP/AR model/migration/controller/API found | NOT IMPLEMENTED |
| Cash & Bank ledger / transfers / reconciliation | no cash_bank_accounts, cash_bank_transactions, bank_transfers or bank_reconciliations implementation found | NOT IMPLEMENTED |
| Supplier payment / customer receipt / allocation | no payment, receipt or allocation model/migration/controller/API found | NOT IMPLEMENTED |
| Purchase Order | PurchaseOrder model/controller/migration/routes and purchasing workspace exist | PARTIAL operational capability |
| Goods Receipt | GoodsReceipt model/controller/migration/routes and GoodsReceiptApiTest exist; posts stock ledger/balance and outbox | IMPLEMENTED for inspected receipt-to-stock flow; no accounting posting found |
| Purchase Invoice / three-way matching | no purchase invoice/matching model, migration, controller or route found | NOT IMPLEMENTED |
| Purchase Return / supplier credit note | no return/credit-note backend artifacts found | NOT IMPLEMENTED |
| Finance / Accounting frontend | menu entries exist; no finance/accounting feature directory in frontend/src/features; route inventory marks pages as MenuPage fallback | NOT IMPLEMENTED as active workspace |

## 3. Specific implementation evidence

### Existing foundation
- `backend/database/migrations/2026_12_11_080000_create_core_organization_tables.php` creates currencies, company_profile (including nullable base_currency_id), exchange_rates, financial_years and financial_periods.
- `backend/app/Http/Controllers/Api/V1/FinancialYearController.php` supports listing/creating financial years and periods, with overlap checks and database locking for concurrent range writes.
- `backend/routes/api.php` exposes organization currency, exchange-rate, financial-year and financial-period create/list endpoints.
- `backend/tests/Feature/FinancialMasterDataApiTest.php` tests currency/exchange-rate validation, date-range overlap validation and permission denial.
- These capabilities do not constitute an accounting ledger or financial posting system.

### Purchasing and Goods Receipt
- `PurchaseOrderController`, `PurchaseOrder`, `PurchaseOrderItem`, the sales/purchasing order migration and purchasing routes implement Purchase Order draft creation/update and listing/detail.
- `GoodsReceiptController::store` validates the approved/partially received PO, locks the PO and PO lines, validates warehouse/branch scope and outstanding quantity, writes Goods Receipt, increments stock balances, appends stock ledger rows, updates PO received status and creates a `GoodsReceiptPosted` outbox message in the same database transaction.
- The inspected Goods Receipt implementation does not create journal entries, inventory valuation layers, AP open items or supplier invoice/payment records.
- `GoodsReceiptApiTest` verifies partial receipt, over-receipt rejection, serial tracking and idempotent replay for the stock receipt flow. It is not an accounting integration test.

### Route and frontend coverage
- `backend/routes/api.php` contains /api/v1/purchasing/orders and /api/v1/purchasing/goods-receipts, but no purchase-invoice, purchase-return, supplier-payment, customer-receipt, AP/AR, cash-bank, journal or GL route groups.
- `IdentityPermissionSeeder.php` contains organization financial-period, currency and exchange-rate permissions, but no accounting, finance, AP, AR, payment or journal permissions.
- `frontend/src/features` contains purchasing and sales workspaces but no finance or accounting feature directories. The menu contains Finance and Accounting labels, but those labels are not proof of working pages.
- The route capability inventory marks Finance and Accounting menu entries, Purchase Invoice, Purchase Return, Supplier Payment and other payment pages as MenuPage fallback.

## 4. Dependency and risk findings

1. No authoritative Chart of Accounts or control-account mapping exists in the inspected implementation. Operational posting must not invent account codes or map accounts ad hoc in each module.
2. No journal schema/service exists to enforce balanced debit/credit, immutable posted entries, source traceability, reversal, period lock or idempotency.
3. No AP/AR subledger exists to support invoice outstanding, partial settlement and reconciliation to GL.
4. No cash/bank transaction ledger exists to record actual supplier disbursement/customer receipt or reconcile bank statements.
5. Goods Receipt currently changes physical stock without a corresponding accounting/valuation posting in the inspected code. Do not treat current on-hand as financially valued inventory.
6. DEC-001 costing method, DEC-002 base currency and DEC-003 tax policy remain unresolved and block final valuation/FX/tax posting behavior. DEC-004 matching tolerances and DEC-009 approval thresholds also affect purchasing controls.
7. Existing financial-period master supports period creation, but posting-time period enforcement and controlled close/reopen are not yet demonstrated.

## 5. Recommended next implementation slices

The following are recommendations, not approved detailed accounting policy:

A. Foundation contract and policy decisions:
- Resolve base currency (DEC-002), costing method (DEC-001), tax treatment (DEC-003), and define fiscal-period close/reopen authority.
- Approve COA structure and account types/control accounts, journal source/event contract, rounding rules, FX gain/loss treatment, posting date/cut-off and correction/reversal controls.
- Define source-document to journal mapping governance and effective dating. Do not embed account codes in operational controllers.

B. Accounting core:
- COA and account hierarchy/status.
- Journal entry header/lines with base-currency balancing and optional foreign-currency context.
- Centralized posting service, source links with unique idempotency key, reversal linkage, audit trail and period-open enforcement.
- General Ledger and Trial Balance query/read model with branch/date/account filters and permission scope.
- Automated tests for balance, duplicate source, closed period, reversal, concurrency and MariaDB behavior.

C. Finance subledgers:
- Cash/bank accounts and transaction ledger, transfer and reconciliation.
- AP/AR open items and payment/receipt headers.
- Payment allocations with row locks, partial/full allocation and outstanding <= original amount.
- Reconciliation of AP/AR control accounts and cash/bank to GL.

D. Purchasing vertical slice integration:
- Purchase Invoice and PO-GR-Invoice matching/exception workflow after DEC-004 and tax decisions.
- Approved receipt accounting/accrual treatment and inventory valuation integration after DEC-001.
- Supplier payment and allocation linked to AP, cash/bank and GL.
- Purchase Return and Supplier Credit Note linked to physical return, AP settlement and accounting correction.

## 6. Acceptance gates before calling Finance Foundation complete

- COA control-account integrity and protected master-data behavior.
- Every posted journal balances in base currency; foreign-currency lines preserve rate and foreign/base amounts.
- Unique source-event mapping prevents duplicate posting under retries/concurrency.
- Posted journal is immutable; correction uses traceable reversal/correction.
- Closed period rejects normal posting; controlled reopen is permissioned and audited.
- AP/AR open items reconcile to their GL control accounts.
- Cash/bank ledger reconciles to receipts, payments, transfers and statement matching.
- Inventory valuation reconciles to stock valuation and inventory GL at the same cut-off.
- Branch/warehouse and permission checks are enforced server-side.
- Automated SQLite and MariaDB tests, integration tests and end-to-end scenarios pass; browser UAT remains separately required.

## 7. Verification boundary

- Source inspected: main commit recorded above, including backend route file, complete V1 controller/model/migration/feature-test directory listings, finance master migration/controller/tests, purchasing/receipt controllers/models/migrations/tests, permission seeder, frontend feature directory listings and route capability inventory.
- No source code, schema, API, permission or frontend behavior was changed by this audit.
- No application tests, CI, browser UAT, database migration run or production checks were performed for this documentation-only audit.
- Status terms describe inspected repository artifacts, not production deployment state.
