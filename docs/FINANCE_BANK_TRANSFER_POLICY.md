# Proposed Bank Transfer Policy — ERP Single Company

- Change ID: CHG-FIN-020
- Status: PROPOSED — requires business-owner approval before schema, API lifecycle, or posting implementation.
- Scope: Bank Transfer within one legal entity/company.
- Currency baseline: IDR only until the foreign-exchange policy is approved.
- Source baseline: `Dokumen_Induk_ERP_Single_Company_Lengkap_dengan_Diagram_Integrasi_v1_2.docx` and the current Finance implementation on `feature/erp-completion-wave-01`.

## 1. Source requirements versus proposed decisions

The source specification establishes the following relevant design constraints:

- `bank_transfers` is a transfer header with source account, destination account, date, currency, amount, fee and status.
- Critical business-state operations use explicit commands (for example submit, approve, post and reverse), not generic CRUD updates.
- Approval uses versioned workflows and snapshots the approver routing for each request.
- Self-approval is prohibited where required by the Segregation of Duties policy.
- Posted documents are immutable; correction is performed through an authorized reversal/correction flow.
- Journal reversal keeps a traceable relationship between the original and reversal journals.
- Authorization uses granular permissions and organization scope; role membership alone does not grant access to every branch.

The source does **not** specify Bank Transfer approval thresholds, fee expense account mapping, a Bank Transfer journal template, transfer-in-transit accounting, or business duplicate-detection keys. The decisions below are therefore proposals, not existing requirements or approved company policy.

## 2. Proposed policy decisions

### 2.1 Inter-branch transfer

**Proposal: allow transfers between branches within the same legal entity.**

Controls:
- The maker must have permission to manage Bank Transfers and access to both the source-account branch and destination-account branch.
- Backend authorization is authoritative; a client-supplied branch identifier must not override the branch derived from each account.
- Both accounts must be active and use the same currency as the transfer.
- Both accounts must belong to the same company/legal entity. Intercompany transfers are out of scope and require a separate process.
- Preserve source and destination account references so reporting and audit can identify both branch contexts.
- Apply the existing IDR-only boundary until FX policy approval.

This proposal does not mean every user can view or manage every branch's transfer.

### 2.2 Transfer fee

**Proposal: treat the bank fee as a separate expense borne by the source account.**

Illustrative posting for a transfer of IDR 10,000,000 with a fee of IDR 6,500:
- Debit destination bank: IDR 10,000,000.
- Debit configured bank-administration expense: IDR 6,500.
- Credit source bank: IDR 10,006,500.

Controls:
- The fee expense account must be selected through approved, configurable account mapping; do not hardcode a COA code.
- Fee must be non-negative and use the transfer currency.
- Zero fee is valid.
- Keep principal and fee as separate persisted values.
- Require the final fee amount before posting. Draft capture may leave fee unspecified or zero, subject to the eventual API contract.
- If actual bank statement fee differs from the draft estimate, correction must follow the approved pre-post edit or post-post correction policy; never silently overwrite a posted transfer.

The exact COA mapping, tax treatment (if any), and whether fee is charged by source bank or deducted from destination proceeds require Finance owner confirmation.

### 2.3 Approval and segregation of duties

**Proposal: use the configurable, versioned approval workflow; do not hardcode nominal thresholds.**

- Bank Transfer should be submitted for approval before posting when the approved workflow says approval is required.
- Workflow conditions may consider document type, branch, amount, role and other configured conditions, consistent with the source specification.
- A maker must not approve their own transfer where SoD applies. Prefer prohibiting maker self-approval for all Bank Transfers as the safer default, pending owner approval.
- Approval request must retain the workflow version and approver-routing snapshot used at submission.
- Material changes to source account, destination account, transfer date, currency, principal or fee after submission/approval must invalidate approval and return the document to the policy-defined state for resubmission.
- Approver identity, decision, timestamp and comments must be auditable.

**Threshold values and authorized approver roles are intentionally unset.** Management/Finance must approve the matrix before activation. Example monetary bands must not be treated as company policy.

### 2.4 Posting, journal and reversal

