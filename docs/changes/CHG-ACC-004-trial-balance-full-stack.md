# CHG-ACC-004 — Trial Balance full-stack foundation

## Scope
- Add an as-of Trial Balance report aggregated by chart-of-account from posted journal lines.
- Include active accounts by default, optional inactive account inclusion, optional branch scope, account-level debit/credit/net debit and grand debit/credit/difference.
- Add a dedicated permission and a frontend report panel in Accounting workspace.

## Calculation contract
- Cutoff is inclusive: posted journals with journal_date <= as_of.
- Draft and other non-posted journal entries are excluded.
- Values use persisted base_debit/base_credit. No FX conversion, retained earnings closing, normal-balance sign presentation, or account classification mapping is inferred.
- Zero-activity active accounts remain visible.

## Boundaries
- This is a trial-balance listing, not statutory financial statements or period close.
- The difference is reported, not auto-corrected.
- Tests are prepared but not run per project instruction; database/runtime and browser verification remain pending.
