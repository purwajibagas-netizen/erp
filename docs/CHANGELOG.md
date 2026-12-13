# Changelog — ERP Single Company

All material repository changes are recorded here. This log does not replace the detailed Development Registry.

## 2026-12-13

### CHG-FIN-015 — Receipt/payment amount precision
- Receipt and payment creation now validate decimal-string amounts with up to 16 integer digits and 4 fractional digits; zero, scientific notation and excess precision are rejected before persistence.
- Added regression coverage for zero, scientific notation and excess fractional precision.
- Tests were prepared but not executed. No build, runtime check or GitHub Actions workflow was run.

### CHG-ACC-006 — Chart of Accounts server-side search
- Added optional server-side search by account code or account name to the existing Chart of Accounts list API, capped at 100 characters, retaining authorization, sort order, parent relation data, and pagination metadata.
- Added the corresponding Accounting workspace search form, reset action, and distinct no-result message. The frontend requests filtered pages from the backend instead of filtering only the current page in memory.
- Added feature regression tests for code/name matching and rejection of overlong search input.
- No database schema or accounting business policy changed.
- Verification status: test prepared but **not executed**; frontend lint/build and browser integration were not run. No GitHub Actions workflow was triggered.

## 2026-12-12

### CHG-SO-002 — Sales and Purchasing draft maintenance
- Added idempotent `PUT /api/v1/sales/orders/{salesOrder}` and `PUT /api/v1/purchasing/orders/{purchaseOrder}` endpoints.
- Updates lock the order header, permit changes only while status is `draft`, recheck branch access and active business partners, validate every line again, recalculate totals with `DecimalAmount`, replace details in the same transaction, and write `SalesOrderDraftUpdated` / `PurchaseOrderDraftUpdated` outbox events.
- Added draft-edit workflows to Sales and Purchasing workspaces. Users can load an existing draft into the form, edit header/detail, update it with an idempotency key, or cancel edit mode. Non-draft rows do not expose edit actions.
- Hardened idempotency expiry handling: expired rows are now reused under a row lock rather than deleted before the unique-key insert. This avoids an InnoDB gap-lock race observed in the independent HTTP concurrency test.
- Regression coverage verifies Sales and Purchase draft updates recalculate totals, replace lines, preserve document numbers, and emit outbox events.
- Verification: CI run `48903084250` passed all jobs. Laravel 13: 80 passed / 490 assertions; MariaDB 10.11: 88 passed / 598 assertions; React lint and production build passed.
- Remaining acceptance gates: browser E2E/UAT, order-list pagination/search, and production deployment validation.

### CHG-INV-005 — Canonical stock dimensions and ledger reconciliation foundation
- Added canonical stock_dimensions keyed by branch, warehouse, product, variant, location, batch and serial identifiers; existing stock balances, ledger entries and reservations are backfilled to canonical dimensions.
- Added warehouse locations, batch and serial-number reference tables/models. StockDimensionService validates product tracking type, product/variant ownership, warehouse-location ownership and batch/serial product ownership. Batch/serial status remains nullable because the source specification does not define lifecycle values.
- Linked stock balances, stock reservations and stock ledger rows to stock_dimension_id. Stock balances now use dimension uniqueness and include quarantine/damaged quantities; stock ledger includes branch, unique transaction UUID, qty_in/qty_out, source document/line identifiers, transaction/posted timestamps and nullable cost columns.
- Updated manual adjustment, reservation, Goods Receipt, Delivery Order and Stock Transfer posting to resolve and persist canonical dimensions. Tracked products remain blocked in posting workflows until batch/serial data is carried end-to-end; the schema foundation alone is not considered operational batch/serial support.
- Enforced append-only behavior at the StockLedger Eloquent model boundary. Available quantity excludes quarantine, damaged and reserved stock; in-transit remains separate.
- Added GET/POST inventory APIs for batches, serial numbers and warehouse locations. Batch creation validates tracking type and expiry-required configuration; serial creation validates product and batch ownership; location access is scoped to warehouse access. All writes use idempotency middleware.
- Added Inventory Workspace forms and recent-record lists for batch, serial and warehouse-location master data. Tracked-product movements remain blocked until the complete receiving, reservation, transfer and delivery lifecycle can carry these identifiers and update serial status atomically.
- DEC-001 remains open. unit_cost and total_cost are nullable; no FIFO or Moving Weighted Average costing behavior was invented.
- Verification: CI run 48906904576 passed all jobs. Laravel 13: 86 passed / 532 assertions (8 skipped); MariaDB 10.11: 94 passed / 640 assertions; React lint and production build passed.
- Remaining acceptance gates: batch/serial receipt, reservation, transfer and delivery workflows; Stock Opname; ledger-to-balance reconciliation; valuation/cost adjustment; warehouse picking/packing/tasks; browser E2E and UAT.

## 2026-12-11

### CHG-DB-001 — MariaDB 10.11 integration CI and migration compatibility
- Added a dedicated CI job using MariaDB 10.11, matching the master architecture's target database baseline.
- The first MariaDB run exposed an automatically generated exchange-rate index identifier exceeding MariaDB's 64-character limit. The index now uses the explicit short name `exchange_rates_effective_pair_idx`.
- MariaDB then exposed a migration dependency defect: `supplier_products` and customer price-list items referenced `products` before the catalog migration created it. Moved the commercial master-data migration after the product catalog migration; no table/column or business contract was changed.
- Verification: CI run `48854988860` passed all three jobs. MariaDB 10.11 ran 74 Laravel tests / 424 assertions; SQLite Laravel tests, React lint and production build also passed.
- Added a multi-item Delivery Order rollback regression: when a later line becomes unfulfillable, earlier stock, reservation, Sales Order, ledger and outbox effects remain unchanged. CI run `48855939341` passed all three jobs; MariaDB 10.11 ran 74 Laravel tests / 424 assertions. This verifies fresh-schema migration compatibility, test-suite behavior and transaction rollback atomicity on MariaDB 10.11. It does not establish concurrent multi-connection race safety, production data upgrade safety, or browser E2E.


### CHG-INV-004 — Reservation and delivery allocation regression coverage
- Added regression tests proving that multiple draft Delivery Orders cannot allocate more than the active reservation and that reservation release cannot invalidate quantities already allocated to draft Delivery Orders.
- Confirmed CI run `48853780269` passed on commit `8868706`: Laravel test job, React lint and production build succeeded.
- Updated reservation and Delivery Order change records to distinguish CI verification from pending MariaDB locking/concurrency and browser E2E acceptance gates.
- No change to business policy: reservation remains explicit, without automatic expiry or backorder; fulfillment remains explicit and SO-linked; partial delivery remains supported.


### CHG-WF-001 — Versioned approval workflow foundation

- Added workflow definition, immutable version/step, approval request, routing snapshot and append-only decision action tables.
- Added protected APIs to create definitions and draft versions, publish versions, submit approval requests, view approver inbox, approve, reject, request changes and resubmit revision-required documents.
- Added role/user approver resolution with branch scope, optional currency and amount conditions, serial/parallel routing, self-approval prevention and immutable request routing snapshots.
- Added transactional outbox events `ApprovalRequestSubmitted` and `ApprovalDecisionRecorded`.
- Added workflow permission codes and feature tests for serial approval progression and revision resubmission.
- Documented contract and outstanding policy/integration gaps in `docs/WORKFLOW_APPROVAL.md`.
- Verification: CI run `48830151684` passed 54 Laravel tests / 294 assertions; React lint and production build passed. Added regression coverage for parallel approval completion and published workflow/step immutability. SQLite CI does not establish MariaDB compatibility or production worker behavior.
- Department routing, SLA/escalation/delegation, source-document hash verification, material-change invalidation, approval UI and posting integration remain outstanding.


### CHG-SS-001 — Idempotency and transactional outbox foundation

