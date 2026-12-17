# CHG-PUR-010 ? Purchase Return & Supplier Credit Note: audit and design gate

**Status:** AUDIT COMPLETE / BUSINESS DESIGN IN PROGRESS  
**Date:** 2026-12-16  
**Scope:** Purchasing Purchase Return and Supplier Credit Note

## 1. Purpose

Close the audited Purchasing gaps for Purchase Return and Supplier Credit Note without introducing unsupported accounting, tax, inventory valuation, or approval rules.

## 2. Governing-source findings

The Master ERP document describes the Purchasing flow as:

`Purchase Request ? RFQ ? Supplier Quotation ? Comparison ? PO ? Goods Receipt ? Purchase Invoice ? Supplier Payment`

It states that Return/Credit Note is used for correction. Its acceptance criteria require Purchase Return and Supplier Credit Note to be traceable, and state that a return/credit note produces stock/financial correction according to policy.

The source data dictionary contains a `supplier_credit_notes` table with: `id`, `document_no` (unique), `supplier_id`, `purchase_invoice_id` (nullable), `credit_date`, `amount`, and `status`.

The inspected source does **not** define a Purchase Return table or its columns, return lifecycle/statuses, item-level quantity limits, inspection/disposition codes, valuation reversal method, AP credit allocation behavior, tax treatment, or approval matrix.

## 3. Owner decisions already recorded

- Previously used goods may be returned conditionally after inspection and special approval.
- DEC-001 is revised by the owner during CHG-PUR-010: FIFO is the default inventory valuation method. The governing model continues to support FIFO or Moving Weighted Average per product; whether non-default MWA remains enabled per product must be reflected consistently in the decision registry. This decision does not, by itself, specify the return valuation/reversal calculation or how historical receipt layers are restored/adjusted.
- DEC-003 allows per-document selection of no tax, PPN, PPh, or both. Company PKP status, applicable rates, recoverability, withholding, rounding, price tax treatment and tax periods remain unresolved.
- DEC-009 selected hybrid approval mode, but thresholds, role matrix, document coverage, SoD, delegation and SLA/escalation remain unresolved.

## 4. Repository audit findings

- No Purchase Return or Supplier Credit Note backend controller, model, migration, API route, or dedicated permission was found in the inspected repository.
- `frontend/src/modules/purchasing/pages/Purchase-ReturnPage.tsx` and `Supplier-Credit-NotePage.tsx` are four-line placeholder components. `App.tsx` does not dispatch either route to a functional workspace; the paths fall through to the generic `MenuPage` renderer.
- Purchase Invoice and Goods Receipt data are available as candidate source records. Goods Receipt items retain PO item, product, unit and quantity; the tracking extension also records stock dimension and serial links.
- Stock Ledger rejects update/delete and requires compensating movements. Stock Balance is materialized. A return implementation must preserve this immutability and update balance/ledger atomically.
- `ap_open_items` is currently one row per Purchase Invoice, with original and outstanding amounts. Supplier payment allocations are separate. No supplier-credit allocation/reversal contract was found.
- Existing Purchasing permissions cover requests, RFQs, quotations, comparisons, orders, receipts and invoices. Return/Credit Note-specific permissions do not exist.

## 5. Proposed process boundary ? requires owner approval

The following is a design proposal, not an approved business rule:

1. Create a return request with supplier, branch, source Goods Receipt and source receipt line(s); optionally reference the related Purchase Invoice where traceability is available.
2. Validate that each returned quantity is traceable to a source receipt and is not already returned/credited beyond the approved eligible quantity. The exact eligibility basis (received, invoiced, or both) must be decided before implementation.
3. Record inspection outcome and condition. Previously used goods require the explicitly selected special approval path.
4. Record disposition only after the owner approves the allowed disposition values and their stock consequences.
5. Post a return once, atomically, with immutable source-linked stock ledger movements and corresponding materialized balance changes only for dispositions approved to affect stock.
6. Create Supplier Credit Note separately or from an approved return, linked to supplier and optionally the source Purchase Invoice. Its AP and journal effects remain blocked until credit allocation and accounting rules are approved.
7. Preserve audit trail, source traceability, branch scope, idempotency and posted-document immutability.

### 5.1 Owner approval ? return source and quantity control

Approved by the owner:

- Every Purchase Return must reference a **posted Goods Receipt**.
- Returned item lines must originate from Goods Receipt lines.
- The returnable quantity ceiling is the received quantity minus quantities already returned.
- The system must prevent duplicate/over-return, including concurrent processing by multiple users.
- A Purchase Invoice reference may be added to connect the return with a Supplier Credit Note.

Implementation implication: quantity reservation/consumption must be enforced transactionally at the database boundary (not only by frontend validation), with source-line locking or an equivalent concurrency-safe constraint. The precise mechanism will be selected after schema inspection.

### 5.2 Owner approval ? inspection outcomes and stock disposition

Approved by the owner as the standard inspection outcomes:

- **Restockable / saleable:** returned goods are admitted to available stock.
- **Quarantine:** goods are recorded in a quarantine stock dimension/status and are not available for normal issue or sale.
- **Damaged / scrap:** goods do not enter available stock; disposal must be represented by an auditable stock transaction rather than silently discarded or by mutating posted ledger history.

The exact stock movement types, quarantine release workflow, scrap authorization, valuation treatment and GL mapping remain to be designed and approved. These outcomes do not authorize immediate stock posting before those contracts are defined.

### 5.3 Owner approval ? returns of previously used goods

Approved by the owner:

- Goods previously issued from the warehouse but never used and still physically intact may be returned, subject to inspection.
- Previously used goods must undergo inspection.
- A return of goods previously issued from the warehouse (including never-used/intact goods) requires special approval before posting.
- The special approver must be an authorized user other than the return requester (segregation of duties).
- Goods partially consumed are ineligible and must be rejected by backend eligibility validation.

Still to be specified: which roles may grant the special approval, mandatory evidence/inspection fields (including how non-use and intact condition are evidenced), whether the special approval is an additional gate or part of the standard hybrid workflow, and the applicable escalation/delegation rules.

### 5.4 Owner approval ? Supplier Credit Note origin paths

The owner approves two permitted Supplier Credit Note origin paths:

1. **From a posted Purchase Return (primary goods-return path):** the credit note is linked to the posted Purchase Return and reflects the approved return value. Stock effects belong to the Purchase Return disposition/posting, not to the credit note itself. A Purchase Invoice may be linked where applicable for AP traceability.
2. **Standalone financial correction (no Purchase Return):** permitted for financial-only corrections such as subsequent price correction, supplier discount, service/late-delivery compensation, or invoice correction where no goods are returned. It must carry a reason and supporting evidence, and link to a Purchase Invoice when invoice-related. It must not create stock movements.

For both paths, a draft credit note must not change AP balances. AP effect begins only upon posting and explicit allocation/application under the approved AP contract. Posted credit notes are immutable; correction must use a reversal/counter-document rather than editing or deleting posted history. If the source invoice is already paid, the model must support a supplier credit balance/refund route rather than forcing a negative invoice outstanding amount.

Still unresolved before implementation: whether one credit note can cover multiple returns/invoices, whether one return can generate multiple credit notes, allocation ordering/partial allocation, treatment of paid invoices/refunds/carry-forward balances, approval thresholds/roles, credit-note number sequence, tax/GL/journal mapping, period lock and reversal mechanics.

### 5.5 Owner approval ? multi-invoice Credit Note allocation

The owner approves that one Supplier Credit Note may be allocated across multiple Purchase Invoices. Allocation must be recorded as separate invoice-level allocation rows, support partial allocation, and enforce that the sum of active allocations never exceeds the available posted Credit Note amount. Allocation must be transactional and concurrency-safe; draft Credit Notes cannot be allocated and must not affect AP. Allocation history must remain auditable, and any deallocation/reversal must use an explicit controlled action rather than mutating posted financial history.

Still unresolved: whether one Credit Note can be linked to multiple Purchase Returns, currency/FX handling for invoices in different currencies, refund workflow/accounting and supplier-credit carry-forward application, and the exact reversal/period-lock/journal behavior.

### 5.6 Owner decision ? partially consumed goods are not returnable

The owner clarifies that goods that have been partially consumed are **not eligible for Purchase Return**. Return eligibility must therefore reject a return line where the source goods/quantity have been partially consumed; the system must not value or restore a partial-consumption return.

Owner further approves that goods previously issued from the warehouse but never used and still physically intact remain eligible for Purchase Return, subject to inspection and special approval by an authorized approver other than the requester (SoD). This is distinct from partially consumed goods, which remain ineligible. The eligibility model must therefore distinguish at least: (a) never issued/unused, (b) previously issued but never used and still intact, and (c) partially consumed. The first two are potentially eligible subject to the applicable inspection/approval gates; the third is rejected.

### 5.7 Owner decision ? inventory valuation default

The owner confirms **FIFO as the default inventory valuation method**. The Master ERP design supports FIFO or Moving Weighted Average configured per product; this change establishes FIFO as the default, not as an unconditional replacement of the per-product capability. The return-specific FIFO layer restoration/valuation policy remains to be specified, particularly for goods already issued, partially consumed, or no longer traceable to the original receipt layer.



### 5.9 Owner decision ? one Credit Note may cover multiple Purchase Returns

The owner approves that one Supplier Credit Note may reference multiple Purchase Returns. Each referenced return must be represented by a separate auditable reference/allocation row, and the credited amount attributed to each return must not exceed that return's remaining approved creditable value. The sum attributed to all returns must reconcile to the Credit Note amount; any standalone financial-correction portion must be explicitly represented as a separate reasoned component rather than silently exceeding the return-backed amounts. Aggregate limits must be enforced transactionally under concurrent processing. Partial credit and reversal behavior remain open; draft reservation is approved as described in section 5.10.

### 5.8 Owner decision ? multiple Credit Notes per Purchase Return

The owner approves that one posted Purchase Return may produce **multiple Supplier Credit Notes**, for example when the supplier issues credit in stages. The cumulative value of active posted Credit Notes originating from a Purchase Return must never exceed that return's approved creditable value. This aggregate ceiling must be enforced by the backend transactionally and safely under concurrent requests; frontend-only validation is insufficient. The precise treatment of draft/in-progress Credit Notes (whether they reserve part of the ceiling before posting) remains open and must be decided before implementation.




### 5.12 Owner decision ? Credit Notes against paid invoices

The owner approves that a Supplier Credit Note must never drive a Purchase Invoice outstanding balance below zero. Where the source invoice is already fully paid (or the allocated credit exceeds its remaining eligible outstanding amount), the excess is recorded as a **Supplier Credit Balance**, not as negative invoice outstanding. The supplier credit balance may be explicitly applied to a future eligible Purchase Invoice or processed as a supplier refund. The application/refund choice must be explicit, permission-controlled and auditable; no automatic cash refund or silent carry-forward is permitted. Detailed refund receipt/disbursement workflow, accounting entries, currency/FX treatment and approval/period-lock controls remain to be designed.

### 5.11 Owner decision ? Purchase Invoice allocation priority

