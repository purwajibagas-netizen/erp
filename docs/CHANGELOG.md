## 2026-12-15

### CHG-INV-002 — Add Stock Opname quantity schema foundation
- Added `POST /api/v1/inventory/stock-opnames/{id}/start` to start only draft records. The operation locks the opname and warehouse rows, captures the cutoff timestamp after acquiring the warehouse lock, locks matching stock-balance rows, snapshots `on_hand` per stock dimension (missing balance = zero), and atomically transitions the opname to `counting`.
- Added a feature test for snapshot quantity, status transition, and rejection of a repeated start. Tests have been authored but not executed. The warehouse-lock serialization contract across every inventory writer and MariaDB concurrency behavior remain unverified; no production-safety claim is made.
- Added `POST /api/v1/inventory/stock-opnames` for atomic draft creation. Full Count derives its scope from all active stock-item dimensions in the selected warehouse; Cycle Count requires an explicit, distinct list of dimensions belonging to that warehouse. Both modes reject inactive warehouses/branches and enforce warehouse access plus `inventory.stock.manage`.
- Draft numbering uses the existing transaction-scoped `DocumentNumberService` with document type `stock_opname`; missing financial-year or sequence configuration fails closed with a validation response. The operation is idempotency-middleware protected.
- Added request validation tests for mandatory Cycle Count scope and prohibition of client-supplied Full Count scope. Tests are authored but have not been executed.
- Added additive `stock_opnames` and `stock_opname_items` tables with branch/warehouse scope, document lifecycle timestamps, actor audit references, unique document/posting identifiers, canonical stock-dimension references, cutoff quantity snapshots, movement-adjusted reconciliation fields and independent recount fields.
- Added Eloquent models and relationships for Stock Opname headers and items.
- Added permission-protected, warehouse-scoped GET list/detail endpoints with warehouse/status/count-mode/search filters and related count-dimension context.
- Added feature tests for the quantity schema contract and warehouse-scope enforcement; these tests have not yet been executed.
- Deliberately excluded valuation columns, ledger posting logic, approval-request linkage and serial-tracked posting because costing decision DEC-001, workflow source-adapter semantics and serial lifecycle remain unresolved.
- Migration execution, model behavior, MariaDB 10.11 compatibility and automated tests have not yet been run; this is a source change only, not a verified runtime result.

### CHG-INV-001 — Record Stock Opname controlled-movement policy baseline
- Costing decision DEC-001 remains open. The repository does not currently expose a verified product valuation configuration or FIFO / Moving Weighted Average costing service. Quantity variance may be recorded, but valuation-dependent posting and automatic journal integration remain blocked until the costing policy is approved and implemented.
- Every non-zero variance requires an independent recount by a different user. No quantity or monetary tolerance is applied in the initial release.
- Every Stock Opname requires approval before posting. Approval and posting remain separate actions; the counter cannot approve their own count.
- Retained controlled movement cutoff reconciliation based on server-side ledger posted_at, immutable ledger entries, atomic balance updates, idempotent posting and negative-stock prevention.
- This commit records approved policy in the technical design only. It does not claim that schema, API, costing integration, workflow integration, frontend, automated tests or runtime verification have been implemented.

## 2026-12-14

### CHG-DB-001 — Shorten Supplier Quotation item unique index identifier
- Assigned an explicit compact name, `sqi_quotation_rfq_item_uq`, to the unique constraint on `supplier_quotation_id` and `rfq_item_id` to remain within MariaDB's 64-character identifier limit.
- Preserved the unique key columns and all table, foreign-key, and application semantics; only the generated index identifier changes.
- Identifier lengths: `sqi_quotation_rfq_item_uq` = 26 characters; `qc_line_number_unique` = 23 characters; `qcp_quotation_fk` = 15 characters. All are within MariaDB's 64-character identifier limit.
- Preserved the unique-key columns, foreign-key target/column, `RESTRICT` delete behavior, and application semantics.
- Verification: GitHub Actions run `49337039726` passed all three jobs on commit `29a8be7fd2e2174d8e9901c8215fb66cafc04c98acea7139c4ca8808cf43a9cf`. MariaDB 10.11 migration execution, isolated schema rebuild, COA hierarchy mutex rollback/reapply, and MariaDB concurrency test suite all passed. Laravel tests and React TypeScript lint/build also passed.

## 2026-12-14

### CHG-ERP-023 — COA Detail dialog keyboard and focus management
- Added initial focus to the Detail dialog, Tab/Shift+Tab focus cycling, Escape dismissal, and focus restoration to the invoking Detail button.
- Preserved the existing Add/Edit dialog behavior and did not change backend/API contracts, permissions, COA hierarchy rules, database schema, or accounting behavior.
- The frontend package has no dedicated component/browser test script in its current package configuration. Automated keyboard regression coverage and browser/screen-reader UAT remain pending; do not infer accessibility acceptance from source changes alone.
- Baseline CI run `49258245667` passed on pre-change head `7da6e7682226bdc650b360e3428813eb60df2c96a17ebfe7a8a49f0529129aef`. Post-change CI is pending.

### CHG-CORE-ORG-005 — Correct FinancialDateRangeService PHP namespace syntax
- Corrected doubled namespace/import separators in `backend/app/Services/FinancialDateRangeService.php` that prevented PHP from parsing the service in CI.
- Kept the change syntax-only: no Financial Year/Period business rules, schema, API contract, or test assertions changed.
- Root cause confirmed from CI run `49250679310`; the failing test call site was `OrganizationApiTest.php:168`, while the ParseError originated in the service file.
- Verification: correction committed on `test/accounting-coa-mutation-serialization-complete`; post-fix CI and MariaDB concurrency verification are pending.

# Changelog — ERP Single Company

## 2026-12-14

### CHG-ERP-012 — Serialize Chart of Accounts hierarchy mutations
- Added `chart_of_account_hierarchy_locks` with a seeded singleton row used as the common mutex for API operations that create a child account or change `parent_id`.
- Wrapped those operations in a database transaction and acquired the mutex with `lockForUpdate()` before hierarchy reads/writes; descendant-cycle validation now runs inside the serialized transaction.
- Added feature tests for mutex seeding, child creation, parent clearing, and retained sequential cycle validation.
- Scope is limited to the COA API controller. Other future write paths must adopt the same mutex protocol; direct writes are not protected.
- Verification: changes and tests are committed in PR #28; tests, CI, MariaDB 10.11 independent-connection concurrency checks, migration runtime and browser UAT have not been run. No production-readiness claim.

## 2026-12-14

### CHG-CORE-SEQ-007 — Serialize sequence configuration updates
- Changed `DocumentSequenceController::update` to run inside a database transaction and lock the current sequence row with `FOR UPDATE` before checking/updating `next_number`.
- The configuration endpoint now serializes counter edits with `DocumentNumberService::next()`, which already locks the same row inside the caller's business transaction. This prevents an administrator request based on stale route-bound model state from lowering the counter after an allocation.
- Preserved immutable sequence scope fields and existing validation rules. No document format, fiscal-year policy, or fallback behavior was changed.
- Updated Development Registry to distinguish the actual OrganizationWorkspace "Nomor dokumen" tab from a separate generic placeholder page file and to retain the outstanding acceptance blockers.
- Verification: source and existing tests inspected; automated tests and CI have not yet been run for this change. MariaDB 10.11 concurrency behavior remains to be demonstrated in CI or a dedicated concurrency test.


## 2026-12-14

### CHG-ROADMAP-001 — Mandatory feature-level roadmap and production gates
- Extended `docs/WORKING_RULES.md` with mandatory roadmap execution policy: dependency-ordered module delivery, feature-level sequencing, vertical-slice implementation, blocker handling and evidence-based production-readiness gates.
- Extended `docs/MASTER_EXECUTION_PLAN.md` with ordered feature inventories for Foundation, Core & Organization, Identity & Authorization, Master Data, Shared Services, Inventory & Warehouse, Purchasing, Sales, Finance & Accounting, Tax, Manufacturing, HR & Attendance, Payroll, Fixed Assets, Reports & Dashboard, and System Validation & Go-live.
- Recorded the recommended immediate execution sequence: verify document numbering; close Core/Organization and Identity acceptance; close Master Data; close Shared Services and Inventory acceptance; complete Purchasing/Sales E2E/UAT; then audit and start Finance & Accounting.
- Preserved unresolved DEC blockers and clarified that the roadmap is a sequencing plan, not evidence of implementation or authority to invent business rules.
- Verification: documentation updates committed to `rebuild/erp-end-to-end`; CI, application tests, browser E2E and production deployment were not run as part of this documentation-only change.


All material repository changes are recorded here. This log does not replace the detailed Development Registry.



