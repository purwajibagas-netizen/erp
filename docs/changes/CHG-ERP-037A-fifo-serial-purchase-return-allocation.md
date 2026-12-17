# CHG-ERP-037A ? FIFO serial allocation for Purchase Return (2026-12-17)

## Scope

Implement an explicit, traceable serial allocation for FIFO-tracked serial products in Purchase Return. This slice does not post stock, quarantine stock, consume FIFO cost layers, or dispatch goods to a supplier.

## Implementation

- Added `purchase_return_item_serials`, an additive child table linking each Purchase Return item to the exact `goods_receipt_item_serials` receipt link. Existing Purchase Return aggregate item quantities remain unchanged.
- Added `PurchaseReturnItemSerial` model and `PurchaseReturnItem::serialAllocations()` relation.
- Purchase Return options now include receipt serial links, serial identity, receipt stock dimension and current serial dimension.
- Create/edit API accepts `serial_link_ids` only for products with `tracking_type=serial` and `valuation_method=fifo`. Selected link count must equal the return quantity, which must be a whole-unit quantity. Each link must belong to the selected Goods Receipt item, identify the same product/serial/dimension, and the serial's current dimension must still equal the original Goods Receipt dimension in the same warehouse.
- Draft editing replaces child allocations transactionally with its aggregate item rows. Submitted/approved/posted records are not editable through the existing workflow.
- Approval locks the source Goods Receipt line, allocation, receipt serial link, serial and stock dimension; it repeats the source-dimension check and rejects a serial already used by another approved/posted Purchase Return. This serial-row lock also serializes competing approvals for the same serial.
- Frontend exposes serial checkboxes for FIFO serial items, disables serials already moved from the original dimension, restores allocations when editing a draft, and submits the selected receipt-link IDs.
- Existing FIFO serial posting guard remains in place. `post()` still fails closed until quarantine and Supplier Return Dispatch are implemented in later slices. No accounting/credit-note behavior was changed.

## Verification

- `php artisan test --filter=PurchaseReturnApiTest`: **9 passed / 104 assertions**, SQLite in-memory. Includes exact serial allocation persistence, successful approval while the serial remains in its original receipt dimension, and approval rejection after the serial moves to another warehouse.
- `npm run build`: PASS; TypeScript + Vite, **287 modules transformed**.
- PHP syntax checks: controller, model and migration PASS.
- The migration was exercised by the `RefreshDatabase` feature test suite. No migration was run against the operational database.
- Not yet verified: MariaDB upgrade/concurrency, browser E2E, quarantine writer integration, supplier dispatch, FIFO layer consumption at dispatch, supplier credit/accounting integration and UAT.

## Status

CHG-ERP-037A **SELESAI TERBATAS**. FIFO serial Purchase Return remains **PARTIAL / not postable** until CHG-ERP-037B quarantine and CHG-ERP-037C Supplier Return Dispatch are implemented and verified.