**Proposal: keep draft/approval separate from posting; create the accounting effect only through an explicit posting command.**

- Draft, submitted, pending-approval and approved records must not mutate posted cash/bank balances or create a posted journal.
- Posting must be a single database transaction that validates the current state, permission, both accounts, currency, accounting period, configured COA mappings and idempotency; then creates the journal and corresponding cash/bank effects atomically.
- Journal lines must balance in base currency. For the current IDR-only scope, the transfer and fee values are IDR.
- Once posted, the transfer and journal are immutable.
- Reversal must create a traceable reversal journal and an auditable correction event with reason, actor and timestamp. The original journal must remain unchanged.
- Prevent a second posting or reversal from producing duplicate ledger effects.

**Transfer-in-transit proposal:** use a configurable Bank Transfer in Transit control account only where settlement is not confirmed at posting/dispatch time or where the operating process requires explicit in-flight tracking. Clear the in-transit amount when destination receipt/settlement is confirmed. Do not force a transit account for every same-day internal book transfer without confirming the treasury operating model. The source specification explicitly defines in-transit for inventory transfers, but does not define this accounting treatment for bank transfers.

A reversal after funds have actually moved must not be treated as if the external bank movement automatically disappears. The business correction may require a compensating transfer or recovery transaction in addition to the journal reversal. The exact command sequence requires Finance/Treasury approval.

### 2.5 Duplicate prevention

**Proposal: combine request idempotency with business-level duplicate warnings.**

- Retain request idempotency for retry protection. Reusing the same key and payload should not create a second transfer.
- Keep internal transfer number unique.
- An external bank reference is a duplicate-detection signal scoped to the source account, not an unconditional database uniqueness key. A repeated reference must return a duplicate warning and may proceed only through an authorized override with a mandatory reason and append-only audit.
- Detect likely business duplicates using candidate attributes: source account, destination account, transfer date, currency, amount, fee and external bank reference (when present).
- Treat a similarity match as a warning/review by default, not an unconditional unique constraint: two legitimate transfers can share date and amount.
- An authorized override must capture actor, reason, timestamp, candidate transfer IDs and the exact matching criteria. The override permission is separate from ordinary Bank Transfer creation permission.
- A definitive hard-block rule requires approval of the matching window, reference scope, and exception process.

## 3. Proposed lifecycle

`DRAFT -> SUBMITTED -> PENDING_APPROVAL -> APPROVED -> READY_TO_POST -> POSTED`

Alternative outcomes may include `REJECTED`, `REVISION_REQUIRED`, or `CANCELLED` before posting, following the configured workflow.

After posting:

`POSTED -> REVERSED`

The source specification provides these as general document/approval lifecycle patterns. The exact Bank Transfer state machine, allowed transitions and command endpoints must be defined in the implementation contract before coding.

## 4. Decisions required from business owners

The following items block final implementation:

1. Confirm cross-branch transfers are allowed only within the same legal entity.
2. Confirm the source-account fee treatment and select the bank-fee expense COA mapping.
3. Approve the amount thresholds, approver roles, serial/parallel routing, and self-approval rule.
4. Confirm when the transfer is considered posted/settled and whether Bank Transfer in Transit is required for all transfers, only interbank transfers, or selected cases.
5. Approve the journal mapping, posting period behavior, reversal authority and correction process after external funds movement.
6. Approve duplicate-warning matching criteria and override authority; the implementation decision in CHG-FIN-025 uses an audited override rather than a hard unique external-reference constraint.

## 5. Implementation gates

Do not add migrations or activate posting/approval behavior until the decisions above are approved and recorded.

After approval, implement in controlled increments:
1. Approved policy and API/state-machine contract.
2. Schema changes (additive migration only) and configured COA mappings.
3. Backend commands with authorization, row locking, transaction boundaries and idempotency.
4. Journal and cash/bank ledger integration, including reversal and any required in-transit clearing.
5. Duplicate detection and audit trail.
6. Frontend workflow and status-aware actions.
7. Regression and concurrency tests; run only when explicitly authorized.