### CHG-CI-001 — Historical main-branch CI verification record (2026-12-14)
- Preserved the main-branch record for GitHub Actions run `49148790245`, associated with commit `d15cb982d5caaeb96f496c0468ca80e016baf121`.
- The recorded run reported successful Laravel tests on SQLite, Laravel tests on MariaDB 10.11, and React TypeScript checks (lint and production build).
- This is historical evidence for that exact commit only. It does not establish CI status for the current `main` or `rebuild/erp-end-to-end` heads, nor does it close browser UAT or production-readiness gates.
- No application code, schema, API contract, permission, or business rule changed in that documentation record.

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


### CHG-FE-011 — Feature data-loading hooks (parallel workspace extraction)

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


### CHG-INV-015 — MariaDB independent-connection lock verification

- Added a MariaDB-only multi-process integration test using two independent PDO connections. It holds a warehouse row lock in one transaction and verifies a second process remains blocked until the first transaction commits.
- Enabled PHP `pcntl` in CI to run the concurrency test on MariaDB 10.11. The SQLite suite skips this engine-specific test.
- CI run `48857279527` passed: MariaDB 10.11 ran 75 tests / 445 assertions; Laravel SQLite tests and React lint/build also passed.
- Scope limitation: this verifies MariaDB/InnoDB row-lock behavior for the warehouse serialization primitive used by inventory commands. It is not yet an end-to-end concurrent API test for competing reservations, Goods Receipts, or Delivery Order posting.


### CHG-INV-020 — Inter-warehouse Stock Transfer

- Added Stock Transfer documents with draft, in-transit and received states, source/destination warehouse validation, and explicit DISPATCH / RECEIPT transfer legs.
- Dispatch locks the transfer and source warehouse, rechecks available stock against active reservations, decrements source on-hand, increases source-balance `qty_in_transit`, appends immutable `transfer_dispatch` ledger rows, persists the per-line DISPATCH leg linked to its ledger row, and writes `StockTransferDispatched` to the transactional outbox.
- Receipt validates and reduces the source `qty_in_transit`, adds quantities to destination on-hand, appends `transfer_receipt` ledger rows, persists the per-line RECEIPT leg linked to its ledger row, and writes `StockTransferReceived` to the outbox. Both transitions are transactional and idempotency-protected.
- Added the additive `qty_in_transit` stock-balance field and transfer-leg line/quantity/ledger references. The Inventory UI now shows transit separately; transit does not contribute to available stock.
- Initial scope supports products with tracking_type=none and full receipt only. Partial receipt, batch/serial, costing/valuation, and damaged/short receipt handling are not implemented because the current approved scope does not define those behaviors.
- Added Inventory workspace UI for draft creation, dispatch, receipt, and transfer status listing. Actions follow transfer permissions and warehouse scope.
- Initial implementation CI run `48859261894` passed (77 MariaDB tests / 468 assertions). In-transit enhancement CI run `48861574134` passed: MariaDB 10.11 ran 77 tests / 470 assertions; Laravel 13/SQLite tests and React lint/build also passed. End-to-end competing API concurrency tests remain outstanding.
- Reconciliation boundary: the current repository stock ledger uses signed `quantity_delta`, unlike the source baseline's `qty_in`/`qty_out` and stock-dimension model. Transit balances are updated transactionally and traceable through transfer legs, but direct ledger reconciliation across on-hand and in-transit buckets is not yet complete; this needs a separately designed schema alignment.


### CHG-INV-016 — Inventory concurrency and idempotency audit

- Added a code-path audit for Reservation, Goods Receipt, Delivery Order, and Stock Transfer locking and transaction boundaries.
- Documented acceptance criteria for independent-process API concurrency tests; these tests have not yet been implemented.
- Identified an idempotency crash window between business commit and response persistence. Crash-safe atomicity and failure-injection tests are required before claiming full idempotency guarantees.
- Documented the Stock Transfer receive warehouse lock-order consideration and current test-harness constraints.
- Audit/design record only; no production runtime behavior or schema changed.


### CHG-INV-017 — Idempotency transaction atomicity

- Updated `IdempotencyMiddleware` so the idempotency-key claim, downstream controller/database work, and successful response snapshot commit in one outer database transaction.
- Preserved request-payload hash conflict handling and the 24-hour retention period; retained compatibility recovery for legacy incomplete keys.
- Configured one outer transaction attempt to avoid automatically re-invoking downstream controller code on a deadlock retry.
- Added `IdempotencyMiddlewareAtomicityTest` for rollback of business writes and the key claim after a downstream exception, plus same-key/different-payload conflict behavior.
- Added a MariaDB 10.11 independent-process test proving a competing connection waits on the same unique idempotency key and reads the completed response after the first transaction commits. This verifies the database serialization primitive, not concurrent HTTP middleware execution. Hard process-termination testing remains outstanding.

- Added a MariaDB worker-termination regression test: SIGKILL before transaction commit must roll back both the idempotency claim and a representative business write. Concurrent HTTP requests through the complete middleware stack remain untested.


### CHG-INV-018 — Stock Reservation concurrent-worker regression
- Added a MariaDB integration test that runs two independent Laravel worker processes simultaneously against the same stock balance. Competing reservations request 4 units each from 5 units on hand.
- The invariant is exactly one successful reservation, one domain rejection, reserved quantity 4, unchanged on-hand 5, one reservation row, and no stock-ledger movement.
- This is service-level concurrency coverage, not full concurrent HTTP/API middleware coverage. Goods Receipt, Delivery Order, and Stock Transfer concurrency tests remain pending CI and implementation.


### CHG-INV-019 — Goods Receipt competing-worker regression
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


### CHG-CORE-SEQ-001 — Configurable document numbering foundation
- Added additive `document_sequences` migration and `DocumentSequence` model for centralized per-document numbering configuration, including optional branch scope, prefix, period format, reset policy, counter and padding.
- Added `DocumentNumberService` for caller-transaction-scoped allocation, row locking, branch-specific sequence precedence, and fail-closed behavior when no active sequence exists.
- Added feature tests for annual-format rendering, branch override, transaction requirement and missing configuration. Tests are authored but not yet executed; no test or CI success is claimed.
- Superseded by CHG-CORE-SEQ-002 for the approved fiscal-year reset scope. MariaDB concurrency, configuration API/UI and consumer integration remain separate acceptance work. Journal/Finance integration is not implemented in this change.
- The previously referenced `docs/FINANCE_BANK_TRANSFER_POLICY.md` is not present at that repository path on `main`; no bank transfer or journal integration audit is claimed.


### CHG-CORE-SEQ-002 — Financial-year scoped document numbering
- Added an additive migration introducing nullable `document_sequences.financial_year_id` with a restrictive FK to `financial_years` and a fiscal-scope unique index; the original migration was not modified.
- Added the `DocumentSequence::financialYear()` relationship and fillable/cast support.
- Updated `DocumentNumberService` to resolve the document date to exactly one financial year, select a sequence within that year, retain branch-specific-over-global precedence, and allocate under the caller's transaction with `lockForUpdate`.
- `period_format=year` now renders the configured financial-year name. The allocator rejects reset policies other than `year` to prevent calendar-month/never behavior from contradicting the approved fiscal-year reset rule.
- Expanded feature tests for independent counters across adjacent financial years, backdated document dates, branch override, missing/ambiguous financial-year handling, missing sequence, and transaction requirement. Tests have not yet been executed; no CI or MariaDB result is claimed.
- Existing sequence rows may have a null `financial_year_id`; they are intentionally not guessed or auto-assigned. Such rows are not eligible for allocation until configured against a financial year.
- Journal, Sales Order, Purchase Order and other document consumers remain unintegrated. Configuration API/UI and MariaDB concurrency verification remain pending.


### CHG-CORE-SEQ-002 verification follow-up — 2026-12-13
- Retried the PR #5 GitHub Actions workflow once. All jobs again failed before recording any steps; runner IDs were zero and job logs were unavailable (404). This is not evidence of application test failures and no test pass is claimed.
- Database review found that a unique index containing nullable `branch_id` does not enforce uniqueness for global (NULL branch) sequence rows on MariaDB/SQLite. CHG-CORE-SEQ-003 adds normalized virtual scope keys and a replacement unique index; cross-database execution remains pending.
- Existing sequence rows with null `financial_year_id` are not auto-assigned; rollout/backfill policy remains open.
- The allocator does not implement financial-period open/closed enforcement. Consumers that post financial documents must enforce the Master ERP Document's period controls.


