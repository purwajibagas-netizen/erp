# CHG-ACC-003 — General Ledger read API foundation

## Scope
- Add a read-only account ledger endpoint based on posted journal lines.
- Return opening debit/credit totals before the requested start date, period debit/credit totals, net movement, and paginated journal line detail.
- Restrict results to branch access and require a dedicated accounting.ledger.view permission.

## Contract
- GET /api/v1/accounting/general-ledger
- Required: account_id.
- Optional paired filters: date_from and date_to; optional branch_id; per_page 1–100.
- Only journal_entries.status = posted contributes to ledger totals or detail.
- Amounts use base debit/credit stored on journal lines. No currency conversion or account-normal-balance presentation is inferred.

## Boundaries
- This is a read model over posted journals, not an independent ledger posting store.
- No trial balance, financial statements, period close, opening journal, or FX revaluation is included.
- Tests are added but not run, per project instruction. MariaDB and browser verification remain pending.