The owner approves **FIFO by earliest due date** as the default priority when allocating a Supplier Credit Note across Purchase Invoices. Invoice date is the tie-breaker when due dates are equal. Users may instead select invoices manually and allocate partially. The system must not execute automatic allocation without explicit user confirmation. Allocation must continue to enforce the aggregate available Credit Note amount, invoice outstanding/eligible balance, branch/supplier/currency constraints once those contracts are finalized, and concurrency-safe transactional limits.

### 5.10 Owner decision ? draft Credit Note reservation

The owner approves reserving the portion of a Purchase Return's remaining approved creditable value referenced by a draft Supplier Credit Note. This prevents another draft or posting from consuming the same return value while the first credit note is in progress. On successful posting, the reservation transitions to an active posted credit; on cancellation/void of the draft, its reservation is released. Reservation acquisition, adjustment, release and conversion to posted credit must be concurrency-safe and transactional. The system must not count the same amount twice during the draft-to-posted transition. Audit history must retain reservation lifecycle events. The exact allowed draft statuses and expiry/abandoned-draft handling remain to be specified.


### 5.13 Owner approval ? consolidated decisions 1-46

On 2026-12-15, the owner approved all 46 recommendations in the consolidated CHG-PUR-010 decision package. The approval covers the following policy groups:

**A. Purchase Return and inventory disposition**

1. Restockable goods use a dedicated Purchase Return In stock movement, not a new Goods Receipt.
2. Quarantine goods enter a dedicated quarantine stock dimension/status and are unavailable for normal issue, production consumption or sale.
3. Quarantine release requires re-inspection and an authorized Quarantine Release transaction.
4. Damaged/scrap goods do not enter available stock; scrap requires approval and an auditable Stock Disposal transaction.
5. Goods previously issued from the warehouse require inspection and special approval by an authorized user other than the requester.
6. Inspection records condition, quantity, outcome, reason, supporting photo/document evidence and inspector.

**B. Inventory valuation**

7. If the original FIFO layer remains traceable, return to that layer at its original cost.
8. Previously issued but unused goods use the original cost layer when traceable.
9. If the original FIFO layer cannot be traced, use a documented valuation adjustment; do not invent historical cost.
10. MWA goods use substantiated historical cost from the source transaction and an accounting-policy-compliant MWA adjustment.
11. Partially consumed goods remain ineligible for Purchase Return.

**C. Supplier Credit Note and AP**

12. Credit Note numbers are system-generated, unique and sequential, following the configured company document format.
13. Return-backed Credit Note value is capped by the approved return value, not freely entered.
14. Standalone Credit Notes require reason code, description, supporting evidence and Purchase Invoice reference when invoice-related.
15. Cross-currency allocation is disallowed initially; Credit Note and Purchase Invoice currencies must match.
16. Supplier Credit Balance is tracked by supplier and currency.
17. Supplier refunds are separate transactions, require approval and are reconciled to the actual funds received.
18. Supplier Credit Balance may be explicitly and partially applied to future invoices with audit trail.

**D. Tax and accounting**

19. PPN treatment on returns follows the original purchase document components and applicable correction rules.
20. PPh correction follows the original transaction's PPh type and treatment.
21. Tax type, rate, taxable base and tax amount are retained as document snapshots.
22. Purchase Return journal entries follow disposition, inventory valuation and configured account mapping.
23. Supplier Credit Note financial journal entries are created only when the Credit Note is posted.
24. Refund and Supplier Credit Balance use separately configured liability/clearing accounts; invoice value is not directly altered to create a refund.
25. Posting to a locked accounting period is prohibited; correction uses an open period and reversal/counter-document.

Tax rates, applicability and account codes are not specified by this approval; they must come from validated tax configuration and Chart of Accounts rather than hard-coded assumptions.

**E. Approval and controls**

26. Purchase Return uses the DEC-009 hybrid serial + parallel approval workflow.
27. Previously-issued-goods special approval is an additional mandatory approval gate and must be granted by an authorized user other than requester.
28. Scrap requires separate approval by someone other than requester and inspector.
29. Supplier Credit Note requires approval before posting.
30. Supplier refund requires additional approval before processing.
31. Segregation of Duties prevents requester, inspector, approver and poster from performing all critical functions on the same transaction.
32. Delegation is limited to a user with equivalent permissions and is audit logged.

**F. Lifecycle, cancellation and audit**

33. Abandoned draft may be cancelled; its return-value reservation is released.
34. Drafts do not expire automatically initially; provide monitoring and authorized cancellation.
35. Posted documents are immutable; no edit/delete of posted history.
36. Purchase Return reversal uses a linked reversal document and compensating stock movement.
37. Credit Note reversal uses a linked reversal/counter-document with traceability to original allocations and journals.
38. Posting and reversal are idempotent to prevent duplicate transactions.
39. Audit trail records status, approval, inspection, reservation, posting, allocation, refund and reversal events.

**G. Operations and integrations**

40. Purchase Return source is a posted Goods Receipt.
41. Returnable quantity is received quantity less previously returned quantity, enforced transactionally.
42. One Credit Note may reference multiple Purchase Returns, with separate rows and per-return value caps.
43. One Credit Note may allocate to multiple Purchase Invoices, including partial allocations, subject to aggregate Credit Note cap.
44. Return, Credit Note, invoice and allocation enforce branch access policy.
45. GL entries use configured account mappings; no hard-coded accounts.
46. Provide Purchase Return vs Stock Ledger and Credit Note vs AP Subledger vs GL reconciliation.

These are owner-approved business policies. Technical validation may identify conflicts with existing schema, accounting contracts, platform capabilities or governing documents; such conflicts must be reported and resolved explicitly before implementation. Approval does not authorize inventing tax rates, account mappings, roles, thresholds, or unsupported ledger mechanics.


### 5.14 Technical validation findings (repository inspection)

The following are observed repository facts, not owner policy decisions:

1. **Purchase Return / Supplier Credit Note lifecycle:** no dedicated migrations, Eloquent models, API controllers/routes or granular permissions were found. `Purchase-ReturnPage.tsx` and `Supplier-Credit-NotePage.tsx` remain placeholders.
2. **Goods Receipt source:** Goods Receipt items retain `purchase_order_item_id`, `product_id`, `qty_received`, `stock_dimension_id`, and optional batch/serial links. This is a viable source-line foundation. No return quantity consumption/reservation relation exists; a new transactional aggregate guard and source-line lock are required.
3. **Stock ledger:** `stock_ledger` already has immutable Eloquent update/delete guards, unique `event_id` and `transaction_uuid`, `movement_type`, quantity delta/in/out, unit/total cost, source type/id/line and posted timestamps. This supports source-linked compensating movements, but no return-specific posting service exists.
4. **Stock balance / quarantine:** `stock_balances` has `qty_quarantine` and `qty_damaged`, and `available_quantity` subtracts both plus reserved quantity from `on_hand`. `stock_dimensions` currently has branch, warehouse, product, variant, location, batch and serial dimensions but no dedicated condition/status column. Owner-approved quarantine dimension/status therefore requires a schema/design choice. Avoid representing the same quarantined quantity both as a separate on-hand dimension and as `qty_quarantine` in the same available-stock calculation.
5. **Valuation:** stock ledger has cost columns, but repository search did not find a FIFO layer table/service, per-product valuation method configuration, or an MWA costing engine. FIFO/MWA return valuation cannot be safely implemented from ledger fields alone. A cost-layer/valuation subledger and source consumption traceability need design; no invented historical cost is allowed.
6. **AP:** `ap_open_items` is unique per Purchase Invoice with original/outstanding amounts. Existing `supplier_payment_allocations` only links supplier payments to AP open items. There is no Supplier Credit Note, credit allocation, Supplier Credit Balance or supplier refund schema/service. Credit allocation must be separate from payment allocations and preserve invoice outstanding >= zero.
7. **AP accounting behavior:** `PurchaseInvoiceJournalPreviewService` currently blocks tax-bearing invoices, supports only company base currency, requires active AP mapping and product category account mapping, and requires an open financial period. It provides a pattern for mapping/period validation, not a ready-made Credit Note journal service. Existing JournalEntry and JournalLine guard posted history from mutation.
8. **Tax:** no tax-specific model/migration was found in the inspected backend. Purchase Invoice currently stores `tax_total`, but its journal preview explicitly rejects tax configuration/calculation. PPN/PPh snapshots and return/credit correction cannot be implemented until tax master/configuration and legal applicability are defined.
9. **Approval:** approval request, step and action tables exist; workflow mode and prevent-self-approval are represented. No evidence yet that the existing generic workflow directly enforces the extra inspector/requester/approver/poster separation, scrap-specific approval, Credit Note approval and refund approval. These need explicit policy adapters/authorization tests.
10. **Permissions / branch scope:** current permission seeder defines Purchasing permissions for PR/RFQ/quotation/comparison/PO/GR/invoice and inventory stock/opname/transfer, plus AP/payment permissions. Dedicated return, inspection, quarantine release, disposal, credit note, allocation, supplier credit balance and refund permissions were not found.
11. **GL mapping:** versioned `account_posting_mapping_versions` and `account_posting_mapping_legs`, chart of accounts, journal entries and product-category mappings exist. New source event/effect mappings and validation are required for Purchase Return, disposal, Supplier Credit Note, credit balance application and refund.
12. **Reconciliation:** stock ledger and AP subledger foundations exist, but no Purchase Return/credit-note reconciliation view or endpoint exists.

**Technical gate conclusion:** owner policy decisions 1-46 are approved, but transactional implementation is still blocked by missing domain schema/services and unresolved accounting/tax configuration contracts. This is not a rejection of the approved policy; it is a sequencing control to prevent inaccurate stock valuation, AP and GL postings.

### 5.15 Technical design constraints before implementation

- Use additive migrations and new domain models; do not mutate posted Stock Ledger, Journal Entry or historical AP payment allocations.
- Introduce explicit Purchase Return header/line, inspection/evidence, disposition, return-quantity reservation/consumption and approval linkage with source Goods Receipt item references.
- Model stock condition/quarantine so one physical quantity is represented once in on-hand and availability calculations. Separate quarantine release and scrap/disposal transactions must be source-linked and idempotent.
- Design a valuation subledger/layer contract before implementing FIFO layer restoration or MWA adjustment. Store immutable valuation references and cost snapshots on movements.
- Introduce Supplier Credit Note header/line, return-reference rows, invoice-allocation rows, draft reservation rows/events, Supplier Credit Balance and refund lifecycle as separate AP domain records. Enforce all per-return, per-credit, per-invoice and per-supplier/currency caps with row locking and unique/idempotency constraints.
- Add tax snapshots and correction references only after tax master/rules are validated; do not hard-code tax rates or infer PKP status.
- Reuse account posting mapping and financial-period validation patterns, but create dedicated event/effect contracts and balanced journal preview/post/reversal services.
- Add granular permissions and explicit SoD checks for requester, inspector, approver, poster, scrap approver and refund approver, with branch scoping on every read and mutation.
- Test concurrency on MariaDB with independent database connections for return quantity reservations, credit reservations, invoice allocations and posting idempotency; SQLite fast tests alone do not prove locking behavior.