- Added additive `idempotency_keys` and `outbox_messages` tables.
- Added `IdempotencyMiddleware` to Sales Order and Purchase Order creation. The endpoints require an `Idempotency-Key`; successful responses are replayed for the same authenticated user, route and request payload, while payload mismatch returns HTTP 409. A five-minute processing lease permits recovery from abandoned in-progress requests.
- Added transactional outbox records for `SalesOrderDraftCreated` and `PurchaseOrderDraftCreated`; the rows are inserted in the same database transaction as their order header and lines.
- Added `php artisan outbox:publish` with claim leasing, event dispatch, failure recording and exponential retry. Delivery is at-least-once; consumers must deduplicate using `event_id`.
- Added feature coverage for idempotent replay, payload mismatch, order/outbox atomic persistence and outbox dispatch.
- Verification: CI run `48827542121` passed 49 Laravel tests / 264 assertions; CI run `48827929376` passed 50 Laravel tests / 267 assertions, React lint and production build after frontend idempotency integration.
- MariaDB runtime, production queue/worker scheduling, notification delivery, workflow/approval, and private attachment authorization remain outstanding.


### CHG-SP-002 — Branch-scope regression test isolation

- Corrected the multi-item order authorization test to clear cached authentication guards before switching from the order creator to a second, unauthorized user. The controller's branch authorization check was already present; the test had retained the first resolved identity across the two requests.
- Confirmed order line and subtotal calculations use the `DecimalAmount` helper's string/integer arithmetic and half-up rounding; corrected the stale precision-risk note in the Development Registry.
- Verification: CI run `48826163514` passed 47 Laravel tests / 250 assertions, React lint and production build.
- MariaDB runtime and browser end-to-end verification remain outstanding.



### CHG-MD-008 — Customer price list item update
- Added protected `PATCH /api/v1/master-data/price-lists/{priceList}/items/{item}` for product, optional variant, unit, minimum quantity, unit price and discount rate.
- The endpoint verifies that the item belongs to the requested price list and validates the effective product/variant and product/unit-type relationships on partial updates.
- Added feature coverage for successful updates, invalid product references and cross-price-list item access.
- Added item editing to the commercial master data UI. Duplicate-item and quantity-tier overlap policies remain unspecified and are not enforced.
- CI run `48810845980` passed: 42 Laravel tests / 227 assertions, React lint and production build. MariaDB runtime and browser end-to-end verification remain outstanding.

### CHG-MD-007 — Customer price list header update
- Added protected `PATCH /api/v1/master-data/price-lists/{priceList}` with partial updates for code, name, currency, validity dates and active status.
- Validity dates are checked as a combined effective range, including when only one boundary is changed. No duplicate/overlap rule for price list records or items was introduced.
- Added API feature coverage for partial update, preserved fields and invalid effective date range.
- Added the edit workflow to the commercial master data UI.
- CI run `48809883811` passed: 41 Laravel tests / 207 assertions, React lint and production build. MariaDB runtime and browser end-to-end verification remain outstanding.



