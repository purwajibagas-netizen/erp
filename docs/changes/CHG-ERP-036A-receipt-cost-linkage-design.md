# CHG-ERP-036A - Receipt cost linkage and inventory reconciliation design

**Tanggal:** 2026-12-16  
**Status:** DESIGN BASELINE AND OWNER POLICY RECORDED / FIRST FIFO SERIAL RECEIPT VERTICAL SLICE IMPLEMENTED; ACCEPTANCE IN PROGRESS  
**Parent audit:** `docs/changes/CHG-ERP-036-inventory-valuation-integrity-audit.md`

## 1. Objective

Define a safe, auditable relationship between:
- Goods Receipt item and its immutable Stock Ledger movement(s);
- three-way match allocations and receipt cost resolutions;
- FIFO cost layers / MWA movements;
- inventory valuation reconciliation and the future GL integration.

This record began as a design change. Section 12 records the subsequent owner approval and first implementation slice; no operational database has been migrated as part of this work.

## 2. Governing requirements

The Master ERP source is Version 1.0 dated 11 December 2026 and explicitly marked Draft. Its relevant requirements include:

- Accrual accounting and perpetual inventory; valuation method is FIFO or Moving Weighted Average per product (section 1.2).
- DEC-001: owner selected FIFO as the default; per-product FIFO/MWA remains supported. Effective-dated method transition, closing/revaluation and acceptance details remain open.
- BR-INV-004: posted Stock Ledger is immutable; correction uses authorized reversal/adjustment.
- BR-INV-005/006: interbranch movement uses in-transit and must not duplicate quantity on replay.
- BR-COST-001/002: valuation method per product is FIFO or MWA; method changes require controlled transition and audit.
- BR-PUR-002: three-way matching supports partial and many-to-many allocation.
- Section 5.1 requires source/target, trigger/lifecycle, identifiers, validation/authorization, transaction boundary, idempotency, retry, reversal/correction and audit.
- Section 16.2 scenario 14: purchase receipt → FIFO/Moving Average layer → issue to sales/production → COGS/WIP → valuation reconciliation.
- Section 16.3: Stock Ledger quantity must reconcile to Stock Balance; total stock valuation must reconcile to inventory GL according to cut-off and policy.
- Section 672 inventory rules: FIFO issue references source layer and consumed quantity/cost; MWA stores average-cost snapshot per posting and retains historical cost adjustment; method changes require effective date, closing/revaluation and audit.

The master source is a draft. These requirements guide the design but do not constitute approval of unconfirmed accounting or allocation policies.

## 3. Verified current implementation facts

1. Goods Receipt posting emits Stock Ledger rows with `source_type=goods_receipt`, `source_id=goods_receipts.id`, and `source_line_id=goods_receipt_items.id`.
2. A single Goods Receipt item can emit multiple Stock Ledger rows because posting iterates its receipt units/dimensions; serial-tracked units can each create a ledger row.
3. Three-way matching is many-to-many and partial. Receipt cost resolution is keyed by Goods Receipt item + Purchase Invoice item.
4. FIFO receipt resolution creates a layer and receipt movement per resolution. The receipt movement currently leaves `stock_ledger_id` null.
5. MWA receipt resolution creates a movement per resolution. `MwaValuationService::receive()` already accepts optional `StockLedger $ledger`, but the resolver currently does not pass one; the movement therefore has null `stock_ledger_id`.
6. MWA balance scope is warehouse + product, not stock dimension. A receipt line may therefore have multiple serial/dimension ledger entries but one aggregate MWA balance movement.
7. Existing valuation migrations already permit nullable `stock_ledger_id` on FIFO layer movements and MWA movements. FIFO outbound consumption requires a concrete Stock Ledger ID.
8. Current resolver blocks non-zero invoice tax totals, leaves serial FIFO allocation pending, and writes zero discount/tax/landed-cost components. Those limitations remain explicit.
9. Current focused test command passed 44 tests / 447 assertions using local SQLite in-memory. This is not MariaDB 10.11 evidence.

## 4. Design conclusion: do not add a single FK to the resolution header