## 6. Decisions required before transactional implementation

| Decision | Required clarification | Why it blocks implementation |
|---|---|---|
| Return source | Must a return always reference a posted Goods Receipt? Can it reference an invoice-only/non-stock purchase? | Determines source model and eligibility checks. |
| Quantity ceiling | Is the ceiling received quantity, invoiced/matched quantity, or another rule? How are prior returns and concurrent requests reserved? | Prevents over-return and duplicate claims. |
| Inspection/disposition | Which outcomes are allowed (e.g. restock, quarantine, damaged/scrap, supplier pickup), and which create stock movements? | Determines stock dimensions, ledger and availability effects. |
| Used goods | Who grants special approval, and which conditions/documentation are mandatory? | Owner approved special approval but not the authority matrix or evidence. |
| Valuation | How is MWA cost reversed/adjusted for returned goods, especially if stock was consumed or current average cost changed? | Prevents incorrect inventory valuation and COGS/expense. |
| Credit note | Two origin paths are approved (posted Purchase Return or standalone financial correction). Can one credit note cover multiple invoices/returns? Can one return generate multiple credits? | Determines relationships and uniqueness/allocations. |
| AP application | Explicit post-posting allocation is approved, including partial allocations across multiple Purchase Invoices from one Credit Note, with aggregate allocations capped at available Credit Note value. Allocation order, multi-return linkage, FX, paid-invoice treatment is approved as Supplier Credit Balance with explicit future-invoice application or refund; refund workflow/accounting, FX and reversal/period-lock details remain open. | Existing AP model only covers invoice open items and supplier payment allocations. |
| Tax/accounting | PPN/PPh reversal, tax snapshot, account mapping, journal timing, period lock, rounding and credit amount calculation. | DEC-003 details and posting contracts remain open. |
| Approval | Document types and lifecycle steps requiring approval; thresholds, roles, SoD and delegation. | DEC-009 is only a high-level mode decision. |

## 7. Safe implementation sequence after decisions

1. Approve the business rules in section 6 and complete source-to-schema mapping.
2. Design additive migrations and relationships; do not alter immutable posted history.
3. Implement request/inspection/approval lifecycle and permissions.
4. Implement stock posting only after disposition and valuation contracts are approved.
5. Implement Supplier Credit Note and AP allocation/journal effects only after Finance/AP contracts are approved.
6. Build dedicated frontend workspaces and route dispatch.
7. Add feature, authorization, branch-scope, idempotency, duplicate/over-return concurrency, MariaDB and browser E2E tests.

## 8. Current conclusion

Owner decision collection for the enumerated 46 policies and initial repository technical validation are complete. Transactional implementation remains blocked pending the domain schema/services and accounting/tax/valuation foundations listed in sections 5.14-5.15, plus remaining explicit open details. Implementing guessed rules would risk corrupting stock valuation, AP balances and tax history.


### 5.16 Technical validation continuation — Inventory posting and valuation evidence (2026-12-16)

This section records a second, code-level inspection of the current main worktree. It is an implementation gate, not a claim that Purchase Return or Supplier Credit Note has been implemented.

**Observed Goods Receipt behavior**

- `GoodsReceiptController::store` executes inside `DB::transaction(..., 3)`, locks the Purchase Order and its item rows, validates receipt quantity against the PO remainder, creates the Goods Receipt and receipt items, updates `purchase_order_items.qty_received`, locks/creates the stock balance, increments `on_hand`, and writes a source-linked `goods_receipt` Stock Ledger row.
- The Goods Receipt ledger write does not populate `unit_cost` or `total_cost`. `GoodsReceiptItem` stores source PO item, product, unit, batch/serial/dimension and received quantity, but no unit-cost/value snapshot.
- `PurchaseOrderItem` has `unit_price`, `discount_rate`, `tax_code_id` and `line_total`; this is not sufficient evidence of final inventory acquisition cost without a defined allocation policy for discounts, tax treatment, freight/landed cost, currency and exchange rate.
- The inspected repository contains no FIFO layer, valuation layer, cost-consumption allocation or per-product valuation-method persistence/service. The presence of nullable cost columns on Stock Ledger is not equivalent to a valuation subledger.
- Therefore, the approved rule “restore original FIFO layer at original cost” and the MWA historical-cost adjustment cannot be implemented reliably against the current receipt/ledger records. A backfill must not manufacture historic costs from PO prices.

**Observed stock dimension and balance behavior**

- `stock_dimensions.canonical_key` is a SHA-256 of branch, warehouse, product, variant, location, batch and serial identifiers. `StockDimensionService` constructs this key and performs insert-or-ignore followed by a locked read.
- `stock_balances` is unique by `stock_dimension_id`; `available_quantity` currently computes `on_hand - qty_quarantine - qty_damaged - reserved_quantity`.
- The owner-approved quarantine dimension/status is not represented in `StockDimension` or its canonical key. Simply adding a status dimension while continuing to subtract the same quarantined quantity from `on_hand` would double-exclude stock. A single source of truth is required.
- The technical design must select and migrate one coherent model: condition/status as part of the stock dimension and available stock derived from the dimension condition, with a controlled legacy transition for `qty_quarantine`/`qty_damaged`; or an explicitly normalized condition subledger with an equally unambiguous available-quantity contract. No mixed/double-counted representation is acceptable.
- Quarantine release must be a source-linked, authorized movement between condition dimensions; scrap must be a separately approved disposal movement. Neither operation may edit existing Stock Ledger rows.

**Observed posting and approval foundations**

- Stock Ledger model blocks Eloquent update/delete. Goods Receipt and Stock Opname demonstrate transaction-scoped row locks, balance mutation and source-linked ledger creation; Purchase Return should use a dedicated posting service following those atomicity and immutability conventions.
- Stock Opname posting does not establish FIFO cost behavior: the inspected posting writes quantity movements and no unit/total cost.
- Approval request/step/action tables support document identity, branch, amount/currency, workflow version, submitter, assigned approvers and action history. They do not, by themselves, prove the CHG-PUR-010-specific SoD constraints for requester/inspector/special approver/scrap approver/poster. Those constraints require explicit authorization checks and feature tests at every transition.
- Account Posting Mapping is versioned by source event/effect and effective date. Purchase Invoice journal preview currently rejects tax-bearing invoices and non-base-currency invoices. It is a reusable mapping/period-validation pattern, not a ready-made return/disposal/credit-note journal resolver.

**Required implementation contracts before enabling posting**

1. **Valuation foundation:** persist the product valuation method (default FIFO; MWA only when explicitly configured), cost layers in company base currency, source receipt and receipt-line identity, received/remaining quantities and values, and immutable layer movement/consumption allocations. Define the receipt-cost resolver before creating layers; snapshot the resolved acquisition cost on the receipt line and corresponding inbound ledger movement. Outbound stock posting must consume and record the exact FIFO layer allocations; returns of issued-but-unused goods may restore the original allocations only when traceability proves the units were not consumed. MWA adjustments must use source-backed cost and a documented calculation/rounding policy. Legacy movements without cost provenance remain blocked from automatic cost-restoration.
2. **Condition-aware inventory:** add condition/status to the canonical stock dimension contract (or a separately normalized condition balance contract), migrate every dimension creation path and relevant unique/index rules, and reconcile the existing quarantine/damaged columns so each quantity is counted exactly once. Include available, quarantine and damaged/scrap states, authorized quarantine release, and auditable disposal.
3. **Return source guard:** lock the posted Goods Receipt Item row as the serialization mutex for all returns against that source line. Under the same transaction, calculate received quantity less posted return quantity and active draft reservations; reject any excess. Draft reservation acquire/adjust/release, posting conversion, cancellation and reversal must use the same lock order and durable audit records. Serial-tracked quantities must additionally lock and validate each serial lifecycle record.
4. **Purchase Return posting:** persist header, source-linked lines, inspection/evidence, condition disposition, approvals and status history. Posting must revalidate source status, branch/warehouse scope, eligibility (including hard rejection of partially consumed goods), special approval/SoD, source quantity, valuation provenance and stock-opname freeze; then write compensating/source-linked stock and valuation movements and materialized balances atomically with an idempotent posting identity.
5. **Supplier Credit Note/AP:** implement credit-note components and separate many-to-many return-reference rows, draft return-value reservations, invoice-level credit allocations, supplier-currency credit balance and refund transactions. Keep credit allocations distinct from supplier-payment allocations. Serialize each return and credit-note aggregate before enforcing caps; never allow invoice outstanding below zero or cross-currency allocation. Posted documents and allocations remain immutable; corrections use linked reversal/counter-documents.
6. **Accounting/tax:** define event payloads and mapping effects for restock, quarantine, scrap/disposal, credit-note posting, credit-balance application, refund and reversal. Resolve mappings by effective date, validate active postable COA accounts and open period, and post journals atomically with source status and durable source/effect uniqueness. Tax snapshots and corrections stay disabled until approved tax master/applicability, rate, base, rounding and correction rules exist; no tax rates or account codes are hard-coded.
7. **Acceptance tests:** cover each lifecycle transition, source traceability, branch/permission/SoD matrix, serial and batch cases, zero/partial/full returnable quantity, duplicate/idempotent posting, valuation layer restoration, MWA, missing historical cost, quarantine/release/scrap, tax/period/mapping failures, multiple returns/credit notes/invoices, paid invoice credit balance/refund, and independent-connection MariaDB races for all aggregate ceilings and reservations.

**Implementation gate decision:** owner policy decisions 1–46 remain approved. The inspected code does not yet provide acquisition-cost snapshots or FIFO consumption provenance, so a correct return valuation cannot be posted. The next safe implementation slice is the inventory valuation foundation and condition-aware dimension migration, preceded by a fully specified receipt-cost resolver. Purchase Return posting and AP/GL integration must remain disabled until those dependencies and the tax/accounting configuration gates are satisfied.


### 5.17 Technical validation — purchase cost source mapping (2026-12-16)

The following mapping is based on the inspected Purchasing models, migrations and controllers. It describes persisted behavior, not an approved inventory-costing policy.

| Source | Persisted evidence observed | Limitation for inventory valuation |
|---|---|---|
| Purchase Order header | Supplier, branch, warehouse, order date, currency, exchange rate, subtotal/tax/grand total | Header tax total is currently initialized to zero by the inspected PO create/update path; header totals are not a landed-cost record. |
| Purchase Order item | Product/variant, ordered/received/invoiced quantities, unit, unit price, discount rate, tax code reference, line total | No freight/insurance/other landed-cost allocation snapshot; tax code reference alone does not establish tax amount or recoverability. |
| Supplier Quotation | Currency and exchange rate; quotation item unit price, line total, base-currency unit price and line total | Offer/comparison prices are commercial estimates, not proof of invoiced or received acquisition cost. |
| Quotation Comparison Offer | Currency code, exchange rate, unit/line price and base-currency equivalents | Award selection does not turn the offer into actual acquisition cost. |
| Purchase Invoice header | Supplier, branch, invoice date/due date, currency, exchange rate, subtotal, tax total, grand total | Inspected create path sets tax total to zero and grand total equal to subtotal. Tax-bearing invoice journal preview is explicitly rejected pending tax configuration/calculation. |
| Purchase Invoice item | Product, unit, quantity, unit price, tax code reference, line total | No persisted tax amount/base snapshot per item; no explicit discount or landed-cost allocation fields. |
| Three-way match allocation | Links invoice item, PO item and GR item; matched quantity/amount and variance | This is a quantity/price matching trace, not an allocation of final acquisition cost to stock receipt layers. |
| Goods Receipt item / Stock Ledger | Receipt line links PO item, product, unit, quantity, stock dimension; ledger links source receipt and receipt line | Inspected Goods Receipt posting does not populate unit_cost/total_cost, and receipt item has no cost snapshot. |

