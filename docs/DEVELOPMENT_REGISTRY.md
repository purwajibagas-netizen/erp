# Development Registry — ERP Single Company

> Status repository adalah sumber progres. Status hanya dinaikkan setelah bukti implementasi dan pengujian tersedia.

## Project baseline

| Item | Current state | Evidence |
|---|---|---|
| Repository | `purwajibagas-netizen/erp`, branch `main` | GitHub |
| Backend scaffold | Laravel 13.46.0, PHP constraint `^8.3` | `backend/composer.lock`, bootstrap run |
| Frontend scaffold | React 19 + TypeScript + Vite 8 | `frontend/package.json`, bootstrap run |
| Database target | MariaDB | Master architecture |
| Architecture | Modular monolith, REST API | Master architecture |
| Bootstrap CI | Passed | Actions run `48734383070` |
| Baseline CI | Passed | Actions run `48734758489` |
| Business modules | Not started | No ERP domain implementation verified |
| Local runtime/database | Not verified | No local environment evidence |

## Phase and feature registry

| Phase | Module / Feature | Requirement scope | Status | Database | Backend | Frontend | Tests / Evidence | Next action |
|---|---|---|---|---|---|---|---|---|
| 01 | Foundation — project skeleton | Laravel 13, React TS/Vite, workspace baseline | COMPLETED | Scaffold only | Scaffold only | Scaffold only | Bootstrap Actions `48734383070`; CI `48734758489` passed | — |
| 01 | Foundation — API conventions, logging, error handling | API v1 route, success envelope, request correlation ID | COMPLETED | N/A | Implemented; no auth policy selected | N/A | CI run `48735347966` passed; API feature tests included in Laravel test job | Verify CI, then document API contract and error behavior |
| 01 | Foundation — ERP frontend shell | Bahasa Indonesia, navy/blue palette, responsive navigation, honest empty states | IMPLEMENTED — CI PENDING | N/A | N/A | Implemented | CI run `48735347966` passed: lint and production build | Verify lint/build and responsive review |
| 02 | Core & Organization | Company profile, branches, warehouses, currencies, periods, numbering | NOT_STARTED | NOT_STARTED | NOT_STARTED | NOT_STARTED | None | Initial Audit after Foundation acceptance; design schema |
| 03 | Identity & Authorization | Users, roles, permissions, branch/warehouse access, audit | NOT_STARTED | NOT_STARTED | NOT_STARTED | NOT_STARTED | None | Design security model before implementation |
| 04 | Master Data | Products, UOM, customers, suppliers, pricing, tracking, costing config | NOT_STARTED | NOT_STARTED | NOT_STARTED | NOT_STARTED | None | Depends on Core and Identity |
| 05 | Shared Services | Workflow, notification, attachment, outbox, idempotency | NOT_STARTED | NOT_STARTED | NOT_STARTED | NOT_STARTED | None | Dependency analysis |
| 06 | Inventory & Warehouse Foundation | Stock dimension, ledger, balance, reservation, valuation, locations/tasks | NOT_STARTED | NOT_STARTED | NOT_STARTED | NOT_STARTED | None | Depends on Master Data and warehouses |
| 07–16 | Remaining ERP modules | Per master architecture implementation order | NOT_STARTED | NOT_STARTED | NOT_STARTED | NOT_STARTED | None | Do not start before prerequisite phases |

## Foundation implementation notes

- API prefix: `/api/v1`.
- Initial endpoint: `GET /api/v1/status`; operational health only, no business data.
- Successful API envelope: `success`, `data`, and `meta.timestamp`.
- Middleware generates a server-side UUID for each request, adds `X-Request-ID` to the response, and adds `request_id` to Laravel log context.
- The default Laravel JSON exception rendering is retained; a unified API error envelope is not yet established.
- Frontend currently provides navigation and explicit not-yet-implemented states. It does not pretend that module data, organization context, authentication, or KPIs exist.
- Authentication/authorization and MariaDB runtime are intentionally not configured yet; security design and environment credentials must be handled explicitly.

## Open decisions

The following remain `PERLU KONFIRMASI` in the master specification and must not be silently assumed:
- DEC-001: default product valuation method (FIFO or Moving Weighted Average).
- DEC-002: company base currency.
- DEC-003: tax policy and reporting period.
- DEC-004: three-way matching tolerance.
- DEC-005: fixed-asset depreciation method.
- DEC-006: payroll, PPh 21 and BPJS rules.
- DEC-007: attendance data source.
- DEC-008: email/push notification provider.
- DEC-009: approval thresholds and authorized approvers.
- DEC-010: data retention and backup policy.

## Working rules

1. Read this registry and relevant requirements before each task.
2. Perform one Initial Audit per module; later audits are Change Impact Audits only.
3. Do not edit applied migrations; add a new migration for schema changes.
4. Do not remove existing functionality or edit unrelated files.
5. Do not mark a feature COMPLETED without acceptance evidence.
6. Record actual files, tests, results, blockers and next action in this registry and `CHANGELOG.md`.