A direct `stock_ledger_id` column on `inventory_receipt_cost_resolutions` is not a valid general model:

- One receipt item may have multiple ledger entries (for example, serial-specific stock dimensions).
- One receipt item may be cost-resolved through multiple Purchase Invoice allocations.
- MWA valuation is aggregated at warehouse/product scope; assigning one arbitrary serial ledger row to an aggregate MWA cost movement would imply a false one-to-one relationship.
- Partial invoice allocations can resolve only part of the receipt quantity; a source link must not imply that the entire physical receipt was costed.

A relationship model must represent one-to-many / many-to-many provenance and preserve the difference between physical receipt quantity and financial cost resolution.

## 5. Candidate data model for review

### 5.1 Receipt valuation ↔ receipt ledger allocation

Candidate additive table: `inventory_receipt_valuation_ledger_allocations`.

| Field | Purpose |
|---|---|
| id | Primary key |
| receipt_cost_resolution_id | FK to one matched invoice allocation's cost resolution |
| stock_ledger_id | FK to one immutable Goods Receipt ledger row |
| allocated_quantity | Physical quantity represented by this relation |
| allocated_cost_base | Base-currency cost represented by this relation, if the business allocation is approved |
| allocation_basis | Explicit, versioned basis for distributing a resolution across receipt ledger rows |
| created_at / updated_at | Technical timestamps |

Candidate constraints:
- Unique (`receipt_cost_resolution_id`, `stock_ledger_id`).
- Restrict deletes on both parent references.
- Positive quantity; non-negative cost; precision consistent with existing DECIMAL quantity/money conventions.
- Validate ledger source type, receipt header, receipt item, product, branch and warehouse against the resolution's Goods Receipt item.
- Aggregate allocated quantity for one resolution must equal its resolved quantity when allocation is declared complete.
- Aggregate cost must equal the resolution's base total cost, subject to an explicitly approved rounding residual policy.
- Sum of quantities allocated against one physical receipt ledger row must not exceed its `qty_in`, unless the chosen model intentionally treats the row as a provenance-only relation and does not allocate physical quantity. The two semantics must not be mixed.

This table is a candidate, not an approved schema. It must not be migrated until allocation semantics are decided.

### 5.2 FIFO receipt evidence

For non-serial FIFO receipt where one receipt item maps to one stock dimension/ledger row, a resolution can link to that row with the exact matched quantity and cost. Multiple invoice resolutions can reference the same physical receipt ledger row as long as aggregate resolved quantity does not exceed the receipt quantity.

For serial FIFO, the current resolver explicitly returns pending. Do not bypass that guard by linking a resolution to every serial ledger row. A policy is needed to identify which serial units are covered by a partial invoice allocation and how unit-level invoice cost is assigned.

### 5.3 MWA receipt evidence

MWA balance remains warehouse/product scoped. The MWA valuation movement must preserve its aggregate resolution and historical average-cost snapshot. If the receipt line generated multiple serial ledger rows, a provenance relation may reference all underlying rows, but quantity/cost distribution must not be invented.

A serial-level distribution policy is required before the proposed allocation table can claim quantitative allocation for MWA. Until then, preserve the source Goods Receipt item / Purchase Invoice allocation references and clearly report that ledger-level distribution is not assigned.

## 6. Inventory-to-GL integration design boundary

The Master ERP requires inventory valuation total to reconcile with the inventory GL, but the reviewed source does not define the exact accounting event timing, journal account mappings, treatment of GRNI/accrual, recoverable/nonrecoverable tax, landed cost, price variance, branch/currency dimensions, or correction sequence.

Candidate events to analyze after Finance policy approval:
- Goods Receipt physical posting and provisional receipt accrual, if applicable.
- Purchase Invoice posting and liability recognition.
- Cost resolution / invoice price difference after matching.
- Inventory issue / Delivery Order and COGS or WIP destination.
- Transfer dispatch / in-transit / receipt.
- Manual adjustment and Stock Opname variance.
- Purchase Return and supplier credit.
- Reversal and historical correction.