### CHG-CORE-SEQ-003 — Enforce nullable sequence scope uniqueness
- Added an additive migration with virtual normalized scope columns for nullable branch and financial-year IDs, then replaced the nullable composite unique index with an index over the normalized scope keys.
- This closes the database uniqueness gap for global (NULL branch) sequences and prevents duplicate null-FY legacy scopes; it does not assign legacy rows to a financial year.
- Added a feature test asserting that the database rejects a duplicate global sequence within the same financial year.
- Cross-database execution on SQLite and MariaDB 10.11 is still pending because the current GitHub Actions jobs are failing before any steps start. No test pass is claimed.


### CHG-CORE-SEQ-004 — Expand numbering fallback and ambiguity regression coverage
- Added feature tests confirming that a global sequence is selected when a branch-specific sequence is absent, and that overlapping financial-year date ranges are rejected as ambiguous.
- Tests are authored only; execution remains blocked by GitHub Actions jobs failing before steps initialize. No test pass is claimed.


### CHG-CORE-SEQ-005 — Correct regression test syntax
- Corrected the fully qualified exception class token in the overlapping-financial-year regression test. The merged test file contained an extra namespace separator, which would prevent PHP from parsing that test file.
- This is a source-level correction only; PHP parsing, test execution, SQLite migration behavior, and MariaDB verification remain pending.


### CHG-ENV-001 — Laravel 12 / PHP 8.2 environment alignment and local verification
- Downgraded the backend to match the Master Document (Dokumen Induk v1.2 states Laravel 12) and the local XAMPP PHP 8.2 runtime: `composer.json` now requires `php ^8.2`, `laravel/framework ^12.0` (resolved v12.77.0), `phpunit/phpunit ^11.5` (11.5.58) and `laravel/pint ^1.24`. Removed `laravel/pao` (requires PHP ^8.3 and conflicts with phpunit <12.5.23; agent-only dev tooling with no production code references). `composer update` was executed with PHP 8.2.12 so Composer validated the platform requirement directly.
- Migrated `User` and `OutboxMessage` from the Laravel-13-only `#[Fillable]` / `#[Hidden]` attributes to classic `protected $fillable` / `protected $hidden` properties. Behavior is identical and the code now matches the other 51 models; the properties remain valid if the app is upgraded back to Laravel 13.
- Replaced the Laravel-13-only `@fonts` Blade directive in `resources/views/welcome.blade.php` with a `method_exists` guard so font preloads keep working after a future upgrade to Laravel 13 while rendering harmlessly on Laravel 12.
- Added explicit `modes` to the `mariadb` connection in `config/database.php` (strict mode minus `NO_ZERO_DATE` / `NO_ZERO_IN_DATE`). MariaDB 10.4 (local XAMPP) assigns an implicit zero-date default to non-first `TIMESTAMP NOT NULL` columns, which failed migration `2026_12_11_140000_create_shared_service_tables` with error 1067 under the default strict mode; baseline MariaDB 10.11 (CI) does not produce that implicit default. `STRICT_TRANS_TABLES` and `ONLY_FULL_GROUP_BY` remain enforced, no code or test references zero dates, and applied migrations were not modified.
- Fixed `DocumentNumberServiceTest::test_allocation_requires_the_callers_transaction`, which could not reach its no-transaction assertion under `RefreshDatabase` (tests always run inside an open transaction); the test now mocks `DB::transactionLevel()` to 0 for that case.
- Installed Laravel Boost (`laravel/boost` dev dependency) generating `backend/AGENTS.md`, `backend/CLAUDE.md`, `backend/.mcp.json`, `backend/.claude/` and `backend/boost.json`.
- Verification on local PHP 8.2.12 (XAMPP): SQLite full suite 102 passed / 8 skipped / 0 failed; MariaDB 10.4.32 (`erp_test`, CI-equivalent env) full suite 107 passed / 3 skipped / 0 failed — the 3 skips require `pcntl_fork`, which is unavailable on Windows and runs in CI; React `npm run lint` reported 0 errors and the production build succeeded.
- Previously recorded CI runs remain evidence for Laravel 13 only; no GitHub Actions run on Laravel 12 has been executed yet.

### CHG-CORE-SEQ-006 — Document sequence configuration API, Organization UI, and SO/PO final number allocation
- Added `DocumentSequenceController` with protected `GET/POST/GET/PATCH /api/v1/organization/document-sequences` endpoints behind new `organization.document-sequences.view` / `.manage` permissions (seeded via `IdentityPermissionSeeder`). Scope fields (`document_type`, `branch_id`, `financial_year_id`) are immutable on update so numbers already issued cannot be re-keyed; duplicate scopes are pre-checked against the effective-scope unique index and surface as 422 validation errors; `next_number` may not be decreased; explicit schema defaults are applied so responses reflect stored values and null form input never overwrites NOT NULL columns.
- Integrated final SO/PO number allocation: `SalesOrderController` and `PurchaseOrderController` now call `DocumentNumberService::next('sales_order'|'purchase_order', branch, order_date)` inside the creation transaction, so `document_no` is stable from draft through approval hashing and downstream consumption. When no financial year or sequence is configured, the legacy `SO-DRAFT-{uuid}` / `PO-DRAFT-{uuid}` identifiers remain as a logged fallback (`Log::warning`), preserving existing behavior and ensuring approval can never fail because of numbering.
- Added the Organization workspace "Nomor dokumen" tab (`organizationModules.ts` entry, financial-year dropdown reference loading, `financial_year` field type, period-format display labels) gated by the new permissions.
- Tests: `DocumentSequenceApiTest` (9) covers permission gates, defaults, duplicate scope, immutable scope update, and next-number floor; `DocumentNumberIntegrationTest` (7) covers SO/PO final numbers, branch-specific precedence, both fallback paths, and explicit client-provided `document_no`.
- Verification 2026-12-14 on PHP 8.2.12: SQLite full suite 118 passed / 8 skipped / 0 failed; MariaDB 10.4.32 (`erp_test`) for the new tests 16 passed / 0 failed; React `npm run lint` 0 errors; production build passed (381 kB). Journal numbering is intentionally not wired yet because the Finance module does not exist.

### CHG-IDENTITY-003 — Full-access administrator seeder for local review
- Added `Database\Seeders\AdministratorSeeder`, an explicit, re-runnable seeder (`php artisan db:seed --class=AdministratorSeeder`) that creates the `SUPER_ADMIN` role (the same role code the guarded `erp:admin:create` command uses), attaches the complete permission catalog so the role reads as full in the role management UI, and creates an active administrator account with `firstOrCreate` semantics so re-runs never reset an existing account or password. Credentials can be overridden with `SEED_ADMIN_EMAIL` / `SEED_ADMIN_PASSWORD`; the default password follows the same policy as `erp:admin:create` (12+ chars, mixed case, numbers).
- The default `db:seed` intentionally still seeds no users, preserving `IdentitySeederTest`; the administrator seeder is only ever run explicitly.
- Added `AdministratorSeederTest` (3 tests): full-access user (super-admin role, password check, permission bypass), idempotent re-runs, and the no-users guarantee for the default seeder.
- Executed locally 2026-12-14 against XAMPP MariaDB `erp_single`: seeder ran and printed credentials; tests 3/3 passed; Pint passed.

### CHG-CORE-SEQ-008 — Verification follow-up for sequence changes (2026-12-14)
- The regression coverage introduced by SEQ-003 (duplicate global sequence rejection via virtual normalized scope keys), SEQ-004 (global fallback without a branch sequence; overlapping financial-year ambiguity rejection) and SEQ-005 (exception token correction) now executes locally: `DocumentNumberServiceTest` 10/10 on 2026-12-13, full SQLite suite 102 passed / 8 skipped and MariaDB 10.4 full suite 107 passed / 3 skipped on 2026-12-13, and 118 passed / 8 skipped after the configuration API work on 2026-12-14.
- These entries were previously recorded as IMPLEMENTED, NOT TESTED because GitHub Actions jobs failed before any step initialized. Local execution on the Laravel 12 / PHP 8.2.15 baseline is now the evidence of record; a GitHub Actions run on Laravel 12 remains outstanding.


### CHG-UI-001 — Frontend page header consistency
- Removed the duplicate global page heading from non-dashboard menu routes; those routes now use the contextual header inside `MenuPage`. Dashboard retains its global heading.
- No business logic, API, authorization, or data contract changes.
- Verification: GitHub Actions for the resulting `main` commit is pending.


### CHG-MD-009 — Dedicated product creation page and atomic variant creation

- Removed the dedicated product-create route's dependency on the legacy modal visibility state; the form is now rendered by route mode.
- Initialized submitted product defaults (`product_type=stock`, `tracking_type=none`) so visible select defaults match the request payload.
- Added a create-page loader mode that fetches only category, brand, and unit references; product listing no longer triggers a duplicate products request on initial load.
- Product creation authorization now uses the manage permission independently from the product-list view permission; backend Gate authorization remains authoritative.
- Added feature tests for one product with multiple variants in a single request and rejection of duplicate variant SKUs without creating a product or partial variants.
- Verification is pending: targeted Laravel tests, frontend lint/build, GitHub Actions, and browser UAT. This change is not marked complete until those checks pass.