## 6. Current implementation boundary

The current implementation creates an IDR-only Bank Transfer draft, locks and validates both accounts, checks branch access, enforces unique internal transfer number, and uses the existing idempotency middleware. The Finance UI displays the stored fee.

Bank Transfer submission/approval is implemented through the existing workflow engine. Posting, journal generation, balance movement, transfer-in-transit accounting and reversal remain outstanding. CHG-FIN-025 adds optional external bank reference capture, duplicate warnings and authorized audited overrides; it does not activate posting or settlement.

## 7. Approval record — business owner confirmation

- Decision status: **APPROVED BY USER / PROJECT OWNER**.
- Confirmation recorded: 2026-12-13 (conversation approval).
- Approved policy baseline: all six decisions in sections 2.1–2.5 and the six decision areas in section 4 are accepted as the design baseline, subject to the configurable and conditional rules below.
- Cross-branch transfers: allowed only within the same company/legal entity, subject to access to both branches.
- Transfer fee: borne by source account and posted separately to configurable bank-administration expense mapping.
- Approval thresholds: initial configurable bands are:
  - Up to and including IDR 10,000,000: one authorized Finance Supervisor approver.
  - Above IDR 10,000,000 through IDR 100,000,000: one authorized Finance Manager approver.
  - Above IDR 100,000,000: two distinct approvals, Finance Manager followed by Finance Director.
  - Workflow configuration may impose stricter routing for configured risk conditions. The monetary bands and role assignments are defaults in the approved design, not hardcoded application constants.
  - Maker self-approval is prohibited for Bank Transfer.
- Bank Transfer in Transit: required for transfers whose settlement/receipt is not yet confirmed; direct settlement may be used only where the operating process confirms an immediate internal book transfer. Transit account must be a configured COA mapping.
- Posting and reversal: explicit, idempotent posting; open-period validation; balanced journal; immutable posted source; reversal via a traceable reversing journal. Reversal after actual bank movement must also account for the real-world recovery/compensating movement.
- Duplicate controls (later implementation decision CHG-FIN-025): retain request idempotency and unique internal transfer number; external bank reference is a source-account-scoped warning signal and may repeat only through the explicit authorized override path with reason and audit. Similarity is not an unconditional unique constraint.
- FX remains excluded: IDR-only remains in force until the separate FX policy is approved.

## 8. Technical implementation constraints discovered during schema audit

Existing foundations:
- `workflow_definitions`, `workflow_versions`, `workflow_steps`, `approval_requests`, `approval_request_steps`, and append-only `approval_actions` already exist. Approval requests retain workflow version and document hash; request steps retain resolved approver assignments.
- `chart_of_accounts`, `journal_entries`, `journal_lines`, `journal_source_links`, and `journal_reversals` already exist. Journal source links have a uniqueness constraint; original journal reversal is unique.
- `cash_bank_accounts` already links each account to a branch (nullable) and a GL account.
- `bank_transfers` currently contains transfer number, source/destination account, date, currency, amount, fee, status and timestamps. It does not yet contain external bank reference, approval linkage, settlement timestamps/status, posting journal reference, reversal reference, or configured fee/transit mapping.

Important integration gap:
- `approval_requests.branch_id` is currently required and singular. Approved cross-branch Bank Transfer needs authorization and approval scope to include both source and destination branches. Do not silently treat source branch as the only scope. Design an additive scope extension or an explicit multi-branch approval context before connecting Bank Transfer to the existing approval engine.
- Workflow steps support amount bands, role/user approvers, branch and currency filters. The approved monetary bands can therefore be configuration, but exact branch matching semantics for two-branch transfers must be designed and tested.
- Existing cash/bank account `gl_account_id` provides the bank GL mapping. No approved fee-expense or transfer-in-transit mapping is established by the inspected schema; these must be configured and validated before posting is enabled.
- Journal tables support source traceability and reversal linkage, but the Bank Transfer-to-journal command, bank ledger effects, settlement state transitions, and reversal orchestration do not yet exist.
- The current Bank Transfer schema has no external bank reference. Its uniqueness scope is approved as source-account scoped; implementation must add a nullable reference and an appropriate scoped unique constraint only after confirming database handling of nullable unique values for the project's supported database engines.
- Duplicate warning logic is not a hard unique constraint over date/amount/account combinations. It must run under a defined query scope and require an audited override.

