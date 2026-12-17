# CHG-ERP-037E - Supplier Return Dispatch FIFO receipt provenance guard (2026-12-17)

## Scope

Strengthen the Supplier Return Dispatch boundary so the selected open FIFO serial layer is not accepted solely because its Goods Receipt item and stock dimension identifiers match. The layer must also have exactly one receipt movement with a Stock Ledger reference, and that immutable ledger row must be the original Goods Receipt inbound event for the same receipt, receipt line, serial stock dimension, warehouse and product.

## Implementation

- Dispatch locks and loads the selected layer's receipt movements and referenced Stock Ledger row before any dispatch document or outbound inventory event is created.
- Dispatch fails closed when the receipt movement is missing/ambiguous or the referenced ledger does not match the original Goods Receipt source and serial dimension.
- Dispatch regression fixtures now create a Goods Receipt Stock Ledger inbound row and a receipt-type cost-layer movement linked to that ledger. The existing positive and multi-serial atomicity scenarios use this evidence.
- Existing outbound dispatch continues to consume the exact original layer and link its own outbound Stock Ledger and consumption evidence.

## Verification

- `php artisan test --filter=PurchaseReturnApiTest`: **12 passed / 152 assertions**, SQLite in-memory.
- Positive dispatch scenario confirms receipt movement points to Goods Receipt Stock Ledger; atomic failure scenario remains covered.

## Limitations

The test fixture creates the receipt ledger and receipt cost-layer movement directly. It does not yet execute Purchase Invoice matching and `ReceiptCostResolver::resolvePostedInvoice()` to generate the resolution/layer through the full invoice valuation workflow. Thus the exact receipt ledger provenance check is verified, but the complete Goods Receipt -> invoice matching -> cost resolution -> serial layer -> supplier dispatch journey is not yet proven. MariaDB locking/concurrency, frontend UI, browser E2E/UAT and accounting integration remain open.

## Status

Provenance guard and ledger-linked regression fixture **SELESAI TERBATAS**. Full receipt-to-dispatch production E2E remains **PARTIAL / not production-ready**.