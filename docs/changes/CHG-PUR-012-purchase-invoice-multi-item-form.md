# CHG-PUR-012 — Purchase Invoice multi-item draft form

Date: 2026-12-16
Status: Frontend multi-item draft form implemented; P1 Three-Way Matching remains in progress.

## Problem
The Purchase Invoice draft form exposed only one product/unit/quantity/unit-price set even though the existing API accepts an array of 1–500 invoice items. This prevented users from entering a supplier invoice containing multiple lines through the UI.

## Change
- Split invoice header fields from the repeatable item detail section.
- Added add/remove controls for invoice detail rows, with at least one row retained.
- Each row captures product, unit, invoice quantity and unit price.
- Submit sends all detail rows in the existing items[] request contract. No backend contract or database change was needed.

## Existing matching scope and remaining gaps
- Matching remains per invoice item and allocates quantity to PO item + posted Goods Receipt item. Quantity totals are checked for each invoice item before submission.
- FIFO serial-tracked items retain explicit serial selection.
- Matching UI still chooses one compatible PO at the workspace level; it does not yet expose cross-PO allocations for one invoice.
- Match disputes are displayed read-only; dispute resolution/status transitions are not yet available.
- Price variance creates an exception. Full exception lifecycle, browser UAT, AP/GL integration and MariaDB concurrency acceptance remain open.

## Verification
- npm run build: PASS (TypeScript and Vite; 287 modules transformed).
- Targeted Oxlint: 0 errors, 2 warnings (Date initializer purity and set-state-in-effect patterns).
- git diff --check on changed frontend file: PASS.
- Browser interaction/UAT not run.

## Files
- frontend/src/features/purchasing/components/PurchaseInvoiceWorkspace.tsx

No backend/API/schema/migration/operational database changes. No commit, push, merge or branch switch.