Implementation gate:
- First implement additive schema and approval-scope integration, plus configurable account mappings and explicit lifecycle contract.
- Then implement submission/approval, posting/settlement, reversal, and duplicate warning in separate reviewable increments.
- Do not expose posting until all required COA mappings and workflow configuration are present and valid.

## 9. Technical implementation audit — CHG-FIN-022

Source inspection of the current branch confirms the following implementation constraints:

### 9.1 Database and migration compatibility
- The master architecture and Development Registry identify MariaDB 10.11 as the target database; the backend example environment defaults to SQLite for local development.
- Laravel database configuration also defines MySQL, MariaDB, PostgreSQL and SQL Server connections. Their presence in configuration is not evidence that the Bank Transfer migrations have been validated on all four engines.
- CHG-FIN-025 removes the external-reference unique index through an additive migration. The migration still requires execution/verification against the MariaDB 10.11 target; do not infer compatibility from configuration alone.

### 9.2 Existing workflow contract
- `WorkflowController::submit` currently accepts one required `branch_id`, validates access to that branch, filters workflow steps against that single branch, and resolves role approvers within that branch context.
- Approval requests snapshot the selected workflow version and resolved approver users. Approval decisions are handled through the existing workflow request/step/action model.
- Consequently, simply submitting a Bank Transfer with its source branch would omit destination-branch scope. The approved policy requires both account branches to be authorized and represented in the approval context.
- The existing workflow resolver must be extended through a backward-compatible, explicit multi-branch context. Do not modify existing Sales/Purchase Order submission semantics as an incidental side effect.

### 9.3 Existing journal posting contract
- `JournalPostingService::post` locks a draft journal, checks the linked financial period is open and contains the journal date, validates at least two lines, checks active accounts, compares base-currency debit/credit totals, and changes the journal to posted.
- `JournalPostingService::reverse` creates and posts a reversing journal and records the original/reversal relationship. It requires the original period to remain open.
- The service does not create Bank Transfer journals, cash/bank transaction rows, settlement events, or transfer-in-transit clearing. Bank Transfer integration must create a complete draft journal and all source-ledger records atomically before invoking the existing posting service in the same transaction.
- The current posting service's period and reversal rules must be treated as the existing contract. Do not bypass them or mutate posted journals/transfers.

### 9.4 Authorization and role configuration
- User branch access is exposed through `canAccessBranch`; Finance transfer creation already checks both account branches.
- Existing permission seeding includes generic Finance cash/bank management and generic workflow submit/decide permissions. No Bank Transfer-specific submit, approve, post, settle or reverse permission codes were found in the inspected permission seeder.
- The inspected seeder defines permission codes, not the existence or assignment of Finance Supervisor, Finance Manager or Finance Director roles. Those role records and assignments must be provisioned/configured explicitly; role names must not be assumed to exist.
- Bank Transfer maker/approver separation must be enforced by the approval command, not merely by hiding UI controls.

### 9.5 Implementation sequence
1. Define an additive multi-branch approval context that preserves the existing required `approval_requests.branch_id` contract and verifies access to both account branches.
2. Add Bank Transfer lifecycle persistence and configurable fee/transit COA mappings with FK, model, API-consumer and migration compatibility review.
3. Integrate approval submission and decisions through the existing workflow engine without changing existing order workflows.
4. Implement duplicate warnings and audited overrides.
5. Implement explicit posting, settlement/in-transit clearing and reversal as separate transactional commands.
6. Add frontend actions only after backend contracts and permissions are established.

No application schema or runtime behavior was changed by this audit. Tests, builds, runtime checks and GitHub Actions were not executed.

## 10. Additive lifecycle schema foundation — CHG-FIN-023

The following additive schema foundation has been added; it does not activate a Bank Transfer lifecycle or posting endpoint:

- `approval_request_branch_scopes` stores multiple branch scopes for one approval request while preserving the existing required `approval_requests.branch_id` field as the primary branch context.
- `bank_transfers` now has nullable references to its approval request, posting journal and reversal journal; an optional external bank reference; and posting, settlement-confirmation and reversal audit fields.
- The original `bank_transfer_external_reference_unique` index is removed by a later additive migration. Repeated external references within the same source account are permitted at the database layer so the API can warn and support an audited override. Internal `transfer_no` remains unique.
- `bank_transfer_account_mappings` stores configurable Chart of Accounts references by mapping key. No account code or mapping row is seeded or assumed. The implementation must configure and validate the fee expense and transfer-in-transit mappings before posting can be enabled.
- Eloquent models expose the new lifecycle and branch-scope relationships.

**Not implemented in this increment:** mapping administration API; journal generation; cash/bank ledger movement; settlement/transit clearing; posting/reversal commands; frontend lifecycle controls.

The schema test file was added but not executed. No migration was run against SQLite or MariaDB. Compatibility with the deployment engine and actual foreign-key/index behavior remains unverified.

## 11. Multi-branch workflow integration — CHG-FIN-024

The existing workflow submission and decision engine now supports Bank Transfer as a source-backed approval document:

- Submission locks the Bank Transfer row and both cash/bank account rows in ascending account-ID order. Both accounts must exist, be active, have the same currency, and be assigned to a branch. The source account branch remains the primary `approval_requests.branch_id`; source and destination branch IDs are persisted in `approval_request_branch_scopes`.
- The submitter must have access to both branches. The submitted amount and currency must match the locked Bank Transfer record; client-supplied document hashes are not accepted as the source of truth for Bank Transfer.
- Published workflow steps retain their version snapshot. Branch-specific steps are filtered against the transfer's branch scope, amount and currency. Resolved approvers must have access to every branch in the scope (or be super administrators); resolved user IDs are snapshotted in approval request steps.
- Maker self-approval is filtered during resolution and explicitly rejected during decisions. Decision handling rechecks the approver's access to every scoped branch and validates the current Bank Transfer snapshot hash before recording the decision.
- Bank Transfer status follows the existing workflow outcomes: `pending_approval`, `approved`, `rejected`, `revision_required`, or `approval_invalidated`. The workflow continues to use the existing append-only approval action and transactional outbox mechanisms.
- Existing Sales Order, Purchase Order and generic one-branch workflow submissions retain their single-branch resolution behavior; all newly submitted requests also persist their branch in the scope table for decision-time authorization.

**API contract:** use the existing `POST /api/v1/workflow/approval-requests` endpoint with `document_type=bank_transfer`, the Bank Transfer ID as `document_id`, source account branch as `branch_id`, and the transfer amount/currency. No separate approval endpoint was introduced.

**Not included:** posting/journal generation, cash/bank ledger movements, settlement/transit clearing, reversal commands, Bank Transfer-specific permission codes, role provisioning or frontend actions. The existing generic `workflow.requests.submit` and `workflow.requests.decide` permissions remain the authorization contract.

Regression tests were added for successful two-branch approval, submitter access denial for the destination branch, and approver resolution denial when the approver lacks destination-branch access. Tests were not executed.


## 12. Duplicate detection and audited override — CHG-FIN-025

The approved implementation uses **warning plus authorized override**, not a hard unique constraint on external bank references:

- The unique index on `(from_account_id, external_bank_reference)` is removed through a new additive migration. The earlier migration is retained unchanged for databases that have already applied it.
- Duplicate candidates are selected within the source account when either the external bank reference matches or the complete transfer signature matches (destination account, transfer date, currency, principal amount and fee amount).
- Without override, the API returns HTTP 409 with code `BANK_TRANSFER_POTENTIAL_DUPLICATE` and candidate transfer IDs/numbers plus matched criteria. It does not create a transfer.
- Override requires `finance.bank-transfers.duplicate.override` and a non-empty reason (maximum 500 characters). A successful override creates the draft transfer and an audit row in the same database transaction.
- Audit records contain the new transfer, actor, candidate transfer IDs, matching criteria, reason and timestamp. The Eloquent audit model rejects ordinary update/delete operations; database administrators remain outside this application-level immutability boundary.
- Source and destination account rows are locked in ascending ID order before duplicate lookup and creation. This serializes competing transfer creation attempts that share the same source account on transactional databases honoring row locks.
- The request remains protected by the existing idempotency middleware. A corrected retry after a 409 must use the same key only if the middleware has released the failed request claim; changing payload while a successful response is cached remains a 409 conflict. Prefer a fresh key for the override submission.
- Internal transfer number remains unique. External bank reference is not unique and is instead a warning signal.

