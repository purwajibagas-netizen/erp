# CHG-ACC-001 — Chart of Accounts foundation

## Scope
Implement the first Finance & Accounting capability that is independent of the unresolved base-currency and valuation decisions: the hierarchical Chart of Accounts (COA) master.

## Implemented
- Additive `chart_of_accounts` migration with unique account code, self-referencing parent FK, account name, account type, normal balance, control-account flag, active flag, timestamps, and lookup indexes.
- Eloquent model with parent/children relationships.
- Protected paginated list, create, and update API under `/api/v1/accounting/chart-of-accounts`.
- Separate `accounting.coa.view` and `accounting.coa.manage` permissions.
- Validation for unique codes and prevention of self-parenting / moving an account below its descendants.
- Feature tests for CRUD, duplicate code, hierarchy cycle, and authorization.

## Deliberate boundaries
- No account-type or normal-balance enum was invented because the source dictionary names these fields but does not define their allowed values.
- No journal posting, automatic accounting mapping, financial statement, or base-currency calculation is included in this change.
- Actor audit FKs are deferred until the required employee identity relation is available; do not map business actor IDs to users.id. This must be addressed as part of the employee/identity integration.
- Frontend COA workspace and browser acceptance remain outstanding.

## Verification
- Automated feature tests are included but have not yet been executed in this environment.
- CI must run against the branch before this feature can be marked verified.