- Verification follow-up: GitHub Actions run `49148550504` passed Laravel tests on SQLite and MariaDB 10.11 plus React lint/build after removing an invalid test assumption about variant relation ordering. Subsequent UI route-shell/loading refinements are covered by newer CI runs and remain pending at this point. Browser UAT remains pending.
- Source discrepancy recorded in `docs/changes/CHG-MD-001-product-create-page-and-variants.md`: source detailed schema says `product_variants.variant_name` VARCHAR(190), current migration uses VARCHAR(150); no schema change was made. Barcode remains normalized through `product_barcodes`.

### CHG-FOUNDATION-AUDIT-001 — Foundation baseline audit

- Corrected the Development Registry's stale Laravel 13 label to the verified Laravel 12 / PHP 8.2 runtime and recorded the frontend runtime versions from the package manifest.
- Recorded evidence-based Foundation findings: API request tracing, the incomplete/undocumented global error envelope, SQLite default test configuration with a separate MariaDB CI job, UTC/en/SQLite framework defaults requiring deployment/business-policy confirmation, and the CI trigger scope for the rebuild branch.
- No runtime, schema, API behavior, or business logic was changed. No production configuration was inferred or altered.
- Verification: GitHub source inspection only. No backend tests, frontend lint/build, MariaDB execution, browser UAT, or CI run was executed for this documentation-only commit. CI must be run against the resulting commit before treating it as verified by automation.

### CHG-CORE-ORG-003 — Core & Organization static end-to-end audit

- Audited organization API routes/controllers, core organization migration and models, OrganizationWorkspace, its API client/loader/module configuration, and the inspected organization feature tests.
- Recorded verified scope/uniqueness controls for company profile, branches, warehouses, currencies, exchange rates, financial years and periods.
- Recorded incomplete API/UI lifecycle scope: exchange-rate and financial-year update are absent; financial-period close/reopen is absent although lifecycle metadata exists in the schema.
- Recorded a concurrency risk in financial-year and period overlap checks: query-then-insert validation is not serialized and no database constraint enforces non-overlapping date ranges. No speculative locking or business lifecycle policy was introduced.
- Updated `docs/DEVELOPMENT_REGISTRY.md` with the audit evidence and acceptance blockers.
- Verification boundary: GitHub source inspection and documentation update only. No backend tests, migrations, MariaDB runtime checks, frontend lint/build, browser UAT, or CI run were executed for this audit.

### CHG-CORE-ORG-002 — Serialize financial-year and period range creation

- Added `organization_date_range_locks` with a persistent `financial_years` mutex row so concurrent financial-year creations serialize even when no year rows exist yet.
- Wrapped financial-year overlap check + insert in one transaction and locked the mutex row with `lockForUpdate`.
- Wrapped period duplicate-code/overlap check + insert in one transaction and locked the parent financial-year row, serializing period creation within that year.
- Added feature regression coverage for overlapping financial-year and period date ranges.
- No close/reopen lifecycle or historical update API was added; those still require approved business/audit rules.
- Verification: source changes committed only. Migration execution, PHPUnit, MariaDB 10.11 concurrency behavior, frontend checks, browser UAT and CI have not yet been run on this commit.

### CHG-IDENTITY-004 — Scope user assignment reference data

- Applied the existing `Branch::visibleTo()` and `Warehouse::visibleTo()` model scopes to `GET /api/v1/identity/scopes`. Before this change, the endpoint exposed all branch and warehouse reference rows to any user holding `identity.users.manage`, even though organization list endpoints were scope-filtered.
- Added an API regression test confirming a branch-scoped identity administrator receives only the branch and warehouse rows within their branch access.
- The existing Super Admin behavior remains company-wide through the model scopes.
- Verification: source and test committed; PHPUnit and runtime checks have not been executed. No test pass is claimed.


### CHG-INVENTORY-AUDIT-001 — Inventory transaction end-to-end source audit
- Inspected Goods Receipt, Stock Transfer, Delivery Order, Stock Reservation, StockDimensionService, StockDimension/StockLedger models, API route registrations and the balance/ledger/reservation/in-transit reconciliation query.
- Recorded the transactional posting, access-scope and ledger/outbox behaviors, plus test/acceptance gaps in the Development Registry.
- No application code, schema, permission, API contract or business rule was changed because this source-only review did not establish a defect that could safely be corrected without additional lifecycle policy or executable regression evidence.
- Verification boundary: GitHub source inspection only. PHPUnit, MariaDB concurrency/runtime, frontend lint/build, browser UAT and CI were not executed.


### CHG-INVENTORY-TEST-INVENTORY-001 — Inventory test coverage inventory correction
- Follow-up inspection enumerated existing functional and MariaDB concurrency tests for Goods Receipt, Stock Transfer, Stock Reservation, Delivery Order, Inventory adjustments, and reconciliation.
- Corrected the Development Registry to distinguish tests that already exist from unverified runtime results.
- Recorded remaining concurrency gaps: transfer receipt, reservation release versus fulfillment, and broader reconciliation fixtures for multiple/partial/reversal movements.
- No application code, schema, API contract, permission or business rule changed.
- Verification: test source and phpunit.xml inspection only; no tests were executed as part of this documentation update.



### CHG-INV-013 — Add missing Inventory concurrency regression tests
- Added a MariaDB independent-worker test for duplicate Stock Transfer receipt. It verifies one successful receipt and one rejected competing receipt, with source in-transit, destination on-hand, ledger, transfer legs and outbox counts checked.
- Added a MariaDB independent-worker test racing partial reservation release (2 units) against Delivery Order fulfillment (3 units) from the same 5-unit reservation. It verifies the final fulfilled/released split and stock/Sales Order balances.
- Tests use fresh Laravel application processes and separate database connections, and skip when the configured database is not MySQL/MariaDB or `proc_open` is unavailable.
- No application code, database schema, API contract or business rule was changed.
- Verification boundary: test source committed only. PHPUnit syntax/runtime, MariaDB 10.11 execution, CI and reconciliation expansion remain pending.


### CHG-INV-014 — Reconciliation aggregation across multiple transfers
- Added `InventoryReconciliationMultipleTransfersTest` to exercise reconciliation with two distinct Stock Transfer documents sharing one source stock dimension: both dispatched, one fully received, one remaining in transit.
- The test injects a controlled one-unit in-transit balance difference and asserts the reconciliation API derives the correct four-unit outstanding transit total across both transfer lines, while on-hand and ledger totals agree.
- Source inspection confirms the current Stock Transfer API supports full receipt only; there is no partial receipt or reversal/cancellation endpoint. Those scenarios remain blocked by missing lifecycle/API support and require explicit business rules before implementation or test expectations can be defined.
- No application runtime code, schema, API contract or business rule was changed. Test execution remains pending.


## Change ID policy and documentation baseline — 2026-12-14

- Change IDs are unique identifiers, not reusable category labels. Each heading in this changelog must identify one change record only.
- Historical duplicate IDs have been assigned new unique IDs in this changelog; the first occurrence retains its original ID. Where an old ID is cited outside this file, update the reference to the canonical heading ID when the mapping is unambiguous. Do not reuse retired IDs for future changes.
- Governing source documents as inspected on 2026-12-14:
  - Master ERP specification: title page states Version 1.0, dated 11 December 2026, status Draft specification for business and technical validation. The received filename contains `v1_2`; filename and internal metadata disagree. Until the owner approves a version correction, cite the internal title-page version (1.0) and record this discrepancy.
  - Frontend UI/UX Guide: title page states Version 1.0, dated 11 December 2026.
- The Master ERP specification explicitly states its 190-table count is a prior baseline scope, not evidence that all tables are validated or implemented; it is not final executable SQL or production-ready before migrations and tests pass.
- The UI/UX Guide explicitly states it is a recommendation baseline, not evidence that frontend implementation or production readiness is complete.
- No business decision, schema, API contract or production code is changed by this documentation consolidation.


### CHG-INV-021 — Static review of added Inventory regression tests

- Reviewed the two independent-worker MariaDB test sources and the multi-transfer reconciliation feature test against the current Stock Reservation, Stock Transfer and Delivery Order service/controller flows.
- Confirmed the intended scenarios represented by the test source: one receipt winner for duplicate concurrent receipt; release of 2 units racing fulfillment of 3 units from a 5-unit reservation; and aggregation of multiple transfers with one remaining in transit.
- This is source-level review only. No PHP lint, PHPUnit, MariaDB execution or CI pass is claimed. Current commit has no GitHub workflow run and no combined commit status entries at review time.
- No production code, schema or business behavior changed.


