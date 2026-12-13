# CHG-ERP-002 — Integrated Finance & Operations Roadmap Revision

- Date: 2026-12-14
- Type: Documentation / delivery-sequence revision
- Approval: Project owner approved the revised sequence in the project conversation on 2026-12-14.
- Scope: docs/MASTER_EXECUTION_PLAN.md, docs/DEVELOPMENT_REGISTRY.md, docs/CHANGELOG.md

## Context

The prior roadmap prioritized Inventory and Purchasing/Sales acceptance before the Finance & Accounting scope audit. That sequence risks treating inventory and commercial transactions as isolated capabilities even though purchasing, receiving, returns, sales, supplier settlement and customer receipts all affect financial balances and accounting records.

## Approved sequence

1. Verify platform prerequisites (Core & Organization, Identity/Authorization, Master Data and Shared Services) to the extent required by the first vertical slice.
2. Establish Finance & Accounting foundations: Chart of Accounts, fiscal-period controls, journal model and centralized balanced posting boundary, source-document traceability, audit/reversal controls, idempotency/outbox, Cash & Bank, AP/AR foundations and reconciliation design.
3. Purchasing: requisition/approval, sourcing/quotation where applicable, PO, receiving hand-off, supplier invoice/matching, AP and supplier payment/allocation.
4. Receiving & Inventory: Goods Receipt, stock ledger/balance/availability, tracking dimensions and warehouse operations, with accounting receipt treatment.
5. Purchase Return: physical stock return and supplier financial settlement/credit/refund integration.
6. Sales: order, reservation, fulfillment/delivery, invoice, AR, revenue/tax and inventory/HPP posting where valuation is approved.
7. Customer receipts and payment allocation, including partial/full payment and reconciliation.
8. Sales Return: return authorization, item disposition, stock movement and customer credit/refund/AR and accounting adjustments.
9. Inventory controls: Stock Opname, variance approval/posting, adjustments and reconciliations.
10. Financial close and reporting, followed by remaining ERP domains according to their dependencies.

## Mandatory design constraints

- Finance foundation precedes dependent operational delivery, but accounting integration is implemented incrementally in each vertical slice.
- Purchase Order, Goods Receipt, supplier invoice and supplier payment are distinct events. Sales Order, delivery, Sales Invoice and customer receipt are also distinct events.
- Centralize journal posting; enforce balanced entries, source references, accounting-period controls, idempotency, auditability and controlled reversal/correction.
- Model partial payments and explicit invoice allocations.
- A return is not complete with stock movement alone; it must reconcile the supplier/customer financial settlement and relevant tax/accounting impact.
- Reconcile AP/AR subledgers and inventory valuation to their GL control accounts; reconcile cash/bank to receipts, payments and bank activity.
- Preserve unresolved DEC-001..DEC-010. This change does not decide valuation, currency, tax, matching tolerance, depreciation, payroll, attendance, notification provider, approval thresholds or retention policy.
- Do not infer missing return lifecycles, posting accounts, tax rates, refund rules or tolerances. Obtain an approved business decision where source requirements are incomplete.

## Immediate next action

Audit the actual Finance & Accounting implementation against the Master ERP source and repository: schema/migrations, models, APIs, routes, permissions, posting services, journal/GL, AP/AR, cash/bank, tests and integration coverage. Record implemented/partial/missing evidence and dependencies before designing new schema or coding. Keep Stock Opname implementation paused until its lifecycle, movement cut-off, recount/approval and variance-posting rules are approved.

## Verification boundary

This change updates planning and traceability documentation only. It does not change application code, database schema, API contracts, permissions or runtime behavior. No application tests, CI, browser UAT or production checks are claimed.