No account codes, debit/credit directions, or journal timing are approved by this document. Do not implement journal posting from these candidate labels alone. Reuse existing Finance posting mapping contracts only after their actual semantics and ownership are verified.

## 7. Reconciliation contract proposal

A read-only reconciliation should expose independent totals, not silently force balances to match:

1. Physical quantity: sum immutable Stock Ledger movement quantity by stock dimension versus Stock Balance.
2. FIFO quantity/value: remaining cost-layer quantity/value and pending receipt quantity/value by stock dimension, with transfer-in-transit separated.
3. MWA quantity/value: warehouse/product balance and immutable movement-derived balance.
4. Receipt coverage: Goods Receipt posted quantity versus total matched, resolved and pending quantities by receipt item.
5. Provenance coverage: receipt valuation resolutions linked to the underlying Goods Receipt ledger rows; unresolved mapping shown explicitly.
6. GL comparison: only after approved inventory journal sources exist, compare valuation subledger to inventory control account at the same cut-off, branch and base currency.

Each difference must be classified (pending invoice, unsupported tax/landed cost, serial allocation pending, legacy opening balance, timing/cut-off, rounding, missing movement, or GL mapping) rather than hidden by an automatic adjustment.

## 8. Decisions required before implementation

| Decision | Owner | Why it blocks implementation |
|---|---|---|
| Serial FIFO partial invoice allocation | Purchasing + Inventory + Finance | **Resolved by owner approval:** explicit serial selection per matching allocation; implemented in CHG-ERP-036B |
| Serial MWA costing scope | Inventory + Finance | **Resolved by owner approval:** aggregate warehouse/product valuation; serial is traceability only; no individual serial average cost |
| Invoice discounts, tax and landed-cost allocation basis | Finance + Tax + Purchasing | DEC-003 selects configurable per-document no tax/PPN/PPh/both; PKP, tax codes/rates, recoverability, withholding, rounding and landed-cost allocation remain unresolved |
| GR and invoice journal trigger, GRNI, price variance, inventory/COGS mappings | Finance | Exact accounting events and debit/credit rules are not in the reviewed approved source |
| Costing method transition controls | Finance + Inventory | DEC-001 high-level choice is selected; effective date, closing/revaluation and audit acceptance details remain open |
| Historical FX integration | Finance | DEC-002 selects IDR as base currency; historical exchange-rate snapshot and full multi-currency accounting integration still require acceptance |

## 9. Recommended implementation sequence after decisions

1. Owner-approved serial FIFO/MWA policies are recorded in section 12.
2. First additive schema, matching API/UI and FIFO serial receipt layer slice are implemented in CHG-ERP-036B.
3. Continue with sequential multi-invoice serial allocation, duplicate-race tests, serial return/transfer/issue lifecycle and reconciliation drill-down.
4. Implement accounting posting adapters only after Finance mapping/timing decisions; journal source must be unique/idempotent and reversal must reference the original posted source.
5. Implement read-only reconciliation and exception classification.
6. Verify MariaDB 10.11 fresh install/upgrade and independent-connection concurrency; run full regression, browser E2E and business UAT.

## 10. Status

**Initial design phase superseded by section 12.** The owner-approved FIFO/MWA serial policy has a first implementation slice. Remaining acceptance and Finance-owned GL policy blockers are listed in section 12.

The serial allocation policy blocker has been resolved by the owner and the first FIFO serial receipt slice is implemented. Remaining blockers are acceptance gaps (sequential multi-invoice serial allocations, MariaDB concurrency, serial lifecycle/reconciliation and reversal) plus the separately unapproved Finance-owned inventory-to-GL event/mapping rules. Do not infer journal behavior from the serial costing approval.

## 11. Decision-register clarification (repository review, 2026-12-16)

A later review of the current `docs/MASTER_EXECUTION_PLAN.md` decision update (lines 481-483) refines the decision status summarized above:

- DEC-001: owner selected FIFO as the default; per-product FIFO/MWA remains supported. Effective-dated controlled transition, closing/revaluation and acceptance details remain open.
- DEC-002: owner selected IDR as the base currency. Historical exchange-rate snapshot and full multi-currency accounting integration still require acceptance.
- DEC-003: owner selected configurable per-document choice of no tax, PPN, PPh, or both. Company PKP status, tax codes/rates, applicability, input-tax recoverability, withholding treatment, rounding, tax-inclusive/exclusive price treatment and reporting periods remain unresolved.
- Therefore it is inaccurate to say all of DEC-001/002/003 are wholly unconfirmed. The selected high-level choices must be preserved; their dependent detailed policies remain blockers.
- The single-ledger-FK rejection and the need to resolve serial-level quantitative provenance remain unchanged. GL posting event timing, GRNI, account mapping and reversal rules still require a Finance-owned contract.

## 12. Owner-approved serial costing policy and implementation update (2026-12-16)

The owner approved the following policy after review of the recommendations:

1. **MWA serial products:** valuation remains pooled at warehouse + product. Serial numbers are used for physical traceability only; no individual serial average cost is created.
2. **FIFO serial products:** invoice matching must explicitly select the serial units covered by that invoice allocation. A partial invoice allocation costs only the selected serials. Unselected serials remain pending valuation.
3. Serial selection is captured on the three-way match allocation, is unique across invoice allocations, and must belong to the selected Goods Receipt item. Selected serial count must equal matched quantity.
4. FIFO receipt cost resolution creates one cost layer per selected serial stock dimension and links each receipt movement to the corresponding immutable Goods Receipt Stock Ledger row. The resolution header remains shared by the invoice/receipt-item match and does not claim one-to-one ledger identity.
5. MWA receipt resolution continues to create one aggregate warehouse/product movement and no per-serial cost layers. It intentionally does not assign the aggregate MWA movement to an arbitrary serial Stock Ledger row.

### Implemented first vertical slice

- Added additive migration 2026_12_16_200000_create_three_way_match_allocation_serials.php and model ThreeWayMatchAllocationSerial.
- Extended the Purchase Invoice matching API to require explicit serial_ids for FIFO serial-tracked receipt items; validates membership, count, duplicate selection within a request and prior allocation.
- Extended Purchase Invoice matching UI to display serials from the selected posted Goods Receipt item and submit explicit selections.
- Updated Goods Receipt list eager loading to expose product tracking/valuation metadata used by the matching UI.
- Updated ReceiptCostResolver to create per-serial FIFO cost layers and movements linked to the exact immutable Goods Receipt Stock Ledger row. Non-serial FIFO receipt movements now link the matching receipt ledger row when present.
- MWA serial behavior remains aggregate at warehouse/product; existing regression test confirms no FIFO cost layer is created for MWA.

### Verification

- php artisan test --filter=PurchaseInvoiceApiTest: **22 passed, 211 assertions** (SQLite in-memory).
- php artisan test --filter=GoodsReceiptApiTest: **3 passed, 52 assertions** (SQLite in-memory).
- npm run build: **PASS**, TypeScript project build and Vite production build, 287 modules.
- Targeted FIFO serial test verifies missing serial selection is rejected, selected serials create two FIFO layers for a partial quantity of two, each movement links to its receipt Stock Ledger row, and remaining receipt quantity stays partially pending.

### Remaining gaps

- The new additive migration has been exercised by the focused SQLite test suite, but MariaDB 10.11 fresh-install/upgrade and independent-connection concurrency have not been run.
- The serial allocation test covers a partial first invoice (2 of 5 serials), rejects reusing an already allocated serial on a second invoice, then resolves the remaining 3 serials from that second invoice. Duplicate-race behavior under MariaDB concurrency and reversal/correction remain to be tested.
- Serial-specific FIFO returns, transfer/issue lifecycle and reconciliation drill-down require separate acceptance; the present change establishes receipt layer provenance only.
- Inventory-to-GL posting event timing, GRNI, account mapping, tax/landed cost and reversal journal rules remain outside this implementation and require Finance approval.
- Inventory & Warehouse remains PARTIAL; this vertical slice is not production-ready.
