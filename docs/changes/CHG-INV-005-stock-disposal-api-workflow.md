# CHG-INV-005 — Stock Disposal API workflow (2026-12-16)

## Status

**BACKEND API VERTICAL SLICE SELESAI TERBATAS / INVENTORY ACCEPTANCE PARTIAL**

This change implements the owner-approved damaged/scrap Stock Disposal transaction for inventory quantities already recorded in the legacy `qty_damaged` bucket. It does not complete the Inventory module or accounting acceptance.

## Governing policy used

The approved CHG-PUR-010 decision package requires:
- damaged/scrap goods must not enter available stock;
- scrap requires a separately approved, auditable Stock Disposal transaction;
- the approver must differ from the requester and inspector;
- requester, inspector, approver and poster must remain segregated;
- posted stock ledger history is immutable;
- configured GL mappings must be used; account codes must not be hard-coded.

No GL mapping or disposal expense-account policy was inferred in this implementation.

## Implemented scope

- Additive migration: `2026_12_16_210000_create_stock_disposal_tables.php`.
- New models: `StockDisposal`, `StockDisposalItem`, `StockDisposalEvent`.
- New controller: `StockDisposalController`.
- API routes under `/api/v1/inventory/disposals`: list, options, create, show, inspect item, submit, approve, post and cancel.
- New granular permissions: `inventory.disposals.view|manage|inspect|approve|post`.
- Draft item creation locks the warehouse/dimension/balance, validates the damaged quantity, and reserves that quantity against other active disposal drafts/submissions/approvals. Cancellation releases the reservation.
- Inspection requires reason/evidence and a distinct inspector. Submission requires all lines inspected. Approval rejects requester/inspector. Posting rejects requester/inspector/approver as poster.
- Posting rechecks reserved damaged quantity under transaction locks, applies the Stock Opname freeze guard, decrements both `stock_balances.on_hand` and `qty_damaged`, and appends immutable `stock_disposal_out` Stock Ledger rows.
- FIFO posting consumes locked FIFO cost layers and writes cost consumption/layer movement evidence. MWA posting uses the warehouse/product average-cost balance and writes immutable MWA movement evidence.
- Serial-tracked stock is fail-closed because per-serial cost provenance is not yet accepted. FIFO disposal is also blocked if no valued cost layers are available.
- Status, inspection, approval, posting and cancellation transitions are recorded in append-only `stock_disposal_events`.

## Verification

- `php artisan test --filter=StockDisposalApiTest`: **4 passed / 43 assertions**, SQLite in-memory, exit code 0.
- Regression command:
  `php artisan test --filter='StockDisposalApiTest|StockOpnameApiTest|PurchaseReturnApiTest|InventoryStockApiTest'`
  Result: **21 passed / 227 assertions**, SQLite in-memory, exit code 0.
- PHP syntax checks: PASS for controller, models, migration and feature test.
- `php artisan route:list --path=inventory/disposals`: all 9 routes registered.
- `git diff --check`: exit code 0. Git emitted existing working-tree CRLF/LF conversion warnings; no whitespace error was reported.
- Feature tests execute migrations on SQLite in-memory. This is not MariaDB 10.11 migration, populated-upgrade or independent-connection concurrency evidence.

## Explicit limits / remaining acceptance

- No frontend Stock Disposal workspace or browser E2E yet.
- No GL journal is posted. Disposal inventory cost is recorded in Stock Ledger and FIFO/MWA valuation subledgers only. Accounting event/effect mapping, financial-period validation and GL reconciliation remain open; do not treat the stock posting as full financial disposal acceptance.
- The current stock condition representation remains the existing `qty_damaged` balance bucket. This change does not introduce the owner-approved condition-aware stock dimension/subledger redesign.
- No reversal/counter-disposal lifecycle yet.
- No independent-connection MariaDB 10.11 concurrency, populated database upgrade, browser E2E, responsive/accessibility or business UAT.
- Quarantine Release remains unimplemented.
- Inventory & Warehouse overall remains **PARTIAL**, not production-ready.

## Repository safety

- Branch remains `feat/purchasing-ui-ux-credit-settlement`; HEAD remains `940074f`.
- Existing local modifications were preserved.
- No operational database was accessed or changed.
- No commit, push, merge, branch switch, reset, clean or stash was performed.