**Implications**

- Supplier quotation/comparison values must not be treated as final actual cost.
- PO unit price after line discount may be used as a commercial reference, but not as the inventory cost source without a formally approved policy and reconciliation to the posted supplier invoice.
- Purchase Invoice unit price is closer to actual supplier billing evidence, but current invoice creation does not resolve tax, non-recoverable tax, invoice discount allocation, landed costs, or receipt-level allocation. It also allows invoice creation before three-way match is complete, so it cannot be blindly copied to a receipt layer at Goods Receipt posting time.
- The existing `exchange_rate` fields and base-currency quotation comparison demonstrate an FX snapshot pattern, but the receipt-cost contract must specify which rate/date is authoritative when PO, GR and invoice dates differ. The current invoice matching path requires PO and invoice currency and exchange rate to match; that is a matching constraint, not a general valuation policy.
- Current DEC-003 intentionally leaves PKP status, tax applicability/rates, input-tax recoverability, withholding, rounding and inclusive/exclusive treatment unresolved. Thus a tax-inclusive inventory-cost formula cannot be assumed.
- No freight, insurance, customs, handling or other landed-cost source/allocation model was identified in the inspected Purchasing models/migrations.

**Recommended resolver contract (proposal; not yet owner-approved)**

1. Keep the physical Goods Receipt posting separate from final acquisition-cost finalization. A receipt may create quantity stock, but it must not create a valued FIFO layer until a source-backed cost resolver can prove the eligible cost components.
2. Persist a provisional receipt-cost state (`pending`, `resolved`, `exception`) and an immutable cost-resolution record with source document/line references, source currency, source exchange-rate snapshot, base-currency amount, quantity basis, component breakdown, resolver version, actor and timestamp. Do not silently rewrite a previously resolved layer; corrections create auditable valuation adjustments.
3. Resolve the commercial goods component from a posted/approved supplier invoice line that is three-way matched to the relevant PO and Goods Receipt quantities. Enforce that the cost-allocated quantity does not exceed the invoice/receipt matched quantity. For partial invoicing, only the substantiated matched quantity receives a final cost layer; remaining receipt quantity stays pending or uses a separately approved provisional-cost policy.
4. Define discount allocation explicitly and deterministically at invoice-line level. Do not infer invoice discount from a PO discount if the invoice differs. Preserve gross, discount and net amounts separately in the cost-resolution detail.
5. Add landed-cost documents/components only through an explicit approved source and allocation basis (e.g. quantity, weight, volume, value or direct item attribution). The allocation basis and residual rounding recipient must be persisted for audit; do not distribute unrecorded charges.
6. Determine whether each tax component is included in inventory cost from the approved tax master and company tax treatment. Until DEC-003 dependent rules are resolved and tax calculation/snapshots exist, block automatic final valuation for tax-bearing lines rather than assuming tax is recoverable or non-recoverable.
7. Convert source currency to company base currency using the approved source-date rate direction and snapshot; store both source and base amounts. Reject missing/ambiguous rate and never recalculate a posted cost layer from a later rate.
8. FIFO layer is created only from a resolved cost record. MWA updates only when the same cost resolution is finalized, using an approved precision/rounding policy. A missing invoice, unmatched quantity, unresolved tax or unsupported landed cost yields an explicit valuation exception, not a guessed cost.
9. Maintain a separate valuation adjustment workflow for later invoice/landed-cost differences after stock has been partially consumed. It must allocate the delta between remaining inventory and already-consumed quantities using traceable cost-layer consumption records; if consumption provenance is missing, route to controlled exception rather than silently changing COGS.
10. Preserve a reconciliation path among Purchase Invoice matched quantities/amounts, Goods Receipt quantities, valuation layers, Stock Ledger cost totals, inventory balances and GL journals.

**Open owner/accounting decisions required before enabling this resolver**

- Whether Goods Receipt may post quantity into stock while its value remains explicitly pending, or whether a provisional cost is required before receipt posting.
- Whether only posted Purchase Invoice is an acceptable final goods-cost source, and how uninvoiced/partially invoiced receipts are valued operationally.
- Which ancillary landed-cost types are in scope and which allocation bases are allowed.
- Which tax components are capitalized into inventory versus treated as recoverable tax/expense, after tax configuration and company status are established.
- Which exchange-rate source/date governs the inventory cost snapshot where supplier invoice, PO and receipt dates differ, including treatment of later FX differences.
- How later invoice/landed-cost variances are split between remaining inventory and quantities already issued/consumed, and which approval/accounting mapping applies.

Until these decisions and supporting master/configuration exist, cost-layer creation and return valuation remain fail-closed for affected lines. This is a controlled implementation gate, not a change to the owner-approved FIFO default or per-product FIFO/MWA capability.


### 5.18 Owner decision ? receipt-cost resolver (2026-12-16)

The owner approved all six proposed rules for the receipt-cost resolver. These are binding design decisions for CHG-PUR-010; approval does not mean the resolver or valuation engine is implemented.

1. **Quantity receipt with pending valuation:** Goods Receipt may post physical quantity while valuation state is `pending`. No final FIFO cost layer is created until eligible cost is resolved and evidenced. Pending quantity must be visible and excluded from any process that requires a valued cost until resolution.
2. **Final goods-cost source:** a posted Purchase Invoice line, matched to the relevant Purchase Order and Goods Receipt quantities, is the final source for the goods component. Partial matching resolves only the substantiated matched quantity; unmatched quantity remains pending or enters a controlled exception.
3. **Landed costs:** freight, insurance, customs and handling are in scope through explicit landed-cost documents/components and persisted allocation basis, component amounts, currency/FX snapshot and rounding residual. No unrecorded or inferred charges may be capitalized.
4. **Tax capitalization:** recoverable tax is excluded from inventory cost; non-recoverable tax is included. Classification must come from validated company tax configuration and tax-component snapshots. Until the tax configuration and applicable treatment are available, affected tax-bearing lines remain valuation exceptions; rates and recoverability must not be guessed.
5. **FX:** the Purchase Invoice's stored exchange-rate snapshot is authoritative for its cost resolution. Later FX differences are separate accounting adjustments and must not retroactively recalculate a posted cost layer.
6. **Later cost variance:** after partial issue/consumption, a subsequent invoice or landed-cost variance is allocated between remaining inventory and consumed quantity using traceable cost-layer consumption allocations. If provenance is missing or insufficient, the variance is a controlled exception; do not estimate historical cost or silently change COGS.

**Implementation consequences and gates**

- Physical stock quantity and valuation state are separate concerns. Goods Receipt must persist a durable pending/resolved/exception cost state and immutable resolution evidence.
- The final goods component is resolved only from posted, three-way-matched invoice evidence. The system must serialize quantity allocation and prevent cost allocation beyond matched invoice/receipt quantities.
- Landed-cost allocation requires explicit supported basis and deterministic residual handling; the basis and calculation evidence are immutable after posting.
- Tax-bearing lines cannot resolve until company tax treatment, recoverability, tax snapshots and calculation rules are configured and validated.
- Cost resolution uses the Purchase Invoice FX snapshot; subsequent exchange differences use a separate accounting adjustment path.
- Valuation variance allocation requires immutable outbound cost-layer consumption records. Missing provenance blocks automatic allocation.
- These six approvals close the owner-decision gate for the proposed resolver, but do not close technical prerequisites: outbound consumption integration, FIFO/MWA valuation persistence, tax configuration, landed-cost documents, accounting mappings, reconciliation and concurrency tests must be implemented and verified before Purchase Return posting is enabled.


### 5.19 Technical validation ? outbound stock and cost-provenance integration points (2026-12-16)

A targeted inspection of current backend stock-decrement paths was completed after approval of section 5.18. This is a source-code inventory, not a claim that FIFO consumption is implemented.

| Current path | Observed quantity behavior | Valuation integration required before FIFO is reliable |
|---|---|---|
| Delivery Order posting (`DeliveryOrderController`) | Locks reservation and stock balance; validates available quantity; decrements `on_hand` and reservation; writes `delivery_out` Stock Ledger event. | Consume exact FIFO layer quantities and persist immutable layer-to-DO-line allocations in the same transaction as balance and ledger posting. |
| Manual stock adjustment out (`InventoryController`) | Conditional decrement protects available quantity; writes `adjustment_out` Stock Ledger event. | Require reason/authorization and a defined valuation treatment; consume layers with auditable adjustment-out allocation or controlled valuation exception. |
| Stock Transfer dispatch (`StockTransferController`) | Locks source balance, decrements `on_hand`, increments in-transit quantity, updates serial location and writes `transfer_dispatch`. | Treat as an internal movement, not consumption/COGS: preserve source layer identity/cost across in-transit and destination receipt, with linked dispatch/receipt layer movements. |
| Stock Opname decrease (`StockOpnameController`) | Approved opname compares counted and current quantities, decrements `on_hand` for negative variance and writes `stock_opname_adjustment`. | Require a controlled inventory-loss/variance valuation policy and layer allocations; a quantity-only adjustment cannot establish cost. |

**Cross-cutting findings**

- The inspected `StockLedger` model exposes nullable `unit_cost` and `total_cost`, but the inspected outbound paths do not populate these fields and no cost-layer consumption allocation model/service was found in `backend/app`.
- Delivery Order is the observed customer fulfillment/consumption path. Stock Transfer is a relocation path and must carry cost provenance rather than consume cost as COGS. Manual adjustment-out and negative Stock Opname variance are loss/adjustment paths requiring distinct posting effects.
- Stock Transfer receipt increments destination `on_hand` and writes `transfer_receipt`; a FIFO implementation must link the destination receipt to the exact source layer portions dispatched, including partial dispatch/receipt and in-transit reconciliation. Re-costing at destination would break cost continuity.
- Goods Receipt is the observed external inbound quantity path. Its cost remains pending until the approved invoice resolver has enough matched evidence; FIFO layers are then created from resolved receipt quantities.
- The current repository search did not identify a production material-issue stock decrement path in `backend/app`; this finding is limited to the inspected current application code and must be revisited if/when manufacturing issue APIs are introduced.

**Required sequencing**