### CHG-ERP-002 — PR #10 branch divergence audit

- Compared `rebuild/erp-end-to-end` with `main` on 2026-12-14. GitHub reports 54 commits ahead and 26 commits behind; comparison status is `diverged`.
- Main has additional changes in `.github/workflows/bootstrap-erp.yml`, `frontend/src/App.tsx`, `frontend/src/features/inventory/InventoryWorkspace.tsx`, and documentation files including `CHANGELOG.md`, `DEVELOPMENT_REGISTRY.md`, and `MASTER_EXECUTION_PLAN.md`.
- The branch also changes the three overlapping documentation files and contains backend sequence/financial-year work plus Inventory regression tests. A blind merge or branch reset could discard either side's work.
- No branch synchronization, rebase, merge or PR merge was performed. This connector session has no safe branch-merge/rebase operation and no local working tree to resolve conflicts or run tests.
- Required next gate: synchronize from current `main` in a local Git working tree, resolve the three shared documentation files while preserving both sides' entries, review frontend/bootstrap changes against branch backend work, then run the complete CI matrix on the resulting HEAD.
- No production code, schema, API contract or business rule was changed by this audit.


### CHG-ERP-003 — PR review and current CI evidence refresh

- Rechecked PR #10 metadata, changed-file list, review submissions and inline review threads. PR remains open, unmerged and reported non-mergeable; no review submissions or inline threads were returned.
- Rechecked GitHub Actions workflow runs and combined commit status for the current PR head `803e915e4f672cd82065d2469aaf3e2efa9a788e00669b11cfd3c003c2f97e05`: no workflow runs and no status entries were returned.
- Also checked current `main` head `5bfe6980ca0176ce7f44b532e28f69e66ec893edb118318c74192b84eea08bdc`: no workflow runs and no status entries were returned. Previously recorded successful runs on older commits do not verify either current head.
- Reviewed the FinancialYearController patch: financial-year overlap checks are serialized through the seeded `organization_date_range_locks.financial_years` row; period-code and period-overlap checks serialize on the parent financial-year row. Runtime lock behavior and migration correctness remain unverified until MariaDB tests execute.
- No review feedback, CI success, runtime verification, branch synchronization or merge is claimed. No production behavior or business policy changed in this audit.


### CHG-ERP-004 — PR #10 state revalidation and evidence correction (2026-12-14)

- Re-ran the GitHub compare for `main` versus `rebuild/erp-end-to-end`: status remains `diverged`, now reporting **56 commits ahead / 26 commits behind** (56 commits in the ahead-side comparison). This supersedes the earlier 50-ahead and 54-ahead snapshots in CHG-ERP-002 and the previous CHG-ERP-004 entry.
- Revalidated PR #10: open, unmerged, 56 commits, 16 changed files, and GitHub reports `mergeable=false`. The current head is `ecbe319c930279a9ba1c5537c483f99005844204d339d1350a50ff54df04e575`.
- Rechecked current PR-head workflow runs and combined commit status: both returned zero entries. Main-head workflow runs and combined status also returned zero entries. No CI pass or failure is inferred from the absence of entries.
- Rechecked review submissions and inline review threads: both returned empty lists. No review approval or requested-change feedback is present in those endpoints.
- Desktop Commander reports no connected development device. Therefore a local Git synchronization, conflict resolution, PHP/Composer/Node execution, database migration, PHPUnit run, and browser verification could not be performed in this stage.
- No rebase, merge, reset, or PR merge was attempted. Preserve both branches' work; synchronization remains a blocking gate before merge.


## 2026-12-14

### CHG-ERP-001 — Repository-wide audit baseline and platform consistency
- Established a cross-system audit baseline covering menu/page inventory, frontend route composition, backend/API coverage, schema and integration acceptance, CI, and unresolved business decisions.
- Inventory from repository source: 196 menu leaves, 195 module page files, 25 backend HTTP files, 53 Eloquent models, and 4 console commands. A sample of Sales Order and Journal Entry page files confirms placeholder-only implementations; the sample is not represented as a complete review of every page file.
- Corrected the workspace platform note and conditional bootstrap workflow to Laravel 12 / PHP 8.2, consistent with the Master ERP Document v1.2 and current `backend/composer.json` (`laravel/framework ^12.0`, PHP `^8.2`). No backend framework upgrade was performed.
- Recorded that routes and placeholder files do not constitute completed business capabilities. Remediation is to proceed through integrated dependency waves and preserve DEC-001 through DEC-010 until approved.
- Verification: documentation and workflow source changes are committed on `audit/erp-system-wide-hardening`; CI and full repository remediation remain pending. No production behavior or business schema was changed.

### CHG-ERP-001 follow-up — Route coverage and permission-aware dashboard
- Added `docs/ERP_ROUTE_CAPABILITY_INVENTORY.md` mapping all 196 menu leaves to current App dispatch, API namespace evidence and permission codes requiring verification.
- The route inventory explicitly distinguishes a workspace dispatch from a fully implemented business capability and identifies generic `MenuPage` fallbacks.
- Replaced dashboard's first-nine-menu-leaves shortcut list with an explicit allowlist of currently dispatched workspaces, filtered by the user's seeded view permission (or super-admin status). The empty state is rendered when the account has no eligible shortcuts.
- No business rules, API contracts, database schema or permission codes were invented or changed.
- Verification pending on CI for this branch; browser UAT and full per-route/per-controller authorization audit remain pending.

- Verification: GitHub Actions run `49149462829` completed successfully for Laravel SQLite tests, Laravel MariaDB 10.11 tests, and React TypeScript/lint/build checks. This evidence covers the route inventory/dashboard change at commit `e8883cf`; subsequent audit-note-only updates require their own latest-head CI confirmation.
- Security/route review added to CHG-ERP-001: inventory routes currently render one combined workspace; serial-number listing lacks explicit current-warehouse filtering; batch scope needs source-policy confirmation; identity scope assignment behavior is intentionally preserved because existing tests permit it. No unapproved behavior changes were made for these findings.

### CHG-INV-022 ? Inventory Stock Reservation workspace integration
- Connected `/inventory/stock-reservation` to the existing InventoryWorkspace reservation capability instead of the generic not-implemented state.
- Added server-paginated reservation listing using the existing `GET /api/v1/inventory/reservations` contract and the existing warehouse filter.
- Added partial/full release action using the existing `POST /api/v1/inventory/reservations/{reservation}/release` contract, a fresh Idempotency-Key, client-side quantity bounds, and the existing `inventory.stock.reserve` permission; backend Gate and branch/warehouse checks remain authoritative.
- Displayed reserved, fulfilled, released and outstanding quantities. Physical on-hand is not modified by the UI; it reflects the existing reservation invariant that reservation changes available quantity only.
- No schema, backend API, permission code, lifecycle status or business rule was changed. Reservation creation remains in Sales Fulfillment, where the required Sales Order line and warehouse context are available.
- Verification: frontend lint passed with 0 errors and 15 pre-existing warnings; TypeScript/Vite production build passed with the existing >500 kB chunk warning. Existing `StockReservationApiTest` and `StockReservationProtectionTest` cover API list, scope, reserve and release behavior, but no new browser/UI test was added. Browser UAT remains pending.

### CHG-INV-023 - Stock Reconciliation workspace
- Exposed the existing read-only inventory reconciliation capability as `/inventory/reconciliation` in the Inventory navigation.
- Connected the route to the existing reconciliation table and pagination already present in `InventoryWorkspace`; the route compares on-hand to ledger net, reserved quantity to active reservation totals, and in-transit quantity to dispatched-but-unreceived transfer totals.
- Reconciliation remains read-only. Any correction must use the existing auditable adjustment transaction; this change does not introduce physical stock-count sessions or change Stock Opname semantics.
- No API, database schema, permission code, or inventory posting rule was changed. Existing backend authorization (`inventory.stock.view`) and warehouse scoping remain authoritative.
- Verification: frontend lint passed with 0 errors and 15 warnings; TypeScript/Vite production build passed (266 modules; existing >500 kB chunk warning). `php artisan test --filter=InventoryStockApiTest` passed: 6 tests, 46 assertions. No browser UAT or dedicated frontend interaction test was run.


### CHG-ERP-009 — COA standard baseline and Slice A contract
- Defined conventional five-class COA taxonomy and explicit normal balance including contra accounts.
- Defined company-wide account code/hierarchy/deactivation policy and proposed COA CRUD permission boundary.
- Clarified no universal mandatory account-code catalogue; detailed default accounts remain unseeded.
- Contract/documentation only; no application implementation or tests performed.


