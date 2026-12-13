# CHG-ERP-009 — COA Standard Baseline and Slice A Implementation Contract

- Date: 2026-12-14
- Status: Proposed implementation baseline, based on user direction to use standard COA
- Related: Master ERP document v1.2; CHG-ERP-004 through CHG-ERP-008
- Scope: Company-wide Chart of Accounts master only. No journal, posting, GL, tax mapping or inventory valuation implementation in this change.

## 1. Accounting basis and important limitation

Use a conventional general-purpose chart structure compatible with accrual accounting and the presentation concepts of Indonesian SAK/PSAK, with classifications aligned to the general IFRS framework.

Accounting standards prescribe recognition, measurement, presentation and disclosure requirements. They do **not** prescribe one universal account-code numbering system or a single mandatory COA catalogue for every entity. Account codes and detailed account names must therefore remain configurable.

This baseline is an ERP starting point, not a claim of statutory certification or a substitute for entity-specific accounting policy review.

## 2. Standard top-level account classes

The COA shall support these five account classes:

| Account class | Conventional normal balance |
|---|---|
| ASSET | DEBIT |
| LIABILITY | CREDIT |
| EQUITY | CREDIT |
| REVENUE | CREDIT |
| EXPENSE | DEBIT |

The account record stores `normal_balance` explicitly. Do not derive it as an immutable rule from account class: contra accounts (for example accumulated depreciation or sales returns) may have the opposite normal balance.

Account class is a controlled enum/value set at the application boundary. Use stable machine values `ASSET`, `LIABILITY`, `EQUITY`, `REVENUE`, `EXPENSE`; display labels are localized separately.

## 3. Account code convention

- Account code is required, unique company-wide, and stored as a string to preserve leading zeros and allow future alphanumeric formats.
- The application shall not enforce a universal numeric length, separator, or statutory code range.
- A hierarchical numeric scheme may be supplied as a starter template in a later, separately approved seed dataset; customers must be able to configure their own codes.
- Account code changes after the account has been referenced by a posted journal must be prohibited or handled through a separately audited controlled operation. For Slice A, prohibit code edits once referenced; do not silently rewrite historical references.

## 4. Hierarchy and posting policy

- `parent_id` is nullable and references another account in the same company-wide COA.
- Parent-child hierarchy must be acyclic; reject self-parenting and ancestor cycles.
- An account with children is a grouping account and must not be selectable for journal lines. This rule must be enforced server-side at journal validation/posting, not merely in the UI.
- Slice A does not implement journal posting; it must expose sufficient account hierarchy data for the later posting service.
- Do not hard-delete accounts. Deactivation preserves historical references.
- Deactivation of an account referenced by a posted journal must not alter historical journals. Whether inactive accounts can be used for backdated corrections/reversals is a later posting-policy decision.

## 5. Control-account designation

Retain `is_control_account` as a boolean designation consistent with the Master ERP schema baseline. It is metadata only in Slice A. No automatic account mapping or restriction is inferred from this flag.

Potential control-account families include cash/bank, inventory, trade receivables, trade payables and tax control accounts. The actual account records, mappings, and allowed posting sources require separate approval and must not be fabricated by the seed process.

## 6. Company and branch scope

- The ERP is single-company, multi-branch, not multi-tenant.
- COA is company-wide; do not add `branch_id` to the account master.
- Branch is a transaction/reporting dimension on journal header/line as specified by the master schema; branch authorization is enforced when journals are implemented.
- This keeps the same account identity consistent across branches and enables consolidated company reporting.

## 7. Slice A data contract

Follow the Master ERP document's COA baseline:
- `id`
- `account_code` (unique)
- `account_name`
- `parent_id` nullable self-FK
- `account_type` (five classes above)
- `normal_balance` (`DEBIT` or `CREDIT`)
- `is_control_account`
- `is_active`

Implementation should add only integrity-supporting columns if required by existing Laravel/MariaDB conventions (timestamps, indexes, foreign-key behavior). Do not add speculative tax, currency, branch, posting, or report-mapping fields to the account master.

## 8. Slice A API and permission boundary

Use the existing API v1, Sanctum, Gate, response envelope and pagination conventions. Proposed operations:
- list/search accounts, including optional parent and active filters;
- show account and its immediate hierarchy;
- create account;
- update account metadata;
- deactivate/reactivate account through an explicit active-state update.

Permission matrix must distinguish at least:
- `accounting.coa.view`
- `accounting.coa.manage`

Posting, reversal, period close/reopen, account mapping and report permissions are out of scope. Permission identifiers are proposed and must be checked against repository conventions before code is merged.

## 9. Acceptance tests for Slice A

- Five valid account classes accepted; unknown class rejected.
- Normal balance accepts only DEBIT/CREDIT; contra-account combinations are permitted.
- Duplicate account code rejected by both validation and database unique constraint.
- Self-parent and ancestor cycle rejected.
- Parent account lookup is company-wide; branch context does not duplicate accounts.
- Inactive account remains retrievable for historical reference; destructive deletion is unavailable.
- View/manage permissions enforced on every API operation.
- Pagination, filtering and response envelope conform to API v1 conventions.
- MariaDB migration and foreign-key behavior verified on the project's supported database version.
- Concurrent duplicate account-code creation cannot create duplicates.

## 10. Explicit exclusions and dependencies

- No default chart/account-code seed until the detailed starter catalogue is approved.
- No journal entry, journal line, posting, reversal, GL, Trial Balance or financial statement implementation.
- No account mapping for Sales, Purchasing, Goods Receipt, Inventory, Tax, AP/AR, Cash/Bank, Payroll or Fixed Assets.
- DEC-002 (base currency), DEC-003 (tax policy/reporting), DEC-001 (inventory costing) and DEC-009 (approval thresholds) remain open where relevant to downstream integration.
- COA master CRUD does not require choosing base currency; monetary journal implementation does.
- No claim that a generic COA alone makes financial statements PSAK-compliant.

## 11. Verification boundary

This document defines a bounded implementation contract. It does not state that application code has been implemented or tested. All code, migration, MariaDB concurrency and API authorization tests must be run and reported in the implementation PR.