1. Introduce valuation-method settings (FIFO default, explicit per-product MWA) and immutable receipt-cost resolution records, with pending/resolved/exception states.
2. Introduce FIFO cost layers and immutable layer movement/consumption allocations, plus MWA balance/adjustment records.
3. Integrate Goods Receipt cost finalization, Delivery Order consumption, Stock Transfer layer-preserving dispatch/receipt, manual adjustment-out and Stock Opname variance effects. Each stock quantity mutation and its valuation effects must commit atomically and be idempotent.
4. Reconcile cost-layer quantity/value to stock dimensions, Stock Ledger and accounting effects; fail closed where legacy stock has no cost provenance. Establish a controlled opening-cost process rather than backfilling guessed costs.
5. Only after the above integration and concurrency tests pass should Purchase Return valuation restore traceable original layers or create controlled valuation adjustments.

**Gate status:** outbound cost provenance is absent in the inspected paths. The approved receipt-cost rules are recorded, but FIFO/MWA valuation implementation remains a prerequisite for Purchase Return posting.


### 5.20 Implementation slice ? inventory valuation persistence foundation (2026-12-16)

The first additive persistence slice for the owner-approved receipt-cost resolver has been implemented. This slice establishes storage contracts only; it does not yet resolve invoice costs, create FIFO layers at runtime, consume layers, calculate MWA, or enable Purchase Return posting.

**Schema and model changes**

- `products.valuation_method` defaults to `fifo`, allowing explicit per-product `mwa` configuration in a later controlled master-data workflow. Existing products receive the FIFO default; no historical monetary values are inferred.
- `goods_receipt_items.valuation_status` defaults to `pending`; `valuation_resolved_qty` defaults to zero. Existing and newly posted receipt lines therefore remain visibly unvalued until a resolver is implemented.
- `inventory_receipt_cost_resolutions` stores source invoice-line reference, source currency and Purchase Invoice FX snapshot, matched quantity, goods/discount/tax/landed-cost component amounts in source and base currency, allocation basis/evidence, resolver version and actor/time. Resolution records are append-only at model level.
- `inventory_cost_layers` stores resolved receipt-origin layers by stock dimension, product, branch and warehouse, with received/remaining quantity and base-currency cost. FIFO lookup index orders by scope, layer date and ID.
- `inventory_cost_layer_movements` stores append-only source-linked layer movements and optional Stock Ledger reference.
- `inventory_cost_consumptions` stores append-only per-Stock-Ledger allocations to exact cost layers, including quantity and base-currency cost.
- Eloquent models and receipt-item relation were added for these records.

**Safety boundaries**

- Goods Receipt posting is not changed: it continues to post physical quantity, while new receipt lines remain `pending` and do not create a cost layer.
- No cost is backfilled from PO unit price, quotation price or old Stock Ledger rows.
- No FIFO or MWA posting service is enabled in this slice. Cost layer rows are not created until the later resolver verifies posted invoice evidence, three-way matched quantity, FX, tax treatment and landed-cost allocation.
- Cost layer movement, consumption and receipt-cost resolution history are guarded against update/delete at model level. Database-level immutability/permissions and service-only write boundaries remain implementation work.
- Product master API/UI validation for the `fifo`/`mwa` choice, MWA valuation balance/adjustment persistence, and all outbound stock path integrations remain outstanding.

**Validation performed**

- `php artisan test --filter=GoodsReceiptApiTest`: 3 passed, 52 assertions. The receipt test confirms the product default is FIFO and posted receipt lines remain pending with zero resolved quantity.
- `php artisan test --filter='(DeliveryOrderApiTest|InventoryStockApiTest|StockTransferApiTest|StockOpnameApiTest)'`: 17 passed, 159 assertions. Existing stock behavior remains unchanged across delivery, adjustment/reconciliation, transfer and opname.
- `git diff --check`: passed.
- No frontend build or MariaDB concurrency test was run for this persistence-only slice.

**Remaining implementation gates**

1. Add a validated receipt-cost resolver that locks invoice item, match allocations and receipt item; enforces posted invoice status, exact matched quantity ceilings, source currency/FX snapshot and tax/landed-cost gates; writes resolution and layer atomically.
2. Implement FIFO layer issue allocation and transfer-preserving movements for Delivery Order, Stock Transfer, adjustment-out and Stock Opname.
3. Define and implement MWA scope, balance, precision, rounding and variance adjustment records before allowing `mwa` products to post valued movements.
4. Add DB-level protection/controlled service boundary for immutable history and concurrency tests on MariaDB.
5. Add condition-aware stock dimension migration and reconcile legacy quarantine/damaged quantity representation before Purchase Return disposition posting.
6. Only then implement Purchase Return valuation restoration and Supplier Credit Note/AP/GL effects.

### 5.21 Receipt cost resolver — first executable slice

Implemented `App\Services\Inventory\ReceiptCostResolver` for posted Purchase Invoice allocations with `matched` status. The resolver locks invoice/allocation/GR item records, requires configured company base currency, positive FX snapshot, zero invoice tax pending validated tax components, FIFO product valuation, and a non-serial stock dimension. It creates immutable receipt-cost resolution evidence, a FIFO cost layer and receipt movement in one database transaction, then updates GR item resolved quantity/status. Existing resolution rows are treated idempotently. Unit-cost division uses BCMath; no binary floating-point calculation is used.

Focused test `test_posted_matched_invoice_resolves_fifo_receipt_cost_once`: 1 passed / 10 assertions. Existing PurchaseInvoiceApiTest and GoodsReceiptApiTest: 13 passed / 187 assertions before the new test. The resolver is not yet exposed through a permissioned API, not invoked automatically by invoice journal posting, and has no dedicated MariaDB concurrency test. Tax-bearing, MWA, and serial-dimension allocations remain pending/blocked. This slice does not complete FIFO consumption or cost variance allocation.

### 5.22 Permissioned receipt-cost resolution API and audit

Added `POST /api/v1/purchasing/purchase-invoices/{purchaseInvoice}/resolve-receipt-costs`, protected by Sanctum, the existing `purchasing.invoices.manage` permission, invoice branch access, and idempotency middleware. The endpoint invokes the resolver inside an outer transaction and persists an immutable `inventory_valuation_audit_events` record with actor, invoice, resolved allocation count, pending allocation reasons and timestamp. The new audit model rejects update/delete.

Validation: resolver endpoint succeeds for a permitted in-branch invoice, creates valuation audit events on requests, and preserves resolver idempotency (one resolution/layer/receipt movement). Separate tests verify permission denial, branch-scope denial, and audit-event immutability. Combined `PurchaseInvoiceApiTest` + `GoodsReceiptApiTest` results: 16 passed (207 assertions) after branch-scope test. The API still does not provide a valuation read/reconciliation workspace, and the resolver is not automatically invoked by journal posting. Concurrency under MariaDB/MySQL and downstream FIFO consumption remain unvalidated.

### 5.23 Delivery Order FIFO consumption integration and regression recovery (2026-12-16)

`DeliveryOrderController` now asks `FifoCostLayerConsumptionService` to plan a FIFO issue for each posted delivery line, using the selected stock dimension. When a resolved FIFO layer exists, the service locks open layers in `layer_date`, then ID order; it allocates the requested quantity, calculates base-currency issue cost, writes that cost to the immutable Stock Ledger event, decrements remaining layer quantity, and records immutable layer-consumption and layer-movement evidence. Replaying consumption for the same Stock Ledger event is idempotent only when every expected layer ID, quantity, unit cost, total cost, movement type and source reference matches the immutable consumption/movement evidence; partial or mismatched evidence fails closed for reconciliation. Insufficient resolved layer quantity fails the delivery posting transaction. If no resolved layer exists for the dimension, the current transitional behavior permits the physical issue with null cost; this is explicitly not full inventory valuation and must be closed before claiming valued COGS completeness.

Regression recovery: `PurchaseInvoiceApiTest.php` had been restored from the repository baseline after an earlier local truncation. The zero-tolerance price-below-PO regression and duplicate Goods Receipt allocation regression have now been recreated. The duplicate allocation endpoint currently responds HTTP 409 (not 422), and the test asserts the observed conflict response and verifies no second allocation/dispute or PO invoiced-quantity mutation.

Validation on 2026-12-16:
- `php artisan test`: 173 passed, 1,040 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped by environment guards.
- `PurchaseInvoiceApiTest`: 8 passed, 59 assertions, including resolver API idempotency/audit immutability, permission denial, branch-scope denial, FIFO service layer consumption persistence and replay mismatch rejection, zero-tolerance below-PO variance, and duplicate GR allocation.
- `DeliveryOrderApiTest`, `GoodsReceiptApiTest`, `StockTransferApiTest`, `StockOpnameApiTest` and `InventoryStockApiTest` passed within the full suite. These existing Delivery Order tests do not yet create resolved cost layers, so they do not prove FIFO consumption persistence end-to-end.
- `npm run build`: TypeScript and Vite production build passed (283 modules).
- `git diff --check`: passed; Git emitted only line-ending normalization warnings for existing mixed-CRLF working files.

Known coverage gap: FIFO layer consumption is now tested at service level against a resolved receipt layer, but no Delivery Order API test yet seeds a resolved layer and proves the controller transaction, Stock Ledger cost, and layer consumption end-to-end together. MWA, serial valuation, adjustments, transfer-preserving layer movements, and MariaDB concurrency remain unverified. Purchase Return and Supplier Credit Note runtime features are still not implemented.


### 5.24 Delivery Order FIFO resolved-layer end-to-end proof (2026-12-16)

Added a feature test that constructs a posted Goods Receipt, posted/matched Purchase Invoice cost evidence, a resolved FIFO layer, and a reserved Sales Order dimension. It posts a Delivery Order through the HTTP API and verifies the Stock Ledger base unit/total cost, full layer depletion, immutable consumption row and delivery_out layer movement. This closes the previously identified controller-to-ledger-to-layer test gap for a non-serial FIFO product in the feature-test database.

Validation: DeliveryOrderApiTest 8 passed / 70 assertions. Full backend suite: 174 passed / 1,050 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped by environment guards. The test seeds valuation provenance records directly; resolver-to-layer creation is independently covered by PurchaseInvoiceApiTest. This does not validate MariaDB concurrency, production data migration, MWA, serial valuation, transfers/adjustments/opname valuation, or automatic valuation resolution at invoice posting.

### 5.25 Stock Transfer FIFO provenance design gate (2026-12-16)

A follow-up source audit inspected `StockTransferController`, transfer line/leg migrations, `InventoryCostLayer`, `InventoryCostLayerMovement`, `FifoCostLayerConsumptionService` and `StockTransferApiTest`. The current transfer workflow is quantity-only: dispatch decrements source `on_hand`, increments `qty_in_transit` and writes a `transfer_dispatch` ledger event without cost; receipt decrements transit, increments destination `on_hand` and writes `transfer_receipt` without cost. Existing transfer tests verify quantities and serial location but do not seed or assert FIFO layers or ledger costs.

**Required transfer valuation contract (design, not implemented):**

