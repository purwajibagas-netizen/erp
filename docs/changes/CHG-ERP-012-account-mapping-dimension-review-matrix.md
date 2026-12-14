# CHG-ERP-012 — Account Mapping Dimension Review Matrix (Proposal)

- Date: 2026-12-14
- Status: Discussion proposal only; no mapping dimensions or precedence approved
- Related: CHG-ERP-010, CHG-ERP-011
- Scope: Organize owner decisions needed before physical mapping schema and resolver implementation.

## 1. Decision boundary

This document is a review aid, not an accounting policy decision. The owner-approved fail-closed rule in CHG-ERP-011 remains in force. This matrix does not approve account targets, debit/credit pairs, mapping rows, dimensions, precedence, or automatic posting.

The stable logical mapping identity remains source event type/version plus accounting effect/purpose. The dimensions below are candidate context attributes that may or may not participate in rule matching. A source attribute being available does not make it a mapping dimension.

## 2. Candidate dimension catalogue

| Candidate dimension | Potential purpose | Candidate applicability | Main risk / question |
|---|---|---|---|
| Branch | Separate accounting treatment only where company policy requires branch-specific accounts or reporting. | Potentially broad; must be decided event by event. | Does branch affect account selection, or is it only journal/reporting metadata? |
| Warehouse | Distinguish inventory location/account treatment where policy requires it. | Goods Receipt, Purchase Return, Sales/fulfilment effects, stock adjustment. | Is inventory accounted for by warehouse, or is warehouse only operational provenance? |
| Product category / inventory class | Distinguish inventory, expense, revenue or cost treatment by approved product classification. | Goods Receipt, Purchase Invoice allocation, Purchase Return, Sales Invoice/COGS, Sales Return, stock adjustment. | Which authoritative category snapshot applies, and how are category changes handled historically? |
| Tax treatment / tax code | Select tax-related legs according to approved tax classification. | Purchase Invoice, Purchase Return, Sales Invoice, Sales Return; only where tax applies. | Tax policy, tax point, recoverability, tax reporting and effective tax-code version are unresolved (DEC-003). |
| Partner class | Distinguish supplier/customer control or settlement treatment only if policy explicitly requires it. | Purchase Invoice, Supplier Payment, Purchase Return, Sales Invoice, Customer Receipt, Sales Return. | Is a single AP/AR control account required, or are multiple classes permitted? Avoid partner-specific mapping without explicit policy. |
| Currency | Support distinct accounting treatment only if multi-currency policy requires it. | Potentially all monetary events. | Base currency, exchange-rate source/date, precision and realized/unrealized FX treatment are unresolved (DEC-002). |
| Transaction purpose / effect | Distinguish separate accounting effects from one source document. | All candidate event families. | This is part of the required event/effect identity, not an optional convenience dimension. |
| Inter-branch / ownership context | Distinguish inter-branch or internal ownership treatment if such transactions are supported. | Potentially inventory transfers and branch-specific adjustments. | The source documents do not establish inter-branch accounting policy; do not implement without owner confirmation. |

## 3. Event-by-event review matrix

The events below are candidate event families already listed in CHG-ERP-010. They are not authorization to post them. "Candidate" means the attribute may be evaluated during policy design; it is not a default matching key.

| Source event | Required identity | Candidate dimensions to review | Do not infer |
|---|---|---|---|
| Goods Receipt | Event type/version + receipt accounting effect | Branch; warehouse; product/inventory class; currency only if monetary valuation contract requires it | Whether receipt itself recognizes inventory/AP/accrual; valuation basis; account pairs; ownership/incoterms |
| Purchase Invoice | Event type/version + invoice accounting effect(s) | Branch; tax treatment; product/inventory or expense class; partner class; currency | Tax rates/recoverability; invoice vs receipt accrual clearing; price variance; landed cost; 3-way match tolerance |
| Supplier Payment | Event type/version + payment/settlement effect | Branch; partner class; currency; bank/cash account context as explicit source data | Payment method/account selection; FX; withholding; settlement discount; bank reconciliation treatment |
| Purchase Return | Event type/version + return/credit effect(s) | Branch; warehouse; product/inventory class; tax treatment; partner class; currency | Whether return reverses original valuation/tax or uses current valuation; supplier credit/refund policy; restock disposition |
| Sales Invoice | Event type/version + invoice revenue/tax effect(s) and separately identified COGS/inventory effect if approved | Branch; tax treatment; product/revenue class; partner class; currency | Revenue recognition trigger; tax treatment; COGS timing; discount allocation; account pairs |
| Customer Receipt | Event type/version + receipt/allocation effect | Branch; partner class; currency; bank/cash account context as explicit source data | Unapplied cash treatment; overpayment/refund; FX; receipt allocation policy |
| Sales Return | Event type/version + return/credit effect(s), with inventory disposition effect separately identified if applicable | Branch; warehouse; product/inventory class; tax treatment; partner class; currency | Refund vs credit note; restock/write-off disposition; original-cost restoration; tax correction |
| Stock Adjustment | Event type/version + adjustment reason/effect | Branch; warehouse; product/inventory class; adjustment reason; currency only if amount contract requires it | Gain/loss accounts; valuation method; approval threshold; count variance policy; write-off treatment |