### CHG-BOOTSTRAP-001 — Initial workspace scaffold
- Added Laravel 13 backend scaffold under \`backend/\` and React + TypeScript + Vite under \`frontend/\`.
- Bootstrap run \`48734383070\` passed. Baseline CI run \`48734758489\` passed.
- API v1 and ERP shell passed CI run \`48735347966\`.

### CHG-CORE-ORG-001 — Core & Organization initial schema
- Added a new additive migration for currencies, singleton company profile, branches, warehouses, exchange rates, financial years and financial periods.
- Added Eloquent models and relationship definitions for those entities.
- Added schema feature tests covering company singleton behavior, optional base currency, branch/warehouse ownership, unique codes, exchange rates and financial-period relationships.
- Preserved DEC-002: base currency remains nullable until the business confirms the company's base currency.
- No authenticated CRUD endpoints are exposed yet. Identity/access design is a prerequisite for exposing organization data.
- Document numbering remains deferred pending atomic allocation and reset-scope design.
- Verification: GitHub Actions run `48735862465` completed successfully. Laravel test job, React lint and production build all passed.

### CHG-IDENTITY-001 — Sanctum SPA authentication and RBAC foundation
- Selected Laravel Sanctum 4.x cookie/session authentication for the first-party React SPA, following Laravel 13 documentation.
- Added stateful API middleware, Sanctum/CORS configuration, session cookie environment settings, and API login/logout/current-user endpoints.
- Login rejects inactive users and is rate-limited by normalized email plus IP. Public registration is intentionally absent.
- Added roles, permission catalog, role assignments, branch access and warehouse access schema; added Gate integration and user scope methods.
- Added authentication and authorization feature tests.
- Dependency lock and CI verification are pending. Browser/domain integration remains environment-dependent and is not yet verified.

### Next
- Continue implementation according to the Development Registry and verify the organization frontend milestone.

### CHG-IDENTITY-002 — First administrator and authenticated frontend
- Added the guarded \`erp:admin:create\` CLI command. It only creates the first account when the users table is empty; password input is interactive and validated.
- Removed the scaffold's default demo-user seeding. Database seeding now creates an idempotent permission catalog only.
- Added a React login screen using the Sanctum CSRF-cookie flow, cookie credentials, authenticated session bootstrap, current-user display and logout.
- Added a Vite development proxy for \`/api\` and \`/sanctum\` to the Laravel API.
- Verified by Actions run \`48737055739\`: 16 Laravel tests passed (52 assertions); React lint and production build passed.
- The login flow is implemented but browser/domain deployment integration is not verified. Production must use HTTPS and correctly configure same-site cookie scope, Sanctum stateful domains and allowed CORS origins if cross-origin subdomains are used.


### CHG-ORG-002 — Protected financial master data APIs
- Added currency list/create/update and exchange-rate list/create endpoints with permission checks, validation, and pagination.
- Added financial-year list/create and financial-period list/create endpoints.
- Rejects overlapping financial-year ranges, overlapping periods, periods outside their financial year, non-positive exchange rates, and same-currency exchange pairs.
- Added exchange-rate view/manage permission codes to the idempotent permission seeder.
- No period close/reopen endpoint is exposed until accounting posting and audit requirements are implemented.
- Verification: GitHub Actions run \`48737403214\` passed Laravel tests, frontend lint and production build for the preceding organization API milestone. Verification: GitHub Actions run `48738185804` passed. Laravel 23 tests (80 assertions), React lint, and production build all passed.


### CHG-ORG-003 — Organization and financial master data frontend
- Replaced the organization/master-data placeholder with API-connected workspace screens for company profile, branches, warehouses, currencies, exchange rates, financial years and periods.
- Added profile update and create/list flows for master records, with permission-gated write forms, loading/empty/error feedback, and responsive tables.
- Preserved nullable base currency behavior while DEC-002 remains unresolved; the UI does not assign a default currency.
- Update flows for all master entities, browser end-to-end verification, and MariaDB compatibility remain outstanding. Period close/reopen is not exposed.
- Frontend CI verification is pending for this milestone.

### CHG-ORG-004 — Master data frontend refinement
- Added edit flows for branches, warehouses and currencies using existing PATCH endpoints.
- Replaced manual branch/currency identifiers with API-backed selectors for warehouse and exchange-rate entry.
- Added server pagination controls and permission-based tab visibility for organization/master data views.
- Exchange-rate and financial-year update endpoints are not present in the current API and therefore remain create/list only.
- CI run `48790829152` passed: Laravel tests, React lint and production build. Browser integration and MariaDB verification remain pending.

### CHG-ID-001 — Identity administration foundation
- Added protected APIs for user listing, creation, update, role assignment, branch/warehouse scope assignment, role listing, custom-role creation/update, and permission-catalog reads.
- Added React administration workspace for users, roles, permissions, and organization scope assignments.
- Protected system roles from API mutation; only super administrators can grant super-admin role; the last active super administrator cannot be demoted or deactivated.
- Restricted company-wide branch creation to super administrators after authorization audit identified an escalation path for branch-scoped managers.
- CI run `48793896161` passed: 29 Laravel tests / 100 assertions, React lint, and production build. Browser end-to-end and MariaDB verification remain pending.

### CHG-ID-002 — Privilege delegation hardening
- Prevented identity administrators from assigning roles or custom-role permissions that exceed their own effective permission set.
- Updated the UI to show only roles and permissions the current administrator may delegate.
- Aligned branch creation controls in the UI with the super-administrator-only backend policy.
- CI run `48794361247` passed: 30 Laravel tests / 102 assertions, React lint, and production build.

### CHG-MD-001 — Master Data catalog foundation
- Added additive schema for hierarchical product categories, brands, units, effective-dated global unit conversions, products, variants, barcodes, product-specific UOM conversions, and batch tracking configuration.
- Added protected paginated APIs for category/brand/unit/product reads and creation/update; global UOM conversion creation; product variant/barcode and product UOM conversion creation; batch configuration update.
- Added validation for unique master codes/SKUs/barcodes, positive conversion factors, compatible unit types, product type/tracking compatibility, and product-base-unit conversion relationships.
- Added React Master Data workspace for product/category/brand/unit/global UOM conversion listing and creation.
- Costing configuration remains intentionally deferred pending DEC-001 (Finance + Inventory decision). No stock ledger, balance, reservation, valuation or posting API is claimed in this milestone.
- CI run `48795511805` passed: 34 Laravel tests / 115 assertions; React lint and production build passed. Browser end-to-end and MariaDB compatibility remain unverified.

### CHG-MD-002 — Product tracking master data UI and API hardening
- Added list APIs and frontend workspaces for product variants, barcodes and batch configuration.
- Added product selection, variant JSON attributes validation, barcode unit selection and batch policy controls.
- Serialized primary barcode replacement and product-specific UOM conversion overlap validation with product row locks.
- Added tests for variant creation, barcode creation, batch configuration, list endpoints and overlapping conversion periods.
- CI run `48796311316` passed: 36 Laravel tests / 130 assertions; React lint and production build passed.

### CHG-MD-003 — Customer, supplier and commercial master data
- Added additive tables for customer/supplier groups, customers, suppliers, supplier-product relationships, customer price list headers and price list items.
- Added protected list/create/update APIs for customers, suppliers and their groups; supplier-product association with one preferred supplier per supplier/product lock scope; customer price list header and item creation.
- Added validation for unique codes/emails, non-negative credit limits/prices/quantities, valid price-list dates, product/unit compatibility and variant ownership.
- Added React workspace tabs for customer groups, customers, supplier groups, suppliers, supplier products and customer price list headers.
- Preserved source schema terminology for `payment_terms_days` as a string field; no implicit reinterpretation of the source's VARCHAR definition.
- CI run `48796972975` passed: 37 Laravel tests / 149 assertions; React lint and production build passed. Browser end-to-end and MariaDB compatibility remain unverified.


## CHG-MD-004 — Commercial master data hardening and price list items

- Corrected preferred supplier serialization and uniqueness scope to the product, not supplier; added regression coverage.
- Added a paginated customer price list item read endpoint with product, variant, and unit relationships.
- Added customer price list item management UI for selecting a price list, viewing existing items, and creating new item prices.
- Verification: GitHub Actions run `48798924710` passed Laravel 13 tests and React TypeScript checks.
- Remaining: MariaDB runtime, browser end-to-end, customer/supplier edit UI, and confirmation of price-list duplicate/overlap policy from approved requirements.


## CHG-MD-005 — Commercial master data edit workflows

- Added frontend edit actions and PATCH submission for customer groups, customers, supplier groups, and suppliers using the existing protected API routes.
- Edit forms include active/inactive status selection; switching tabs clears the current edit state.
- Added feature coverage for updating all four commercial record/group types.
- Verification: GitHub Actions run 48800589735 passed Laravel 14 tests and React lint/build. MariaDB runtime and browser end-to-end testing remain outstanding.


## CHG-MD-006 — Supplier product update workflow

- Added protected PATCH endpoint for existing supplier-product relationships.
- Supplier/product identity is immutable through this endpoint; editable attributes are supplier SKU, last price, lead time, minimum order quantity and preferred status.
- Preferred supplier reassignment uses a product-row lock and clears the preferred flag only for other supplier links of that product.
- Added feature coverage for updating relationship attributes and moving the preferred flag to another supplier for the same product.
- Verification: GitHub Actions run 48808500604 passed Laravel tests and React lint/build. MariaDB runtime and browser end-to-end verification remain pending.
- Customer price-list duplicate/overlap rules were not added: the source schema describes the item index but does not define a uniqueness or tier-overlap policy.


## CHG-SP-001 — Multi-item Sales Order and Purchase Order foundation

- Added additive header/detail schema and Eloquent models for Sales Orders and Purchase Orders; each document supports multiple lines with unique line numbers.
- Added permission-protected draft create/list APIs with branch access checks, product/unit/variant validation, backend line/subtotal calculation, and atomic persistence of header plus all items.
- Added dedicated `sales.orders.*` and `purchasing.orders.*` permissions and feature tests for multi-item persistence, empty-line rejection and rollback when a later line is invalid.
- Draft identifiers use UUID-backed temporary document numbers; final document numbering remains deferred. Tax remains zero pending DEC-003. Posting, approvals, reservations, delivery/receipt and invoice matching are out of scope.
- Added an initial React transaction workspace for Sales and Purchasing with multi-item rows, add/remove controls, branch/partner/currency/product/unit selectors, quantity, price, discount, estimated subtotal and API submission. Server-side totals remain authoritative.
- Corrected the draft optional document number handling and implemented the controller's success/data/meta response envelope. CI run `48816349551` passed Laravel tests and React lint/build for the API response correction.
- Added a dedicated paginated variant-list request to the transaction workspace; the UI filters variants by selected product rather than relying on product-list embedding. The endpoint requires `master-data.products.view`, so transaction roles must include this read permission while the UI uses this reference-loading design.
- CI run `48817043791` passed: Laravel test job, React lint and production build. The CI result validates the committed code on SQLite/CI runtime, not MariaDB compatibility or browser end-to-end behavior.
- Follow-up audit: transaction and reference lists currently display only the first 50 records; add server pagination/search. Draft detail/update is not implemented. The controller currently converts decimal strings to PHP floats for line calculations; replace this with exact decimal arithmetic and add precision regression tests before financial production use.


## CHG-WF-002 — Sales and Purchase Order approval source integration

- Bound workflow submission for `sales_order` and `purchase_order` to existing source records. The adapter locks the source row, validates branch, currency, amount and source status, and computes a SHA-256 hash from the persisted header and ordered detail lines; caller-provided hashes are not trusted for these document types.
- Synchronized order lifecycle with approval: submission sets `pending_approval`; approval, rejection and request-changes update the source to `approved`, `rejected` or `revision_required`. Resubmission recomputes a new source snapshot.
- Before each decision, the source is re-locked and re-hashed. A changed source invalidates the request and records `ApprovalRequestInvalidated` in the outbox instead of allowing a stale approval.
- Added feature coverage for Sales Order submission/approval and Purchase Order amount mismatch rejection. Existing generic workflow tests now use a non-order document type so reserved Sales/Purchase Order adapters cannot be bypassed with synthetic document IDs.
- CI run `48832314907` passed: 56 Laravel tests / 306 assertions, React lint and production build. This run validates the final source-first locking change. MariaDB runtime and browser end-to-end remain unverified. Approval does not post orders or reserve stock; notification listeners and approval UI remain outstanding.


## CHG-WF-003 — Approval inbox and workflow configuration UI

- Added an Approval workspace with a permission-aware inbox, per-task comments, confirmation before approve/reject/request-changes, and explicit empty/loading/error states.
- Added workflow definition listing, single-role serial/parallel draft creation, immutable version creation and explicit publish action. Role selection uses the existing protected identity roles endpoint and requires `identity.roles.view` in addition to workflow management permission.
- Added `Ajukan approval` actions to draft Sales/Purchase Order lists. Submission sends source ID, branch, transaction amount and currency; the backend source adapter computes the authoritative document hash.
- Responsive styles follow the existing ERP workspace patterns. Approval controls remain hidden or disabled according to permissions; backend authorization remains authoritative.
- Added regression coverage proving that a changed Sales Order snapshot invalidates a pending approval before a decision can be recorded.
- CI run `48833558235` passed: 57 Laravel tests / 312 assertions, React lint and production build. MariaDB runtime and browser end-to-end verification remain outstanding.

### CHG-SS-002 — Approval notification inbox and outbox consumer

- Added durable per-user notifications with a unique `(event_id, recipient_user_id)` key and a separate outbox-consumption receipt to make repeated consumer runs idempotent.
- Added a notification consumer for `ApprovalRequestSubmitted`, `ApprovalDecisionRecorded`, and `ApprovalRequestInvalidated`. It targets active pending approvers and the submitting user, and emits the next pending approver notification after a decision.
- Added authenticated notification inbox and mark-as-read endpoints, protected by `notifications.view`; each query is restricted to the authenticated recipient.
- Scheduled `outbox:publish` and `notifications:consume` every minute with overlap prevention.
- Added feature coverage for duplicate consumption, inactive approver filtering, submitter updates, and next-approver notification routing.
- Verification is pending for this milestone. MariaDB concurrency, production scheduler/cron operation, and browser notification UI are not yet verified.
### CHG-FE-001 — Feature-based Notification UI

- Added a notification center in the authenticated topbar, visible only when the user has `notifications.view` or is a super administrator.
- Added all/unread filters, unread count, refresh, server pagination, timestamp formatting, document reference, mark-as-read action, loading/empty/error states, keyboard Escape dismissal, and responsive popover layout.
- Isolated notification API, types, component and CSS in `frontend/src/features/notifications/`; extracted the shared transport client to `frontend/src/lib/api/client.ts`.
- Added `docs/FRONTEND_ARCHITECTURE.md` to formalize the rule that each module/feature owns its own folder and feature-specific files. Legacy workspace extraction is staged, not a mass refactor.
- The initial UI integration CI run passed TypeScript build, lint (0 errors; warnings include existing App.tsx warnings), and 59 Laravel tests / 322 assertions. The pagination refinement was committed after that run and still needs a fresh CI run. Browser E2E and MariaDB remain outstanding.


### CHG-FE-002 — Approval feature folder extraction

- Moved the Approval workspace component into `frontend/src/features/approval/components/ApprovalWorkspace.tsx`.
- Moved Approval-specific styles into `frontend/src/features/approval/styles/approval.css` and added `features/approval/index.ts` as the feature boundary.
- Updated `App.tsx` to compose the feature via import and removed Approval-specific styles from `App.css`.
- Preserved the existing API endpoints, permission checks, action flows, confirmation prompts and payload structures. CI verification for the latest branch head is pending.


### CHG-FE-003 — Parallel workspace extraction

- Moved Organization, Master Data, Commercial Master Data, Identity & Access, and Sales/Purchasing workspaces into independent feature folders.
- Added feature entrypoints and updated `App.tsx` to compose the extracted modules.
- Kept shared API transport centralized and retained shared workspace styles in `App.css` to avoid breaking reused selectors.
- No endpoint, payload, permission, or business-rule changes were intended. Latest branch head still requires CI build/lint and browser verification.


### CHG-FE-004 — Feature internal layers

- Added feature-owned domain types and endpoint maps for core workspaces.
- Extracted Organization module configuration into its feature config layer.
- Moved Identity and Sales/Purchasing specific styles out of the root stylesheet.
- Retained shared API transport and shared workspace styles to prevent duplication and regressions.
- CI run #280 passed: 59 Laravel tests / 322 assertions; frontend lint had 10 warnings and 0 errors; TypeScript and Vite production build passed. Browser E2E, MariaDB, and visual regression checks remain outstanding.


### CHG-FE-005 — Feature data-loading hooks

- Added custom data-loading hooks for Master Data, Commercial Master Data, and Identity.
- Kept mutation/form logic in workspace components and shared HTTP transport in `lib/api/client.ts`.
- No intended API or business-rule changes. CI run #286 passed: 59 Laravel tests / 322 assertions; frontend lint had 10 warnings and 0 errors; TypeScript and Vite production build passed. Browser E2E and visual regression checks remain outstanding.


### CHG-FE-006 — Feature data-loading hooks

- Added feature-local data-loading hooks for Organization, Sales/Purchasing, and Approval.
- Kept mutation/form behavior in workspaces and shared HTTP transport in `lib/api/client.ts`.
- No intended API or business-rule changes. CI run #291 passed: 59 Laravel tests / 322 assertions; frontend lint and TypeScript/Vite production build passed. Browser E2E and visual regression checks remain outstanding.


### CHG-FE-007 — Hook dependency cleanup

- Completed injected setter dependencies in three feature loader hooks and made Sales/Purchasing date defaults lazy-initialized.
- CI run #293 passed: 59 Laravel tests / 322 assertions; frontend lint had 2 warnings and 0 errors; TypeScript/Vite production build passed. Two existing warnings remain in App footer rendering and Organization periods effect.


### CHG-FE-008 — Organization loader and lint cleanup

- Centralized Organization reference and financial-period loading in the feature hook.
- Removed the two remaining frontend lint warnings by stabilizing footer year calculation and deriving period visibility.
- CI run #295 passed: 59 Laravel tests / 322 assertions; frontend lint had 0 warnings and 0 errors; TypeScript/Vite production build passed. Browser E2E and visual regression checks remain outstanding.


### CHG-FE-009 — Feature API services

- Extracted Organization, Sales/Purchasing, and Approval mutation requests into feature-local API service modules.
- Preserved existing HTTP methods, request payloads, idempotency headers, and UI orchestration. CI verification pending.


### CHG-FE-010 — Master Data, Commercial Master Data, Identity API services

- Extracted write requests into feature-local API modules and updated their workspace callers.
- No intended endpoint or business-rule changes. CI verification pending.


### CHG-INV-001 — Inventory stock ledger and balance foundation

- Added additive stock balance and stock ledger schema with warehouse/product/optional variant dimensions.
- Added protected balance and ledger list endpoints, plus idempotent manual adjustment-in/out posting. The command serializes movements per warehouse, updates the balance and appends the ledger in one transaction, and rejects negative stock.
- Added inventory stock permissions and feature tests for adjustments, negative-stock rejection, and permission/warehouse scope.
- Batch/serial-tracked products are blocked pending full tracking dimensions. Cost valuation remains deferred pending DEC-001.
- CI, MariaDB runtime and browser verification are pending.


### CHG-SALES-001 — Sales and Purchasing separation

- Split backend order controllers and frontend feature boundaries into Sales and Purchasing modules.
- Kept API URLs, HTTP methods, request/response payloads, permission codes, idempotency behavior and workflow approval endpoint unchanged.
- Verification pending for the current branch head.


### CHG-PUR-001 — Goods Receipt posting to Inventory

- Added goods receipt tables and endpoints for approved Purchase Orders.
- Receipt posting updates received quantities, stock balances and immutable stock ledger in one transaction; validates warehouse branch and prevents over-receipt.
- Purchase Order status moves to partially_received or received, and an outbox event is emitted.
- Batch/serial items and costing remain deferred. CI run `48856559164` passed MariaDB 10.11 with 74 Laravel tests / 440 assertions, SQLite tests, React lint and production build. Regression coverage verifies same-key replay does not duplicate receipt/ledger/outbox records and a subsequent partial receipt completes the PO.


### CHG-INV-002 — Sales Order stock reservation and release

- Added additive reservation storage and an Eloquent model, with reserved and available quantities exposed on stock balances.
- Added explicit idempotent reserve and partial/full release endpoints for Sales Order lines, scoped to a warehouse in the Sales Order branch.
- Reservation/release update reserved quantities only; they do not change physical on-hand or append stock ledger rows. Manual stock issue is now blocked from consuming reserved quantities.
- Added exact six-decimal quantity addition for inventory reservation arithmetic and feature tests for reservation invariants and protection.
- Automatic expiry and backorder are intentionally excluded. Fulfillment remains pending Delivery Order posting integration.
- CI run `48856559164` passed MariaDB 10.11 with 74 Laravel tests / 440 assertions, SQLite tests, React lint and production build. MariaDB multi-connection concurrency verification remains outstanding.


### CHG-SALES-002 — Delivery Order posting against reservation

- Added Sales Order-linked Delivery Order schema and protected draft/list/detail/post APIs, including partial delivery support.
- Draft DO quantities must be covered by active reservations and cannot exceed unallocated reserved quantities. Direct Delivery Orders remain out of scope because their source policy is unresolved in the master document.
- DO posting atomically fulfills reservation quantities, decrements physical on-hand and reserved stock, increments Sales Order delivered quantities, appends delivery-out ledger rows and writes a DeliveryOrderPosted outbox event.
- Reservation release now protects quantities already allocated to draft Delivery Orders.
- Added feature coverage for partial fulfillment, ledger/outbox effects, replay safety, over-reservation rejection and multi-item rollback atomicity. CI run `48856559164` passed MariaDB 10.11 with 74 Laravel tests / 440 assertions, SQLite tests, React lint and production build. Multi-connection concurrency verification remains outstanding.


### CHG-INV-003 / CHG-SALES-003 — Inventory and Sales fulfillment UI

- Added the Persediaan workspace for on-hand, reserved and available balances, Stock Ledger browsing, warehouse filtering, and permission-gated manual adjustments.
- Added the Penjualan fulfillment workspace for Sales Order reservation, explicit reservation release, Delivery Order draft creation and confirmed posting.
- Added a scoped reservation listing endpoint to support inspection and release from the UI.
- CI verification is pending on the latest branch head. Browser E2E, responsive/accessibility checks and MariaDB concurrency verification remain outstanding.


### CHG-INV-004 — MariaDB independent-connection lock verification

- Added a MariaDB-only multi-process integration test using two independent PDO connections. It holds a warehouse row lock in one transaction and verifies a second process remains blocked until the first transaction commits.
- Enabled PHP `pcntl` in CI to run the concurrency test on MariaDB 10.11. The SQLite suite skips this engine-specific test.
- CI run `48857279527` passed: MariaDB 10.11 ran 75 tests / 445 assertions; Laravel SQLite tests and React lint/build also passed.
- Scope limitation: this verifies MariaDB/InnoDB row-lock behavior for the warehouse serialization primitive used by inventory commands. It is not yet an end-to-end concurrent API test for competing reservations, Goods Receipts, or Delivery Order posting.


### CHG-INV-005 — Inter-warehouse Stock Transfer

- Added Stock Transfer documents with draft, in-transit and received states, source/destination warehouse validation, and explicit DISPATCH / RECEIPT transfer legs.
- Dispatch locks the transfer and source warehouse, rechecks available stock against active reservations, decrements source on-hand, increases source-balance `qty_in_transit`, appends immutable `transfer_dispatch` ledger rows, persists the per-line DISPATCH leg linked to its ledger row, and writes `StockTransferDispatched` to the transactional outbox.
- Receipt validates and reduces the source `qty_in_transit`, adds quantities to destination on-hand, appends `transfer_receipt` ledger rows, persists the per-line RECEIPT leg linked to its ledger row, and writes `StockTransferReceived` to the outbox. Both transitions are transactional and idempotency-protected.
- Added the additive `qty_in_transit` stock-balance field and transfer-leg line/quantity/ledger references. The Inventory UI now shows transit separately; transit does not contribute to available stock.
- Initial scope supports products with tracking_type=none and full receipt only. Partial receipt, batch/serial, costing/valuation, and damaged/short receipt handling are not implemented because the current approved scope does not define those behaviors.
- Added Inventory workspace UI for draft creation, dispatch, receipt, and transfer status listing. Actions follow transfer permissions and warehouse scope.
- Initial implementation CI run `48859261894` passed (77 MariaDB tests / 468 assertions). In-transit enhancement CI run `48861574134` passed: MariaDB 10.11 ran 77 tests / 470 assertions; Laravel 13/SQLite tests and React lint/build also passed. End-to-end competing API concurrency tests remain outstanding.
- Reconciliation boundary: the current repository stock ledger uses signed `quantity_delta`, unlike the source baseline's `qty_in`/`qty_out` and stock-dimension model. Transit balances are updated transactionally and traceable through transfer legs, but direct ledger reconciliation across on-hand and in-transit buckets is not yet complete; this needs a separately designed schema alignment.


### CHG-INV-004 — Inventory concurrency and idempotency audit

- Added a code-path audit for Reservation, Goods Receipt, Delivery Order, and Stock Transfer locking and transaction boundaries.
- Documented acceptance criteria for independent-process API concurrency tests; these tests have not yet been implemented.
- Identified an idempotency crash window between business commit and response persistence. Crash-safe atomicity and failure-injection tests are required before claiming full idempotency guarantees.
- Documented the Stock Transfer receive warehouse lock-order consideration and current test-harness constraints.
- Audit/design record only; no production runtime behavior or schema changed.


### CHG-INV-004 — Idempotency transaction atomicity

- Updated `IdempotencyMiddleware` so the idempotency-key claim, downstream controller/database work, and successful response snapshot commit in one outer database transaction.
- Preserved request-payload hash conflict handling and the 24-hour retention period; retained compatibility recovery for legacy incomplete keys.
- Configured one outer transaction attempt to avoid automatically re-invoking downstream controller code on a deadlock retry.
- Added `IdempotencyMiddlewareAtomicityTest` for rollback of business writes and the key claim after a downstream exception, plus same-key/different-payload conflict behavior.
- Added a MariaDB 10.11 independent-process test proving a competing connection waits on the same unique idempotency key and reads the completed response after the first transaction commits. This verifies the database serialization primitive, not concurrent HTTP middleware execution. Hard process-termination testing remains outstanding.

- Added a MariaDB worker-termination regression test: SIGKILL before transaction commit must roll back both the idempotency claim and a representative business write. Concurrent HTTP requests through the complete middleware stack remain untested.


### CHG-INV-004 — Stock Reservation concurrent-worker regression
- Added a MariaDB integration test that runs two independent Laravel worker processes simultaneously against the same stock balance. Competing reservations request 4 units each from 5 units on hand.
- The invariant is exactly one successful reservation, one domain rejection, reserved quantity 4, unchanged on-hand 5, one reservation row, and no stock-ledger movement.
- This is service-level concurrency coverage, not full concurrent HTTP/API middleware coverage. Goods Receipt, Delivery Order, and Stock Transfer concurrency tests remain pending CI and implementation.


### CHG-INV-004 — Goods Receipt competing-worker regression
- Added a MariaDB-only multi-process regression test for two simultaneous Goods Receipt posts against the same 10-unit PO line. Each worker attempts to receive 7 units.
- The test checks that PO locking prevents over-receipt: one post succeeds, one is rejected, and PO received quantity, PO status, GR header/detail, stock balance, stock ledger, and transactional outbox reflect only the committed 7-unit receipt.
- Workers boot independent Laravel applications and database connections, and invoke the actual Goods Receipt controller with authenticated actors. HTTP routing and IdempotencyMiddleware concurrency remain separate pending coverage.


### CHG-DOC-001 — Master ERP scope traceability correction

- Audited `docs/DEVELOPMENT_REGISTRY.md` and `docs/CHANGELOG.md` against Dokumen Induk ERP Single Company v1.2 and Pedoman Design UI/UX Frontend v1.0.
- Added a domain-level traceability matrix for Core & Organization, Identity, Master Data, Sales, Purchasing, Inventory & Warehouse, Finance & Accounting, Tax, Manufacturing, HR/Attendance/Payroll, Fixed Assets, Workflow/Notifications/Audit/Files/Integration, Reporting/Dashboard, and Settings.
- Recorded the full submodule scope from the source documents as requirements to track, while distinguishing source schema baseline from implemented database/application features. The source's 190-table dictionary is not treated as a mandate to create 190 migrations immediately.
- Corrected Inventory roadmap wording: Stock Transfer and Goods Receipt are already implemented in their documented limited scopes; remaining work concerns acceptance, concurrency, dimensions, valuation, reconciliation and warehouse operations.
- Explicitly mapped open DEC-001 through DEC-010 to affected domains and clarified that UI/UX module recommendations are not implementation evidence.
- Documentation-only change. No application code, schema, API contract, or business rule changed. Verification is repository content review; CI will run because docs are included in workflow path filters.


### CHG-INV-006 — Delivery Order competing-worker concurrency regression

- Added a MariaDB-only integration test that starts two independent Laravel application workers behind a shared barrier and has both attempt to post the same draft Delivery Order.
- The test asserts a single successful posting, a domain rejection for the competing worker, one stock-ledger movement, one DO posting outbox event (plus the originating SO event), and exactly-once stock/reservation/Sales Order quantity effects.
- The test invokes the real Delivery Order controller directly with authenticated actors; HTTP routing, Sanctum middleware and concurrent IdempotencyMiddleware execution are not covered by this test.
- Verification: PASSED in MariaDB 10.11 CI run `48905352644`; `MariaDbDeliveryOrderConcurrencyTest` passed. No production application behavior or schema changed.


### CHG-INV-007 — Stock Transfer competing-dispatch concurrency regression

- Added a MariaDB-only multi-process regression test for two independent Laravel workers dispatching the same draft Stock Transfer at the same time.
- The test asserts exactly one successful dispatch, one domain rejection, one source stock decrement, one in-transit increment, one dispatch ledger row, one DISPATCH leg and one outbox event.
- The test invokes the actual controller directly; HTTP routing and concurrent IdempotencyMiddleware behavior remain outside its scope.
- Verification: PASSED in MariaDB 10.11 CI run `48905352644`; `MariaDbStockTransferConcurrencyTest` passed. No production application behavior or schema changed.


## CHG-INV-008 — MariaDB HTTP idempotency worker harness correction

- The previous MariaDB CI run `48866920870` failed before exercising the HTTP middleware because the inline `php -r` worker program was malformed by escaping of namespace separators/newlines.
- Replaced inline PHP source execution with a temporary PHP worker file, invoked as a separate process with a base64-encoded payload argument. The test retains two independent Laravel applications, a shared start barrier, real HTTP kernel handling, same-key response replay assertions, and exactly-once outbox/idempotency persistence checks.
- Applied directly to `feature/core-organization-foundation` (PR #1 branch), commit `d9ef0a60404c7406adb06af3cdead8e479553551015743ae47e80d728b0afe9b`.
- No production application behavior, schema, API contract, or business rule changed.
- Verification: PASSED in MariaDB 10.11 CI run `48905352644`; `MariaDbIdempotencyHttpConcurrencyTest` passed.

## CHG-INV-009 — Stock dimension integrity and ledger source traceability
- Enforced canonical stock dimension resolution across branch, warehouse, product, variant, location, batch and serial.
- Validated batch/serial tracking rules against product configuration and serial availability; serial dimensions inherit the serial's batch where applicable.
- Added source document and source line identifiers to Stock Ledger entries produced by Goods Receipt, Delivery Order, and Stock Transfer dispatch/receipt.
- Updated inventory test fixtures and added regression coverage for canonical batch/serial dimensions.
- Corrected dimension migration index naming and rollback ordering, including foreign-key-supporting indexes.
- Verification: CI run `48905352644` passed all jobs. MariaDB 10.11 suite: 90 tests passed (613 assertions); Laravel 13 and React/TypeScript checks also passed.
## CHG-INV-010 — Read-only stock ledger reconciliation

- Added `GET /api/v1/inventory/reconciliation`, protected by `inventory.stock.view` and warehouse visibility scope.
- The endpoint compares `stock_balances.on_hand` with the net ledger movement (`SUM(qty_in - qty_out)`) per canonical `stock_dimension_id`, returns only mismatches, supports warehouse/product filters, and paginates results.
- Added a reconciliation panel to Inventory Workspace. The report is explicitly read-only; discrepancies must be corrected through auditable adjustment/reversal transactions, never by mutating ledger or balance from the report.
- Corrected warehouse-location authorization to use `canAccessWarehouse`, allowing a user with direct warehouse access while still enforcing warehouse scope.
- Regression tests cover balanced and discrepant dimensions, non-mutating behavior, and direct warehouse access.
- Verification: CI run `48906193017` passed all jobs. Laravel 13: 86 passed / 533 assertions (8 skipped); MariaDB 10.11: 94 passed / 641 assertions; React/TypeScript checks passed.
- Scope limitation: this first reconciliation report covers on-hand only. In-transit and reservation lifecycle reconciliation, valuation, batch/serial posting workflows and Stock Opname remain separate acceptance work.


## CHG-INV-011 — Batch/serial tracking through receipt, reservation, transfer and delivery

- Goods Receipt accepts serial IDs for serial-tracked PO lines, validates quantity-to-serial count, product ownership, current stock assignment and prior outbound/in-transit history; each serial receives its own canonical stock dimension and ledger movement. One goods-receipt detail remains linked to the PO line, with per-serial trace links.
- Serial reservation is one unit per serial and locks the serial row/dimension; the availability endpoint excludes reserved stock.
- Stock Transfer draft/dispatch/receipt carries serial IDs. Dispatch clears the current warehouse dimension while the serial is in transit; receipt assigns the destination dimension. In-transit serials are excluded from receipt candidates.
- Delivery Order requires the explicit serial reservation, posts one unit, and clears the current warehouse dimension after delivery. Delivered serials cannot be re-received through the ordinary Goods Receipt path.
- Added Goods Receipt serial trace history, Sales Fulfillment serial selection and Stock Transfer serial selection.
- Batch/serial lifecycle status columns remain nullable; no status enum/transitions were invented because the source specification does not define those values.
- Hardened MariaDB migration rollback by dropping goods-receipt foreign keys before the composite index they depend on; isolated the receipt serial-link table in a guarded migration.
- Verification: CI run `48909553742` passed all jobs. Laravel 13: 92 passed / 596 assertions (8 skipped); MariaDB 10.11: 100 passed / 704 assertions; React lint and production build passed.
- Remaining inventory gates: Stock Opname, full reconciliation of in-transit/reservations, valuation/cost adjustment after DEC-001, warehouse picking/packing/tasks, browser E2E and UAT.


## CHG-INV-012 — Three-bucket inventory reconciliation

- Extended the read-only reconciliation endpoint to compare, per canonical stock dimension:
  - On-hand balance against net Stock Ledger quantity (SUM(qty_in - qty_out)).
  - reserved_quantity against outstanding reservation rows (qty_reserved - qty_fulfilled - qty_released).
  - qty_in_transit against transfer dispatch quantities less corresponding transfer receipt quantities, joined by transfer line source identifier.
- The discrepancy predicate is grouped before warehouse/product filters so OR branches cannot bypass warehouse visibility or requested filters.
- Updated Inventory Workspace to display on-hand, reserved and in-transit values, source totals and discrepancies.
- Regression coverage creates independent discrepancies in all three buckets and confirms the report remains read-only and warehouse-scoped.
- Verification: CI run 48910141034 passed all jobs. Laravel 13: 92 passed / 602 assertions (8 skipped); MariaDB 10.11: 100 passed / 710 assertions; React lint and production build passed.
- Remaining inventory gates: Stock Opname, valuation/cost adjustment after DEC-001, warehouse picking/packing/tasks, browser E2E and UAT.


### CHG-ACC-003 — General Ledger read API foundation
- Added `GET /api/v1/accounting/general-ledger` for account-specific posted journal detail, opening debit/credit totals, period totals, net movement and pagination.
- Added `accounting.ledger.view` permission and branch access filtering.
- Added feature tests for posted-only results, opening balance aggregation, period totals and authorization.
- No Trial Balance, financial statements, period close, currency conversion or frontend ledger screen is included.
- Tests prepared but not run, per project instruction.


### CHG-ACC-003 — General Ledger frontend completion
- Integrated General Ledger into the existing Accounting workspace with permission-aware access, account selector/ID fallback, date and branch filters, summary totals, journal detail table, refresh and pagination.
- Added responsive styling for ledger summaries and numeric columns.
- Backend feature tests are prepared but not run. Frontend package has no configured test runner; browser acceptance remains pending.
- Trial Balance, financial statements, period close, FX and exports remain outside this change.


### CHG-ACC-004 — Trial Balance full-stack foundation
- Added the Trial Balance API and UI using posted journal base debit/credit through an inclusive as-of date.
- Added optional branch filtering and inactive-account inclusion, account-level totals, grand debit/credit and difference.
- Added `accounting.trial-balance.view` permission and feature tests (prepared, not run).
- No FX translation, normal-balance sign presentation, financial statements, closing journals or exports are included.


### CHG-FIN-003 — Finance operations frontend foundation
- Added Finance workspace and navigation integration for existing Cash & Bank, transfer, reconciliation, payment method, Customer Receipt and Supplier Payment APIs.
- Added permission-aware tabs/forms, list views, validation error handling, refresh, and manual acceptance checklist.
- Explicitly preserves current backend limits: no posting, ledger movements, allocation, automatic journals, FX policy or reconciliation completion algorithm.
- Automated frontend test runner is not configured; manual acceptance and build are pending. Tests/build were not run.


### CHG-FIN-004 — Bank reconciliation line matching
- Added frontend controls to link/unlink cash-bank transactions against existing bank statement lines using the existing match endpoint.
- Added regression tests for same-account matching and rejection of cross-account transactions; tests prepared but not run.
- No automatic matching, tolerance, import, duplicate-match policy or reconciliation close workflow was added.


### CHG-FIN-005 — Initial bank statement line entry
- Reconciliation creation form now supports an optional initial bank statement line.
- Added a feature test for persistence of the initial line; test prepared but not run.
- No matching tolerance or reconciliation completion policy introduced.


### CHG-FIN-005 — Initial bank statement line entry
- Reconciliation creation form supports an optional initial bank statement line.
- Added a feature test for persistence of the initial line; test prepared but not run.
- No matching tolerance or reconciliation completion policy introduced.


### CHG-FIN-006 — Receipt/payment exchange-rate input
- Customer Receipt and Supplier Payment draft forms now expose the optional exchange-rate field already supported by the API.
- Added regression assertion for customer receipt exchange-rate persistence; test prepared but not run.
- FX conversion and base-currency policy remain out of scope.


### CHG-FIN-007 — Posted payment allocation foundation (AR/AP)
- Added customer receipt and supplier payment allocation tables, models, relationships, service, and API endpoints.
- Allocation requires posted payment and posted invoice, same customer/supplier and currency, branch access to both records, positive amount, and remaining payment/invoice capacity.
- Partial allocations for the same payment/invoice pair accumulate; over-allocation is rejected.
- Added feature-test coverage for both directions. Tests prepared but not run.
- Posting, reversal/unallocation, FX, journal, and outstanding UI/report remain deferred.


### CHG-FIN-008 — AR/AP outstanding API and workspace
- Added paginated AR/AP outstanding read APIs with branch access and optional branch, customer/supplier, and invoice-date filters.
- Outstanding is invoice grand total less allocations from posted receipts/payments; only posted invoices with a positive balance are returned. Amounts remain in invoice currency.
- Added AR/AP Outstanding view in Finance workspace.
- Added regression assertions for partial allocation outstanding calculations; tests prepared but not run.
- Corrected escaped newline artifacts in allocation model relations, route declarations and feature test imports.


### CHG-FIN-009 — Finance workspace resilience and allocation guard regression
- Finance workspace now loads independent data sources with `Promise.allSettled`, retaining successful sections if one request fails.
- Corrected escaped newline artifacts in Customer Receipt and Supplier Payment model declarations.
- Added regression assertions that draft receipt/payment cannot be allocated.
- Tests and frontend build not run.


### CHG-FIN-010 — Payment allocation service input hardening
- Validate positive decimal amount at service boundary before database work; maximum precision follows the existing API contract (16 integer digits, 4 decimals).
- Add regression coverage for malformed numeric input such as scientific notation.
- Tests not run.

## [Unreleased] — Inventory stock transfer regression coverage

- Added regression assertions rejecting a second dispatch and a second receipt for the same stock transfer when submitted with new idempotency keys.
- Asserted rejected duplicate lifecycle actions do not create extra stock ledger entries, transfer legs, or outbox messages.
- Updated Finance bank reconciliation tests to remove a duplicate PHPUnit method declaration and cover statement-line date-range rollback.
- Added Journal Entry lifecycle assertions for duplicate posting and duplicate reversal.
- Tests are prepared but not executed; no GitHub Actions workflow was run.


## [Unreleased] — Finance lifecycle trust-boundary audit

- Audited `FinanceCashBankController` and identified caller-controlled status fields on cash/bank transactions, bank transfers and bank reconciliations, plus caller-supplied `base_amount` and `journal_entry_id` on cash/bank transaction creation.
- Recorded the issue and required remediation path in `DEVELOPMENT_REGISTRY.md`. No business behavior was changed because lifecycle states, base-currency policy and posting semantics must not be guessed.
- Source inspection only; tests/builds were not run and no GitHub Actions workflow was triggered.


## [Unreleased] — Finance server-owned draft state

- Bank transfer and bank reconciliation creation now assign draft status on the backend instead of accepting client-selected status values. Finance UI no longer exposes those status inputs.
- Added regression assertions that caller-supplied `posted` values are ignored for both resources.
- Cash/bank transaction base amount, journal reference and lifecycle fields remain unresolved pending FX policy and posting contract. Tests/builds were not run; no GitHub Actions workflow was triggered.


## [Unreleased] — Company base currency decision

- Recorded business decision DEC-002 as resolved: the company base currency is IDR, confirmed by the process owner on 2026-12-13.
- This does not define foreign-currency quote direction, rate source/effective-date selection, rounding/precision, or realized/unrealized FX treatment; those remain explicit design dependencies.
- No company-profile data or currency IDs were changed by this documentation update.


## [Unreleased] — Cash/bank transaction draft boundary

- Cash/bank transaction creation now stores server-owned drafts, derives base amount from amount only for IDR accounts, and rejects client-controlled lifecycle, journal, base amount and exchange-rate fields.
- Non-IDR cash/bank transaction creation is blocked pending approved FX policy; draft creation does not post journals or mutate balances.
- Added regression coverage; tests/builds were not run and no GitHub Actions workflow was triggered.


## [Unreleased] — Receipt/payment IDR draft boundary

- Customer Receipt and Supplier Payment draft endpoints reject caller-provided exchange rates and non-IDR cash/bank accounts pending approved FX policy.
- Removed exchange-rate inputs from the Finance UI for receipt/payment creation and added regression coverage. Tests/builds were not run; no GitHub Actions workflow was triggered.

## [Unreleased] — CHG-FIN-016 Bank transfer and reconciliation amount precision

- Enforced decimal-string precision boundaries for bank transfer amount/fee and reconciliation balances/statement lines (maximum 16 integer digits and 4 fractional digits).
- Signed values remain valid for reconciliation balances and statement amounts; transfer amount must be positive and fee amount cannot be negative by accepted numeric format.
- Added regression tests for excess fractional precision and scientific-notation fee input.
- Tests/build/runtime checks were not run; no GitHub Actions workflow was triggered.

## [Unreleased] — CHG-FIN-017 Bank reconciliation matching safeguards

- Matching changes now execute under row locks for the reconciliation header, target line and referenced bank transaction.
- Matching is rejected unless the reconciliation remains in draft; referenced transactions are locked during reconciliation creation checks as well.
- Added regression coverage for attempts to change a matching line on a non-draft reconciliation.
- Match-status vocabulary, duplicate-match policy and reconciliation finalization remain unspecified and are not implemented.
- Tests/build/runtime checks were not run; no GitHub Actions workflow was triggered.

## [Unreleased] — CHG-FIN-018 Bank Transfer IDR-only boundary

- Rejected non-IDR Bank Transfer draft creation while FX policy remains unresolved, consistent with the existing IDR-only cash/bank transaction and receipt/payment draft boundaries.
- Added regression coverage asserting a non-IDR transfer is not persisted.
- Transfer posting, fee accounting, journal generation and balance movement remain out of scope. Tests/build/runtime checks were not run; no GitHub Actions workflow was triggered.

## [Unreleased] — CHG-FIN-019 Bank Transfer audit and fee visibility

- Completed a source audit of Bank Transfer creation, account locking, branch authorization, IDR draft boundary, unique transfer number and existing request idempotency.
- Finance workspace now shows the persisted transfer fee and clarifies that fee accounting, posting, journal generation and balance movement are not implemented.
- Cross-branch policy, fee expense mapping, posting/reversal semantics and business-level duplicate detection remain unresolved; no assumptions were added.
- Tests/build/runtime checks were not run; no GitHub Actions workflow was triggered.

## [Unreleased] — CHG-FIN-020 Proposed Bank Transfer policy

- Added `docs/FINANCE_BANK_TRANSFER_POLICY.md` documenting proposed rules for cross-branch transfers, source-account fee expense, configurable approval/SoD, posting/journal/reversal, conditional transfer-in-transit, and duplicate prevention.
- Clearly separated source requirements from proposed business decisions and listed the owner confirmations required before implementation.
- Documentation only: no schema, API, backend or frontend behavior changed. Tests/build/runtime checks and GitHub Actions were not run.

## [Unreleased] — CHG-FIN-021 Approved Bank Transfer policy baseline

- Recorded owner approval for the six Bank Transfer policy areas, including same-legal-entity cross-branch controls, source-account fee treatment, configurable approval bands, settlement-aware transfer-in-transit, explicit posting/reversal, and layered duplicate prevention.
- Approval bands are configurable defaults: up to IDR 10m (one Finance Supervisor), above IDR 10m through IDR 100m (one Finance Manager), and above IDR 100m (Finance Manager then Finance Director). Maker self-approval is prohibited.
- Audited existing workflow, COA, journal, cash/bank and Bank Transfer schema. Documented the required additive multi-branch approval-scope extension and missing Bank Transfer lifecycle fields/integrations before implementation.
- Documentation/audit only; no schema or application behavior changed. Tests/build/runtime checks and GitHub Actions were not run.

## [Unreleased] — CHG-FIN-022 Bank Transfer integration audit

- Inspected the existing workflow submission/resolution contract, branch-access helpers, journal posting/reversal service, cash/bank account mappings, and Finance/workflow permission seeder.
- Confirmed the workflow submission API currently scopes each approval request and approver resolution to one required branch. Bank Transfer must preserve both source and destination branch authorization without changing existing Sales/Purchase Order workflow behavior.
- Confirmed `JournalPostingService` already owns draft journal posting validation, open-period/date checks, balanced base-currency validation, active-account checks and traceable reversal journal creation. Bank Transfer integration must reuse this service and add the missing transfer/journal/cash-bank/settlement orchestration atomically.
- Confirmed generic Finance and workflow permissions exist, but no Bank Transfer-specific lifecycle permissions or verified provisioning of Finance Supervisor/Manager/Director approver roles was found in the inspected seeder.
- Recorded the MariaDB 10.11 target versus SQLite example default and the need to validate nullable external-reference uniqueness against the deployment database engine.
- Updated `docs/FINANCE_BANK_TRANSFER_POLICY.md` and `docs/DEVELOPMENT_REGISTRY.md` with the audit findings and implementation sequence.
- Documentation/source audit only: no application schema, backend or frontend behavior changed. Tests/build/runtime checks and GitHub Actions were not run.

## [Unreleased] — CHG-FIN-023 Bank Transfer lifecycle schema foundation

- Added an additive migration for Bank Transfer approval/journal/reversal references, external bank reference, posting/settlement/reversal audit fields, multi-branch approval scope rows, and configurable Bank Transfer COA mappings.
- Extended `BankTransfer` and `ApprovalRequest` models with the corresponding fillable fields and relationships; added `ApprovalRequestBranchScope` and `BankTransferAccountMapping` models.
- Added `BankTransferSchemaTest.php` for schema columns, nullable external-reference uniqueness per source account, and COA mapping relationship.
- No workflow submission/decision behavior, permission, API, posting, settlement, reversal, or frontend behavior was activated. No default COA codes or mapping rows were seeded.
- Tests were added but not executed. The migration was not run against SQLite or MariaDB; deployed-engine compatibility and runtime behavior remain unverified. No build/runtime checks or GitHub Actions were run.

## [Unreleased] — CHG-FIN-024 Bank Transfer multi-branch workflow integration

- Extended the existing approval workflow source adapter to support Bank Transfer without adding a parallel approval engine or changing existing Sales Order/Purchase Order source behavior.
- Bank Transfer approval submission locks the transfer and both account rows, derives the two branch IDs from the source accounts, validates submitter access to both branches, and checks amount/currency against the locked source record.
- Stores the source and destination branch scopes while retaining the source branch in the existing required `approval_requests.branch_id` column.
- Resolves workflow approvers only when they have access to every scoped branch (or are super administrators); persists the resolved approver user snapshots through the existing approval request step model.
- Adds decision-time branch authorization and explicit maker self-approval prevention. Bank Transfer source snapshot changes invalidate the pending approval.
- Synchronizes existing workflow outcomes to the Bank Transfer status and retains transactional outbox and append-only approval action behavior.
- Added regression test cases for successful multi-branch approval, submitter destination-branch denial, and approver destination-branch scope mismatch. Tests were not executed.
- No journal posting, settlement, transit clearing, reversal orchestration, new permission codes, role provisioning or frontend actions were implemented. No tests/build/runtime checks or GitHub Actions were run.


## [Unreleased] — CHG-FIN-025 Bank Transfer duplicate detection and audited override

- Removed the source-account-scoped unique index on `external_bank_reference` through a new additive migration; the original lifecycle migration was not rewritten. Internal transfer number remains unique.
- Bank Transfer creation now searches for potential duplicates within the locked source account when either the external reference matches or the complete transfer signature matches (destination, date, currency, principal and fee).
- Without override, the API returns HTTP 409 with candidate IDs/numbers and matched criteria and does not create a transfer.
- Enforced the existing dedicated `finance.bank-transfers.duplicate.override` permission and mandatory override reason; no role assignment or user provisioning was assumed. Authorized override creates the draft transfer and append-only audit record atomically with actor, candidate IDs, matching criteria, reason and timestamp.
- Corrected the existing audit model/migration namespace declarations and wired the audit relation into the transactional create flow. Added feature/schema regression coverage for external-reference warning, exact-signature warning, authorized override, permission denial and repeatable external references.
- Source and destination account rows remain locked in ascending ID order before duplicate lookup/create to serialize same-source requests on databases honoring row locks. Existing idempotency middleware remains in force; use a fresh key for the override submission.
- Tests and migrations were authored but not executed. MariaDB 10.11 migration/concurrency behavior, runtime/API integration and browser acceptance remain unverified. No build/runtime checks or GitHub Actions were run.


## [Unreleased] — CHG-FIN-026 Bank Transfer journal integration audit

- Audited the existing `JournalPostingService::post` and `reverse` contracts and the journal entry/line/source-link schema for Bank Transfer integration.
- Confirmed reusable open-period, active-COA, balanced-base-currency posting and traceable journal reversal behavior; no parallel journal posting mechanism is proposed.
- Recorded blockers: no journal number generator/sequence contract; no approved/seeded fee-expense or transfer-in-transit mapping keys; no settlement journal reference; no Bank Transfer-specific posting/settlement permission contract; and no `JournalSourceLink` model (the database table exists).
- No posting endpoint, lifecycle behavior or schema was changed because these contracts must be explicitly defined before implementation. Detailed findings are in `docs/FINANCE_BANK_TRANSFER_POLICY.md` section 13.
- Source inspection only. Tests, migrations, build/runtime checks and GitHub Actions were not run.