1. Dispatch must lock eligible source FIFO layers in the same deterministic order as other FIFO issues (`layer_date`, then ID), allocate the exact transfer-line quantity, and fail closed if a dimension has partially-resolved layers that cannot cover the transfer. A dimension with no valuation layers remains an explicitly unresolved legacy exception; it must not be assigned an invented cost.
2. Transfer is not COGS. Dispatch records a transfer-out layer movement linked to the dispatch Stock Ledger event and immutable per-line/per-source-layer allocation evidence. It removes the allocated quantity from the source layer's remaining warehouse quantity while retaining the original layer record and acquisition-cost provenance.
3. In-transit allocation evidence must preserve source layer ID, source and destination stock dimensions, quantity, unit cost, total cost, transfer/line IDs, dispatch ledger ID and actor/time. The allocation remains outstanding until receipt or a separately designed cancellation/reversal workflow.
4. Receipt creates a distinct destination FIFO layer for each source-layer allocation, with the same receipt-cost resolution reference, original layer date and unit cost, plus an explicit parent/source-layer and transfer-allocation reference. It must not mutate the source layer's stock dimension or re-cost the goods at destination.
5. The current unique constraint `(receipt_cost_resolution_id, stock_dimension_id)` on `inventory_cost_layers` prevents multiple independent child layers from the same receipt resolution entering the same destination dimension. The migration design must replace that uniqueness rule with a non-unique lookup index and a separate uniqueness/idempotency key on the transfer allocation that creates each destination layer. Existing receipt-created layers remain uniquely identifiable by their source resolution and original dimension through the retained source evidence.
6. The transfer receipt ledger event must carry the weighted unit cost and exact summed total cost of the allocations; destination layer creation, source/transit allocation settlement, stock balance, ledger and outbox updates must commit atomically.
7. Replay must validate the complete allocation set and destination-layer evidence for the ledger event. Exact replay is idempotent; partial/mismatched evidence fails closed. Dispatch and receipt concurrency must be tested on MariaDB/MySQL, including competing issues against the same source layers.
8. Current Stock Transfer receipt is all-or-nothing per transfer document. Partial receipt, shortage, damage-in-transit and cancellation/reversal semantics are not silently introduced by this design and require their own lifecycle decision before implementation.

**Implementation sequencing:** add transfer allocation persistence and provenance relations; implement a dedicated transfer valuation service; integrate dispatch and receipt inside the existing transfer DB transactions; add tests for single-layer, multi-layer, partial-layer transfer, multiple transfers to the same destination dimension, insufficient resolved valuation, idempotent replay and rollback; then run existing transfer/DO/stock-opname suites and MariaDB concurrency tests. Purchase Return must remain gated until this transfer path and other outbound valuation paths reconcile.

**Gate status:** source audit and proposed contract recorded only. No transfer runtime code, migration, API, permission or UI behavior was changed in this slice. The existing quantity-only transfer path is not yet FIFO-cost complete.
### 5.26 FIFO Stock Transfer provenance implementation slice (2026-12-16)

Implemented the first FIFO transfer-preservation slice on top of the section 5.25 contract.

**Persistence**
- Added `inventory_transfer_cost_allocations`, recording transfer/line, source FIFO layer, dispatch Stock Ledger event, optional receipt Stock Ledger event, destination child layer, quantity, base unit/total cost, status, actor and dispatch/receipt timestamps.
- Added `inventory_cost_layers.source_cost_layer_id` to identify a destination layer's exact original source layer.
- Removed the overly restrictive unique `(receipt_cost_resolution_id, stock_dimension_id)` constraint from FIFO layers. It is now a non-unique lookup index so multiple source-layer portions from the same receipt resolution can arrive in one destination dimension. Transfer allocations retain their own line/source-layer uniqueness and each destination layer is referenced uniquely by one allocation.
- Transfer allocation model permits only the one-way `in_transit` to `received` settlement update; provenance fields and deletion are guarded at model level.

**Runtime integration**
- `FifoTransferCostService.planDispatch` locks source FIFO layers in deterministic FIFO order, calculates exact line cost, returns null only when the source dimension has no resolved layers, and rejects partially valued dimensions whose resolved layers cannot cover the transfer quantity.
- During dispatch, the controller writes base unit/total cost to the transfer-dispatch Stock Ledger event, decrements the source layer quantities, and records immutable `transfer_out` movements plus in-transit source-layer allocations in the same existing DB transaction.
- During receipt, the controller locks and reconciles in-transit allocations to the transfer-line quantity, writes cost to the transfer-receipt ledger event, creates destination child layers retaining source receipt resolution, original layer date and unit cost, records `transfer_in` movements, and settles each allocation to `received` in the same existing DB transaction.
- Transfer remains an internal movement; this implementation does not book COGS. It does not mutate the source layer's stock dimension or invent cost for legacy dimensions with no layers.

**Validation**
- `StockTransferApiTest`: 3 passed / 36 assertions; existing quantity and serial transfer behavior remains green.
- Added `PurchaseInvoiceApiTest::test_fifo_transfer_preserves_source_layer_cost_across_partial_layer_dispatch_and_receipt`: service-level test resolves a source FIFO layer, dispatches part of that layer, then receives it into a different dimension; verifies source remainder, destination child provenance, unchanged unit cost, ledger total cost, allocation settlement and both layer movement types. Result: 1 passed / 15 assertions.
- Full backend suite before this additional service-level test: 174 passed / 1,050 assertions; 22 MariaDB/MySQL concurrency tests skipped by environment guards. Full suite must be rerun after the final test and implementation changes.
- PHP syntax checks and `git diff --check` passed for the implementation slice at the time of recording.

**Known limits / acceptance still open**
- The new valued transfer test exercises the valuation service and its persistence, not the StockTransferController dispatch/receive path with a resolved layer. Existing controller tests exercise quantity-only and serial paths. Add controller-level resolved-layer coverage before accepting this integration fully.
- MariaDB/MySQL concurrency is not tested in this environment. Replay integrity for a deliberately partial/mismatched transfer allocation evidence set is not yet separately tested.
- A source dimension with no cost layers remains a transitional null-cost transfer path, consistent with the current legacy valuation exception; this does not establish fully valued inventory.
- Partial receipt, transit damage, transfer cancellation/reversal, MWA, serial valuation layers and stock adjustment/opname valuation remain outside this slice.
**Final regression rerun (2026-12-16):** `php artisan test` completed with 175 passed / 1,065 assertions and 22 MariaDB/MySQL/process-concurrency tests skipped by environment guards. This includes the new partial-layer FIFO transfer service-level test. `StockTransferApiTest` remains 3 passed / 36 assertions. The test suite uses SQLite; it does not prove row-lock behavior or production migration execution on MariaDB/MySQL.
**Controller-level FIFO transfer validation (2026-12-16):** Added `PurchaseInvoiceApiTest::test_stock_transfer_controller_dispatches_and_receives_resolved_fifo_layers_with_cost_provenance`. It creates a real transfer through the API, dispatches a partial resolved FIFO layer, receives into a different warehouse, and verifies both Stock Ledger cost legs, source remainder, destination child-layer provenance, allocation settlement and transfer movements. Repeated dispatch/receipt requests with the same idempotency keys do not create duplicate allocation/layer/ledger/movement evidence. Result: 1 passed / 26 assertions. Final full backend regression after this test: **176 passed / 1,091 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped**. This is SQLite functional proof only; concurrency/locking and production DB behavior remain unverified.
### 5.27 FIFO valuation for stock outbound adjustments and Stock Opname (2026-12-16)

**Implemented**
- Generalized `FifoCostLayerConsumptionService` into a source-aware outbound FIFO planner/recorder while preserving the Delivery Order entry points.
- Manual `adjustment_out` now plans against locked FIFO layers before decrementing the balance. When resolved layers exist, insufficient valued quantity rejects the transaction; a successful outbound adjustment writes base unit/total cost to Stock Ledger and immutable `InventoryCostConsumption` + `InventoryCostLayerMovement` evidence (`adjustment_out`).
- Negative Stock Opname variance now uses the same FIFO consumption contract inside the existing opname posting transaction. Stock Ledger records base cost; consumption evidence links the opname header and item (`stock_opname_out`).
- At the time of this slice, positive adjustments / positive opname variances were deliberately not assigned a fabricated cost layer or cost. The manual adjustment-in gap is superseded by section 5.31; positive Stock Opname variance remains quantity-only pending a separately approved valuation source and accounting treatment. Existing dimensions with no resolved layers retain the current transitional null-cost behavior; if some layers exist but are insufficient for an outbound issue, posting fails closed.

**Validation**
- `test_manual_stock_adjustment_out_consumes_fifo_layers_and_posts_cost_to_ledger`: 1 passed / 9 assertions.
- `test_stock_opname_negative_variance_consumes_fifo_layers_and_posts_cost_to_ledger`: 1 passed / 14 assertions.
- Focused inventory/valuation regression before the new two tests: 25 passed / 233 assertions.
- Full backend suite after the changes: **178 passed / 1,114 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped**.
- PHP syntax checks and `git diff --check` are being rerun after the final documentation update. SQLite tests do not validate MariaDB locking/concurrency.

**Remaining valuation gaps**
- Positive manual adjustment and positive opname variance need a controlled cost-basis input/approval process (e.g. substantiated source evidence and approved valuation adjustment) plus configured GL variance mapping. No rate or cost is inferred.
- Quarantine/damage/scrap and disposal valuation; stock adjustment approvals; MWA; serial valuation; transfer cancellation/reversal; MariaDB concurrency remain open.
### 5.28 Inventory valuation reconciliation read model (2026-12-16)

Added permission-gated `GET /api/v1/inventory/valuation-reconciliation`, reusing `inventory.stock.view` and the existing warehouse visibility scope. The paginated read model reports, per stock dimension, physical on-hand quantity, open FIFO layer remaining quantity, the quantity gap between physical and valued stock, pending posted Goods Receipt quantity, and remaining inventory value in company base currency. Optional warehouse/product filters are supported.

This endpoint is a diagnostic read model, not a posting or auto-correction operation. A quantity gap identifies stock whose valuation is not represented by open FIFO layers (or a layer overage); it does not assert that every gap is an error because pending receipt valuation and legacy opening stock are known transitional states. It does not yet reconcile inventory value to GL, quarantine/damaged buckets, or MWA balances.

Validation: `PurchaseInvoiceApiTest::test_valuation_reconciliation_reports_layer_value_and_pending_quantity` passes (1 test / 10 assertions), verifying resolved layer quantity/value, zero gap and permission scope setup. Full backend regression is pending.
**Frontend integration (2026-12-16):** Replaced the `/inventory/stock-valuation` placeholder with a read-only Stock Valuation page. It calls the valuation reconciliation API, supports warehouse/product ID filters and server pagination, and displays on-hand quantity, valued FIFO quantity, quantity gap, pending GR valuation quantity, valuation method and remaining base-currency value. Access is gated by `inventory.stock.view`; explanatory copy distinguishes pending/legacy valuation gaps from confirmed errors. Frontend production build: `npm run build` passed (283 modules).

### 5.29 Product valuation method API guard (2026-12-16)