Regression tests were added for duplicate warning, authorized override/audit, permission denial and repeated external references at schema level. Tests and migrations were not executed; MariaDB 10.11 concurrency and migration behavior remain unverified. No build/runtime checks or GitHub Actions were run.


## 13. Posting integration audit — CHG-FIN-026

Source inspection of the current branch confirms the following reusable accounting contracts and remaining gates:

### Reusable accounting behavior
- `JournalPostingService::post` locks the journal header and lines, requires draft status, checks that the journal date belongs to an open financial period, requires at least two lines, validates active COA accounts, and requires debit/credit totals to balance in base currency before setting the journal to posted.
- `JournalPostingService::reverse` locks the original posted journal, prevents a second reversal, requires the original period to remain open, creates the reversing journal, posts it through the same service, and records a `journal_reversals` relation.
- `journal_entries` has a unique `journal_no`, a required period, optional branch/currency, source type/id, and posted timestamp. `journal_lines` stores foreign and base debit/credit amounts. `journal_source_links` has a source-role uniqueness constraint.
- The existing Bank Transfer schema already has nullable `journal_entry_id` and `reversal_journal_entry_id`; `BankTransferAccountMapping` and `bank_transfer_account_mappings` provide a generic configurable COA mapping table.

### Blocking gaps before enabling a posting command
- No journal-number generator/sequence contract was found in the inspected code. `SerialNumber` is for product serials, not journal numbering. The journal number format, scope, reset policy and concurrency-safe allocation must not be invented.
- No Bank Transfer mapping keys or mapping rows are seeded/approved in the inspected implementation. At minimum, fee expense and transfer-in-transit mappings need stable keys and active-account validation. The bank GL accounts themselves come from each `CashBankAccount.gl_account_id`.
- The approved accounting treatment is conditional: if settlement/receipt is confirmed, direct settlement may debit the destination bank; if not confirmed, posting must use the configured transit account and later clear it on settlement. The current schema has `settlement_confirmed_at/by` but no settlement journal reference, so a separate settlement journal linkage is needed to keep the second accounting event traceable and idempotent.
- The existing `JournalPostingService` posts journals, but it does not create Bank Transfer journals, source links, cash/bank transactions, or settlement events. The current generic `cash_bank_transactions` table has a journal reference but no Bank Transfer-specific uniqueness/role constraint.
- The `journal_source_links` table exists, but no corresponding `JournalSourceLink` Eloquent model was found in the repository tree. The integration can use the query builder or introduce the model; it must preserve the table's source-role uniqueness.
- Existing journal posting permission is `accounting.journals.post`; a Bank Transfer-specific post/settlement permission contract and provisioning are not yet present. Do not silently reuse broad journal permission for a treasury command without an explicit authorization decision.

### CHG-FIN-026 implementation gate
Do not expose posting or settlement endpoints until the journal numbering policy and the Bank Transfer mapping-key contract are recorded, a settlement journal reference is added additively, and explicit Bank Transfer posting/settlement permissions are defined. Implementation must create the journal, source link, cash/bank ledger records, and Bank Transfer lifecycle update in one transaction, then invoke/reuse `JournalPostingService::post` without trusting client-supplied journal lines or COA IDs. Reversal must remain a separate authorized command and must not imply recovery of funds already moved externally.

This increment is an implementation audit only. No application behavior or schema is changed. No tests, migrations, build/runtime checks or GitHub Actions were run.
