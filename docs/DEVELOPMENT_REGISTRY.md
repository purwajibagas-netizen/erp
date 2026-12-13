# Development Registry — ERP Single Company

> Status repository adalah sumber progres. Status hanya dinaikkan setelah bukti implementasi dan pengujian tersedia.

## Project baseline

| Item | Current state | Evidence |
|---|---|---|
| Repository | \`purwajibagas-netizen/erp\`, branch \`main\` | GitHub |
| Backend scaffold | Laravel 13.46.0, PHP constraint \`^8.3\` | \`backend/composer.lock\`, bootstrap run |
| Frontend scaffold | React 19 + TypeScript + Vite 8 | \`frontend/package.json\`, bootstrap run |
| Database target | MariaDB | Master architecture |
| Architecture | Modular monolith, REST API | Master architecture |
| Bootstrap CI | Passed | Actions run \`48734383070\` |
| Baseline CI | Passed | Actions run \`48734758489\` |
| API + frontend foundation | Passed | Actions run \`48735347966\` |
| Business modules | In progress | Core & Organization schema on feature branch |

## Phase and feature registry

| Phase | Module / Feature | Requirement scope | Status | Database | Backend | Frontend | Tests / Evidence | Next action |
|---|---|---|---|---|---|---|---|---|
| 01 | Foundation — project skeleton | Laravel 13, React TS/Vite, workspace baseline | COMPLETED | Scaffold only | Scaffold only | Scaffold only | Bootstrap Actions \`48734383070\`; CI \`48734758489\` passed | — |
| 01 | Foundation — API conventions and request tracing | API v1 status envelope and request correlation ID | COMPLETED | N/A | Implemented | N/A | CI run \`48735347966\` passed | Error envelope/auth remain separate decisions |
| 01 | Foundation — ERP frontend shell | Indonesian shell, responsive navigation, empty states | COMPLETED | N/A | N/A | Implemented | CI run \`48735347966\` passed | Replace module placeholders as features become available |
| 02 | Core & Organization — initial schema and organization APIs | Company profile, currencies, exchange rates, branches, warehouses, financial years and periods | FOUNDATION COMPLETED | Initial migration and Eloquent models | Protected profile/branch/warehouse/currency/exchange-rate/year/period APIs | Organization/profile, branch, warehouse, currency, exchange-rate, financial-year and period screens; profile update, branch/warehouse/currency edit, reference dropdowns, server pagination | API milestone CI `48738185804`; UI refinement CI `48790829152` passed; MariaDB 10.11 full-suite CI `48854988860` passed: 73 Laravel tests / 410 assertions; React lint and production build | Browser integration; MariaDB verification; add exchange-rate/financial-year update only after API semantics are designed; add period close/reopen only with audit/posting controls |
| 02 | Core & Organization — document numbering | Sequence scope, reset behavior, atomic allocation | NOT_STARTED | NOT_STARTED | NOT_STARTED | NOT_STARTED | None | Define document types, reset scope and locking/concurrency tests |
| 04 | Master Data — commercial master data | Customer/supplier groups and records, supplier-product relationships, preferred supplier per product, customer price list headers and items | FOUNDATION IN PROGRESS | Commercial migration for customer/supplier/groups, supplier products, price lists and items | Protected APIs for customer/supplier CRUD, groups, supplier-product create/list/update, price-list create/list/update and item create/list/update; item update verifies parent ownership and revalidates product/variant/unit relationships; preferred supplier assignment locks product row | Commercial workspace for customers, suppliers, groups, supplier products, price-list headers and item management | CI run `48808500604`: Laravel tests and React lint/build passed after supplier-product edit workflow | MariaDB 10.11 migration and full-suite compatibility verified in CI run `48854988860`; browser integration remains pending; price-list duplicate/overlap policy remains unspecified |
| 04 | Master Data — catalog foundation | Product categories, brands, UOM, UOM conversions, products, variants, barcodes, batch policy, costing config | FOUNDATION IN PROGRESS | Additive catalog migration: categories, brands, units, unit conversions, products, variants, barcodes, product UOM conversions, batch config | Protected paginated APIs for category/brand/unit/product CRUD, global UOM conversion creation, variant/barcode creation, product UOM conversion creation, batch config update; product type and tracking validation | React workspace for category, brand, unit, product, global unit conversion, variants, barcode and batch config list/create/update | CI run `48796311316`: 36 Laravel tests / 130 assertions; React lint and production build passed | Continue commercial master data UI and item workflows; resolve DEC-001 before product costing configuration; browser and MariaDB verification |
| 05 | Shared Services — idempotency, outbox and workflow approval foundation | Idempotent transaction commands; transactional event publication; versioned approval workflow and immutable routing snapshot | FOUNDATION IN PROGRESS | Additive `idempotency_keys`, `outbox_messages`, workflow definition/version/step, approval request/request step/action tables | Idempotency on SO/PO and workflow commands; outbox publisher; definition/version create+publish; role/user routing with branch/currency/amount conditions; serial/parallel decisions; reject/revision/resubmit; append-only actions | Approval inbox, workflow definition/version UI, publish action, and Sales/Purchase Order submit-for-approval controls | CI run `48830151684` passed: 54 Laravel tests / 294 assertions; React lint and production build passed. Order source adapter CI run `48832314907` passed: 56 Laravel tests / 306 assertions. Approval UI + stale snapshot regression CI run `48833558235` passed: 57 Laravel tests / 312 assertions, React lint and production build | MariaDB 10.11 full-suite compatibility verified in CI run `48854988860`; add notification listeners and approval UI; define department/SLA/delegation policy; verify production outbox worker operation |
| 06 | Inventory & Warehouse Foundation — stock ledger, reservation and fulfillment | Stock balance, canonical stock dimensions, immutable ledger, batch/serial/location masters, manual adjustment, SO reservation, explicit release, DO fulfillment; no backorder or automatic expiry | FOUNDATION PARTIAL — ACCEPTANCE GATES PENDING | Additive stock_dimensions, warehouse_locations, batches, serial_numbers, dimension-linked stock_balances/stock_reservations/stock_ledger; qty_in/qty_out and blocked-stock quantities; batch/serial status remains nullable because lifecycle values are not defined in the source | Protected APIs for balances, ledger, reservations, batches, serial numbers, warehouse locations and read-only reconciliation of on-hand/ledger, reserved/reservations and in-transit/transfer ledger; Goods Receipt creates serial-specific dimensions and trace links; reservations lock one serial per unit; transfer dispatch/receipt moves the current dimension pointer through in-transit; Delivery Order consumes the reserved serial | Inventory Workspace master forms/recent lists; Goods Receipt batch/serial selectors and serial trace history; Sales Fulfillment serial reservation/DO selectors; Stock Transfer batch/serial selector; reconciliation displays on-hand, reserved and in-transit variances | CI run `48910141034` passed all jobs: Laravel 13 92 passed / 602 assertions (8 skipped); MariaDB 10.11 100 passed / 710 assertions; React lint/build passed | Stock Opname; valuation/cost adjustment after DEC-001; warehouse picking/packing/tasks; browser E2E/UAT and operational readiness |
| 07–08 | Sales & Purchasing — multi-item order foundation | Draft SO/PO header-detail, multi-item APIs, branch scope, product/unit validation, server totals | FOUNDATION IMPLEMENTED — ACCEPTANCE GATES PENDING | Additive SO/PO header and item migrations | Protected create/list/detail/update APIs; atomic header+lines; draft-only update with row locking, server-side recalculation, outbox event and idempotency | Sales/Purchasing workspaces support multi-line create and draft edit; detail loaded from list response; edit action restricted to draft | CI run `48903084250` passed: Laravel 13 tests, MariaDB 10.11 full suite (88 tests / 598 assertions), React lint and production build | Server pagination/search; browser E2E and UAT; inventory dimensions/valuation and remaining warehouse acceptance gates are tracked separately |
| 03 | Identity & Authorization — Sanctum SPA authentication | Cookie/session login, CSRF, logout, current identity, login throttling | COMPLETED | Sanctum token table migration | Login/logout/me API, stateful middleware, request throttling | Login screen and session-aware shell | CI run `48737055739`: Laravel 16 tests / 52 assertions; React lint/build passed | Configure real domain and MariaDB in deployment |
| 03 | Identity & Authorization — RBAC and organization scope | Roles, permissions, user-role assignments, branch/warehouse access | ADMINISTRATION FOUNDATION COMPLETED | Existing RBAC/scope pivots reused | Protected user, role, permission-catalog and scope-assignment APIs; protected custom-role CRUD | React administration workspace for users, roles, permissions and branch/warehouse assignments; CI run `48794361247`: 30 Laravel tests / 102 assertions, React lint and production build passed | Browser integration; MariaDB verification; browser integration; MariaDB verification; test production session refresh after role changes |

## Master Data design notes

- Master data phase follows the approved sequence: categories, brands, UOM, conversions, products, variants, tracking policy, then related commercial master data.
- Product catalog supports stock, service and non-stock types; stock tracking is `none`, `batch`, or `serial`. Non-stock/service products are normalized to no stock tracking.
- Global UOM conversions require matching unit types and positive factors. Product-specific conversion schema/API requires one side to be the product base UOM.
- Product category, brand, unit and product records are deactivated rather than physically deleted; foreign keys use restrictive delete behavior.
- Product costing configuration is not implemented because DEC-001 remains unresolved.
- Variant, barcode and batch configuration list screens now consume protected list endpoints. Product-specific barcode primary assignment and UOM conversion overlap checks are serialized with a product row lock; MariaDB runtime behavior still requires environment verification. Stock ledger, stock balances, reservations, valuation layers and stock posting are not part of this master-data milestone.

## Identity & Authorization design notes

- Sanctum dependency is locked in `backend/composer.lock` at the version resolved by Composer CI.
- `php artisan erp:admin:create` creates the first super administrator only while the users table is empty; credentials are entered interactively and are not committed to source control.
- The default database seeder creates a permission catalog only; it no longer creates a demo user.
- Permission catalog includes identity administration and organization read/manage capabilities. Protected user and role administration APIs now exist under `/api/v1/identity`; permissions are a read-only catalog, while custom roles can be created/updated. System roles cannot be edited through these APIs.
- User administration supports role assignment and explicit branch/warehouse assignments. A warehouse assignment must belong to one of the user's assigned branches. Only super administrators may grant the super-admin role; non-super-admin role managers may only delegate permissions they themselves possess; the last active super administrator cannot be demoted or deactivated.
- Branch creation is restricted to super administrators; branch managers retain only branch-scoped update access. This prevents a scoped branch manager from creating an unrestricted company-wide branch.

- First-party SPA authentication uses Laravel Sanctum stateful cookie sessions; API bearer tokens are not used by the ERP browser frontend.
- SPA and API must share the same top-level domain. For separate subdomains, configure stateful domains, CORS credential origins, and cookie domain at deployment.
- Login is rate-limited by normalized email and source IP; inactive users cannot log in.
- No public registration endpoint exists. Initial administrator provisioning must be performed through a controlled operator process, not a default password or seeded credential.
- RBAC uses roles and permission codes; `Gate::before` grants super-admin bypass. Branch and warehouse access are explicit user assignments; branch access includes warehouses belonging to that branch.
- Identity administration endpoints and screens are now exposed behind `identity.users.*` and `identity.roles.*` permissions. Initial administrator provisioning remains a controlled console-only operation.

## Core & Organization design notes

- Single-company design: no generic \`company_id\` or \`tenant_id\` columns are introduced.
- \`company_profile\` uses a unique singleton key. \`base_currency_id\` is nullable in the current schema. DEC-002 is resolved: company base currency is IDR. Company setup must select the Currency record with code \`IDR\`; no database ID is hardcoded. Existing company-profile configuration and deployment data still require verification. Foreign-currency rate direction, source, effective-date selection, precision/rounding and revaluation policy remain open.
- Currency values use ISO-like three-character codes, decimal precision metadata, and DECIMAL exchange rates.
- Branch code is unique company-wide; warehouse code is unique within its branch.
- Warehouse ownership is enforced by a non-null branch foreign key with restricted deletion.
- Financial years and periods use explicit date ranges. Period status defaults to \`open\`; period closure actor is stored as a nullable identifier until the actor identity model is finalized.
- Branch and warehouse endpoints require Sanctum authentication and the corresponding organization permission. Listing and detail access are filtered by branch/warehouse assignment.
- Currency and exchange-rate endpoints require explicit permissions. Exchange rates must be positive and cannot convert a currency to itself.
- Financial-year ranges cannot overlap. Period ranges must be inside their financial year and cannot overlap another period in that year.
- Frontend organization workspace supports profile update; branch, warehouse and currency edit; create/list for exchange rates and financial years/periods; branch and currency reference selectors; server pagination for paginated endpoints; and permission-based tab visibility. Exchange-rate and financial-year update APIs do not currently exist. Browser integration and MariaDB verification remain pending.
- Financial period closure/reopening is intentionally not exposed yet; it requires posting controls, audit history and authorization rules.
- Document numbering is deferred to a separate design because concurrent allocation must be atomic and its period/reset scope must be precise.

## Open decisions

- Inventory tracking APIs: GET/POST `/api/v1/inventory/batches`, `/serial-numbers`, and `/locations`. Batch creation enforces product tracking type and expiry-required configuration; serial creation enforces serial-tracked product and product/batch ownership; locations are scoped to warehouse access. All POST routes use idempotency middleware.
- Inventory Workspace provides batch, serial and warehouse-location master forms with recent-record lists. Goods Receipt records serial dimensions and trace links; reservations are serial-specific; Stock Transfer moves serials through in-transit; Delivery Order consumes the selected reservation. The serial's current stock dimension is cleared while in transit or after delivery, and availability filters prevent re-receipt of in-transit/delivered serials. Status columns remain nullable because the source does not define lifecycle status values.
- Canonical stock dimensions use a SHA-256 key over branch, warehouse, product, variant, location, batch and serial identifiers. Existing balance, ledger and reservation rows are backfilled to the canonical dimension; application writes resolve dimensions through `StockDimensionService`.
- `stock_ledger` carries branch/dimension IDs, unique transaction UUID, qty_in/qty_out, source document/line IDs, transaction/posted timestamps and nullable cost columns. Posted ledger rows reject Eloquent update/delete; corrections must be new movements.
- Available quantity is on-hand minus quarantine, damaged and reserved quantities. In-transit remains separate from on-hand.
- DEC-001: default product valuation method (FIFO or Moving Weighted Average). Product costing configuration is deliberately not exposed until Finance + Inventory approve the method and effective-dated change policy.
- DEC-002: **RESOLVED — IDR (Indonesian Rupiah)** as company base currency, confirmed by the process owner on 2026-12-13. Remaining FX design is tracked separately: quote direction (base per foreign unit), rate source, effective-date selection, precision/rounding, and realized/unrealized FX treatment.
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
6. Record actual files, tests, results, blockers and next action in this registry and \`CHANGELOG.md\`.


### Commercial Master Data design notes

- Customer and supplier groups, customer and supplier records, supplier-product references, and customer price list headers/items are implemented as additive schema and protected API foundations. The commercial workspace now supports editing customer/supplier records and their groups through existing PATCH APIs, including active/inactive status. Supplier-product relationships can also be edited for supplier SKU, last price, lead time, minimum order quantity and preferred status; supplier/product identity remains fixed.
- Preferred supplier uniqueness is scoped to a product: selecting a preferred supplier locks the product row and clears the preferred flag only for supplier links of that product. A feature test covers two suppliers for one product and one supplier for two different products.
- Customer price list items can be listed with product, optional variant, and unit relationships. The frontend supports selecting a price list, editing its header and item prices, viewing its items, and adding item prices; server-side validation remains authoritative for variant/product and unit/product unit-type consistency. CI run `48809883811` passed: 41 Laravel tests / 207 assertions, React lint and production build. CI run `48810845980` passed: 42 Laravel tests / 227 assertions, React lint and production build after price list item update API/UI.
- CI run `48798924710` passed Laravel tests and React TypeScript checks after the preferred-supplier correction and price-list item read/UI work. CI run `48800589735` passed Laravel tests (including commercial group/record update coverage) and React lint/build after adding edit workflows. CI run `48808500604` passed Laravel tests (including supplier-product update and preferred-supplier reassignment coverage) and React lint/build. MariaDB runtime and browser end-to-end verification remain pending.


## Sales & Purchasing implementation notes

- Initial multi-item foundation adds `sales_orders` / `sales_order_items` and `purchase_orders` / `purchase_order_items` in a new additive migration. Each order has one header and one or more lines; line numbers are unique within the parent document.
- Draft create APIs persist header and every line inside one database transaction. Server calculates line totals and subtotal; tax is currently zero because DEC-003 remains unresolved. Endpoints: `POST/GET /api/v1/sales/orders` and `POST/GET /api/v1/purchasing/orders`. Controller returns the shared success/data/meta response envelope; CI run `48816349551` passed Laravel tests and React lint/build after this correction.
- Draft document numbers default to unique `SO-DRAFT-{UUID}` / `PO-DRAFT-{UUID}` identifiers. Final business numbering format and sequence allocation remain deferred to document-numbering design.
- Sales lines validate sellable active products, optional variant ownership, active unit and matching unit type. Purchase lines validate purchasable active products and matching active unit type. Branch access and dedicated permissions are enforced.
- Initial transaction UI is now present for Sales and Purchasing: multi-line item grid with add/remove, branch/partner/currency selectors, product/unit selectors, quantities, unit prices, discounts and an explicitly estimated subtotal. Server response remains authoritative. Sales UI fetches variants from the dedicated paginated variants endpoint and filters them by product. That endpoint requires `master-data.products.view`; transaction users therefore need the corresponding read permission for the current UI's reference-loading strategy. Reference lists and order lists currently consume only the first 50 API records because pagination controls/search are not yet implemented in this workspace. Draft detail and update are implemented through protected GET detail and idempotent PUT endpoints; only draft documents can be edited. Controller line totals and subtotals use `DecimalAmount` string/integer arithmetic with half-up rounding; regression coverage includes fractional quantity, price, discount and addition. CI run `48826163514` passed: 47 Laravel tests / 250 assertions, React lint and production build. MariaDB runtime and browser E2E remain outstanding.
- The latest branch-scope regression test resets cached auth guards between test identities; CI run `48826163514` passed. No posting, approval, stock reservation, delivery/receipt, invoice allocation, tax computation, or three-way matching is implemented in this foundation. MariaDB runtime and browser E2E remain outstanding.


- Sales/Purchase draft maintenance: `PUT /api/v1/sales/orders/{salesOrder}` and `PUT /api/v1/purchasing/orders/{purchaseOrder}` replace header/detail only while status is `draft`; both use row locks, branch checks, full line revalidation, server decimal totals, transactional outbox events, and idempotency middleware. Approved or otherwise progressed documents are not editable through these endpoints.

## Shared Services implementation notes

- Stage 05 currently establishes idempotency for `POST /api/v1/sales/orders` and `POST /api/v1/purchasing/orders`. Both require an `Idempotency-Key` header (8–128 characters), scoped by authenticated user + method + route path, and cache successful responses for 24 hours. Same key + same payload replays the response; same key + different payload returns 409. Failed responses are not cached.
- In-progress idempotency rows are reclaimed after a five-minute processing lease if a request process exits before completion. Expired matching keys are removed on reuse; a scheduled/general cleanup job for old expired keys remains to be implemented.
- Sales/Purchase draft creation now writes a small, non-sensitive event payload to `outbox_messages` inside the same DB transaction as the order and its lines. The outbox publisher dispatches event names through Laravel's event dispatcher, uses a five-minute claim lease and exponential retry up to one hour. Delivery is at-least-once; consumers must deduplicate by `event_id`.
- `php artisan outbox:publish [--limit=100]` and `php artisan idempotency:prune [--limit=10000]` are available. The Sales/Purchasing UI sends a fresh `crypto.randomUUID()` key per payload and retains it across retries of the same payload. Event consumers/listeners and production scheduling/worker operation are not yet configured. Do not enable external side effects until listeners are registered and idempotent.
- Automated verification: CI run `48827542121` passed 49 Laravel tests / 264 assertions; React lint and production build passed. This CI uses SQLite; MariaDB compatibility and browser E2E remain unverified.
- Workflow/approval, user-facing notification preferences/delivery, private attachment upload/preview/download authorization, and generic outbox consumers remain outstanding.

## Workflow & Approval design notes

- Workflow definition is unique per document type. Draft versions are created independently; published versions and their steps are immutable through application models. Changes require a new version.
- Routing snapshot resolves active role members or a directly configured active user within the document branch scope. Role membership changes after submission do not alter existing approval request steps.
- Serial routing activates one user at a time in deterministic ascending user ID order; parallel routing activates all assignees for the step. The next configured step activates after all current-step assignees approve.
- `prevent_self_approval` defaults to true for newly created workflow versions. Decision history is append-only and records actor, action, timestamp, comment and document hash.
- Workflow submission and decision events are persisted to the transactional outbox. Event names: `ApprovalRequestSubmitted`, `ApprovalDecisionRecorded`.
- Approval requests reference source records through document_type/document_id without a polymorphic FK. `sales_order` and `purchase_order` now have source adapters: they lock and validate source existence, branch, currency, amount and state; compute a server-side hash over header/detail; synchronize source status through approval decisions; and invalidate a pending request if the source hash changes before a decision. Other document types still require their own source adapters.
- Approval-to-posting integration is not complete: approved SO/PO records remain approved, not posted, reserved, delivered or received. Department routing is not implemented because the current identity schema has no department model. SLA, escalation, delegation/substitution and hybrid policy remain process-owner decisions.
- Amount thresholds currently compare transaction-currency amounts. Base currency is now IDR, but threshold conversion for non-IDR documents remains blocked until FX quote direction/source/effective-date and rounding rules are specified.
- Rejected requests are terminal; only revision_required requests can be resubmitted as a new request. Notification listeners remain outstanding.

### CHG-SS-002 — Approval notification inbox and outbox consumer

- Added persistent user notifications and unique event-recipient deduplication.
- Added a scheduled consumer for the three approval outbox event types. The consumer records a receipt per event and runs notification inserts in the same database transaction.
- Added `GET /api/v1/notifications` and `PATCH /api/v1/notifications/{notification}/read`, restricted to the authenticated user.
- Added `notifications.view` permission.
- Automated schedule runs the existing outbox publisher and notification consumer every minute; deployment still needs Laravel scheduler invocation (`schedule:run` via cron or an equivalent long-running scheduler).
- Feature tests added; CI result pending. The consumer currently handles approval events only; email/push delivery and frontend notification UI remain out of scope.

### CHG-FE-001 — Feature-based Notification UI and frontend folder convention

- Notification center integrated into authenticated topbar and hidden when `notifications.view` is absent (except super administrator).
- Supports all/unread filter, unread count, refresh, mark-as-read, server pagination, loading, empty, error and responsive states.
- Feature files isolated under `frontend/src/features/notifications/`; shared HTTP transport is `frontend/src/lib/api/client.ts`.
- `docs/FRONTEND_ARCHITECTURE.md` now makes per-module/per-feature folders mandatory for new work. Existing monolithic workspaces will be extracted incrementally; no mass refactor was performed.
- Initial CI passed before the final pagination refinement; rerun CI for the latest branch head. Browser E2E remains outstanding.


### CHG-FE-002 — Approval feature folder extraction

- Extracted `ApprovalWorkspace` from `frontend/src/App.tsx` into `frontend/src/features/approval/components/ApprovalWorkspace.tsx`.
- Moved approval-specific styles from `App.css` into `frontend/src/features/approval/styles/approval.css` and added the feature entrypoint `index.ts`.
- `App.tsx` now composes the feature through its public entrypoint. Existing workflow endpoints, permission checks, approval actions, confirmation prompts, and request payloads were preserved during this structural refactor.
- Verification: pending CI for the latest branch head. Browser E2E and MariaDB verification remain outstanding.


### CHG-FE-003 — Parallel extraction of core workspaces

- Extracted Organization, Master Data, Commercial Master Data, Identity & Access, and Sales/Purchasing workspaces into separate `frontend/src/features/<feature>/` folders in one batch.
- Each feature now has its own `components/` implementation and `index.ts` entrypoint; feature-specific local types/configuration moved with the relevant component.
- `App.tsx` now imports and composes these feature boundaries. Shared API transport remains in `frontend/src/lib/api/client.ts`.
- Shared workspace styling remains in `App.css` where selectors are reused across modules; selector-level CSS isolation is a follow-up requiring visual regression checks.
- Verification: latest-head CI/build/lint has not yet run. Browser E2E and MariaDB verification remain outstanding.


### CHG-FE-004 — Feature API, types, config and styles layers

- Extracted domain types for Organization, Master Data, Commercial Master Data, Identity, and Sales/Purchasing into each feature's `types/` folder.
- Extracted endpoint maps for Master Data, Commercial Master Data, Identity, and Sales/Purchasing into each feature's `api/` folder; shared HTTP transport remains centralized.
- Moved Organization module metadata into `features/organization/config/organizationModules.ts`.
- Moved Identity and Sales/Purchasing specific CSS selectors into their feature `styles/` folders.
- Kept shared workspace presentation selectors in `App.css` because they are consumed by multiple features. Hook extraction deferred until behavior-preserving boundaries can be identified.
- Verification: GitHub Actions run #280 passed on commit `c09f29a7b69561c0d35b6ee3c07d30b40b40a60de8d76a28ca4b50c3124f5632`: 59 Laravel tests / 322 assertions passed; frontend lint completed with 10 warnings and 0 errors; TypeScript + Vite production build passed. Browser E2E, MariaDB-specific validation, and visual regression checks remain outstanding.


### CHG-FE-005 — Extract data-loading hooks

- Extracted server-data loading orchestration into custom hooks for Master Data, Commercial Master Data, and Identity.
- Existing API endpoints, request ordering, response mapping, permission gates, and user-facing errors were preserved during extraction.
- Workspace retains local form/UI state and mutation handlers; hooks receive stable React state setters to minimize lifecycle changes.
- No new query/cache dependency introduced. Shared cache/invalidation strategy remains a separate design decision.
- Verification: GitHub Actions run #286 passed on commit `77c96b0c7458364d9de5dad08f80d25c61debdf8f9470f5b77c9e676c369a4dc`: 59 Laravel tests / 322 assertions passed; frontend lint completed with 10 warnings and 0 errors; TypeScript + Vite production build passed. Browser E2E and visual regression checks remain outstanding.


### CHG-FE-006 — Extract loaders for Organization, Sales/Purchasing, and Approval

- Extracted data-loading orchestration into feature-local hooks for Organization, Sales/Purchasing, and Approval.
- Preserved existing endpoints, permission gates, parallel request composition, response mapping, and error messages; workspace mutation and form handlers remain in components.
- No API contract, database, or business-rule changes intended.
- Verification: GitHub Actions run #291 passed on commit `57b557c012275759cd3f2eb753e3db505707c91be8f41af541774e567ae44e74`: 59 Laravel tests / 322 assertions; frontend lint and TypeScript/Vite production build passed. Browser E2E and visual regression checks remain outstanding.


### CHG-FE-007 — Loader dependency and initialization cleanup

- Added all injected state setters to the dependency lists of Master Data, Commercial Master Data, and Identity loader callbacks to satisfy exhaustive dependency checks.
- Changed Sales/Purchasing date defaults to a lazy `useState` initializer so the current date is computed only for the initial state.
- Verification: GitHub Actions run #293 passed on commit `93449d3dc96be588e55e9ce2c3e3d41b20ac297de79b39fd48b7c70d24eeee59`: 59 Laravel tests / 322 assertions; frontend lint completed with 2 warnings and 0 errors; TypeScript + Vite production build passed. Remaining warnings are in the root footer year rendering and Organization periods effect.


### CHG-FE-008 — Organization loader completion and lint cleanup

- Moved Organization branch/currency reference loading and financial-period loading into `useOrganizationLoader`, retaining endpoints, tab conditions, request cleanup guards, and error messages.
- Derived visible periods from current tab/year rather than synchronously clearing state inside an effect.
- Moved footer year calculation out of `App.tsx` render.
- Verification: GitHub Actions run #295 passed on commit `4517840ff954bcd93e46999ba7badd3ea0434e1990fa96f802ef0544864fb376`: 59 Laravel tests / 322 assertions; frontend lint completed with 0 warnings and 0 errors; TypeScript + Vite production build passed. Browser E2E and visual regression remain outstanding.


### CHG-FE-009 — Feature API service boundaries

- Added Organization API service functions for profile updates, configured resource writes, and financial-period creation.
- Added Sales/Purchasing API service functions for order creation and approval submission, preserving the `Idempotency-Key` header.
- Added Approval API service functions for decisions, workflow publishing, and definition/version creation, preserving confirmation and idempotency behavior in the workspace.
- Workspace components now delegate these HTTP operations to feature-local `api/` modules. Shared transport remains `lib/api/client.ts`.
- No endpoint, HTTP method, payload, permission, or business-rule changes intended. CI verification is pending for this commit batch.


### CHG-FE-010 — Additional feature API services

- Added Master Data service for catalog/configuration writes.
- Added Commercial Master Data services for customer/supplier resources and price-list item writes.
- Added Identity service for user and role writes.
- Updated the corresponding workspace components to call feature-local API services; shared transport remains unchanged.
- Intended behavior preserved: existing endpoint selection, HTTP method, payload construction, permission checks, and UI feedback remain in place. CI verification pending.


### CHG-INV-001 — Inventory stock ledger and balance foundation

- Added additive `stock_balances` and append-only `stock_ledger` tables with warehouse, product and optional variant dimensions.
- Added permission-protected paginated balance and ledger reads, plus idempotent manual adjustment-in/out command.
- Stock movements serialize on the warehouse row, update the balance and append the ledger record in one database transaction; issue is rejected when on-hand quantity is insufficient.
- Added inventory stock view/manage permission codes and feature tests for in/out adjustments, negative-stock rejection, and permission/warehouse scope.
- Batch/serial-tracked products are explicitly rejected by this initial endpoint until batch/serial inventory dimensions are implemented. Cost valuation is not calculated; costing decision DEC-001 remains open.
- Verification: CI pending for this branch head. MariaDB runtime and concurrency behavior remain unverified.


### CHG-SALES-001 — Separate Sales and Purchasing feature boundaries

- Replaced the combined Sales/Purchasing API controller with dedicated SalesOrderController and PurchaseOrderController; API route prefixes and payload contracts remain unchanged.
- Split frontend workspace, API client, endpoint constant, loader, types and styles into independent `features/sales` and `features/purchasing` directories.
- Updated App composition to mount SalesWorkspace and PurchasingWorkspace independently. Removed the former combined feature and controller.
- Preserved shared approval workflow submission through the existing workflow endpoint; shared transport and master-data reference endpoints remain shared services.
- Verification pending on the latest branch head. No database schema or endpoint contract change is intended.


### CHG-PUR-001 — Goods Receipt posting to Inventory

- Added Goods Receipt header/line schema and Purchasing API to list and post receipts against approved or partially received Purchase Orders.
- Posting locks the Purchase Order, its lines and destination warehouse; validates branch/gudang scope, product tracking eligibility and outstanding PO quantity; updates PO received quantities, stock balance and append-only stock ledger in one transaction.
- Full/partial receipt updates Purchase Order status to received/partially_received and emits GoodsReceiptPosted outbox event.
- Initial support excludes batch/serial-tracked items and requires destination warehouse in the PO branch. Cost valuation and invoice matching remain deferred.
- CI verification pending.


### CHG-INV-002 — Sales Order stock reservation and release

- Added an additive reservation schema and StockReservation model; the existing stock balance now exposes reserved_quantity and derived available_quantity.
- Added explicit, idempotent reserve and release API commands linked to Sales Order lines and a warehouse in the same branch. Reservation uses warehouse-row serialization and exact six-decimal quantity arithmetic; it does not change physical on_hand or append stock ledger movements.
- Added the inventory.stock.reserve permission. Manual stock issue now checks on_hand >= reserved_quantity + issue_quantity, protecting quantities already allocated to Sales Orders.
- No automatic expiry or backorder is implemented. Release is explicit and supports partial quantity release.
- Fulfillment is executed only through Sales Order-linked Delivery Order posting under CHG-SALES-002; no standalone fulfillment endpoint exists.
- Feature tests cover reserve/release invariants, insufficient availability, invalid Sales Order line ownership, and manual issue protection. GitHub Actions run 48851092815 passed 70 Laravel tests / 389 assertions; React lint and production build passed. MariaDB concurrency and runtime behavior remain unverified.


### CHG-SALES-002 — Delivery Order posting against reservation

- Added Delivery Order header/detail schema and protected list/detail/create/post APIs. This increment supports Sales Order-linked Delivery Orders only; direct Delivery Order policy remains undecided in the source specification.
- Draft creation requires active reservation quantity for the selected Sales Order line and warehouse, supports partial delivery, and accounts for quantity already allocated to other draft Delivery Orders.
- Posting is atomic: it decreases physical on-hand and reserved quantities, increases Sales Order delivered quantity, increases reservation fulfilled quantity, appends one delivery-out stock ledger row per item, and records DeliveryOrderPosted in the transactional outbox.
- Explicit reservation release is blocked from reducing active reserved quantity below the amount already allocated to draft Delivery Orders.
- Feature tests cover partial fulfillment, physical stock decrement, reservation lifecycle, ledger/outbox persistence, duplicate post replay and over-reservation rejection. GitHub Actions run 48851092815 passed 70 Laravel tests / 389 assertions; React lint and production build passed. MariaDB and concurrency tests remain outstanding.


### CHG-INV-003 — Inventory stock workspace

- Added the Persediaan workspace using the existing balances and ledger APIs, with warehouse filtering and server-side pagination.
- Displays on-hand, reserved, and available quantities separately; page-level totals are explicitly labeled as current-page totals.
- Added a permission-gated manual adjustment form. The backend remains authoritative for available-stock validation and batch/serial restrictions.
- Verification is pending on the latest branch head; browser responsive/accessibility checks and live API permission combinations remain outstanding.

### CHG-SALES-003 — Sales reservation and Delivery Order workspace

- Integrated Sales Order selection, explicit reserve, partial/full release, Delivery Order draft creation, and explicit DO posting into the Penjualan workspace.
- Added a scoped reservation list API (GET /api/v1/inventory/reservations) so users can inspect and release active reservations.
- UI actions follow backend permissions and use idempotency keys. Draft DO allocations are excluded from the quantity offered for further delivery.
- Verification is pending on the latest branch head; browser responsive/accessibility checks and end-to-end permission combinations remain outstanding.


### CHG-INV-005 — Stock Transfer

- Implemented source-to-destination warehouse transfer lifecycle: draft → in_transit via DISPATCH → received via RECEIPT.
- Added transfer header/lines and explicit transfer-leg records, permission-protected API routes, transactional stock ledger and outbox effects, and Inventory workspace controls.
- Dispatch rejects quantities exceeding available stock after reservations; it reduces source on-hand and increases source-balance `qty_in_transit`. Receipt validates and reduces that transit quantity, then increases destination on-hand. Both operations are atomic and idempotency-protected.
- Added an additive `qty_in_transit` stock-balance column and per-line transfer-leg references to transfer line, quantity and stock-ledger row. The migration preserves the FK-supporting transfer-header index while replacing header-level leg uniqueness.
- Inventory UI displays in-transit separately from on-hand, reserved and available; transit is excluded from available quantity.
- Supported scope includes tracking_type=none/batch/serial through full Goods Receipt, reservation, Stock Transfer, and Delivery Order. Partial receipt, Stock Opname, valuation, and receipt-discrepancy workflows remain deferred.
- Initial Stock Transfer CI run `48859261894` passed (77 MariaDB tests / 468 assertions). In-transit enhancement CI run `48861574134` passed: MariaDB 10.11 ran 77 tests / 470 assertions; Laravel 13/SQLite and React lint/build also passed.
- Multi-process tests currently verify MariaDB row-lock behavior, not all competing API workflows; end-to-end concurrent API verification remains outstanding.
- Reconciliation now compares on-hand with net ledger movement, reserved quantity with outstanding reservation rows, and in-transit quantity with dispatched-minus-received transfer ledger rows, all per canonical stock dimension. The report is read-only and warehouse-scoped. Stock Opname, valuation/cost adjustment and full browser/UAT acceptance remain outstanding.


### CHG-INV-004 — Inventory concurrency and idempotency audit

- Audited transaction/row-lock paths for Reservation, Goods Receipt, Delivery Order, and Stock Transfer. Findings and acceptance criteria are recorded in `docs/changes/CHG-INV-004-inventory-concurrency-audit.md`.
- Existing tests verify the MariaDB row-lock primitive, not competing API requests using independent processes/connections. API-level concurrency tests remain outstanding.
- Fixed the idempotency crash window by enclosing the key claim, controller execution, and response snapshot in one outer DB transaction; nested controller transactions now share that transaction boundary. Added tests for rollback after downstream failure and payload-hash conflict. Added a MariaDB independent-process test for competing same-key claims and observing the completed response. Added a MariaDB process-termination test: a worker is SIGKILLed after writing the idempotency claim and a business outbox row but before commit; a separate connection must observe both writes rolled back. Full concurrent HTTP middleware requests remain outstanding.
- Stock Transfer receive currently locks destination then source warehouse; evaluate a stable sorted lock order to reduce deadlock risk.


### CHG-INV-004 — Stock Reservation competing-worker test
- Added a MariaDB-only test that starts two independent Laravel application processes simultaneously against one shared stock balance. Both attempt to reserve 4 units while only 5 units are on hand, using different Sales Orders and separate DB connections.
- The test asserts exactly one reservation succeeds, one is rejected, reserved quantity is 4, on-hand remains 5, one reservation record exists, Sales Order reserved quantity totals 4, and no ledger movement is created.
- This verifies service-level concurrency across independent application workers. It does not yet exercise the HTTP middleware/authentication stack. Goods Receipt, Delivery Order, and Stock Transfer competing-command tests remain outstanding.


### CHG-INV-004 — Goods Receipt competing-worker test
- Added `MariaDbGoodsReceiptConcurrencyTest`: two independently bootstrapped Laravel processes start together and invoke `GoodsReceiptController::store` for the same approved PO line. Each requests 7 units from a 10-unit outstanding quantity.
- Assertions require one successful post and one domain rejection; received quantity 7; PO status `partially_received`; one GR header/detail, one stock ledger movement, one outbox event, and one 7-unit stock balance update.
- This is a controller-level multi-process test with independent DB connections and authenticated actors. It does not yet exercise HTTP routing or IdempotencyMiddleware. MariaDB CI verification is pending.
- Remaining concurrency coverage: Delivery Order posting, Stock Transfer dispatch/receive, and full concurrent HTTP requests through idempotency middleware.


## Master ERP scope traceability — Dokumen Induk v1.2

> Bagian ini adalah inventaris cakupan requirement, bukan klaim bahwa seluruh modul telah diimplementasikan. Dokumen Induk v1.2 menyebut 190 tabel domain sebagai physical-schema baseline; angka tersebut tidak sama dengan jumlah fitur yang harus langsung dimigrasikan. Spesifikasi masih memerlukan validasi bisnis/teknis. Status di bawah didasarkan pada bukti repository yang tercatat pada branch ini. "Belum tercatat/implementasi belum terbukti" berarti tidak boleh dianggap selesai.

| Domain sumber | Submodul / kapabilitas yang wajib dilacak | Status repository saat audit | Gap / catatan |
|---|---|---|---|
| Core & Organization | Company profile, branch, warehouse, currency, exchange rate, financial year/period, document numbering | FOUNDATION / PARTIAL | Company/branch/warehouse/currency/rate/year/period foundation tersedia. Document numbering belum dimulai; sequence scope/reset/concurrency perlu keputusan. Exchange-rate dan financial-year update serta period close/reopen belum tersedia. |
| Identity & Authorization | Authentication, users, roles, permissions, branch/warehouse scope, device/session | FOUNDATION / PARTIAL | Sanctum SPA, RBAC dan organization scopes tersedia. User device/session governance belum terbukti lengkap. |
| Master Data | Product category, brand, units/conversions, products, variants, barcode, measurement rules, costing config, batch config, customer/supplier/group, supplier products, price lists | FOUNDATION / PARTIAL | Catalog dan commercial master data tersedia. Product measurement rules dan costing config belum tersedia; costing menunggu DEC-001. Price-list duplicate/tier-overlap policy belum ditetapkan. |
| Sales | Quotation, SO, reservation, DO, Sales Invoice, invoice source allocation, Sales Return, Credit Note, Customer Receipt, Payment Allocation, Sales Commission/Rules | PARTIAL | SO, reservation, DO draft/post tersedia dalam scope terbatas. Quotation, invoice, returns/credit, receipt/allocation, commission belum terbukti tersedia. Direct DO policy belum diputuskan; DO saat ini SO-linked. |
| Purchasing | Purchase Request, RFQ, supplier invitation/quotation, quotation comparison, PO, GR, Purchase Invoice, three-way match/dispute, Purchase Return, Supplier Credit Note, Supplier Payment/Allocation | PARTIAL | PO dan GR awal tersedia. PR/RFQ/quotation comparison, invoice/matching/dispute, return/credit note, supplier payment/allocation belum terbukti tersedia. |
| Inventory & Warehouse | Stock ledger/balance/dimensions, reservation, adjustment, opname, batch/serial, valuation/cost adjustment, transfer, warehouse tasks, pick/pack | PARTIAL | Ledger, balance, adjustment, reservation, transfer dispatch/receive tersedia dalam batasan saat ini. Schema dan canonical resolver stock dimension sudah tersedia; posting Goods Receipt/DO/Stock Transfer/manual adjustment masih membatasi tracking_type=none. Batch/serial posting integration, valuation, cost adjustment, Stock Opname lifecycle, warehouse tasks, picking dan packing belum lengkap. Transfer mendukung tracking_type=none dan full receipt; partial/discrepancy belum didefinisikan. |
| Finance & Accounting | Cash/bank accounts & transactions, bank transfer/reconciliation, COA, journal/lines/source links/reversal, accounting mappings, period closing, AR/AP open items | FOUNDATION / PARTIAL | COA, journal lifecycle, GL, Trial Balance, cash/bank header, reconciliation matching, receipt/payment draft, allocation dan AR/AP outstanding telah memiliki implementasi. Posting receipt/payment, transfer ledger movement, reconciliation finalization, automatic journal mapping/posting, period close dan FX remain incomplete. Base currency IDR resolved; FX and valuation dependencies remain open. |
| Tax | Tax profiles, tax types/codes/rates/rules, tax transactions, tax periods/reports | NOT STARTED / DEC-003 | Kebijakan pajak dan periode pelaporan belum disetujui. |
| Manufacturing | BOM/version, work centers, routing/operations, production orders, material requirements/issues, WIP, production receipts, production cost/variance, scrap | NOT STARTED | Belum ada milestone implementasi yang terverifikasi. Bergantung pada Inventory, costing, dan Accounting. |
| HR, Attendance & Payroll | Departments, positions, employees/documents/contracts/assignments, salary components, schedules/shifts, devices/raw logs/attendance/corrections, leave/overtime/holidays/locations, payroll periods/runs/items/approvals/payslips, PPh 21/BPJS | NOT STARTED / DECISIONS PENDING | Belum ada milestone implementasi yang terverifikasi. Attendance source DEC-007 dan payroll/tax/BPJS DEC-006 masih terbuka. Data HR/payroll memerlukan akses dan confidentiality controls. |
| Fixed Assets | Asset categories/register/acquisition, depreciation runs/lines, asset movements, disposal | NOT STARTED / DEC-005 | Belum ada milestone implementasi yang terverifikasi. Depreciation policy belum diputuskan. |
| Workflow, Notifications, Audit, Files & Integration | Approval workflow/version/request/action, notification templates/preferences/deliveries/devices, email provider, audit logs, attachments, entity comments, integration providers/connections/logs, transactional outbox, idempotency | FOUNDATION / PARTIAL | Workflow approval, outbox, idempotency, dan sebagian notification inbox tersedia. Delivery provider/preferences/devices, email configuration, audit log coverage, private attachment lifecycle, entity comments, integration registry/connections/logs belum terbukti lengkap. |
| Reporting & Dashboard | Dashboard/KPI, operational and financial reports, report snapshots, filtering/export and data freshness | NOT STARTED / DATA DEPENDENCIES | Belum ada report catalog/acceptance evidence yang terverifikasi. KPI tidak boleh dibuat tanpa definisi dan sumber data. |
| Settings & Administration | Company/system configuration, security, workflow/provider, operational settings | PARTIAL / NOT MAPPED | Sebagian administrasi Organization dan Identity tersedia. Katalog setting sistem lengkap belum dipetakan. |

### Inventory & Warehouse correction against current code

- Stock Transfer **sudah diimplementasikan**: draft, dispatch, in-transit tracking, receive, transfer legs, ledger/outbox integration, permissions, dan UI. Karena itu, instruksi lama "define transfer scope before implementation" tidak lagi berlaku. Lihat `CHG-INV-005` dan `CHG-INV-003-stock-transfer-in-transit.md`.
- Goods Receipt **sudah diimplementasikan** untuk approved PO, termasuk partial receipt, stock balance/ledger/outbox update, dan status PO. Lihat `CHG-PUR-001`.
- Reservation dan SO-linked Delivery Order **sudah diimplementasikan** dalam scope terbatas. Lihat `CHG-INV-002` dan `CHG-SALES-002`.
- Fitur di atas belum berarti Inventory acceptance selesai. Batch/serial posting integration, complete ledger-to-balance reconciliation, valuation, Stock Opname, and remaining warehouse UAT/E2E acceptance remain open.
- Current stock ledger stores signed `quantity_delta`; source baseline describes dimension-oriented movement/reconciliation. Goods Receipt, Delivery Order and both Stock Transfer legs now persist source document/source line identifiers. Transit balance is transactionally maintained and traced by transfer legs, but complete ledger reconciliation across on-hand and in-transit buckets remains outstanding.

### UI/UX coverage traceability — Pedoman UI/UX v1.0

Pedoman UI/UX mengatur tampilan untuk Dashboard, Master Data, Sales, Purchasing, Inventory, Warehouse, Attendance, Finance, Accounting, Tax, Manufacturing, Fixed Assets, HR & Payroll, Reports, dan Settings. Ini adalah rekomendasi UX, bukan bukti halaman sudah tersedia. Setiap modul harus memiliki inventory halaman dan acceptance evidence untuk list/detail/form/dashboard, permission, loading/empty/error, responsive, accessibility, dan API integration sebelum dinyatakan verified.

### Open decisions mapped to affected domains

- DEC-001 valuation method: Master Data costing configuration, Inventory valuation, Manufacturing costing, Accounting mapping.
- DEC-002 base currency: **RESOLVED — IDR**. Company Profile must reference the `IDR` currency record. FX policy remains a separate open dependency for non-IDR transactions across Finance, Accounting, AR/AP and reporting.
- DEC-003 tax policy/period: Sales, Purchasing, Tax, invoice and journal posting.
- DEC-004 three-way match tolerance: Purchasing invoice matching and dispute workflow.
- DEC-005 depreciation method: Fixed Assets and Accounting.
- DEC-006 payroll/PPh 21/BPJS: HR & Payroll and Tax.
- DEC-007 attendance source: Attendance and Payroll.
- DEC-008 email/push provider: Notifications and integration operations.
- DEC-009 approval thresholds/approvers: Workflow and all approval-enabled transactions.
- DEC-010 retention/backup: Audit, files, integration logs and operations.

### Required tracking rule

Every source submodule above must eventually be split into independently traceable feature rows or Change Requests with schema, backend, frontend, integration, tests, acceptance evidence, decisions and next action. Do not create migrations merely to make the table count match the 190-table dictionary. Apply the source's mandatory schema review, FK/unique-scope review, MariaDB verification, and transaction/concurrency tests before acceptance.


### Delivery Order concurrency status update

- Added `MariaDbDeliveryOrderConcurrencyTest`: two independently bootstrapped Laravel workers attempt to post the same draft Delivery Order concurrently.
- Expected invariant: exactly one controller post succeeds; the competing worker observes the committed posted state and is rejected; stock on-hand/reserved, Sales Order delivered quantity, ledger and outbox reflect one posting only.
- The worker invokes the actual controller using separate Laravel application processes and database connections. It does not traverse HTTP routing, Sanctum middleware, or IdempotencyMiddleware; complete HTTP concurrency remains a separate acceptance gate.
- Status: VERIFIED by CI run `48905352644` on MariaDB 10.11; the concurrency test passed.


### Stock Transfer concurrency status update

- Added `MariaDbStockTransferConcurrencyTest`: two independent Laravel workers concurrently dispatch the same draft transfer.
- Expected invariant: one dispatch succeeds and the second observes the committed non-draft state; source on-hand decreases once, source in-transit increases once, and exactly one dispatch ledger row, transfer leg and outbox event are committed.
- This is direct-controller multi-process coverage, not concurrent HTTP/middleware coverage.
- Status: VERIFIED by CI run `48905352644` on MariaDB 10.11; the concurrency test passed.


## CHG-INV-008 — MariaDB HTTP idempotency worker harness correction

- The previous MariaDB CI run `48866920870` failed before exercising the HTTP middleware because the inline `php -r` worker program was malformed by escaping of namespace separators/newlines.
- Replaced inline PHP source execution with a temporary PHP worker file, invoked as a separate process with a base64-encoded payload argument. The test retains two independent Laravel applications, a shared start barrier, real HTTP kernel handling, same-key response replay assertions, and exactly-once outbox/idempotency persistence checks.
- Applied directly to `feature/core-organization-foundation` (PR #1 branch), commit `d9ef0a60404c7406adb06af3cdead8e479553551015743ae47e80d728b0afe9b`.
- No production application behavior, schema, API contract, or business rule changed.
- Verification: PASSED in CI run `48905352644`; MariaDB 10.11 executed `MariaDbIdempotencyHttpConcurrencyTest` successfully.

### Stock dimension and ledger traceability update
- Added canonical stock dimensions for branch, warehouse, product, variant, location, batch, and serial identity, with deterministic canonical-key lookup.
- Enforced product tracking constraints in the dimension resolver: non-tracked products cannot carry batch/serial identifiers; batch-tracked products require a valid active batch; serial-tracked products require a valid available/in-stock serial and inherit its batch when present. Variant, location, batch, serial, and product ownership are validated.
- Linked Stock Ledger movements from Goods Receipt, Delivery Order, and both Stock Transfer legs to their source document and source line via `source_id` and `source_line_id`; added a dedicated source-document index without reusing the legacy `stock_ledger_source_idx` name.
- Updated Inventory feature fixtures to create balances through the canonical dimension service and added batch/serial dimension regression coverage.
- Migration rollback now removes foreign keys and dependent indexes in a deliberate order so SQLite and MariaDB can reverse the schema safely.
- Verification: CI run `48905352644` passed all jobs. MariaDB 10.11 suite: 90 tests passed (613 assertions), including the Inventory and concurrency regressions; Laravel 13 and React/TypeScript checks also passed.


### CHG-ACC-001 — Finance & Accounting: Chart of Accounts foundation

- Added additive `chart_of_accounts` schema with unique account code, parent hierarchy FK, account name/type/normal balance, control-account and active flags, timestamps, and indexes.
- Added `ChartOfAccount` model and protected list/create/update API at `/api/v1/accounting/chart-of-accounts`.
- Added granular `accounting.coa.view` and `accounting.coa.manage` permissions and feature tests for CRUD, duplicate account code, hierarchy cycle prevention, and authorization.
- This is a master-data foundation only. Journal entries/posting, accounting mappings, reports, base-currency conversion, and frontend workspace remain outstanding.
- The source dictionary does not define allowed values for account_type/normal_balance; validation intentionally does not invent enumerations. Employee-based actor audit FK is deferred until employee identity exists; it must not be replaced with users.id.
- Verification status: tests added, execution/CI pending. Do not mark the COA feature completed until CI, MariaDB, and browser acceptance pass.


#### Verification correction — CHG-ACC-001

- Initial PR CI exposed a malformed route declaration in `backend/routes/api.php` (escaped newline characters and missing controller import). The route declaration and import have since been corrected in subsequent branch commits.
- The COA list response and feature assertion were aligned to the existing API pagination envelope (`data` items plus `meta.pagination`).
- React lint/build passed in the initial CI run. Laravel 13 stopped during Composer's `artisan package:discover` because of the route parse error; the feature test suite did not execute in that job. A fresh CI result on the corrected head is still required.


#### Frontend slice — CHG-ACC-001

- Added `frontend/src/features/accounting/AccountingWorkspace.tsx` and feature export.
- Connected the Keuangan navigation page to the COA workspace. The workspace checks `accounting.coa.view` and `accounting.coa.manage`, loads the paginated API, and supports create/update with parent selection.
- This does not implement journal entry, posting, accounting mapping, GL, or financial statements.
- Browser/E2E acceptance and a fresh CI run on the corrected branch head remain pending.


### CHG-ACC-002 — Journal Entry lifecycle foundation

- Added journal header, journal lines, source-link, and reversal tables according to the logical/physical dictionary fields for those entities.
- Added JournalEntry, JournalLine, and JournalReversal models.
- Added API to list journals, create a draft with lines, post a journal, and reverse a posted journal.
- Posting checks minimum two lines, exactly balanced positive base debit/credit totals, one-sided positive amounts per line, active accounts, and an open period containing the journal date. Totals are compared using database DECIMAL arithmetic (no floating-point aggregation).
- Posted journal data is not editable through this API. Reversal creates a separate opposite journal and retains the original posted journal unchanged.
- Added separate view/manage/post/reverse permissions and feature tests for draft-post-reverse, unbalanced journals, closed periods, and authorization.
- Branch-level visibility and access checks are applied to branch-specific journals.
- Scope boundaries: automatic source-document journal generation/idempotency links, approval workflow integration, journal number sequencing, foreign-currency conversion/base-currency policy, ledger/reporting, and UI workspace remain outstanding. Currency and exchange-rate inputs are retained as metadata only; no FX calculation is inferred.
- Verification status: tests added but not executed in this environment; CI and MariaDB verification pending.


### CHG-FIN-001 — Cash & Bank foundation

- Added cash_bank_accounts, cash_bank_transactions, bank_transfers, bank_reconciliations, and bank_reconciliation_lines using the physical dictionary fields in the master ERP specification.
- Added Eloquent models and protected APIs to list/create cash-bank accounts, append cash-bank ledger transactions, create/list transfer headers, create/list reconciliation headers with statement lines, and update a reconciliation line's match assignment/status.
- Cash-bank account records reference branch, currency, and GL control account. Account creation rejects inactive GL accounts. Branch visibility is scoped for non-super-admin users.
- Transaction creation validates active account and matching account currency. Transfer creation locks both accounts in a DB transaction, rejects same-account transfers, inactive accounts, and cross-currency transfers. Transfer header creation does not yet create ledger movements or journals; status lifecycle is intentionally not inferred.
- Reconciliation matching records statement-to-ledger matching metadata without updating the underlying cash-bank transaction. Statement dates and linked transaction account/date ranges are validated.
- Added granular finance.cash-bank and finance.bank-reconciliation permissions and feature tests for account, transaction, transfer, reconciliation creation and authorization.
- Scope boundaries: customer receipts, supplier payments, payment allocation, automatic journal integration, bank statement import, reconciliation completion/balance algorithm, transfer posting/ledger pair, document sequence, FX policy, and frontend remain outstanding.
- Verification status: tests added but not executed; no current CI or MariaDB verification has been recorded.


### CHG-FIN-002 — Customer Receipt & Supplier Payment draft foundation

- Added payment_methods, customer_receipts, and supplier_payments tables with the physical header fields specified in the ERP master document.
- Added PaymentMethod, CustomerReceipt, and SupplierPayment models.
- Added protected list/create APIs for payment methods, customer receipts, and supplier payments.
- Receipt/payment creation validates active customer or supplier, active payment method, active cash/bank account, branch access, account-to-branch compatibility, and account-to-transaction currency consistency. New receipt/payment records are created as draft; no posting state can be supplied by the client.
- Create endpoints use the existing idempotency middleware.
- Added feature tests for draft creation, currency mismatch rejection, and permission enforcement.
- Scope boundary: invoice source tables/models are not present in the current branch yet, so allocation tables and outstanding balance logic are deferred until Sales Invoice and Purchase Invoice foundations exist. Receipt/payment posting, cash-bank ledger movement, journal integration, FX/base-currency conversion, and automatic document numbering remain deferred. Exchange rate is metadata only.
- Verification status: tests added but not executed; CI/MariaDB verification pending.


### CHG-INV-001 — Sales Invoice & Purchase Invoice schema foundation

- Added sales_invoices and sales_invoice_items with branch/customer, invoice/due dates, currency and exchange-rate snapshots, monetary totals, posting timestamp, and optional journal reference.
- Added invoice_source_allocations with explicit nullable SO-item and DO-item foreign keys rather than the specification's logical polymorphic source reference. This improves referential integrity, but the exactly-one-source invariant and cumulative over-invoicing checks still require a transactional domain service before allocation writes are enabled.
- Added purchase_invoices and purchase_invoice_items with supplier invoice reference, due dates, totals, matching status, and optional journal reference.
- Added three_way_match_allocations with PO item and GR item foreign keys, matched quantities/amounts, variance fields, and result status; added match_disputes for exception handling.
- Added Eloquent models and relationships for invoice headers, items, source allocations, three-way match allocations, and disputes.
- Added granular view/manage permissions for Sales Invoice and Purchase Invoice.
- Scope boundary: no invoice write/posting API is exposed yet. This avoids accepting client-calculated totals, inventing tax/discount formulas, or allowing source allocations without locked cumulative quantity checks. No AR/AP allocation is added in this change.
- Verification status: migrations/models/permissions are committed; tests and CI have not been executed. MariaDB migration compatibility and constraints remain to be verified.


### CHG-INV-002 — Sales Invoice source allocation service (foundation)

- Added a domain service to allocate a Sales Invoice line against either a Sales Order item or a posted Delivery Order item.
- Each allocation runs in a database transaction, locks the invoice/source rows, checks branch/customer ownership and product/variant/unit consistency, and compares cumulative allocations against the source quantity before inserting.
- The service stores exactly one source FK for allocations it creates. The existing table still does not enforce the exactly-one-source invariant for direct database writes; no invoice allocation API is exposed in this change.
- Decimal validation/comparison is performed using database DECIMAL casts; no PHP BCMath extension dependency is introduced.
- Added the missing SalesOrderItem::salesOrder() relationship required by the service.
- Scope boundary: no invoice totals/tax calculation, invoice creation/posting, SO-versus-DO policy selection, source allocation reversal/edit lifecycle, AR/AP allocation, or three-way match tolerance was inferred.
- Verification: implementation committed, but automated tests, MariaDB execution, and concurrency tests have not yet run. Treat this as an unverified foundation, not an accepted invoice workflow.


### CHG-INV-003 — Sales Invoice source integrity hardening

- Added a follow-up migration enforcing exactly one source reference per invoice allocation: either `sales_order_item_id` or `delivery_order_item_id`, never both and never neither.
- MariaDB uses a CHECK constraint; SQLite test runs use INSERT/UPDATE triggers to enforce the same invariant.
- Hardened Sales Invoice source allocation: direct SO allocations now count prior allocations made through linked DO items; DO allocations count both direct SO and DO allocations against the originating SO quantity. The SO item row is locked in both paths to serialize those checks.
- Decimal input precision is bounded to the target DECIMAL(20, scale) columns; comparisons use database DECIMAL arithmetic, without requiring BCMath.
- Corrected the SalesOrderItem parent relationship formatting.
- Verification status: no GitHub Actions run was returned for the latest branch HEAD. Automated tests, SQLite migration execution, MariaDB migration execution, and concurrent allocation tests remain unverified.
- Scope remains service-only: no invoice HTTP endpoint or posting operation is exposed.


### CHG-PUR-INV-001 — Purchase Invoice three-way matching service (provisional foundation)

- Added `PurchaseInvoiceMatchingService` to allocate Purchase Invoice item quantities against a Purchase Order item and its related Goods Receipt item.
- Matching is transactional and locks the invoice line, invoice, PO line, PO header, GR line, and GR header. The PO line lock serializes allocations across multiple Goods Receipt lines for the same PO line.
- Validates draft invoice state, posted Goods Receipt state, PO/GR item linkage, same branch, supplier and transaction currency, and product/unit consistency.
- Enforces cumulative quantity caps independently for the invoice line, PO line, and GR line; partial allocations are supported.
- Added an explicit dispute-opening operation scoped to the owning Purchase Invoice.
- Added the missing `PurchaseOrderItem::purchaseOrder()` relationship.
- Quantity aggregation and remaining-quantity arithmetic use BCMath string operations rather than SQL `SUM()`/database decimal casts, avoiding SQLite binary-float aggregation and preserving configured six-decimal quantity precision. The backend runtime therefore requires PHP BCMath (already enabled in the CI PHP setup).
- Added unit coverage for six-decimal compare/subtract, exact aggregation, and precision rejection. These tests have been committed but are not yet executed.
- Added Purchase Invoice matching feature tests for partial allocation, cumulative over-allocation rejection, invoice/PO currency mismatch, non-posted Goods Receipt, and non-draft Purchase Invoice. Fixtures create their own branch, warehouse, user, supplier, product, PO, GR, and invoice references.
- CI workflow pull-request target filter now includes `feature/core-organization-foundation`, the actual base branch of PR #4. Latest observed CI run `48942700797` ended in failure across all three jobs with no step records returned by the GitHub API; job logs were unavailable, so the root cause is not yet established. Do not treat this as a test result.
- Tolerance and variance policy remain undecided. Allocations are marked `pending_tolerance_review`; this service does not approve matching, calculate price/tax variances, post invoices, update PO quantity counters, or create accounting entries. The schema's variance numeric defaults are placeholders and must not be interpreted as a completed tolerance result.
- No HTTP endpoint is exposed in this change. Tests, MariaDB/SQLite execution, and concurrency verification have not yet run; treat this as unverified foundation code.


### CHG-PUR-INV-001 — Three-way matching test coverage extension

- Added independent negative feature tests for the Purchase Invoice line quantity cap, Purchase Order line quantity cap, and Goods Receipt line quantity cap. Each test lowers only the relevant source quantity while keeping the other two limits above the requested allocation.
- Added a negative feature test proving that a Goods Receipt item linked to a different Purchase Order item is rejected.
- These tests are committed but remain unexecuted; they are coverage additions, not evidence of passing behavior.

### CI execution diagnosis — run 48942773174

- Inspected the GitHub Actions run and its three job records for head ed282a782dd9a09452e229f4f829c81cf9a3c853aee1a3fc24503c093858def9.
- All three jobs completed with failure within approximately one to two seconds. GitHub returned runner_id: 0, empty runner_name, and an empty steps array for every job.
- The workflow is reported as active. Because no job steps or runner were recorded, the available evidence does not show Composer, PHPUnit, npm, lint, or build execution. This is not an application test failure result.
- Root cause remains undetermined. Repository Actions settings / runner provisioning or service-side diagnostics are not available through the current inspection. Do not infer a cause or mark CI as passed.
- The workflow file currently references actions/checkout@v7 and actions/setup-node@v7; this was observed but not established as the cause of the no-runner job records.

### CHG-PUR-INV-002 — Purchase Invoice matching API foundation

- Added authenticated, permission-gated Purchase Invoice list/detail endpoints with branch visibility scoping and server-side pagination/filtering.
- Exposed three-way match allocation creation through the existing transactional `PurchaseInvoiceMatchingService`; the selected invoice line must belong to the route invoice.
- Exposed dispute opening through the existing service and scoped it to the route Purchase Invoice.
- Both write endpoints use the existing idempotency middleware. Matching remains provisional (`pending_tolerance_review`); no tolerance approval, posting, accounting journal, amount cap, or supplier invoice duplicate policy is introduced.
- Added `PurchaseInvoiceMatchingApiContractTest` for route registration, authentication middleware, and idempotency middleware, alongside the existing service unit/feature test files.
- Tests are provided but were not executed, as requested. No passing status is claimed. SQLite/MariaDB compatibility, API authorization behavior, and HTTP payload integration remain unverified.

### CHG-PUR-INV-004 — Purchase Invoice read API hardening

- Added the missing `PurchaseInvoiceItem::unit()` relationship and eager-loaded item units in Purchase Invoice list/detail responses so the API can return the unit reference alongside product and quantity.
- Added request validation for list filters: status is a bounded string, supplier_id is a positive integer, and per_page is constrained to 1–100. The status remains an open string because the source schema does not define a closed status enumeration.
- Extended API contract tests for numeric invoice route constraints and GET-only list semantics.
- No invoice creation/update/posting behavior or financial calculation was added. Document numbering, tax/total calculation, duplicate supplier invoice policy, and posting policy remain unresolved and are not inferred.
- Tests were added but not executed, per the project instruction. API runtime behavior and database compatibility remain unverified.
- Static review follow-up: corrected the initial eager-load placement so both Purchase Invoice list and detail responses load `items.unit` exactly once. Added a relationship contract test for the `unit_id` belongs-to mapping. No test execution was performed.
- CHG-PUR-INV-005 — Purchase Invoice API authorization/filter coverage: added feature tests for missing `purchasing.invoices.view` permission (403), authorized empty index pagination metadata, and invalid `per_page`/`supplier_id` filter validation (422). Tests are intentionally not executed. No production behavior changed.
- CHG-PUR-INV-006 — Purchase Invoice branch-isolation test coverage: added feature scenarios proving the list endpoint only returns invoices from branches assigned to the authenticated user, detail access to an unassigned branch is forbidden (403), and detail access to an assigned branch succeeds (200). Test fixtures use separate branches and a shared supplier/currency to isolate branch scope. Tests were not executed.
- CHG-PUR-INV-007 — Purchase Invoice write-operation branch authorization coverage: extended `PurchaseInvoiceMatchingApiAuthorizationTest` to assert that matching-allocation and dispute POST endpoints return 403 when an authenticated user has `purchasing.invoices.manage` but lacks access to the invoice branch. Requests include valid idempotency headers; controller branch authorization is expected to reject before business validation/service execution. Authorization fixture identities now use per-test unique email/role codes. Tests were not executed.
- CHG-PUR-INV-008 — Purchase Invoice source-integrity regression coverage: added service-level feature tests proving matching rejects an invoice whose branch differs from the selected Purchase Order / Goods Receipt branch, and rejects an invoice whose supplier differs from the Purchase Order supplier. Both tests assert that failed validation leaves `three_way_match_allocations` unchanged. Tests were not executed; no production code changed.
- CHG-PUR-INV-009 — Matching amount input-boundary regression coverage: added service feature tests rejecting negative matched amounts and amounts exceeding four decimal places, asserting no allocation is persisted after either validation failure. Added a decimal unit test for the four-place amount precision contract. The existing service intentionally permits zero matched amount and uses a non-negative rule; this work does not introduce a positive-amount or amount-cap policy because the business valuation formula/tolerance remains unspecified. Tests were not executed; no production code changed.
- CHG-PUR-INV-010 — Purchase Invoice matching relationship and status audit: added `PurchaseInvoice::matchAllocations()` as a `HasManyThrough` relation through invoice items and a relationship contract test. Audit found that allocation creation currently leaves header `matching_status` unchanged (`unmatched` by default), while allocation rows are marked `pending_tolerance_review`; dispute creation also does not transition the header. This is an observed consistency gap, but automatic header status transitions are intentionally not implemented until the business defines status meanings, precedence, and behavior when allocations/disputes are added or changed. Tests are prepared but not executed.
- CHG-PUR-INV-011 — Matching relationship query regression coverage: extended service feature tests to execute `PurchaseInvoice::matchAllocations()` after creating partial allocations and verify both allocation IDs are returned; also verifies `PurchaseInvoice::matchDisputes()` retrieves a newly opened dispute. This checks actual relationship query behavior in addition to relation type metadata. Tests are prepared but not executed; no production behavior changed.
- CHG-PUR-INV-012 — Shared-source allocation cap regression coverage: added service feature tests that allocate against the same Purchase Order item and Goods Receipt item from (a) separate lines on one Purchase Invoice and (b) separate Purchase Invoices. The second allocation exceeds the shared source remainder and must be rejected without persisting an extra allocation. This exercises aggregate cap logic across invoice-line/header boundaries; it is sequential regression coverage, not a true concurrent database test. Static review confirms the service obtains `lockForUpdate()` on the PO item and GR item before reading their aggregate allocations, with three transaction attempts configured. Actual row-lock behavior, deadlock handling, and race outcomes still require MariaDB integration/concurrency testing. Tests were not executed.
- CHG-CORE-IDEMP-001 — Idempotency middleware regression coverage: added `backend/tests/Feature/IdempotencyMiddlewareTest.php` with cases for replaying the same successful request (one side effect), rejecting a different payload under the same actor/route/key with HTTP 409, and isolating identical keys across different authenticated actors. Static review of the middleware and `idempotency_keys` migration confirms the unique `(scope_key, idempotency_key)` constraint, actor + HTTP method + route-name scope, SHA-256 request-body fingerprint, 24-hour expiry, and response snapshot replay. Error responses with status 400–599 remove the claim so a corrected/retried request can execute; successful 2xx and 3xx responses are currently cached. The fingerprint is byte-level request-body hashing, so semantically equivalent JSON with different serialization is treated as a different payload. Concurrency behavior of the unique-key insert/row lock still requires MariaDB integration testing. Tests were added but not executed.
- CHG-CORE-IDEMP-002 — API write-route idempotency standardization: audited `backend/routes/api.php` and applied the existing `idempotency` middleware to 54 additional authenticated POST/PUT/PATCH/DELETE route declarations that previously lacked it. This covers identity, master data, sales/purchasing/workflow, accounting, finance, inventory, notifications, and organization write operations. Authentication login and logout are intentionally excluded; login must remain callable without an authenticated actor, while logout revokes the current credential and is naturally repeatable. Added a route-inventory feature test that fails when an authenticated `/api/*` mutating route lacks the middleware, plus retained replay/conflict/actor-scope middleware behavior tests. The middleware wraps the downstream operation and response snapshot in one DB transaction; route coverage does not establish correctness of every controller's nested transaction or external side effects. No tests were executed. Validate endpoint compatibility and transaction behavior on MariaDB before release.


### CHG-CORE-IDEMP-003 — Idempotency retry and request-key validation regression coverage

- Expanded `backend/tests/Feature/IdempotencyMiddlewareTest.php` with coverage for downstream 4xx responses: a failed validation response must not retain the idempotency claim, and a corrected request may reuse the same key without duplicating a business effect.
- Added coverage for missing, undersized and oversized `Idempotency-Key` headers. These requests must be rejected before the test business handler creates any effect or idempotency row.
- No production middleware behavior was changed; this change codifies the existing contract (8–128 characters; non-2xx/3xx responses at or above 400 release the key).
- Tests are prepared but **not run**, per project execution policy. SQLite/MariaDB behavior and concurrent retry semantics remain unverified.


### CHG-CORE-OUTBOX-001 — Outbox dispatch retry regression coverage and delivery semantics audit

- Inspected `PublishOutboxMessages` and `ConsumeNotificationOutbox` command implementations and their existing feature tests.
- Added a regression test in `backend/tests/Feature/OutboxPublisherTest.php` for listener/dispatcher failure: the message must remain unpublished, increment attempts, record the error, and receive a future retry time.
- Existing notification consumer coverage already verifies duplicate consume invocation does not create duplicate notifications through `notification_outbox_receipts` and notification uniqueness.
- Delivery semantics finding: publisher dispatch and `published_at` update are separate operations. A process crash after event dispatch but before marking the row published can dispatch the same event again. Therefore the publisher is **at-least-once**, not exactly-once. Consumers/handlers must be idempotent by `event_id`; the notification consumer has a receipt-based guard. No exactly-once guarantee is claimed for other event listeners.
- Retry backoff and error persistence are covered statically; retry timing, database locking and crash-window behavior are not runtime-verified.
- Tests are prepared but **not run**. MariaDB concurrency and failure-injection testing remain pending.


## CHG-ACC-003 — General Ledger read API foundation

- Added a read-only account ledger endpoint over posted journal lines, with date range, optional branch filter, opening debit/credit, period totals, net movement and paginated detail.
- Added dedicated `accounting.ledger.view` permission and branch-scope filtering for both journal header and line dimensions.
- Added `backend/tests/Feature/GeneralLedgerApiTest.php` for posted-only filtering, opening/period totals, and authorization.
- This is a read model only. Trial Balance, financial statements, period closing, FX and UI integration remain incomplete.
- Tests prepared but not run per project instruction; MariaDB and browser verification remain pending.


## CHG-ACC-003 — General Ledger frontend completion

- Added General Ledger workspace to the existing Accounting workspace, gated by `accounting.ledger.view` independently of COA view permission.
- UI supports account selection (COA dropdown when the user can view COA; otherwise account ID input), paired date filters, optional branch filter, refresh, pagination, opening debit/credit, period debit/credit, net debit-minus-credit movement, and posted journal line detail.
- Added responsive summary layout and numeric alignment styles.
- Backend feature test: `backend/tests/Feature/GeneralLedgerApiTest.php` (prepared, not run). Frontend package currently has no test runner configured; manual browser acceptance remains pending.
- Remaining Accounting gaps: Trial Balance, financial statements, period closing, FX policy/processing, ledger export, and reconciliation/UAT. This endpoint is not a complete accounting module.


## CHG-ACC-004 — Trial Balance full-stack foundation

- Added `GET /api/v1/accounting/trial-balance` with inclusive `as_of` cutoff, optional authorized branch filter, optional inactive accounts, active accounts (including zero-activity accounts) by default, and account-level base debit/base credit/net debit plus grand totals/difference.
- Only posted journal entries through the cutoff date contribute. The endpoint reports imbalance; it does not auto-correct or create journals.
- Added `accounting.trial-balance.view` permission and a Trial Balance panel in the Accounting workspace with as-of date, branch ID, inactive-account toggle, totals and account table.
- Added `backend/tests/Feature/TrialBalanceApiTest.php` for cutoff, posted-only aggregation, balancing totals and permission denial. Tests prepared but not run.
- No normal-balance sign conversion, FX conversion, financial statement mapping, closing entries, export or frontend browser acceptance is included. This is a report foundation, not completed financial statements.


## CHG-FIN-003 — Finance operations frontend foundation

- Added `frontend/src/features/finance/FinanceWorkspace.tsx` and connected it to the Finance navigation entry in `frontend/src/App.tsx`.
- Frontend covers existing APIs for Cash & Bank accounts and transactions, bank transfer headers, bank reconciliation headers, payment methods, Customer Receipt drafts, and Supplier Payment drafts.
- UI is permission-aware for `finance.cash-bank.*`, `finance.bank-reconciliation.*`, and `finance.receipts-payments.*`. Lookup dropdowns are used when accessible lists are available; numeric ID entry remains available when a user has a feature permission but lacks access to the related master-list permission.
- Added manual acceptance checklist at `docs/tests/CHG-FIN-003-finance-workspace-manual-test.md`.
- No backend posting, cash balance movement, transfer ledger movement, bank statement matching workflow, receipt/payment allocation, GL journal generation, FX calculation, or automatic status policy was added. Existing endpoints are draft/header foundations only.
- Frontend has no configured automated test runner in `frontend/package.json`; manual acceptance and `npm run build` are pending. No tests/build were run per instruction.


### CHG-FIN-004 — Bank reconciliation line matching UI and regression tests
- Added line-level matching controls to the Finance workspace for existing bank reconciliation lines. Users with reconciliation manage permission can link/unlink a cash-bank transaction and submit the match status through the existing `PATCH /api/v1/finance/bank-reconciliation-lines/{line}/match` endpoint.
- Transaction dropdown is sourced from the existing cash-bank transaction list when the user also has cash-bank view permission; otherwise the UI allows entering a transaction ID directly.
- Added backend feature tests for matching a transaction from the same account and rejecting a transaction from a different account. Tests are prepared but not run.
- Extended manual acceptance checklist. Existing API enforces same-account and statement-date range constraints. No matching tolerance, automatic matching, statement import, duplicate-match rule, or reconciliation close policy was introduced.
- Frontend build/browser verification remains pending; no tests/build were run.


### CHG-FIN-005 — Initial bank statement line entry
- Extended reconciliation creation UI to optionally submit one initial statement line through the existing `lines` request array. The user can enter statement date, optional bank reference, amount, match status, and optional cash-bank transaction ID.
- Backend feature test added for creating a reconciliation with an initial statement line. Test prepared but not run.
- Existing backend validates line date within statement range and linked transaction account/date constraints. UI does not add status vocabulary, matching tolerances, import, or close policy.
- Frontend build/browser verification pending; no tests/build were run.


### CHG-FIN-005 — Initial bank statement line entry
- Extended reconciliation creation UI to optionally submit one initial statement line through the existing `lines` request array. The user can enter statement date, optional bank reference, amount, match status, and optional cash-bank transaction ID.
- Added `test_reconciliation_can_be_created_with_initial_statement_line` to `backend/tests/Feature/FinanceCashBankApiTest.php`. Test prepared but not run.
- Existing backend validates line date within statement range and linked transaction account/date constraints. UI does not add status vocabulary, matching tolerances, import, or close policy.
- Frontend build/browser verification pending; no tests/build were run.


### CHG-FIN-006 — Receipt/payment exchange-rate input
- Exposed the existing optional `exchange_rate` API field in Customer Receipt and Supplier Payment draft forms; blank values are omitted by the shared form submission helper.
- Extended `ReceiptPaymentApiTest` to assert customer receipt exchange-rate persistence. Test prepared but not run.
- No base-currency selection, exchange-rate derivation, conversion, realized/unrealized FX, or posting behavior introduced; exchange-rate policy remains unresolved.
- Frontend build/browser verification pending; no tests/build were run.


### CHG-FIN-007 — Posted payment allocation foundation (AR/AP)
- Added `customer_receipt_allocations` and `supplier_payment_allocations` with unique payment/invoice pairs and foreign keys.
- Added allocation models/relations, `PaymentAllocationService`, and authenticated GET/POST API routes for allocations on Customer Receipt and Supplier Payment.
- Allocation is allowed only when both payment and invoice are `posted`; customer/supplier and currency must match. Branch authorization is checked for both documents. Amount must be positive and cannot exceed remaining payment amount or invoice outstanding. Uses row locks, decimal BCMath arithmetic, and accumulates repeated partial allocations for the same pair.
- Added feature assertions for customer receipt allocation and supplier payment allocation, including rejection when exceeding invoice outstanding. Tests prepared but not run.
- Posting lifecycle, reversals/unallocation, FX conversion, realized FX, payment-to-cash-bank movement, journal generation, and AR/AP control-account reconciliation remain unimplemented. No automatic outstanding report endpoint/UI in this change.
- No tests/build were run; frontend is unchanged for this change.


### CHG-FIN-008 — AR/AP outstanding API and workspace
- Added read-only `GET /api/v1/finance/ar/outstanding` and `GET /api/v1/finance/ap/outstanding` endpoints. Both require `finance.receipts-payments.view`, scope results to actor branch access, support branch/counterparty/date filters and pagination, and include invoice total, posted allocation total, and outstanding amount.
- Outstanding calculations include allocations attached to posted receipts/payments only; only posted invoices with positive outstanding are returned. No FX conversion or base-currency aggregation is performed; displayed amounts remain in invoice currency.
- Added AR/AP Outstanding tab in Finance workspace with customer/supplier invoice tables.
- Extended `ReceiptPaymentApiTest` to assert outstanding after partial customer receipt and supplier payment allocations. Tests prepared but not run.
- Static source review found literal escaped newline sequences in the two invoice model relation declarations, route declarations, and test imports from earlier allocation changes; these were corrected to actual line breaks in this change.
- No tests/build were run; browser verification pending.


### CHG-FIN-009 — Finance workspace resilience and allocation guard regression
- Repaired literal escaped newline sequences in `CustomerReceipt` and `SupplierPayment` relation declarations found during static source review; imports and method separation are now actual PHP line breaks.
- Finance workspace data loading now uses `Promise.allSettled` so a failed AR/AP request does not prevent cash/bank, reconciliation, receipt, payment, or other successful datasets from populating. Rejected requests are surfaced in the workspace error region.
- Extended receipt/payment allocation feature test to assert draft receipts and draft supplier payments are rejected before the fixture transitions them to `posted`.
- Tests prepared but not run. No frontend build or browser validation was run.


### CHG-FIN-010 — Payment allocation service input hardening
- `PaymentAllocationService` now validates allocation amount format and positivity at the service boundary before loading/locking receipt, payment, or invoice records. Accepted format: up to 16 integer digits and 4 fractional digits, consistent with the allocation API validation contract.
- Prevents malformed direct service calls (for example scientific notation) from reaching BCMath operations and failing with low-level numeric errors.
- Added feature regression test for malformed service input. Tests prepared but not run.

### CHG-FIN-011 — Bank reconciliation date-range regression coverage

- Fixed a duplicate PHPUnit test method declaration in `backend/tests/Feature/FinanceCashBankApiTest.php` by giving the second initial-statement-line persistence scenario a unique method name.
- Added a feature regression scenario asserting that a statement line dated outside the reconciliation statement period returns HTTP 422 and that the enclosing reconciliation and line are not persisted.
- No production behavior or business policy was changed.
- Test files were prepared but **not executed**. Per instruction, no GitHub Actions workflow was run for this change; runtime/database verification remains pending.

### CHG-ACC-005 — Journal posting/reversal lifecycle regression coverage

- Extended `backend/tests/Feature/JournalEntryApiTest.php` to assert that posting an already-posted journal is rejected with HTTP 422.
- Extended the same lifecycle scenario to assert that a second reversal for the same original journal is rejected with HTTP 422.
- These assertions codify the existing `JournalPostingService` state checks and one-reversal constraint; no production behavior or journal policy was changed.
- Tests were prepared but **not executed**. No GitHub Actions workflow was run; database/runtime verification remains pending.

### CHG-INV-006 — Stock transfer lifecycle duplicate-action regression coverage

- Extended `backend/tests/Feature/StockTransferApiTest.php` to verify that dispatching an already in-transit transfer with a new idempotency key is rejected with HTTP 422.
- Extended the same lifecycle scenario to verify that receiving an already received transfer with a new idempotency key is rejected with HTTP 422.
- Assertions verify duplicate requests do not append extra stock ledger rows, transfer legs, or outbox messages.
- No production behavior, transfer state vocabulary, or inventory policy was changed.
- Tests were prepared but **not executed**. No GitHub Actions workflow was run; MariaDB runtime verification remains pending.

### CHG-ACC-006 — Chart of Accounts server-side search

- Added optional `search` query support to `GET /api/v1/accounting/chart-of-accounts`; the backend validates search input to 100 characters and searches account code and account name while preserving existing permission checks, ordering, eager-loaded parent data, and pagination envelope.
- Added a search control and explicit no-result state to the Accounting workspace. Search submits to the backend and resets pagination to page 1; the frontend does not filter only the currently loaded page.
- Added feature tests covering search by account name and account code, plus rejection of search input longer than 100 characters.
- No schema, account classification vocabulary, journal behavior, or accounting policy was changed.
- Test prepared but **not executed**. Frontend lint/build and browser/API integration were not run; no GitHub Actions workflow was triggered.


## CHG-FIN-AUDIT-001 — Finance lifecycle input trust boundary

- Initial change-impact audit identified caller-controlled lifecycle/accounting inputs. Follow-up hardening is now applied to all three create endpoints:
  - Cash/bank transaction: caller-supplied `status`, `base_amount`, `exchange_rate`, and `journal_entry_id` are prohibited; backend assigns `draft`, sets journal reference null, and derives base amount only for IDR.
  - Bank transfer and bank reconciliation: caller-supplied `status` is removed; backend assigns `draft`.
- Cash/bank transaction, bank transfer and bank reconciliation creation are now draft-only at the API boundary. Cash/bank transaction creation rejects non-IDR accounts until FX policy is defined. Draft records do not post journals or mutate ledger balances.
- Regression coverage was added for caller-controlled fields and server-owned draft state; tests remain unexecuted.
- Do not guess FX quote direction, rate source/effective date, rounding, posting lifecycle or automatic account mapping. DEC-002 is resolved as IDR; FX policy, posting lifecycle and versioned account mapping must be design-confirmed before implementing non-IDR financial posting.
- Remaining follow-up: implement authorized posting commands with transaction locks, journal generation, ledger movement, outbox and idempotency. Foreign-currency support also requires approved quote direction, rate source/effective date and rounding policy.
- Verification: source-code inspection only. No tests, builds, GitHub Actions or runtime checks were run.


### CHG-FIN-012 — Server-owned draft lifecycle for bank transfers and reconciliation

- Removed caller-supplied `status` from bank transfer and bank reconciliation create request contracts. Both creation paths now assign `draft` server-side; clients cannot create a transfer or reconciliation directly in a caller-selected state.
- Updated Finance workspace forms to stop collecting/submitting those status values and to explain that posting/finalization are not yet available.
- Extended `FinanceCashBankApiTest` with malicious-input regression coverage: requests attempting to create these records as `posted` must persist as `draft`.
- Cash/bank transaction lifecycle and base amount are now server-owned for IDR draft creation. Posting and non-IDR conversion remain out of scope pending complete accounting and FX policy.
- Tests prepared but **not executed**. No frontend build, browser test, GitHub Actions workflow, or runtime verification was run.


### CHG-FIN-013 — Cash/bank transaction draft boundary and IDR base amount

- Cash/bank transaction creation now prohibits caller-supplied `exchange_rate`, `base_amount`, `status`, and `journal_entry_id`. New records are server-owned `draft` entries without a journal reference.
- For an IDR account, backend derives `base_amount` directly from the transaction `amount`; no FX conversion or rounding inference is involved.
- Non-IDR cash/bank transaction creation is explicitly rejected until foreign-currency quote direction, rate source/effective date and rounding policy are approved. Account and transaction currency must still match.
- Finance UI no longer exposes lifecycle/base amount inputs and explains the IDR-only draft boundary.
- Added regression tests for server-derived IDR base amount, prohibited caller fields, and non-IDR rejection. Existing matching fixtures now use draft status.
- Tests are prepared but **not executed**. No frontend build, browser test, GitHub Actions workflow, or runtime verification was run. Posting, journal generation, ledger movement and balance updates remain unimplemented.


### CHG-FIN-014 — Receipt/payment IDR draft boundary

- Customer Receipt and Supplier Payment creation now reject caller-supplied exchange rates and accept only IDR cash/bank accounts until the FX policy is approved.
- Both records remain server-owned drafts; this change does not implement posting, cash/bank ledger movements, journal generation or allocation state transitions.
- Finance UI no longer exposes exchange-rate inputs for receipt/payment draft creation and labels the supported currency scope.
- Added regression coverage for prohibited client exchange rates and non-IDR receipt/payment creation. Tests are prepared but **not executed**; no build, browser test, runtime check or GitHub Actions workflow was run.


### CHG-FIN-015 — Receipt/payment amount precision boundary

- Customer Receipt and Supplier Payment create APIs now accept amounts as decimal strings with at most 16 integer digits and 4 fractional digits. Scientific notation, excess fractional precision and zero values are rejected before persistence.
- Added regression cases for a five-decimal amount, scientific notation and zero amount. Existing IDR-only and server-owned draft behavior is unchanged.
- This validation does not define currency conversion, journal posting, or account mapping.
- Tests were prepared but **not executed**. No frontend build, runtime check or GitHub Actions workflow was run.

### CHG-FIN-016 — Bank transfer and reconciliation amount precision boundary

- Bank Transfer amount now requires a positive decimal string with up to 16 integer digits and 4 fractional digits; fee amount accepts a non-negative-format decimal string with the same precision ceiling.
- Bank reconciliation opening/closing balances and statement line amounts now require signed decimal strings with up to 16 integer digits and 4 fractional digits. Negative balances/statement amounts remain representable.
- Scientific notation and excess fractional precision are rejected at the request boundary instead of relying on database decimal coercion.
- Added feature regression cases for excess transfer precision, scientific-notation fee input, and excess statement-line precision.
- This change does not define fee accounting, transfer posting, reconciliation matching vocabulary, duplicate-match policy, or reconciliation finalization.
- Tests were prepared but **not executed**. No build, runtime check or GitHub Actions workflow was run.

### CHG-FIN-017 — Draft-only bank reconciliation matching and row locking

- Bank reconciliation matching now locks the reconciliation header and target line inside a database transaction before applying changes. Referenced cash/bank transactions are also locked when checked.
- Matching updates are rejected with HTTP 422 unless the reconciliation remains in `draft`; this prevents edits through the match endpoint after a non-draft lifecycle state has been assigned.
- Bank reconciliation creation locks each referenced cash/bank transaction while validating its account and statement-period membership.
- Added a feature regression case asserting that a non-draft reconciliation cannot have its matching line changed.
- This change does not define allowed `match_status` values, prevent a transaction from being matched across multiple lines/reconciliations, or implement reconciliation finalization. Those business rules remain unresolved and must not be inferred from the current schema.
- Tests were prepared but **not executed**. No build, runtime check or GitHub Actions workflow was run.

### CHG-FIN-018 — Bank transfer IDR-only draft boundary

- Bank Transfer creation now rejects non-IDR currencies after locking and validating both source and destination accounts. This aligns transfer creation with the already established IDR-only boundary for cash/bank transactions and receipt/payment drafts while FX quote, rate-source, effective-date and rounding policies remain unresolved.
- Added a feature regression case proving a same-currency EUR transfer is rejected and no transfer header is persisted.
- Transfer remains draft-only; no cash/bank ledger movement, fee posting, journal generation, or balance mutation is introduced.
- Tests were prepared but **not executed**. No build, runtime check or GitHub Actions workflow was run.

### CHG-FIN-019 — Bank Transfer lifecycle audit and fee visibility

- Audited the Bank Transfer controller, model, migration, route middleware, feature tests and Finance workspace.
- Confirmed the create endpoint locks both account rows in ascending ID order, rejects identical source/destination accounts through request validation, requires both accounts active, enforces matching account/transfer currencies, checks access to both account branches, forces server-owned draft status, and relies on a unique database constraint for transfer number.
- Confirmed the route uses the existing idempotency middleware. This protects retries that reuse the same actor/route/key/payload; it does not establish a business-level duplicate-transfer detection policy for new keys or different document numbers.
- No same-branch-only restriction was introduced: current authorization permits a transfer when the actor can access both account branches, and the reviewed source does not establish a prohibition on cross-branch transfers.
- Finance workspace now displays the stored transfer fee and explicitly communicates that transfer creation is IDR-only and draft-only; fee accounting, balance movement and journal posting are not implemented.
- Fee expense mapping, fee treatment, cross-branch accounting, posting/reversal lifecycle and semantic duplicate detection remain unresolved business decisions. No behavior was invented for these areas.
- Tests were prepared but **not executed**. No frontend build, runtime check or GitHub Actions workflow was run.

### CHG-FIN-020 — Proposed Bank Transfer business policy

- Added `docs/FINANCE_BANK_TRANSFER_POLICY.md` to consolidate five proposed decisions: inter-branch scope, fee treatment, approval/SoD, posting/journal/reversal and duplicate prevention.
- Distinguished source-supported requirements from proposals. The source document supports versioned approval snapshots, granular branch scope, explicit business commands, posted-document immutability and traceable journal reversal; it does not set Bank Transfer thresholds, fee COA mapping, Bank Transfer journal semantics, accounting transfer-in-transit treatment or business duplicate keys.
- Proposal: permit inter-branch transfer within one legal entity subject to access to both branches; treat fee separately as source-account expense through configurable COA mapping; use configurable versioned approval without hardcoded thresholds; post through an explicit atomic command; use reversal rather than editing posted data; combine request idempotency with business duplicate warnings.
- Transfer-in-transit accounting is explicitly conditional and requires Finance/Treasury confirmation; inventory in-transit rules are not assumed to define bank-transfer accounting.
- **Status: PROPOSED / NOT APPROVED.** Business-owner decisions remain required before migration, workflow, posting, journal, balance, reversal or duplicate-block implementation.
- Documentation-only change. No application code, schema or API behavior changed. Tests/build/runtime checks and GitHub Actions were not run.

### CHG-FIN-021 — Bank Transfer policy approval and implementation gate

- Recorded the user's approval of the six Bank Transfer policy areas on 2026-12-13. Approved baseline: inter-branch within one legal entity with both-branch access; source-account fee; configurable approval bands (<= IDR 10m: one Finance Supervisor; > IDR 10m–IDR 100m: one Finance Manager; > IDR 100m: Finance Manager then Finance Director); conditional in-transit based on settlement confirmation; explicit posting/open-period/balanced-journal/reversal; request idempotency plus scoped external reference and audited duplicate warning.
- Thresholds and approver roles are configurable defaults, not hardcoded constants. Maker self-approval is prohibited. IDR-only remains until FX policy approval.
- Audited existing migrations/models: workflow version, workflow request hash, resolved approval request steps and append-only approval actions exist; COA, journal source links and unique journal reversal structures exist; cash/bank account already links to branch and GL account.
- Identified blocking integration gap: `approval_requests.branch_id` is required and singular, but an approved inter-branch transfer requires scope/authorization to cover both branches. This must be solved additively before wiring Bank Transfer into approval.
- Identified missing Bank Transfer schema/lifecycle capabilities: external bank reference, approval integration, settlement state/timestamps, posting/reversal references, fee/transit COA mapping, posting and settlement orchestration. Existing schema must not be treated as if these features already exist.
- No application behavior or schema changed in this increment. This is an approved policy record and source/schema audit. Tests/build/runtime checks and GitHub Actions were not run.

## Latest increment — CHG-FIN-022 Bank Transfer integration audit

| Item | Audited current contract | Implementation consequence |
|---|---|---|
| Database | MariaDB 10.11 is the project target; SQLite is the backend example default; other Laravel drivers are configured but not proven for this feature | Design migration for the target engine and explicitly validate nullable unique-reference behavior before claiming portability |
| Workflow | `WorkflowController::submit` requires one `branch_id`; branch filter and role approver resolution use that one branch | Add a backward-compatible multi-branch approval context; preserve existing Sales/Purchase Order behavior |
| Journal posting | `JournalPostingService` owns draft-to-posted validation, open-period/date check, balanced base-currency lines, active-account check and reversal journal creation | Reuse the service; do not create a parallel posting implementation or bypass period/reversal controls |
| Branch authorization | `User::canAccessBranch` is the branch access contract; transfer draft creation checks both account branches | Approval submission and decisions must preserve source and destination branch access |
| Permissions/roles | Generic Finance cash/bank and workflow permissions exist; Bank Transfer-specific lifecycle permissions and named Finance approver role provisioning were not found in the inspected seeder | Define least-privilege transfer permissions and configure roles/assignments before activating approval/posting |
| Bank Transfer lifecycle | No transfer-to-journal, cash/bank ledger movement, settlement, transit clearing or reversal orchestration exists | Implement lifecycle commands in separate increments after schema and workflow scope are ready |

**Status:** documentation and source audit only. No application schema, backend or frontend behavior changed. Tests/build/runtime checks and GitHub Actions were not run.

**Next action:** design the additive multi-branch approval scope and Bank Transfer lifecycle schema against MariaDB 10.11, including FK relationships, model/API consumers, and the existing workflow and journal contracts. Do not expose posting until mappings and workflow configuration are valid.

## Latest increment — CHG-FIN-023 Bank Transfer lifecycle schema foundation

| File/component | Change | Boundary |
|---|---|---|
| `2026_12_13_090000_extend_bank_transfer_lifecycle.php` | Additive lifecycle columns on `bank_transfers`, multi-branch approval scope table, and configurable Bank Transfer COA mapping table | Does not change existing transfer creation or expose posting |
| `BankTransfer` model | Added approval, journal, reversal, external-reference and settlement/audit fields and relations | No lifecycle state transitions implemented |
| `ApprovalRequest` model | Added `branchScopes()` and `scopedBranches()` relations | Existing workflow submission still scopes one branch until a separate backward-compatible workflow increment |
| `ApprovalRequestBranchScope` | New model for unique approval-request/branch pairs | No rows are populated automatically |
| `BankTransferAccountMapping` | New model for configurable mapping key to Chart of Accounts | No default COA IDs/codes or mapping rows are assumed |
| `BankTransferSchemaTest.php` | Added schema-column, repeatable external-reference and mapping-relation regression coverage | Tests are prepared but not executed |

**Historical note:** CHG-FIN-023 initially added a unique external-reference index on `(from_account_id, external_bank_reference)`. CHG-FIN-025 supersedes that choice through a later additive migration so repeated references can be warned on and audited overrides can be recorded. The original migration remains unchanged.

**Status:** additive schema/model foundation committed. Approval resolver integration, permissions, mapping administration, duplicate warnings/overrides, journal creation/posting, settlement, reversal orchestration and frontend remain outstanding. Tests/build/runtime checks and GitHub Actions were not run.

## Latest increment — CHG-FIN-024 Bank Transfer multi-branch workflow integration

| Area | Implementation | Verification boundary |
|---|---|---|
| Workflow source adapter | `WorkflowController` recognizes `bank_transfer`, locks transfer and both account rows, checks active accounts, branch assignments, matching currency, amount and currency against the source document | Source inspected; tests not executed |
| Branch authorization | Submitter access to both account branches is required. Primary `approval_requests.branch_id` remains the source branch; both branches are snapshotted in `approval_request_branch_scopes` | No branch scope is accepted from client input |
| Approver resolution | Branch-filtered workflow steps resolve only active users with access to every scoped branch, or super administrators; approver user IDs remain snapshotted | Existing role/user workflow definitions and published versions reused |
| Segregation of duties | Maker excluded during approver resolution and rejected again at decision time; decision rechecks all branch scopes | No role names or assignments are assumed/provisioned |
| Document integrity | Bank Transfer snapshot hash is generated from locked source/account data and rechecked before each decision; mutations invalidate approval | Hash excludes workflow status and approval reference so legitimate state transitions do not invalidate the source snapshot |
| Lifecycle status | Existing workflow outcomes are synchronized to Bank Transfer status; outbox and append-only approval actions remain in use | No journal posting, settlement, transit clearing or reversal behavior activated |
| Regression coverage | Added success, submitter-scope denial and approver-scope denial scenarios in `ApprovalWorkflowApiTest.php` | Tests were added but not executed |

**Status:** CHG-FIN-024 implementation and test authoring committed. Existing one-branch Sales/Purchase Order/generic workflow contract retained. Tests/build/runtime checks and GitHub Actions were not run.


## Latest increment — CHG-FIN-025 Bank Transfer duplicate detection and audited override

| File/component | Change | Boundary |
|---|---|---|
| `2026_12_13_110000_allow_audited_bank_transfer_external_reference_duplicates.php` | Additive migration removes the external-reference unique index; rollback recreates it | Original CHG-FIN-023 migration remains unchanged; rollback can fail if repeated references have been stored |
| `FinanceCashBankController::storeTransfer` | Searches same-source candidates by exact transfer signature OR matching external reference; returns HTTP 409 warning unless override is requested | Transfer remains draft; no posting/settlement semantics added |
| `BankTransferDuplicateOverrideAudit` and migration | Corrected namespace declarations and wired actor, candidate IDs, matched criteria, reason and timestamp into the transactional create flow | Eloquent update/delete operations are rejected; privileged direct SQL remains outside the application immutability boundary |
| Permission seeder | Confirms the dedicated `finance.bank-transfers.duplicate.override` permission is present and used by the controller | No Finance role assignment or user provisioning is assumed |
| `BankTransfer` model | Exposes duplicate override audit relation and removes duplicate fillable declaration | No lifecycle behavior added |
| Feature/schema tests | Covers warning, authorized override/audit, permission denial and repeatable external reference | Tests are authored but not executed |

**Consistency and concurrency:** source and destination account rows are locked in ascending ID order before duplicate lookup and transfer creation. This serializes same-source creation where the database honors row locks. MariaDB concurrency behavior has not been exercised. Existing idempotency middleware wraps the operation; rejected 4xx responses release the key, while successful responses are replayed for the same key/payload. Use a fresh key for the override request.

**Decision:** external bank reference is a duplicate signal scoped to the source account, not a hard uniqueness constraint. Repeated references are permitted only after warning review and, when duplicates are detected, explicit permission plus a mandatory reason and audit.

**Status:** implementation and regression test authoring committed. Tests, migrations, build/runtime checks and GitHub Actions were not run. MariaDB 10.11 migration and concurrency validation remain pending.


## Latest increment — CHG-FIN-026 Bank Transfer journal integration audit

| Area | Verified foundation | Blocking gap |
|---|---|---|
| Journal posting | `JournalPostingService::post` locks journal/lines, checks draft state, open period/date, active COA accounts, minimum lines and balanced base debit/credit | Does not generate Bank Transfer journal or cash/bank ledger effects |
| Journal reversal | `JournalPostingService::reverse` creates and posts a traceable reversing journal, prevents a second reversal and requires original period open | Does not orchestrate recovery/compensating bank movement after external settlement |
| Source traceability | `journal_source_links` table has a source-role unique constraint; Bank Transfer has journal and reversal journal references | No `JournalSourceLink` model found; Bank Transfer source link creation not implemented |
| Account mapping | `BankTransferAccountMapping` model/table exists; bank GL accounts are available through `CashBankAccount.gl_account_id` | No approved/seeded mapping keys or rows for fee expense and transfer-in-transit |
| Settlement | Bank Transfer has `settlement_confirmed_at/by` | No settlement journal reference or settlement-clearing command exists |
| Journal numbering | `journal_entries.journal_no` is unique | No journal-number sequence/generator contract found; product `SerialNumber` model is unrelated |
| Authorization | Generic `accounting.journals.post/reverse` permissions exist | Bank Transfer-specific post/settlement authorization contract is not defined/provisioned |

**Decision boundary:** no posting code or schema was activated in CHG-FIN-026 because journal numbering, stable mapping keys, settlement journal linkage and treasury-specific permissions are not established. These are policy/contract gaps, not implementation details to guess. The detailed audit and implementation gate are recorded in `docs/FINANCE_BANK_TRANSFER_POLICY.md` section 13.

**Verification:** repository source inspection only. No tests, migrations, build/runtime checks or GitHub Actions were run. PR remains the existing PR #4; no branch was created and no merge was performed.