The product master API now explicitly validates `valuation_method` on create and update. `fifo` is the only accepted value while the FIFO runtime path is implemented and MWA balance/adjustment semantics remain unresolved. An explicit `mwa` request returns a field validation error rather than silently accepting an unsupported valuation mode or leaving an ambiguous configuration. Existing products retain the migration default `fifo`; this change does not rewrite existing product data.

Validation: `MasterDataApiTest` passes (15 tests / 162 assertions in the focused class run; the command also ran 3 `FinancialMasterDataApiTest` tests, for 18 total). The added regression verifies FIFO create and rejects MWA on both create and update without mutating the persisted method. MWA valuation remains unimplemented; this is a safety guard, not MWA support.


### 5.30 MWA scope and first valuation engine slice (2026-12-16)

**Owner acceptance by instruction to proceed with recommendation:** Moving Weighted Average is scoped per warehouse and product. All stock dimensions (variant, batch and location) for the same product in the same warehouse share one moving-average balance; a different warehouse has a separate balance. This scope is not per branch, batch, location, variant or stock dimension.

Added `inventory_mwa_balances` as a materialized quantity/value/average balance keyed uniquely by warehouse and product, and `inventory_mwa_movements` as immutable, source-linked valuation history with post-movement quantity, value and average snapshots. `MwaValuationService` implements locked receipt averaging and outbound cost planning/recording with four-decimal inventory value and eight-decimal average unit cost. Receipt cost resolution now supports MWA products by updating the warehouse/product balance without creating FIFO layers. Delivery Order issue, manual stock adjustment in/out, Stock Transfer dispatch/receipt and negative Stock Opname variance now select the MWA cost plan when the product method is MWA. Inbound manual adjustments require a source-document reference and explicit base-currency unit cost (section 5.31).

Tests added: weighted average from two receipts (5 @ 10 plus 5 @ 14 gives average 12), outbound 3 @ 12 leaves quantity 7/value 84, exact replay, immutable movement; MWA receipt resolution; manual adjustment in/out; Delivery Order API posting; and Stock Transfer API dispatch/receipt preserving average cost. MWA remains blocked in product master API until full reconciliation, serial policy, positive Stock Opname valuation, and MariaDB concurrency have been integrated and verified. The MWA movement/balance foundation has been tested on the current feature-test database; production MariaDB migration and concurrency remain unverified.


### 5.31 Valued inbound manual adjustment / opening balance (2026-12-16)

**Implemented**
- Manual stock adjustment `in` now requires an explicit `unit_cost_base` (up to eight decimal places) and a non-empty source-document reference. The API does not infer a historical cost. Both values are persisted on the Stock Ledger event; the unit/total cost is calculated using decimal arithmetic and the base-currency value is recorded in the valuation subledger.
- FIFO creates a dedicated cost layer for the adjustment, with no fabricated Goods Receipt or invoice resolution reference. The layer and immutable `adjustment_in` movement are linked to the Stock Ledger event. The valuation schema now permits receipt-resolution and GR-item references to be null for this specifically identified manual adjustment source.
- MWA calls the warehouse/product receipt averaging service, links the immutable MWA movement to the Stock Ledger event, and updates the moving-average balance.
- The inventory adjustment UI now asks for unit cost and source-document reference when direction is `in`; outbound adjustments continue to derive cost from the selected FIFO/MWA valuation engine.
- Existing feature tests for opening/inbound adjustments were updated to provide explicit test evidence references.

**Validation**
- New FIFO inbound test: 1 passed / 8 assertions; new MWA inbound test: 1 passed / 8 assertions.
- Focused inventory/valuation regression after requiring cost and evidence: 28 passed / 266 assertions across InventoryStockApiTest, StockOpnameApiTest, InventoryReconciliationMultipleTransfersTest and PurchaseInvoiceApiTest.
- PHP syntax checks passed for the changed controller, MWA service and migration. `git diff --check` is being rerun after documentation changes.

**Remaining gaps**
- Positive Stock Opname variance is not yet assigned cost; it needs a separately approved evidence and valuation policy rather than silently reusing a current average.
- MWA product activation remains blocked pending MWA Delivery Order/Stock Transfer API end-to-end coverage, full reconciliation and serial policy.
- FIFO/MWA opening balances now have an explicit cost-bearing manual adjustment path, but this is not a complete migration/reconciliation process for all legacy balances. MariaDB migration and concurrency behavior remain unverified in this environment.


### 5.32 MWA Delivery Order and Stock Transfer API integration (2026-12-16)

- Added `DeliveryOrderApiTest::test_delivery_order_post_consumes_mwa_average_and_updates_warehouse_product_balance`: seeds 8 units at base cost 80, posts a 5-unit Delivery Order, and verifies Stock Ledger unit/total cost, MWA outbound movement and remaining warehouse/product balance (1 passed / 9 assertions).
- Added `StockTransferApiTest::test_mwa_transfer_api_preserves_average_cost_between_warehouse_balances`: seeds source MWA balance, dispatches and receives a partial transfer through the HTTP API, and verifies both ledger legs, in-transit allocation settlement, source/destination MWA balances and immutable movements (1 passed / 13 assertions).
- These tests establish SQLite functional API coverage only. MariaDB locking/concurrency remains unverified. MWA product master API remains guarded pending full valuation reconciliation and serial/positive-opname policy.

**Final regression after MWA API coverage (2026-12-16):** Full backend suite: **189 passed / 1,210 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped** by environment guards. The skipped tests mean locking/concurrency and production-database migration behavior are not established. Frontend build was successful before the final source-reference UI addition and is being rerun.


### 5.33 Positive Stock Opname variance valuation policy (2026-12-16)

**Policy implemented**
- Positive physical-count variance represents unrecorded stock; the system does not infer historical cost from the existing warehouse average or fabricate a FIFO receipt cost.
- When the counted quantity exceeds the locked system quantity, the counter must provide an explicit unit cost in company base currency (up to four decimal places, consistent with the monetary line-total calculation) and a source-document/evidence reference. Missing cost/evidence is rejected.
- Evidence is snapshotted on the Stock Opname item at count time and cleared when a recount is requested. Posting re-evaluates variance under locks. If the variance is still positive, it creates a Stock Ledger inbound movement and either a FIFO cost layer or an MWA receipt movement at the documented cost.
- If the system quantity changes so the final variance is positive but the saved count has no valid evidence, posting fails closed; recount is required. Negative variance continues to consume FIFO/MWA valuation at the configured method.

**Validation**
- FIFO positive variance creates a cost layer and immutable layer movement linked to Stock Ledger.
- MWA positive variance updates warehouse/product quantity, value and average, and records an immutable movement linked to Stock Ledger.
- Focused tests: 2 passed / 24 assertions.

### 5.34 MWA valuation reconciliation scope separation (2026-12-16)

- Removed MWA warehouse/product aggregate fields from the per-dimension valuation reconciliation response. Those fields were repeated for every variant/location/batch/serial dimension and could be incorrectly summed multiple times.
- Added read-only `GET /api/v1/inventory/mwa-valuation-scopes`, returning one row per `(warehouse_id, product_id)` with quantity, inventory value and average unit cost; it enforces visible warehouse scope and server-side pagination/filters.
- Stock Valuation UI now displays MWA aggregate balances in a separate table, explicitly distinguishing the scope from the dimension-level FIFO/stock diagnostic table.
- Updated reconciliation test verifies the MWA scope appears once in the separate endpoint and is absent from per-dimension rows.

**Remaining serial/valuation controls**
- MWA continues to aggregate at warehouse/product by approved scope; serial dimensions remain quantity-tracked individually while sharing that aggregate cost basis. Product master activation remains guarded pending additional serial-specific API tests and MariaDB concurrency/migration validation. No change to that guard is made here.


### 5.35 Serial-tracked MWA receipt valuation support (2026-12-16)

- `ReceiptCostResolver` no longer blocks MWA receipt valuation solely because the Goods Receipt item is linked to a serial dimension or serial links. MWA cost is posted to the approved warehouse/product aggregate; serial identity remains recorded on the Goods Receipt/stock dimension.
- FIFO serial receipt resolution remains pending until per-serial source layer allocation is implemented; it is not silently valued or assigned a guessed layer.
- Added regression test for a serial-tracked product whose invoice allocation resolves to the MWA warehouse/product scope (1 passed / 7 assertions).
- MWA Product Master activation remains guarded; this change only extends resolver support for serial-linked MWA receipt allocations.


### 5.36 Purchase Return backend first vertical slice (2026-12-16)

**Implemented**
- Added `purchase_returns` and `purchase_return_items` persistence with posted Goods Receipt source, optional Purchase Invoice reference, currency/price snapshots, quantity, inspection, condition, evidence, disposition, requester, approver, and cost snapshots.
- Added dedicated permissions: `purchasing.returns.view`, `.manage`, `.inspect`, `.approve`, `.post`.
- Added API routes for options, list, create, show, submit, approve, post and cancel under `/api/v1/purchasing/purchase-returns`.
- Draft creation accepts only a posted Goods Receipt and its own lines, snapshots PO unit price/currency and computes creditable amount. Partially consumed goods are rejected. Previously used goods require conditional inspection. Inspector must be a separate authorized user with warehouse access.
- Approval requires a different user from requester and inspector, reserves returnable quantity under Goods Receipt/line locks, and rejects damaged/scrap disposition until a dedicated Stock Disposal authorization path exists.
- Posting is transactional/idempotent and rechecks posted return quantity. It adds physical on-hand stock and routes quarantine quantity to the blocked quarantine bucket. It writes immutable Stock Ledger events. FIFO returns require one traceable original receipt layer and create a linked child layer at the original cost. MWA returns use source Goods Receipt cost-resolution snapshots and update warehouse/product moving-average balance.
- FIFO serial returns fail closed until per-serial layer allocation exists. MWA serial returns use the warehouse/product cost scope.
- Added a functional Purchase Return frontend workspace: select posted GR, choose an eligible inspector from the warehouse-scoped inspector list, capture inspected return lines, submit, approve, post and cancel.

**Validation**
- FIFO Purchase Return post with segregated requester/inspector/approver/poster: 1 passed / 16 assertions.
- Partially consumed and over-return validation: 1 passed / 8 assertions.
- MWA Purchase Return historical-cost integration: 1 passed / 9 assertions.
- Frontend build: 284 modules transformed successfully.

**Explicitly incomplete**
- Supplier Credit Note backend, supplier credit balance, multi-return links, invoice allocation, refunds, AP/GL journals and reversal/counter-doc workflow are not implemented yet.
- Purchase Return draft editing is not implemented.
- Damaged/scrap posting is blocked pending a separate approved Stock Disposal transaction; quarantine release workflow remains separate work.
- FIFO return currently requires exactly one original cost layer per Goods Receipt line. Multiple cost layers are rejected rather than averaged or guessed. FIFO serial return is blocked pending per-serial layer provenance.
- Tax snapshots/corrections, GL posting mappings, financial-period integration, full audit event history and MariaDB concurrency tests remain outstanding.

**Full backend regression after Purchase Return slice:** 196 passed / 1,283 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped.