### CHG-ERP-010 — General Journal and COA account mapping contract
- Defined two distinct requirements: manual General Journal lines reference valid COA accounts; automated source events resolve debit/credit legs through configurable, effective-dated and versioned account mappings.
- Required server-side validation of active/postable leaf accounts, centralized posting for manual and generated journals, deterministic mapping resolution, fail-closed behavior for missing/ambiguous mappings, immutable source/effect provenance and database-level duplicate-effect protection.
- Recorded candidate event families for Goods Receipt, Purchase Invoice, Supplier Payment, Purchase Return, Sales Invoice, Customer Receipt, Sales Return and stock adjustment without prescribing account pairs or authorizing automatic posting.
- Preserved DEC-001/002/003/004/009 and required approval of mapping dimensions, precedence, fallback, effective-date overlap, monetary policy and period-close concurrency before implementation.
- Verification: documentation-only. No application code, schema, API, permissions, frontend, tests or CI changes.


### CHG-ERP-011 — Chart of Accounts master API Slice A
- Added company-wide `chart_of_accounts` migration with unique account code, self-referencing parent, five controlled account classes, normal balance, control-account flag and active flag.
- Added Eloquent model with parent/children relationships and a leaf-account postability helper.
- Added authenticated API v1 list/search/filter/pagination, detail, create and update endpoints; authorization uses `accounting.coa.view` and `accounting.coa.manage`.
- Added self-parent and descendant-cycle checks for hierarchy updates. No delete endpoint or default COA seed was added.
- Verification at commit `2139b6306ed5528a16acf038e92a3419d00f0d3dd57c0b804bbc7aab3b8dc220`: GitHub Actions `ERP CI` passed all three jobs — React TypeScript checks (lint/build), Laravel tests, and Laravel tests on MariaDB 10.11. Dedicated concurrent hierarchy/duplicate-code tests and browser UAT are not evidenced by this workflow and remain pending.


### CHG-ERP-012 verification note
- Reaffirmed the distinction between ordinary CI coverage and true hierarchy concurrency acceptance. Independent MariaDB 10.11 connections are still required for opposing re-parent races, child-create versus parent-move, and rollback/retry behavior.
- CI run `49190520934` passed Laravel tests, MariaDB 10.11 tests, and React TypeScript checks on PR #28 head `4244e6b2`. This does not certify concurrency safety.


### CHG-ERP-017 — COA hierarchy concurrency regression test
- Added a PHPUnit concurrency test group for the opposing-parent-move race using two forked workers, a socket start barrier, and independent MariaDB connections.
- The workers invoke the existing COA controller update transaction and hierarchy mutex. The test asserts one HTTP 200, one HTTP 422, and an acyclic final parent graph.
- Updated CI to exclude this dedicated test from the ordinary suite, rebuild the MariaDB test schema, and execute the group in a separate step.
- Verification: implementation authored; dedicated MariaDB CI has not yet completed on this branch. No production application code or schema was changed. Other race scenarios and browser UAT remain pending.


### CHG-ERP-018 — Chart of Accounts frontend workspace and CI verification
- Added the API-backed COA workspace in `frontend/src/features/accounting/components/ChartOfAccountsPage.tsx` and its feature entrypoint; routed `/accounting/chart-of-accounts` from `App.tsx`.
- Supports list/search/filter/server pagination, detail, create and update using existing API contracts; permission affordances use the existing COA permissions. No delete action, schema, API or business rule was added.
- Corrected request invalidation so changing list filters/pages does not invalidate unrelated parent/detail/edit requests.
- Verification on exact head `402b7cd38427c33d4a2c7ceaf4d97504036bda4f185c8d6fa41d1088fbc41501`: CI run `49239299509` passed Laravel tests, MariaDB 10.11 tests plus isolated COA hierarchy concurrency and mutex migration rollback/reapply, and React lint/build.
- Browser UAT, independent review, responsive/accessibility acceptance and permission-combination checks remain outstanding. PR #32 remains unmerged and stacked on PR #31; no merge is authorized by this record.


### CHG-ERP-019 — Document Numbering concurrency and rollback verification
- Added MariaDB independent-process coverage proving two concurrent allocations against one configured sequence return distinct consecutive document numbers and advance the counter exactly twice.
- Added transaction rollback coverage proving an allocated-but-rolled-back number remains available to the next transaction.
- Included the test group in the MariaDB 10.11 CI concurrency step. Verification on exact head `309db9e7e2fe21c6f0379f3daab75d5710af49f3ada8c88c67533b47449f46a1`: CI run `49246181887` passed all three jobs; MariaDB concurrency group passed 6 tests / 27 assertions, full Laravel suite passed 143 tests / 898 assertions, frontend lint/build passed.
- No production code, database schema, or numbering policy changed. Concurrent sequence-configuration creation and DEC-011 policy decisions remain open.


### CHG-ERP-020 — Document sequence configuration uniqueness concurrency proof
- Added a MariaDB independent-process test that races two inserts for the same branch-scoped document sequence and verifies the database unique index accepts one and rejects the duplicate, leaving one row.
- CI run `49246581588` on exact code head `195877d21938d60aa9ea584035fa0c9063f002ec5c18dc41c27cb0117bbe1b5e` passed all three jobs: Laravel 143 tests / 898 assertions; MariaDB 10.11 suite and concurrency group 7 tests / 35 assertions; React TypeScript checks, lint and production build.
- No production code, migration, schema, API, or numbering policy changed. DEC-011 and the separate operational SO/PO document-number uniqueness decision remain open.


### CHG-ERP-021 — Accessible COA create/edit dialog behavior
- Added dialog semantics and accessible naming to the COA create/edit form modal.
- Added initial focus, Escape handling, Tab/Shift+Tab focus cycling, and focus restoration on dialog cleanup.
- No backend, API, database, or accounting business-rule changes. CI and browser-level accessibility verification remain pending for this commit.


### CHG-ERP-022 — COA dialog CI and cross-workstream audit update
- CI run `49248939642` passed all three jobs on PR #32 head `57c9d138c005e3ad69168efde055a78b4b9b621dc22868937c741d39fdfb88f1`: Laravel, React TypeScript/lint/build, and MariaDB 10.11.
- Confirmed current feature-branch Organization financial-year writes use a persistent mutex row and period writes lock the parent financial year. Existing overlap tests are sequential; independent-process MariaDB concurrency coverage remains a gap, not a confirmed runtime defect.
- Reviewed Inventory reconciliation API/UI and existing multiple-transfer regression test. It verifies on-hand/ledger, reservation, and in-transit reconciliation with visible-warehouse scoping; no code or schema changed in this audit.
- COA browser UAT remains deferred/skipped by user and is not marked passed.


### CHG-ERP-024 — COA form and input presentation
- Refined the Chart of Accounts search/filter controls and create/edit dialog with scoped `coa-*` classes, explicit labels, required indicator, field hints, responsive two-column/one-column layout, consistent input/select/checkbox states, and clearer action alignment.
- Added a dedicated stylesheet at `frontend/src/features/accounting/styles/chart-of-accounts.css`; applied the same scoped presentation to the account-detail dialog and added a dimmed modal backdrop.
- No API contract, permission, database schema, hierarchy behavior, or accounting business rule changed.
- Verification on the working tree: `npm run lint` completed with 0 errors and 16 warnings (including existing warnings in other modules and the COA list-loading effect); `npm run build` passed; `git diff --check` passed. Vite still reports the existing >500 kB JavaScript chunk warning.
- Browser visual review and manual UAT have not been performed. Changes remain uncommitted and unpushed.


### CHG-ERP-025 — Baseline Chart of Accounts seeder
- Added an idempotent `ChartOfAccountsSeeder` with a hierarchical Indonesian company COA covering assets, cash/bank, receivables, inventory, taxes, fixed assets, investments, liabilities, equity/shareholder capital, investor capital contributions, retained earnings, declared dividends, dividend payable, revenue, and expenses.
- Registered the COA seeder in `DatabaseSeeder`; administrator account creation remains opt-in and is not added to the default seed flow.
- Added feature coverage for hierarchy relationships, investor/dividend accounts, and repeatable seeding.
- Verification: PHP syntax checks passed; `ChartOfAccountsSeederTest` and `ChartOfAccountsApiTest` passed (8 tests, 30 assertions).
- Seeder was tested against the test database only. Local development database migration/seeding has not been run. The COA is a baseline template and must be reviewed/adapted to the company's legal form, reporting policies, tax treatment, and accounting mappings before production use.

