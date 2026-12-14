# Tax Engine — AP Foundation

## Status

This branch introduces the first configurable tax-master-data slice for the AP roadmap. It does **not** yet calculate taxes on Purchase Invoice, post AP journals, calculate withholding at payment, or generate tax returns.

## Design constraints

- Tax identity and category are data, not hard-coded statutory rates.
- Rates are effective-dated. A tax code may have multiple non-overlapping rate periods.
- Tax configuration changes must not rewrite historical transaction tax snapshots.
- PPN input-tax recoverability is explicit (`recoverable`, `non_recoverable`, `not_applicable`); the system must not infer recoverability from a tax rate.
- Withholding taxes are represented as a separate tax type and can be scoped to `payment`; they must not silently reduce AP at invoice entry.
- Tax configuration is permission-gated (`accounting.taxes.view`, `accounting.taxes.manage`).
- Decimal amounts use four places and rates use six places, consistent with the existing ERP amount model.

## Current API

Under authenticated `/api/v1/accounting`:

- `GET /tax/types`
- `POST /tax/types`
- `GET /tax/codes`
- `POST /tax/codes`
- `GET /tax/codes/{taxCode}/rates`
- `POST /tax/codes/{taxCode}/rates`
- `POST /tax/codes/{taxCode}/preview` — resolves the effective rate for a transaction date and previews a purchase-line percentage calculation.

Tax rates are append-only through this API. Overlapping effective periods are rejected. Correcting a published rate should be handled by a future audited amendment/supersession workflow rather than silently editing history.

## Data model

- `tax_types`: e.g. VAT and withholding families; the table does not seed statutory rates.
- `tax_codes`: calculation/application/recoverability configuration and validity.
- `tax_rates`: effective-dated percentage values with a source reference.
- `purchase_invoice_item_taxes`: transaction-level tax snapshot schema. The snapshot stores code/name/type/rate/base/amount and calculation metadata independently of future master-data changes.

## Calculation preview semantics

- Exclusive price: tax is calculated from the supplied pre-tax base; gross is base plus tax.
- Inclusive price: tax is extracted from the supplied gross amount; taxable base is gross minus tax.
- Amounts use four decimal places, rates use six decimal places, and rounding is half-up to four places.
- Missing/inactive Tax Code or missing effective rate is a validation error; the engine does not silently treat missing configuration as a zero rate.
- Preview is currently limited to percentage tax codes with `purchase_line` scope. It does not persist a transaction snapshot.

## Required next implementation slices

1. Tax calculation service using decimal-safe arithmetic; support exclusive and inclusive pricing, line/document scopes, and explicit rounding policy.
2. Purchase Invoice integration: select applicable purchase-line tax codes, calculate totals, persist immutable item tax snapshots, and include taxes in approval source hash.
3. Supplier tax profile and transaction classification to determine withholding applicability; do not infer tax treatment from supplier name or generic supplier category.
4. Payment-time withholding calculation and tax payable settlement records.
5. Tax-to-COA mapping and AP posting engine, including recoverable/non-recoverable input VAT treatment.
6. Feature tests for rate boundaries, overlap, inclusive/exclusive calculations, snapshot immutability, approval invalidation, withholding timing, and balanced posting.
7. Frontend tax configuration and Purchase Invoice tax breakdown workspace.

## Policy and compliance boundary

This foundation intentionally contains no default Indonesian statutory percentages. Tax rates, tax objects, exemptions, tax base rules, document requirements, and withholding triggers must be maintained from approved, current tax guidance and company tax policy. `source_reference` is intended to record the legal or internal policy reference for each rate.

Do not enable AP posting merely because a tax code exists. AP posting remains blocked until amount resolution, account mapping, currency conversion/rounding, financial-period locking, approval, idempotency, and reversal contracts are implemented and tested.