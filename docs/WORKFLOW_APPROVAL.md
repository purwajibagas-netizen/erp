# Workflow & Approval — Initial Backend Contract

## Requirement baseline

This implementation follows section 11 of the ERP Master Document:

- Workflow definition identifies the document type and workflow code.
- Workflow versions preserve the rules used by an approval request.
- Workflow steps define order, approver type, role/user, amount threshold, branch scope and conditions.
- Approval request steps snapshot the resolved approver routing at submission.
- Approval actions record actor, timestamp, comment and decision.
- Supported decisions are approve, reject and request changes.
- Published workflow versions and their steps are immutable through the Eloquent application models. Changes require a new version.
- Self-approval is blocked when the selected workflow version has `prevent_self_approval=true`.
- Workflow requests transition through explicit command endpoints; no generic status update endpoint is exposed.

## Current API

All routes require Sanctum authentication.

| Method | Endpoint | Permission | Purpose |
|---|---|---|---|
| GET | `/api/v1/workflow/definitions` | `workflow.definitions.view` | List definitions and versions |
| POST | `/api/v1/workflow/definitions` | `workflow.definitions.manage` | Create definition with draft v1 |
| POST | `/api/v1/workflow/definitions/{id}/versions` | `workflow.definitions.manage` | Create next draft version |
| POST | `/api/v1/workflow/versions/{id}/publish` | `workflow.definitions.manage` | Publish immutable version |
| POST | `/api/v1/workflow/approval-requests` | `workflow.requests.submit` | Submit document for approval |
| POST | `/api/v1/workflow/approval-requests/{id}/resubmit` | `workflow.requests.submit` | Resubmit a revision-required document |
| GET | `/api/v1/workflow/approval-inbox` | `workflow.requests.inbox` | List current user's pending tasks |
| POST | `/api/v1/workflow/approval-requests/{id}/approve` | `workflow.requests.decide` | Approve assigned step |
| POST | `/api/v1/workflow/approval-requests/{id}/reject` | `workflow.requests.decide` | Reject request |
| POST | `/api/v1/workflow/approval-requests/{id}/request-changes` | `workflow.requests.decide` | Return request for revision |

Create-definition/version payloads include ordered steps with `step_no`, `name`, `approval_mode` (`serial` or `parallel`), `approver_type` (`role` or `user`), matching approver ID, optional `branch_id`, optional `currency_id`, optional `min_amount`/`max_amount`, and `is_required`.

Approval submission requires `document_type`, `document_id`, `branch_id`, `amount`, and `currency_id`. The request must include `Idempotency-Key`. For document types other than `sales_order` and `purchase_order`, a 64-character SHA-256 `document_hash` remains mandatory and is supplied by that module's source adapter. For Sales/Purchase Orders, the server loads and locks the source record and computes the SHA-256 snapshot itself; a client-provided hash is ignored.

## Routing behavior

- The latest published version of the active definition for the document type is selected at submission.
- Matching steps are filtered by branch, currency and inclusive amount thresholds.
- A role approver is resolved to active users with that role and access to the request branch; a directly configured user must also be active and branch-scoped. Super administrators are eligible through their super-admin role.
- Resolved users, source role/user, step name, order and serial/parallel mode are copied into `approval_request_steps`. Subsequent role membership or workflow edits do not rewrite that request's routing.
- Serial steps activate one assignee at a time in ascending user ID order. Parallel steps activate all assignees together. The next configured step activates only after the current step is fully approved.
- Reject ends the request as `rejected`. Request changes ends it as `revision_required`. Resubmission creates a new request and routing snapshot; the prior request and actions remain as history.
- Submission and decision events are written to the transactional outbox as `ApprovalRequestSubmitted` and `ApprovalDecisionRecorded`.

## Deliberate limitations / decisions still required

- Department-based routing is not implemented because the current identity schema has no department assignment model. Do not invent a department field until HR/Organization requirements define its ownership and lifecycle.
- SLA, escalation, delegation/substitution and hybrid routing policy are not implemented; section 11.4 explicitly leaves these as configuration decisions.
- Approval requests reference source records by `document_type` + `document_id`, without a polymorphic database FK. The `sales_order` and `purchase_order` adapters now require a numeric existing source ID, lock the source row, validate branch/currency/amount and allowed source status, and independently hash the header plus ordered detail lines.
- Sales/Purchase Order source status changes atomically with approval submission and decisions: `draft` → `pending_approval` → `approved`, `rejected`, or `revision_required`. Resubmission recomputes a fresh source hash and creates a new request. Before each decision, the source is re-locked and re-hashed; a mismatch marks the request `invalidated`, the source `approval_invalidated`, emits `ApprovalRequestInvalidated`, and returns HTTP 409.
- Other document types still rely on their own source adapters to verify record existence, branch, current status and independently recompute hashes. Approval is not yet wired to a posting command; an approved order is not thereby posted or reserved.
- Amount thresholds use the document transaction currency. Currency conversion into a company base currency is not applied; DEC-002 remains unresolved.
- Self-approval defaults to blocked in new workflow versions. The final policy and permission matrix must be confirmed by process owners.
- A rejected request is terminal. Only `revision_required` can be resubmitted; cancellation and post-approval material-change invalidation are not yet integrated with source modules. Sales/Purchase Order invalidation is checked at decision time; there are not yet source-document edit endpoints in this milestone.
- Outbox consumers/notifications are not yet registered. Do not enable external delivery until consumers are idempotent and scheduled operationally.

## Verification

The feature test suite covers serial role-based routing, branch-scoped approver resolution, approval progression, request-changes, resubmission with a new hash, and action history. CI is the verification authority; SQLite CI does not replace MariaDB migration/runtime verification.


## Notification delivery

Approval outbox events are consumed by the scheduled `notifications:consume` command after the publisher marks them as published.

Supported event types:
- `ApprovalRequestSubmitted`: creates inbox notifications for active users assigned to currently pending approval steps.
- `ApprovalDecisionRecorded`: notifies the submitter of the updated approval status and, while the request remains pending, notifies the next active pending approver(s).
- `ApprovalRequestInvalidated`: notifies the submitter that the source document changed and the approval request was invalidated.

Notifications are persisted in `user_notifications`. The pair `event_id + recipient_user_id` is unique, and `notification_outbox_receipts.event_id` prevents the consumer from processing the same outbox event more than once. Notification persistence and receipt creation run in one database transaction.

Authenticated API:
- `GET /api/v1/notifications`: returns only the current user's notifications and unread count.
- `PATCH /api/v1/notifications/{notification}/read`: marks one of the current user's notifications as read. A notification belonging to another user returns 404.

The Laravel scheduler runs `outbox:publish` before `notifications:consume` every minute. Deployment must invoke Laravel's scheduler (for example, cron running `php artisan schedule:run` every minute). This milestone implements the in-app inbox only; email/push transports and frontend notification UI are not included. CI uses SQLite; MariaDB lock/concurrency behavior and production scheduler operation still require environment verification.