### 5.37 Supplier Credit Note first vertical slice (2026-12-16)

**Implemented**
- Added `supplier_credit_notes`, `supplier_credit_note_returns`, `supplier_credit_note_allocations`, `supplier_credit_return_reservations`, `supplier_credit_balances`, and immutable `supplier_credit_balance_movements`.
- Added dedicated permissions `purchasing.credit-notes.view/manage/approve/post` and API routes for options, list, detail, create, submit, approve, post and cancel.
- System-generated CN number uses configured `supplier_credit_note` Document Sequence; missing sequence fails closed. No random/fallback document number is generated.
- Return-backed draft CN can reference multiple posted Purchase Returns with per-return amount. Draft creation locks each return and reserves the approved/posted return value; active reservations cap aggregate CN value. Cancellation releases reservations.
- Standalone CN requires reason code, description and evidence. Return-backed CN may include an explicitly reasoned standalone amount. Mixed supplier/currency/branch return references are rejected.
- Invoice allocations are separate AP allocation rows, manual and partial. The API validates supplier/branch/currency and draft aggregate amount; posting locks AP open items, caps each allocation at current outstanding, and never makes AP outstanding negative. Unallocated CN amount becomes Supplier Credit Balance by supplier/currency.
- Posting requires approved CN, distinct requester/approver/poster, an open financial period, configured active `supplier_credit_note` / `posting` Account Posting Mapping with semantic legs `ap_control` (DEBIT), `supplier_credit_balance` (DEBIT), `credit_note_offset` (CREDIT), and a matching AP control account. No account code is hard-coded. Missing/invalid mapping blocks posting before AP mutation.
- Successful posting creates a posted Journal Entry, updates AP open items, updates Supplier Credit Balance and appends immutable balance movement evidence, marks return reservations consumed and publishes an outbox event.
- Frontend workspace supports return-backed/standalone draft, source invoice, explicit AP allocations, submit, approve, post and cancel. AP allocation choices now use actual AP Open Item IDs and outstanding amounts, not Purchase Invoice IDs/grand totals.

**Explicitly incomplete / fail-closed**
- Credit Note is currently restricted to company base currency. Foreign-currency CN posting is blocked until validated FX snapshots and base-currency journal conversion are integrated.
- Tax-bearing invoices and returns linked to tax-bearing invoices are blocked until PPN/PPh source snapshots and correction rules are implemented. No tax rates are inferred.
- The posting mapping must be configured and activated by authorized accounting administration. No default COA accounts or mapping template is invented.
- Approval currently has a single explicit approver plus SoD checks; full DEC-009 hybrid workflow/thresholds/delegation and audit events remain to be integrated.
- Supplier Credit Balance future-invoice application, supplier refund workflow/approval/reconciliation, CN reversal/counter-document, and full CN/AP/GL reconciliation are not implemented. Balance movements are immutable, but application/refund movement types are pending.
- Cross-currency allocation remains disallowed. No automatic allocation is performed.

**Validation**
- Purchase Return + Supplier Credit Note focused suite: 5 passed / 69 assertions (including draft reservation release, no-GL-mapping fail-closed, and successful mapped posting with AP reduction + Supplier Credit Balance + journal).
- Full backend suite: 198 passed / 1,317 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped by environment guards.
- Frontend production build: 285 modules transformed successfully.
- `git diff --check` and PHP syntax checks: passed.


### 5.38 Supplier Credit Balance application and refund API slice (2026-12-16)

**Implemented in backend**
- Added `supplier_credit_balance_applications`: each explicit application references one posted CN, one AP Open Item, amount, generated document number and posted journal. Application reduces Supplier Credit Balance and AP outstanding atomically, with locked rows and exact decimal checks.
- Application requires same supplier, branch and currency; amount cannot exceed either current Supplier Credit Balance or AP outstanding. It posts only with open period and active `supplier_credit_balance` / `application` mapping with DEBIT `supplier_credit_balance` and CREDIT `ap_control` legs matching the invoice AP account.
- Journal source links to the created application record; application and settlement movement are persisted in the same transaction.
- Added `supplier_refunds` with submitted ? approved ? processed lifecycle, evidence/reason, requester/approver/processor separation, selected bank/cash account validation, current balance revalidation at processing, open-period and active mapping requirement (`supplier_refund` / `posting`, DEBIT `supplier_credit_balance`, CREDIT `cash_bank`).
- Added `supplier_credit_settlement_movements` as immutable settlement evidence with source type/id, journal reference, signed amount delta and post-transaction balance.
- Added permissions and idempotent API routes for balance application and refund options/request/approve/process.

**Not yet complete**
- Frontend forms/list/detail for balance application and refund are not implemented. These are API-only in this slice.
- Application/refund posting has syntax and regression validation but no dedicated end-to-end feature tests yet; configure and activate the required semantic mappings and sequences before use.
- Supplier refund processing records an ERP posting after approval; external bank transfer confirmation/reconciliation remains an operational control and is not automated.
- Balance settlement is currently limited to the company base currency and same branch/supplier/currency; cross-currency is not supported.

**Validation after this slice**
- Full backend regression: 198 passed / 1,317 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped by environment guards. This suite does not yet include dedicated assertions for the newly added application/refund endpoints.
- Frontend production build: 285 modules transformed successfully; no frontend application/refund screen added in this slice.


### 5.39 Purchase Return current-state reconciliation (2026-12-16)

**Correction to the historical incomplete list in 5.36:** Purchase Return draft editing is now implemented in `PurchaseReturnController::update`, exposed through `PUT /api/v1/purchasing/purchase-returns/{id}`, and wired to `PurchaseReturnWorkspace.tsx`. Draft editing updates line quantities, disposition, inspection fields and evidence; submitted/approved/posted documents are immutable. Do not reopen this item as unfinished.

**Latest focused verification:** `php artisan test --filter=PurchaseReturnApiTest` — **7 passed / 92 assertions**, SQLite in-memory, exit code 0. Coverage includes FIFO return posting with segregated roles, MWA return cost, over-return/partially-consumed rejection, draft editing and immutability after submit, Supplier Credit Note reservation/cancel, GL-mapping fail-closed behavior and supplier refund list permissions/branch-scoped pagination.

**Current remaining Purchase Return work (not marked complete):**
- Damaged/scrap disposition remains blocked at approval until a dedicated authorized Stock Disposal transaction exists. The UI exposes the disposition choice, but approval fails closed.
- Quarantine stock can be received into the blocked bucket; Quarantine Release workflow is not implemented.
- FIFO return with multiple cost layers per Goods Receipt line is rejected. A deterministic source-layer selection/allocation policy is needed; do not average or guess cost.
- FIFO serial return is rejected until per-serial cost-layer provenance/allocation is available.
- Tax snapshots/corrections, complete Purchase Return GL posting/mapping, financial-period controls, full audit-event history and MariaDB concurrency remain unverified/incomplete.

Purchase Return draft edit: **SELESAI TERBATAS** (API + UI + focused test). Purchase Return end-to-end/accounting acceptance: **PARTIAL**.


### CHG-PUR-022 — Purchase Return UI draft-edit action wiring (2026-12-16)
- Build awal menemukan `startEdit()` sudah tersedia tetapi tidak dipanggil oleh UI (`TS6133`), sehingga pengguna tidak memiliki tombol untuk membuka draft ke mode edit dan TypeScript build gagal.
- Menambahkan tombol **Edit** pada baris Purchase Return berstatus `draft`, menghubungkannya ke `startEdit(row.id)`, serta tombol **Batal Edit** untuk keluar dari mode edit. Label tombol submit berubah menjadi **Simpan Perubahan** ketika mengedit.
- Backend API tidak diubah. Perilaku edit tetap memakai `PUT /api/v1/purchasing/purchase-returns/{id}` dan validasi backend bahwa hanya draft yang dapat diedit.
- Verifikasi: `npm run build` — PASS, TypeScript + Vite, 287 modules transformed, exit code 0. `php -l PurchaseReturnController.php` — PASS. `php artisan test --filter=PurchaseReturnApiTest` — **7 passed / 92 assertions**, SQLite in-memory, exit code 0. Regression gabungan Purchasing — **52 passed / 628 assertions**, SQLite in-memory, exit code 0. `git diff --check` — exit 0; Git masih menampilkan warning line-ending CRLF/LF pada working tree.
- Status: Purchase Return draft editing UI/API **SELESAI TERBATAS**. Purchase Return accounting acceptance dan Purchasing keseluruhan tetap **PARTIAL**.
- Tidak ada migration/schema/database operasional yang diubah. Tidak ada commit/push/merge/branch switch/reset/clean/stash.


### 5.17 Implementation follow-up — Stock Disposal API (CHG-INV-005 / 2026-12-16)

- The owner-approved damaged/scrap disposition now has a limited backend transaction path through Stock Disposal. See `docs/changes/CHG-INV-005-stock-disposal-api-workflow.md`.
- The API reserves only quantities already in `stock_balances.qty_damaged`, requires evidence-bearing inspection and separate requester/inspector/approver/poster, and posts immutable Stock Ledger plus FIFO/MWA valuation evidence.
- This does not close the broader CHG-PUR-010 design gates: condition-aware stock representation, GL account mapping/journal and period validation, reversal, frontend/E2E, MariaDB concurrency, and Quarantine Release remain open. Purchase Return damaged disposition stays blocked pending full acceptance of the separate disposal/accounting path.


### 5.18 Implementation follow-up — Stock Condition Subledger Foundation (CHG-INV-006 / 2026-12-16)

- A normalized condition balance model has been selected and added: `stock_condition_balances` keyed by existing `stock_dimension_id`, with `available`, `quarantine`, and `damaged` condition rows. Immutable source-linked reclassification evidence is stored in `stock_condition_movements`.
- This avoids changing canonical StockDimension identity and disturbing FIFO layer references. The physical total remains `stock_balances.on_hand`; legacy quarantine/damaged fields are transitional mirrors.
- This foundation is not yet cut over. All existing stock writers must update condition balances atomically and reconciliation must prove equality before availability is switched or Quarantine Release is enabled.
- Detail: `docs/changes/CHG-INV-006-stock-condition-subledger-foundation.md`.


### 5.19 Implementation follow-up — Stock Condition Writer Integration (CHG-INV-007 / 2026-12-16)

- The normalized condition subledger is now maintained by every inspected backend physical stock writer: Goods Receipt, Inventory Adjustment, Delivery Order, Stock Transfer dispatch/receipt, Stock Opname variance, Purchase Return and Stock Disposal.
- Physical `on_hand`, condition quantities and legacy quarantine/damaged mirrors update atomically through `StockConditionBalanceService`; condition movement history is immutable and source-linked.
- The application writer matrix is covered by focused SQLite regression (**43 passed / 428 assertions**). This does not prove MariaDB independent-connection locking or populated production upgrade.
- Quarantine Release remains a separate workflow and is not enabled until its reservation/inspection/authorization lifecycle, frontend, populated reconciliation and MariaDB concurrency gates are completed.
- Detail: `docs/changes/CHG-INV-007-stock-condition-writer-integration.md`.