### CHG-ERP-026 - General Journal requirements and integration mapping
- Added `docs/ACCOUNTING_JOURNAL_REQUIREMENTS_MAPPING.md` as a traceability baseline for manual journal entry, draft/approval/post/reversal lifecycle, COA account eligibility, period guard, source-effect identity, currency, numbering, audit/outbox, GL/Trial Balance, permissions, UI/UX and acceptance tests.
- Mapped source-event families from Sales, Purchasing, Inventory, Finance, Manufacturing, Payroll and Fixed Assets to the accounting effects that need separate approval and implementation.
- Preserved the CHG-ERP-010 boundary: no debit/credit account pairs, base currency, tax policy, valuation method, approval threshold, fallback account or inter-branch accounting treatment were invented.
- Explicitly records DEC-001/002/003/004/005/006/009 as blockers for their dependent integration slices. Manual General Journal, generated journals and account mapping remain separate capabilities using one centralized posting boundary.
- Documentation-only change. No application code, schema, API, permission, tests, CI, migration or database seeding was changed. No implementation or UAT completion is claimed.

### CHG-ERP-027 - Separate Journal Entry and Account Posting Mapping workspaces
- Documented distinct manual Journal Entry editor and automated Account Posting Mapping configuration UI, including sections, validation, preview, versioning, permissions and implementation sequence.
- Confirmed existing Journal Entry route is currently a placeholder and mapping backend/menu/permissions are not yet present.
- Documentation-only. No runtime code, database schema, API, permission seed, tests or UAT changed.

### CHG-ERP-028 - General Journal draft vertical slice
- Added journal_entries and journal_lines migrations aligned to the documented journal header/line model, using existing financial_periods, currencies, branches, users and chart_of_accounts tables.
- Added JournalEntry, JournalLine, FinancialPeriod and Currency models; Journal Entry list/options/create-draft API; COA active leaf validation; open-period/date validation; balanced debit/credit validation; and journal view/manage permissions.
- Added the Journal Entry page at the existing menu route with scoped journal-* CSS classes, header form, repeatable debit/credit lines, totals/balance indicator, and draft list.
- Base-currency conversion is deliberately not calculated for foreign currency until rate direction and rounding policy are approved. Drafts are not posted; no GL effects or numbering are created.
- Focused backend tests and frontend production build are being run; this change is not yet UAT-approved.

### Verification update — CHG-ERP-028
- Focused JournalEntryApiTest: 3 passed (10 assertions).
- Full backend suite: 137 passed, 17 skipped; skips are the existing MariaDB/MySQL concurrency proofs unavailable under the current test environment.
- Frontend production build: passed; Vite reports the existing large-chunk advisory (>500 kB).
- Migration SQL inspected with `php artisan migrate --pretend`; migration has not been applied to the development database.
- `git diff --check`: passed. Browser UAT remains outstanding.

### CHG-ERP-029 - Account Posting Mapping configuration baseline
- Added versioned mapping headers and journal legs with active/draft state, effective dates, source module/event/schema version and accounting effect identity.
- Added permission-gated list/options/create-draft/activate/preview APIs and dedicated Accounting menu page.
- Mapping legs require active leaf COA accounts and at least one DEBIT plus one CREDIT. Activation rejects overlapping active effective ranges for the same source event and accounting effect. Preview fails closed for missing or ambiguous mappings.
- No account pairs, amount formulas, tax resolvers, dimensions or source-event contracts are preconfigured. Preview shows configured COA legs only; it never creates or posts a journal.
- Account Posting Mapping migration is present and recorded as applied in the local development database. Backend suite: 141 passed, 17 skipped; frontend production build passed; diff check passed. Browser UAT remains outstanding.

### CHG-ERP-030 - Accounting UI title normalization
- Renamed the active accounting menu and page heading from Journal Entry to Jurnal Umum; breadcrumb follows the menu label.
- Renamed Account Posting Mapping to Pemetaan Akun Jurnal in the menu and page heading; clarified its Indonesian description and permission labels.
- No API contract, database schema or posting lifecycle behavior changed in this title-only refinement.

### CHG-ERP-031 - Draft account posting mapping seeder
- Added AccountPostingMappingSeeder with 12 version-1 mapping templates covering sales invoice recognition and COGS, purchase invoice, customer receipt allocation, supplier payment allocation, manufacturing material issue/output, payroll accrual, machinery depreciation, investor capital contribution, and dividend declaration/payment.
- Templates resolve COA by stable account_code, require active leaf accounts, create balanced-side DEBIT/CREDIT legs, and are always created as DRAFT. Existing versions and user-edited configurations are not overwritten on rerun.
- DatabaseSeeder now runs mapping seeder after ChartOfAccountsSeeder. The templates are proposals only: source amount resolvers, tax applicability, product/category account derivation, payment account selection, dimensions, and accounting policy still require review before activation.
### CHG-ERP-006 — Accounting shared platform contract review
- Verified the concrete HTTP idempotency scope/24-hour TTL and documented why it cannot replace durable accounting source-effect uniqueness.
- Verified outbox dispatch/retry behavior and documented redelivery risk and consumer idempotency requirement.
- Verified transaction-bound fiscal-year document numbering, row locking, branch-specific precedence and global fallback.
- Confirmed FinancialPeriod master model is not itself a posting lock or close/reopen workflow.
- No application code, schema, migration, API, permission or frontend behavior changed. No tests, CI, migration, concurrency tests, browser UAT or production checks run for this documentation change.


### CHG-IDENTITY-005 — Generic authentication failure regression (2026-12-14)

- Added a focused AuthenticationTest proving an unknown email and a wrong password return the same HTTP status and generic validation message, as required by Master ERP Appendix D.3.
- Existing AuthController already uses the generic message; this change adds regression protection only and does not alter runtime behavior.
- CI is pending on the new PR head. Session listing/revocation, MFA, security-event audit and employee linkage are not part of this change; related policy gates remain open.


### CHG-MD-010 — Preferred supplier concurrency verification (2026-12-14)

- Added an independent-process MariaDB test for concurrent preferred-supplier updates against two supplier links for the same product.
- The test verifies the existing Product row lock protocol leaves exactly one preferred supplier after both operations complete. Existing sequential behavior tests remain unchanged.
- No application runtime behavior, schema, migration, endpoint, permission or business rule changed. CI and review are pending.


### CHG-ACC-001 - Journal entry and account posting mapping foundation
- Integrated the COA and Accounting workstream with the current main branch.
- Added journal entry draft API and balanced-line validation, account posting mapping version/leg APIs, draft mapping templates, COA seed baseline, frontend pages, routes, permissions, migrations and feature tests.
- Mapping templates are seeded as drafts; activation and accounting policy remain subject to review. Journal posting and integration with purchasing invoices are not implied by this change.
- Verification on the integration branch: 143 Laravel tests passed, 17 skipped (including database-specific concurrency tests); frontend TypeScript/Vite production build passed with a chunk-size warning. MariaDB concurrency, CI and browser UAT remain separate gates.

## Consolidated branch history

### CHG-FE-006 — Feature data-loading hooks

- Added feature-local data-loading hooks for Organization, Sales/Purchasing, and Approval.
- Kept mutation/form behavior in workspaces and shared HTTP transport in `lib/api/client.ts`.
- No intended API or business-rule changes. CI run #291 passed: 59 Laravel tests / 322 assertions; frontend lint and TypeScript/Vite production build passed. Browser E2E and visual regression checks remain outstanding.

### CHG-INV-024 — Stock Opname gap analysis
- Audited the Stock Opname menu entry and Inventory repository surface on the main baseline.
- Confirmed the menu route is still a generic fallback; no Stock Opname API route, controller, model, migration or feature test was found in the inspected repository.
- Recorded the missing business contract and implementation blockers in `docs/changes/CHG-INV-024-stock-opname-gap-analysis.md`.
- No application code, schema, API, permission or frontend behavior was changed. Stock Adjustment and read-only Stock Reconciliation were not repurposed as Stock Opname.
- Verification: GitHub source inspection only; no application tests or browser UAT were run.

### CHG-ERP-007 — Accounting Core build specification
- Defined proposed logical responsibilities, journal lifecycle, centralized posting transaction, durable source/effect identity, period close/post concurrency, reversal, API capabilities and GL/Trial Balance read model gates.
- Split implementation into COA, journal draft, posting/period guard, reversal, GL/TB and individually approved operational integrations.
- Kept unresolved policy decisions explicit; no speculative COA codes, currency, precision, tax, inventory costing or debit/credit mappings were introduced.
- Proposal only: no application code, schema, migration, API, permission or frontend behavior changed. No tests, CI, migration, concurrency run, browser UAT or production verification performed.

