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
- If an external bank reference is captured, define a uniqueness scope and enforce it only after that scope is approved.
- Detect likely business duplicates using candidate attributes: source account, destination account, transfer date, currency, amount, fee and external bank reference (when present).
- Treat a similarity match as a warning/review by default, not an unconditional unique constraint: two legitimate transfers can share date and amount.
- Any authorized override should capture actor, reason and timestamp.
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
6. Approve external bank-reference uniqueness scope and duplicate-warning matching window/override authority.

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

It does not yet implement Bank Transfer submission/approval, posting, journal generation, balance movement, transfer-in-transit accounting, reversal, external bank reference, or business duplicate detection. Do not infer these capabilities from the draft header.