## 4. Proposed conservative baseline for owner review

The following is a recommendation, not an approved decision:

1. Keep source event type/version and accounting effect/purpose as the mandatory mapping identity.
2. Do not make branch or warehouse universally mandatory mapping dimensions. Carry them as source provenance; enable matching only for event/effect combinations where the owner confirms account selection depends on them.
3. Consider tax treatment only for tax-bearing event effects, after DEC-003 and the source tax contract are approved.
4. Consider product/inventory class only for effects whose account selection genuinely varies by classification, after category governance and historical snapshot semantics are defined.
5. Keep partner identity out of the mapping key by default. If partner class is needed, approve a finite controlled classification; do not create per-supplier/per-customer mapping behavior implicitly.
6. Treat currency as accounting input/provenance until DEC-002 establishes the multi-currency policy. Do not use currency as a mapping dimension merely because a source document has a currency field.
7. Require exactly one resolved rule per required leg after an owner-approved precedence policy. Missing, inactive, out-of-date, ineligible or ambiguous resolution remains fail-closed. No implicit fallback.

## 5. Precedence and overlap — decisions still required

No precedence is approved by this proposal. Before implementation, the owner must decide:

- Whether exact dimension matches outrank generalized rules.
- Whether omitted dimension values mean wildcard, not-applicable, or invalid configuration.
- Whether numeric priority is allowed; who can set it; and how equal-priority matches fail.
- Whether overlapping effective periods are prohibited for equivalent match keys at activation time.
- Whether future-dated versions can be scheduled and whether backdating is prohibited or requires elevated approval.
- Whether changing a dimension value requires a new mapping version.
- How resolver behavior remains deterministic across MariaDB query plans and concurrent activation.

Recommended safety invariant: never use database row order, insertion order, or an undocumented "first match" as precedence. If more than one rule remains valid after the formally approved precedence algorithm, abort with an ambiguity error.

## 6. Owner decision checklist

For each event/effect, record one of: **Required**, **Optional matching dimension**, **Provenance only**, or **Not applicable**.

| Decision item | Owner response |
|---|---|
| Goods Receipt dimensions | Pending |
| Purchase Invoice dimensions | Pending |
| Supplier Payment dimensions | Pending |
| Purchase Return dimensions | Pending |
| Sales Invoice dimensions | Pending |
| Customer Receipt dimensions | Pending |
| Sales Return dimensions | Pending |
| Stock Adjustment dimensions | Pending |
| General precedence algorithm | Pending |
| Effective-date overlap and activation | Pending |
| Maker-checker and emergency changes | Pending |

## 7. Dependencies and implementation gates

- DEC-001: inventory costing method affects inventory and COGS source-effect amount contracts.
- DEC-002: base currency, currency precision, exchange-rate source/date and rounding affect monetary mapping/posting contracts.
- DEC-003: tax policy and tax code semantics affect tax-bearing event effects.
- DEC-004: 3-way match and invoice/receipt variance handling affect Purchase Invoice recognition effects.
- DEC-009: approval thresholds and officers affect mapping activation and operational posting authorization.
- Source-event contracts must define lifecycle state, recognition date, immutable event identity, amount basis, reversal behavior and branch/warehouse context before a resolver can safely consume them.
- CHG-ERP-011 fail-closed behavior and centralized posting boundary remain mandatory.

## 8. Explicit non-goals and verification boundary

- No mapping dimensions or precedence are approved.
- No debit/credit account pairs, mapping catalogue, seed data, migration, model, API, resolver, UI or automatic posting is introduced.
- No source-event amount, tax, inventory valuation, exchange-rate or recognition calculation is specified.
- This change is documentation-only. No application tests, CI, migration execution, browser UAT or production verification is claimed.