### CHG-ERP-005 — Accounting integration readiness
- Recorded the reusable shared platform foundations relevant to Accounting: request correlation, idempotency, transactional outbox, workflow approval, document numbering, currency/exchange-rate masters and financial periods.
- Distinguished shared infrastructure from missing Accounting domain capabilities; no COA, journal posting, GL, Trial Balance, AP/AR, payments/receipts or bank reconciliation implementation is claimed.
- Documented implementation gates and non-equivalences, including why idempotency middleware is not sufficient by itself, period CRUD is not period lock, outbox is not journal posting, and Goods Receipt stock posting does not establish an accounting recognition policy.
- No application code, schema, migration, API, permission or frontend behavior changed. No tests, CI, migration, concurrency verification, browser UAT or production checks run.

## Consolidated branch history

### CHG-ERP-013 — Accounting Posting Boundary Repository Readiness Audit
- Audited the existing financial-year/period, document-numbering, HTTP idempotency and transactional outbox components against the future accounting posting requirements.
- Identified the missing shared period close/post lock protocol, durable source/effect uniqueness, atomic journal/source/audit/outbox transaction contract, and COA target mutation/posting concurrency requirements.
- Clarified that document numbering, HTTP idempotency and outbox publication are supporting infrastructure, not accounting ledger or posting controls.
- Recommended a gated sequence from COA verification through period-lock contract, durable journal identity, manual General Journal, and then approved automated mappings.
- Documentation-only audit; no application code, schema, tests, CI, migration, concurrency verification, UAT or automatic posting added.

### CHG-ERP-014 — Financial Period Close and Journal Posting Lock Contract
- Proposed a shared period-row lock protocol to serialize period close and journal posting, requiring post-lock state revalidation inside the transaction.
- Specified atomic journal/source-effect/audit/outbox persistence, lock ordering, fail-closed date resolution, retry behavior and MariaDB concurrency gates.
- Recorded owner decisions still required for status transitions, close preconditions, reopen, backdating, reversal in closed periods and financial-year interaction.
- Documentation-only proposal; no application implementation or verification was performed.

### CHG-ERP-016 — COA hierarchy concurrency test plan
- Added an explicit MariaDB 10.11 concurrency verification plan for opposing parent moves, child creation versus parent move, competing hierarchy writes, rollback while holding the mutex, and missing-mutex fail-closed behavior.
- Documented verified CI prerequisites (PHP 8.2, pcntl, MariaDB 10.11) and the need for committed fixtures, independent worker connections, deterministic barriers, and reliable worker cleanup.
- Clarified that ordinary CI success is not concurrency evidence. PR #28 remains pending the dedicated race tests, migration rollback verification, and browser UAT.
- Verification: documentation-only. No application code, schema, API, tests, or CI workflow was changed by this change.

### CHG-ERP-008 — COA Slice A repository readiness audit
- Verified reusable organization, branch access, permission/role, master-data API/CRUD, financial-period serialization and document-numbering conventions.
- Found no COA model, migration, controller/route or Accounting permission codes in the inspected main tree.
- Recorded unresolved COA taxonomy, code/hierarchy/control-account, company/branch scope, reporting classification, audit and permission decisions.
- Bounded documentation review only. No application code, schema, migration, API, permissions, frontend or configuration changed; no tests, CI, migration, browser UAT or production checks run.

## Consolidated branch history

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

### CHG-ACC-003 — General Ledger read API foundation
- Added `GET /api/v1/accounting/general-ledger` for account-specific posted journal detail, opening debit/credit totals, period totals, net movement and pagination.
- Added `accounting.ledger.view` permission and branch access filtering.
- Added feature tests for posted-only results, opening balance aggregation, period totals and authorization.
- No Trial Balance, financial statements, period close, currency conversion or frontend ledger screen is included.
- Tests prepared but not run, per project instruction.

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

### CHG-INV-008 — MariaDB HTTP idempotency worker harness correction
- Latest CI run `48866920870` passed 85 MariaDB tests but failed `MariaDbIdempotencyHttpConcurrencyTest` because the inline `php -r` worker program was incorrectly escaped and produced a PHP parse error before the test could exercise the HTTP kernel.
- Replaced inline `php -r` source execution with a temporary worker PHP script invoked by `proc_open`; the payload remains passed as base64 argv. The concurrency scenario and assertions are otherwise retained.
- Commit `25c2dbc67ea6365fba50a3c47c2fa76f23637927753ab707cfc7e2c0cbe9b6bd` on `fix/mariadb-http-idempotency-worker`.
- Verification pending new CI on the follow-up branch. This is a test-harness change only; no application behavior, database schema, API contract or business rule changed.

## Consolidated branch history

### CHG-CORE-ORG-004 — Financial date-range concurrency verification (2026-12-14)

- Extracted the existing Financial Year mutex/overlap transaction and Financial Period parent-row lock/overlap transaction into FinancialDateRangeService; API controller delegates to the service while preserving validation and response shape.
- Added two independent-process MariaDB concurrency tests: simultaneous overlapping Financial Year creation and simultaneous overlapping Financial Period creation. Each asserts exactly one creation and one overlap rejection.
- GitHub Actions run 49251098702 passed all jobs. Laravel suite: 138 passed (896 assertions); MariaDB 10.11 full Laravel suite passed and log explicitly reports both new concurrency tests passed; React TypeScript checks, lint and build passed.
- Evidence is tied to PR #34 code head before this documentation-only update. Latest-head CI remains required after the documentation commit.
- No schema, API, permission, close/reopen policy, posting behavior or business rule changed. Browser UAT and code review remain open; no production-readiness claim is made.


## [Unreleased] — CHG-INV-003 Blind count submission and controlled movement reconciliation

- Added an idempotent batch count-submission endpoint for a complete Stock Opname item scope. Partial, duplicate, foreign-scope and repeat submissions are rejected; the initial count actor, timestamp and quantity are persisted without overwrite.
- Hid cutoff stock, entered quantities and reconciliation values from the detail/start response while the opname remains in `counting`, preserving blind-count behavior.
- Reconciles each dimension using immutable `stock_ledger.posted_at` boundaries and `SUM(qty_in - qty_out)`; fixed-point arithmetic is performed by the database.
- Routes any non-zero variance to `recount_required`; zero-variance documents move to `pending_approval`. Independent recount, approval, posting, valuation and journal integration are not implemented in this stage.
- Added feature tests for blind visibility, ledger movement reconciliation, variance routing, duplicate submission and item-scope validation. Tests have not been executed; no PHP runtime, SQLite/MariaDB migration, MariaDB concurrency test, frontend build or GitHub Actions run has been performed.
- Warehouse locking is present in the Stock Opname start and count-submission transactions, but all inventory movement writers have not yet been proven to share the same mutex and compatible lock order. Production cutoff safety remains unverified.


## [Unreleased] — CHG-INV-004 Independent Stock Opname recount

- Added an idempotent batch recount endpoint for every item with non-zero initial variance. The submitted scope must match the complete set of items requiring recount.
- Enforced independent recount: the recount actor cannot be the original counter. A reason is mandatory for each recount, and repeated recount overwrite is rejected.
- Preserved initial count quantity, actor and timestamp. Stored recount quantity, actor, timestamp and reason separately; recalculated final variance against the reconciled expected quantity.
- After all required recounts are complete, the document transitions to `pending_approval`. A remaining variance is retained for reviewer/approver evaluation; recount does not post stock.
- Added feature tests for actor segregation, immutable initial count, final variance calculation and reason/scope validation. Tests have not been executed; runtime, database-engine compatibility and MariaDB concurrency remain unverified.
- No approval workflow integration, valuation, journal posting, inventory posting or serial-tracked posting was added. DEC-001 costing policy and workflow source adapter/routing remain blockers.


### CHG-INV-005 — Deterministic multi-warehouse transfer receipt locking

- Changed Stock Transfer receipt to lock source and destination warehouse rows in ascending warehouse ID order before mutating source in-transit and destination on-hand balances.
- This removes the known inverse destination-then-source lock sequence for opposite-direction receipts.
- Static audit confirmed warehouse-first locking in manual adjustment, Goods Receipt, Delivery Order posting, reservation creation and reservation release; Stock Transfer dispatch locks its single source warehouse.
- No claim of global deadlock freedom is made. The opposing-direction MariaDB multi-process regression and Stock Opname-vs-movement concurrency tests remain pending and have not been executed.


### CHG-INV-006 — Opposing transfer receipt concurrency regression

- Added a MariaDB-only, multi-process regression test for simultaneous receipt of A→B and B→A stock transfers.
- The test verifies both receipt workers complete and checks final balances plus ledger, transfer-leg and outbox cardinality.
- Test is assigned to the `mariadb-concurrency` group but has not been executed. Stock Opname-vs-movement concurrency coverage remains pending.
