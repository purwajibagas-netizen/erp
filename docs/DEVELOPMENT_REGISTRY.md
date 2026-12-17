# Development Registry ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â ERP Single Company

> Status repository adalah sumber progres. Status hanya dinaikkan setelah bukti implementasi dan pengujian tersedia.

## Project baseline

| Item | Current state | Evidence |
|---|---|---|
| Repository | \`https://github.com/purwajibagas-netizen/erp\` ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â satu-satunya remote resmi (\`origin\` dan \`upstream\` menunjuk URL ini; jangan menambahkan remote fork), branch \`main\` | \`git remote -v\`, GitHub |
| Backend scaffold | Laravel 12.77.0, PHP constraint \`^8.2\` | \`backend/composer.lock\`, local verification 2026-12-13 (SQLite + MariaDB 10.4, PHP 8.2.12) |
| Frontend scaffold | React 19 + TypeScript + Vite 8 | \`frontend/package.json\`, bootstrap run |
| Database target | MariaDB | Master architecture |
| Architecture | Modular monolith, REST API | Master architecture |
| Bootstrap CI | Passed | Actions run \`48734383070\` |
| Baseline CI | Passed | Actions run \`48734758489\` |
| API + frontend foundation | Passed | Actions run \`48735347966\` |
| Business modules | In progress | Core & Organization schema on feature branch |

## Foundation audit ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-14

| Area | Verified repository evidence | Assessment / next action |
|---|---|---|
| Runtime versions | `backend/composer.json`: PHP `^8.2`, Laravel `^12.0`; `frontend/package.json`: React `^19.3.1`, TypeScript `~7.0.2`, Vite `^8.4.0` | Registry's former Laravel 13 label was stale and is corrected above. Runtime stack is not to be upgraded as part of this documentation correction. |
| API routing and tracing | `bootstrap/app.php` sets API prefix `api/v1`, stateful API middleware, request-ID middleware and idempotency alias; `AssignRequestId` creates a UUID, adds it to log context and returns `X-Request-ID` | Implemented in source. Verify correlation behavior on thrown exceptions and ensure request ID is retained in error responses during API contract testing. |
| API error contract | `bootstrap/app.php` requests JSON rendering for API paths; no project-wide exception renderer/envelope is registered there. `GET /api/v1/status` has a success/data/meta envelope. | A consistent error envelope is not established by these inspected files. Keep this as an open Foundation contract item; map existing controller responses and frontend error handling before designing a change. |
| Test database coverage | `backend/phpunit.xml` defaults the suite to SQLite in-memory; CI workflow defines separate SQLite and MariaDB 10.11 backend jobs. | Local/default PHPUnit execution alone is not MariaDB evidence. Retain both CI database jobs and verify them on the current rebuild commit/PR. |
| Environment defaults | `backend/config/app.php` defaults timezone to UTC and locale to en; `backend/config/database.php` defaults DB connection to SQLite. | These are framework defaults, not automatically defects. Confirm deployment environment and approved business timezone/locale policy before changing; do not assume Asia/Jakarta or Indonesian locale globally. |
| CI trigger scope | `.github/workflows/ci.yml` runs on pushes to `main`, pull requests targeting `main`, and manual dispatch. | A rebuild branch without a PR has no automatic push-triggered CI under this workflow. Run workflow manually on the branch or open a PR when ready; historical run IDs are not evidence for current HEAD. |

## Finance & Accounting ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â COA hierarchy serialization audit (2026-12-14)

- PR #28 adds a singleton mutex row and applies `SELECT FOR UPDATE` in a transaction to API child-account creation and every API `parent_id` update. Descendant validation is performed after mutex acquisition; root creation and non-hierarchy updates do not acquire the mutex.
- The mutex protocol is only enforced in the inspected COA controller. Future importers, jobs, commands, services, and direct database writes must not mutate `parent_id` outside the same transaction/lock boundary.
- Feature tests cover mutex seeding, API child creation, clearing a parent, and existing sequential cycle rejection. CI run `49190520934` passed Laravel tests, MariaDB 10.11 tests, and React TypeScript checks on head `4244e6b2`. A passing suite still does not replace independent-connection race tests.
- Acceptance remains pending: independent-connection races (opposing re-parent operations and child-create vs parent-move), rollback/retry behavior, migration rollback verification, and browser UAT. Standard SQLite and MariaDB 10.11 CI passed at the recorded head. Do not mark COA hierarchy concurrency accepted based on the mutex implementation alone.

## CI blocker correction ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â CHG-CORE-ORG-005 (2026-12-14)

- Corrected doubled namespace/import separators in `backend/app/Services/FinancialDateRangeService.php` that caused PHP ParseError during Financial Year/Period feature tests on the stacked Accounting branch.
- No business logic, schema, endpoint, validation rule, or test expectation was changed; only PHP namespace/import syntax was normalized.
- Prior CI run `49250679310` identified this service parse error; the reported `OrganizationApiTest.php:168` location was the request call site, not the root cause.
- Verification after correction is pending on the new commit. Do not treat this correction as proof of Financial Year concurrency acceptance or Accounting completion.

## Stock Opname ? CHG-ERP-032 (2026-12-16)

- Implemented the first operational vertical slice for Stock Opname with additive migration `2026_12_16_090000_create_stock_opname_tables.php`, `StockOpname`/`StockOpnameItem` models, controller, API routes, and permission catalog entries.
- The operator explicitly selects `stock_dimension_ids`; the document snapshots only those selected `stock_dimensions` and their `stock_balances.on_hand` into `stock_opname_items`. The selected policy is dimension-level freeze (`freeze_policy=dimension`): only selected dimensions included in an active opname are blocked; other dimensions in the same warehouse remain available.
- Freeze enforcement is wired into Goods Receipt, manual Stock Adjustment, Stock Transfer dispatch/receipt, Delivery Order fulfillment, and reservation create/release paths. Guards run inside the existing stock transaction after warehouse serialization.
- Lifecycle delivered: counting, recount request, submit, approval, post, cancel. Posting rechecks current balance, validates that counted quantity does not violate active reservation/quarantine/damaged quantities, updates Stock Balance, and appends immutable `stock_opname_adjustment` Stock Ledger rows. Zero variance creates no ledger movement.
- Added permission codes: `inventory.opname.view`, `inventory.opname.manage`, `inventory.opname.count`, `inventory.opname.approve`, `inventory.opname.post`. Frontend Stock Opname panel is connected to `/inventory/stock-opname` and supports document creation, count entry, recount, approval and posting.
- Verification: `StockOpnameApiTest` passed (1 test / 17 assertions, including same-warehouse dimension isolation); full SQLite backend suite passed (168 passed, 21 skipped / 1,037 assertions); frontend `npm run build` passed (283 modules). Dedicated MariaDB test database `erp_single_concurrency_test` ran all 51 migrations; `stock_opnames` and `stock_opname_items` and their foreign keys were verified. Migration rollback and re-apply passed on the isolated MariaDB test database.
- Acceptance remains PARTIAL: add independent-connection MariaDB race tests for opname creation vs stock movements and post vs duplicate post; verify all write paths including any future stock mutation services adopt the freeze guard; add audit/outbox events and robust document numbering; browser E2E/UAT; test production data upgrade and review physical-count cut-off policy. This slice is not production-ready.

## AP payment and bank reconciliation regression â€” CHG-PUR-016 (2026-12-16)

- AP Subledger now loads all pages of Open Items and Supplier Payments using the shared pagination helper. Payment options remain gated by `accounting.payments.post`.
- Regression coverage now verifies a partial payment allocated across two invoice-origin AP items (40 + 20), the remaining balances (60 + 80), subsequent settlement (60 + 80), and AP-vs-GL reconciliation at 140 then zero.
- A separate test covers supplier payment journal â†’ bank statement CSV import â†’ matching candidate â†’ journal-line match â†’ reconciliation close, including immutable audit-event evidence.
- Focused SQLite suite: **6 passed / 73 assertions** for BankReconciliationAuditEventTest, BankReconciliationCarryForwardTest and SupplierPaymentApiTest. Frontend build PASS (287 modules); targeted Oxlint 0 errors / 4 warnings.
- These tests seed invoice-origin journal/AP fixtures directly; they do not establish a single invoice approval/posting-to-payment-to-bank E2E. MariaDB 10.11 concurrency, populated upgrade, browser E2E and UAT remain pending.
- No production backend logic, schema, API contract, permission policy or operational database changed. AP/Purchasing remains PARTIAL. Detail: `docs/changes/CHG-PUR-016-ap-multi-invoice-bank-reconciliation-regression.md`.

## Integrated Purchasing-to-Bank API regression â€” CHG-PUR-017 (2026-12-16)

- Extended `PurchaseInvoiceApiTest::test_approved_matched_invoice_posts_gl_journal_and_creates_ap_open_item_atomically` into a single scenario that creates/matches a Purchase Invoice, sets the approved state, calls the actual invoice journal posting API, pays the resulting AP Open Item through Supplier Payment API, reconciles AP against GL, imports a synthetic bank CSV, matches the payment journal line and closes Bank Reconciliation.
- This test now verifies the downstream payment and bank lifecycle against the AP item created by the actual Purchase Invoice posting endpoint, instead of seeding the originating invoice journal/AP item directly.
- Focused regression suite: **30 passed / 321 assertions**, SQLite in-memory; PHP syntax PASS; frontend TypeScript/Vite build PASS (287 modules).
- Approval status is set directly to `approved` in this scenario; approval workflow API submission/decision is separate coverage. MariaDB 10.11, browser E2E, responsive/accessibility and business UAT remain pending.
- No production application logic, schema, API contract, permission catalog or operational DB changed. Purchasing/AP remains PARTIAL. Detail: `docs/changes/CHG-PUR-017-purchase-invoice-to-bank-e2e.md`.

## Phase and feature registry

| 00 | CHG-ERP-001 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Repository-wide audit baseline | Audit menu/page coverage, frontend route composition, backend/API surface, source/version consistency, acceptance gates and cross-module dependencies; route-to-capability inventory; permission-aware dashboard shortcuts | AUDIT BASELINE RECORDED | No schema change | No business API change | Inventory: 196 menu leaves; route matrix classifies 45 leaves to active/shared workspace dispatch and 151 to generic MenuPage fallback; 195 module page files; sampled placeholder pages confirmed | Audit record `docs/changes/CHG-ERP-001-repository-wide-audit.md`; source/version correction for Laravel 12; CI for dashboard and inventory follow-up pending; browser UAT pending | Execute remediation by dependency waves, not isolated UI features; preserve DEC-001..DEC-010 and module completion evidence |


| Phase | Module / Feature | Requirement scope | Status | Database | Backend | Frontend | Tests / Evidence | Next action |
|---|---|---|---|---|---|---|---|---|
| 01 | Foundation ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â project skeleton | Laravel 12 (PHP ^8.2), React 19 + TypeScript 7 + Vite 8, workspace baseline | COMPLETED | Scaffold only | Scaffold only | Scaffold only | Bootstrap Actions \`48734383070\`; CI \`48734758489\` passed | ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â |
| 01 | Foundation ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â API conventions and request tracing | API v1 status envelope and request correlation ID | COMPLETED | N/A | Implemented | N/A | CI run \`48735347966\` passed | Error envelope/auth remain separate decisions |
| 01 | Foundation ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â ERP frontend shell | Indonesian shell, responsive navigation, empty states | COMPLETED | N/A | N/A | Implemented | CI run \`48735347966\` passed | Replace module placeholders as features become available |
| 02 | Core & Organization ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â initial schema and organization APIs | Company profile, currencies, exchange rates, branches, warehouses, financial years and periods | FOUNDATION IMPLEMENTED ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â ACCEPTANCE PENDING | Initial migration and Eloquent models; unique keys for currency, branch, warehouse-per-branch, exchange-rate pair/date, financial-year name and period code/year | Protected profile/branch/warehouse/currency/exchange-rate/year/period APIs; branch and warehouse access scopes; date-range validation for years/periods | Organization workspace supports profile update, branch/warehouse/currency edit, exchange-rate and financial-year/period create/list, reference selectors and server pagination | Historical CI runs `48738185804`, `48790829152`, `48854988860` predate current HEAD and are not current-commit verification | Static audit 2026-12-14: exchange-rate and financial-year update endpoints absent; period close/reopen endpoints absent although status/closed metadata exists in schema; year/period overlap checks are query-then-insert without transaction/serialization or database exclusion constraint, so concurrent requests may bypass the overlap rule; no update/close lifecycle acceptance tests were identified in inspected OrganizationApiTest. Next: define audited period close/reopen policy and safe overlap serialization before implementation; run MariaDB 10.11 and browser UAT on current branch |
| 02 | Core & Organization ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â fiscal-year document numbering foundation | Sequence counter scoped by document type, branch (with global fallback), and financial year; date-based FY resolution; transactional row-locked allocation | FOUNDATION IMPLEMENTED ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â ACCEPTANCE PENDING | Existing additive migrations, generated effective-scope keys and unique index | Protected configuration API; SO/PO allocate final configured numbers; configuration update now uses a transaction and locks the same sequence row as the allocator, preventing stale counter rewind | OrganizationWorkspace includes the "Nomor dokumen" tab with permission-gated create/edit/list; the separate `Numbering-Document-SequencePage.tsx` file remains a generic placeholder and must not be treated as the actual delivered screen | Existing service/API/integration tests are present; this controller change has not yet been run through local tests or CI | Remaining: MariaDB 10.11 concurrency proof; decide legacy NULL-FY rollout/cleanup; approve FY-name separator and closed-FY backdating policy; browser UAT; integrate journal numbering when Finance exists |
| 04 | Master Data ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â commercial master data | Customer/supplier groups and records, supplier-product relationships, preferred supplier per product, customer price list headers and items | FOUNDATION IN PROGRESS | Commercial migration for customer/supplier/groups, supplier products, price lists and items | Protected APIs for customer/supplier CRUD, groups, supplier-product create/list/update, price-list create/list/update and item create/list/update; item update verifies parent ownership and revalidates product/variant/unit relationships; preferred supplier assignment locks product row | Commercial workspace for customers, suppliers, groups, supplier products, price-list headers and item management | CI run `48808500604`: Laravel tests and React lint/build passed after supplier-product edit workflow | MariaDB 10.11 migration and full-suite compatibility verified in CI run `48854988860`; browser integration remains pending; price-list duplicate/overlap policy remains unspecified |
| 04 | Master Data ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â catalog foundation | Product categories, brands, UOM, UOM conversions, products, variants, barcodes, batch policy, costing config | FOUNDATION IN PROGRESS | Additive catalog migration: categories, brands, units, unit conversions, products, variants, barcodes, product UOM conversions, batch config | Protected paginated APIs for category/brand/unit/product CRUD, global UOM conversion creation, variant/barcode creation, product UOM conversion creation, batch config update; product type and tracking validation | React workspace for category, brand, unit, product, global unit conversion, variants, barcode and batch config list/create/update | CI run `48796311316`: 36 Laravel tests / 130 assertions; React lint and production build passed | Continue commercial master data UI and item workflows; resolve DEC-001 before product costing configuration; browser and MariaDB verification |
| 05 | Shared Services ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â idempotency, outbox and workflow approval foundation | Idempotent transaction commands; transactional event publication; versioned approval workflow and immutable routing snapshot | FOUNDATION IN PROGRESS | Additive `idempotency_keys`, `outbox_messages`, workflow definition/version/step, approval request/request step/action tables | Idempotency on SO/PO and workflow commands; outbox publisher; definition/version create+publish; role/user routing with branch/currency/amount conditions; serial/parallel decisions; reject/revision/resubmit; append-only actions | Approval inbox, workflow definition/version UI, publish action, and Sales/Purchase Order submit-for-approval controls | CI run `48830151684` passed: 54 Laravel tests / 294 assertions; React lint and production build passed. Order source adapter CI run `48832314907` passed: 56 Laravel tests / 306 assertions. Approval UI + stale snapshot regression CI run `48833558235` passed: 57 Laravel tests / 312 assertions, React lint and production build | MariaDB 10.11 full-suite compatibility verified in CI run `48854988860`; approval notification consumer + inbox UI shipped (CHG-SS-002 / CHG-FE-001); remaining: scheduled idempotency-key cleanup job, department/SLA/delegation policy, production outbox worker verification |
| 06 | Inventory & Warehouse Foundation ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â stock ledger, reservation and fulfillment | Stock balance, canonical stock dimensions, immutable ledger, batch/serial/location masters, manual adjustment, SO reservation, explicit release, DO fulfillment; no backorder or automatic expiry | FOUNDATION PARTIAL ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â ACCEPTANCE GATES PENDING | Additive stock_dimensions, warehouse_locations, batches, serial_numbers, dimension-linked stock_balances/stock_reservations/stock_ledger; qty_in/qty_out and blocked-stock quantities; batch/serial status remains nullable because lifecycle values are not defined in the source | Protected APIs for balances, ledger, reservations, batches, serial numbers, warehouse locations and read-only reconciliation of on-hand/ledger, reserved/reservations and in-transit/transfer ledger; Goods Receipt creates serial-specific dimensions and trace links; reservations lock one serial per unit; transfer dispatch/receipt moves the current dimension pointer through in-transit; Delivery Order consumes the reserved serial | Inventory Workspace master forms/recent lists; Goods Receipt batch/serial selectors and serial trace history; Sales Fulfillment serial reservation/DO selectors; Stock Transfer batch/serial selector; reconciliation displays on-hand, reserved and in-transit variances | CI run `48910141034` passed all jobs: Laravel 13 92 passed / 602 assertions (8 skipped); MariaDB 10.11 100 passed / 710 assertions; React lint/build passed | Stock Opname first vertical slice implemented (CHG-ERP-032), acceptance partial; next: MariaDB independent-connection race proof, dimension-isolation regression, audit/outbox and browser E2E/UAT; valuation/cost adjustment after DEC-001; warehouse picking/packing/tasks |
| 07ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Å“08 | Sales & Purchasing ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â multi-item order foundation | Draft SO/PO header-detail, multi-item APIs, branch scope, product/unit validation, server totals | FOUNDATION IMPLEMENTED ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â ACCEPTANCE GATES PENDING | Additive SO/PO header and item migrations | Protected create/list/detail/update APIs; atomic header+lines; draft-only update with row locking, server-side recalculation, outbox event and idempotency | Sales/Purchasing workspaces support multi-line create and draft edit; detail loaded from list response; edit action restricted to draft | CI run `48903084250` passed: Laravel 13 tests, MariaDB 10.11 full suite (88 tests / 598 assertions), React lint and production build | Server pagination/search; browser E2E and UAT; inventory dimensions/valuation and remaining warehouse acceptance gates are tracked separately |
| 03 | Identity & Authorization ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Sanctum SPA authentication | Cookie/session login, CSRF, logout, current identity, login throttling | COMPLETED | Sanctum token table migration | Login/logout/me API, stateful middleware, request throttling | Login screen and session-aware shell | CI run `48737055739`: Laravel 16 tests / 52 assertions; React lint/build passed | Configure real domain and MariaDB in deployment |
| 03 | Identity & Authorization ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â RBAC and organization scope | Roles, permissions, user-role assignments, branch/warehouse access | ADMINISTRATION FOUNDATION COMPLETED | Existing RBAC/scope pivots reused | Protected user, role, permission-catalog and scope-assignment APIs; protected custom-role CRUD | React administration workspace for users, roles, permissions and branch/warehouse assignments; CI run `48794361247`: 30 Laravel tests / 102 assertions, React lint and production build passed | Browser integration; MariaDB verification; browser integration; MariaDB verification; test production session refresh after role changes |

## Core & Organization audit ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-14

- Inspected organization routes, controllers, core migration, Eloquent models, OrganizationWorkspace, organization API client/loader/config, and the available organization feature test file on branch `rebuild/erp-end-to-end`.
- Confirmed: company profile is singleton-keyed; branch codes are company-wide unique; warehouse codes are unique within a branch; exchange-rate pair/effective-date is database-unique; financial-year names and period-code/year are database-unique. Branch and warehouse list/detail paths apply user scope checks; create/update paths apply organization permissions and branch/warehouse access checks.
- Confirmed missing lifecycle APIs: exchange rates and financial years expose create/list only; financial periods expose create/list only. Financial period schema already contains `status`, `closed_at`, and `closed_by`, but no close/reopen route/controller action was found. Do not infer a close policy or expose these fields as arbitrary CRUD.
- Correctness risk and mitigation in progress: financial-year creation now runs in a transaction and locks a persistent singleton mutex row before checking overlap, including when the financial-year table is empty. Period creation now runs in a transaction and locks its parent financial-year row before checking duplicate period code and overlap. This serializes writes at the relevant scope on databases honoring row locks; behavior still requires MariaDB 10.11 runtime verification. No database exclusion constraint was added.
- Frontend observation: OrganizationWorkspace has create/edit/list flows for profile, branch, warehouse and currency, and create/list for exchange rates and financial years/periods. Period close/reopen and update forms are absent. Existing separate settings page files remain placeholders and are not evidence of delivery.
- Follow-up implementation: added migration `2026_12_14_080000_create_organization_date_range_locks_table.php`, transactional serialization in `FinancialYearController`, and regression coverage for overlapping financial-year and period ranges in `OrganizationApiTest`. Verification boundary: source changes and documentation only; tests, migrations, MariaDB 10.11 runtime, browser session, and current-HEAD CI have not been executed.

## Master Data design notes

- Master data phase follows the approved sequence: categories, brands, UOM, conversions, products, variants, tracking policy, then related commercial master data.
- Product catalog supports stock, service and non-stock types; stock tracking is `none`, `batch`, or `serial`. Non-stock/service products are normalized to no stock tracking.
- Global UOM conversions require matching unit types and positive factors. Product-specific conversion schema/API requires one side to be the product base UOM.
- Product category, brand, unit and product records are deactivated rather than physically deleted; foreign keys use restrictive delete behavior.
- Product costing configuration remains in progress; DEC-001 default is FIFO, while per-product MWA capability and controlled method transitions still require implementation/acceptance.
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
- \`company_profile\` uses a unique singleton key. \`base_currency_id\` is nullable while DEC-002 remains unresolved.
- Currency values use ISO-like three-character codes, decimal precision metadata, and DECIMAL exchange rates.
- Branch code is unique company-wide; warehouse code is unique within its branch.
- Warehouse ownership is enforced by a non-null branch foreign key with restricted deletion.
- Financial years and periods use explicit date ranges. Period status defaults to \`open\`; period closure actor is stored as a nullable identifier until the actor identity model is finalized.
- Branch and warehouse endpoints require Sanctum authentication and the corresponding organization permission. Listing and detail access are filtered by branch/warehouse assignment.
- Currency and exchange-rate endpoints require explicit permissions. Exchange rates must be positive and cannot convert a currency to itself.
- Financial-year ranges cannot overlap. Period ranges must be inside their financial year and cannot overlap another period in that year.
- Frontend organization workspace supports profile update; branch, warehouse and currency edit; create/list for exchange rates and financial years/periods; branch and currency reference selectors; server pagination for paginated endpoints; and permission-based tab visibility. Exchange-rate and financial-year update APIs do not currently exist. Browser integration and MariaDB verification remain pending.
- Financial period closure/reopening is intentionally not exposed yet; it requires posting controls, audit history and authorization rules.
- Document numbering design is now represented by PR #5. The allocator requires an outer transaction and locks the selected sequence row. Database-enforced scope uniqueness (virtual normalized keys, CHG-CORE-SEQ-003) and consumer integration (configuration API + SO/PO allocation, CHG-CORE-SEQ-006) are implemented and verified locally on SQLite and MariaDB 10.4. Remaining acceptance work: MariaDB allocation-concurrency verification, legacy null-FY configuration rollout policy, and browser UAT.

## Open decisions

- Inventory tracking APIs: GET/POST `/api/v1/inventory/batches`, `/serial-numbers`, and `/locations`. Batch creation enforces product tracking type and expiry-required configuration; serial creation enforces serial-tracked product and product/batch ownership; locations are scoped to warehouse access. All POST routes use idempotency middleware.
- Inventory Workspace provides batch, serial and warehouse-location master forms with recent-record lists. Goods Receipt records serial dimensions and trace links; reservations are serial-specific; Stock Transfer moves serials through in-transit; Delivery Order consumes the selected reservation. The serial's current stock dimension is cleared while in transit or after delivery, and availability filters prevent re-receipt of in-transit/delivered serials. Status columns remain nullable because the source does not define lifecycle status values.
- Canonical stock dimensions use a SHA-256 key over branch, warehouse, product, variant, location, batch and serial identifiers. Existing balance, ledger and reservation rows are backfilled to the canonical dimension; application writes resolve dimensions through `StockDimensionService`.
- `stock_ledger` carries branch/dimension IDs, unique transaction UUID, qty_in/qty_out, source document/line IDs, transaction/posted timestamps and nullable cost columns. Posted ledger rows reject Eloquent update/delete; corrections must be new movements.
- Available quantity is on-hand minus quarantine, damaged and reserved quantities. In-transit remains separate from on-hand.
- DEC-001: FIFO is the default product valuation method; the Master ERP also supports per-product FIFO or Moving Weighted Average. Product costing configuration remains subject to effective-dated method configuration and controlled-transition policy.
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
6. Record actual files, tests, results, blockers and next action in this registry and \`CHANGELOG.md\`.


### Commercial Master Data design notes

- Customer and supplier groups, customer and supplier records, supplier-product references, and customer price list headers/items are implemented as additive schema and protected API foundations. The commercial workspace now supports editing customer/supplier records and their groups through existing PATCH APIs, including active/inactive status. Supplier-product relationships can also be edited for supplier SKU, last price, lead time, minimum order quantity and preferred status; supplier/product identity remains fixed.
- Preferred supplier uniqueness is scoped to a product: selecting a preferred supplier locks the product row and clears the preferred flag only for supplier links of that product. A feature test covers two suppliers for one product and one supplier for two different products.
- Customer price list items can be listed with product, optional variant, and unit relationships. The frontend supports selecting a price list, editing its header and item prices, viewing its items, and adding item prices; server-side validation remains authoritative for variant/product and unit/product unit-type consistency. CI run `48809883811` passed: 41 Laravel tests / 207 assertions, React lint and production build. CI run `48810845980` passed: 42 Laravel tests / 227 assertions, React lint and production build after price list item update API/UI.
- CI run `48798924710` passed Laravel tests and React TypeScript checks after the preferred-supplier correction and price-list item read/UI work. CI run `48800589735` passed Laravel tests (including commercial group/record update coverage) and React lint/build after adding edit workflows. CI run `48808500604` passed Laravel tests (including supplier-product update and preferred-supplier reassignment coverage) and React lint/build. MariaDB runtime and browser end-to-end verification remain pending.


## Sales & Purchasing implementation notes

- Initial multi-item foundation adds `sales_orders` / `sales_order_items` and `purchase_orders` / `purchase_order_items` in a new additive migration. Each order has one header and one or more lines; line numbers are unique within the parent document.
- Draft create APIs persist header and every line inside one database transaction. Server calculates line totals and subtotal; tax is currently zero because DEC-003 remains unresolved. Endpoints: `POST/GET /api/v1/sales/orders` and `POST/GET /api/v1/purchasing/orders`. Controller returns the shared success/data/meta response envelope; CI run `48816349551` passed Laravel tests and React lint/build after this correction.
- Draft document numbers fall back to unique `SO-DRAFT-{UUID}` / `PO-DRAFT-{UUID}` identifiers only when no sequence/financial year is configured. Since CHG-CORE-SEQ-006 the creation path allocates the final business number through `DocumentNumberService` inside the order transaction when configuration exists.
- Sales lines validate sellable active products, optional variant ownership, active unit and matching unit type. Purchase lines validate purchasable active products and matching active unit type. Branch access and dedicated permissions are enforced.
- Initial transaction UI is now present for Sales and Purchasing: multi-line item grid with add/remove, branch/partner/currency selectors, product/unit selectors, quantities, unit prices, discounts and an explicitly estimated subtotal. Server response remains authoritative. Sales UI fetches variants from the dedicated paginated variants endpoint and filters them by product. That endpoint requires `master-data.products.view`; transaction users therefore need the corresponding read permission for the current UI's reference-loading strategy. Reference lists and order lists currently consume only the first 50 API records because pagination controls/search are not yet implemented in this workspace. Draft detail and update are implemented through protected GET detail and idempotent PUT endpoints; only draft documents can be edited. Controller line totals and subtotals use `DecimalAmount` string/integer arithmetic with half-up rounding; regression coverage includes fractional quantity, price, discount and addition. CI run `48826163514` passed: 47 Laravel tests / 250 assertions, React lint and production build. MariaDB runtime and browser E2E remain outstanding.
- The latest branch-scope regression test resets cached auth guards between test identities; CI run `48826163514` passed. No posting, approval, stock reservation, delivery/receipt, invoice allocation, tax computation, or three-way matching is implemented in this foundation. MariaDB runtime and browser E2E remain outstanding.


- Sales/Purchase draft maintenance: `PUT /api/v1/sales/orders/{salesOrder}` and `PUT /api/v1/purchasing/orders/{purchaseOrder}` replace header/detail only while status is `draft`; both use row locks, branch checks, full line revalidation, server decimal totals, transactional outbox events, and idempotency middleware. Approved or otherwise progressed documents are not editable through these endpoints.

## Shared Services implementation notes

- Stage 05 currently establishes idempotency for `POST /api/v1/sales/orders` and `POST /api/v1/purchasing/orders`. Both require an `Idempotency-Key` header (8ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Å“128 characters), scoped by authenticated user + method + route path, and cache successful responses for 24 hours. Same key + same payload replays the response; same key + different payload returns 409. Failed responses are not cached.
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
- Amount thresholds compare transaction currency amounts; base-currency conversion remains blocked by DEC-002.
- Rejected requests are terminal; only revision_required requests can be resubmitted as a new request. Notification listeners remain outstanding.

### CHG-SS-002 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Approval notification inbox and outbox consumer

- Added persistent user notifications and unique event-recipient deduplication.
- Added a scheduled consumer for the three approval outbox event types. The consumer records a receipt per event and runs notification inserts in the same database transaction.
- Added `GET /api/v1/notifications` and `PATCH /api/v1/notifications/{notification}/read`, restricted to the authenticated user.
- Added `notifications.view` permission.
- Automated schedule runs the existing outbox publisher and notification consumer every minute; deployment still needs Laravel scheduler invocation (`schedule:run` via cron or an equivalent long-running scheduler).
- Feature tests added; CI result pending. The consumer currently handles approval events only; email/push delivery and frontend notification UI remain out of scope.

### CHG-FE-001 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Feature-based Notification UI and frontend folder convention

- Notification center integrated into authenticated topbar and hidden when `notifications.view` is absent (except super administrator).
- Supports all/unread filter, unread count, refresh, mark-as-read, server pagination, loading, empty, error and responsive states.
- Feature files isolated under `frontend/src/features/notifications/`; shared HTTP transport is `frontend/src/lib/api/client.ts`.
- `docs/FRONTEND_ARCHITECTURE.md` now makes per-module/per-feature folders mandatory for new work. Existing monolithic workspaces will be extracted incrementally; no mass refactor was performed.
- Initial CI passed before the final pagination refinement; rerun CI for the latest branch head. Browser E2E remains outstanding.


### CHG-FE-002 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Approval feature folder extraction

- Extracted `ApprovalWorkspace` from `frontend/src/App.tsx` into `frontend/src/features/approval/components/ApprovalWorkspace.tsx`.
- Moved approval-specific styles from `App.css` into `frontend/src/features/approval/styles/approval.css` and added the feature entrypoint `index.ts`.
- `App.tsx` now composes the feature through its public entrypoint. Existing workflow endpoints, permission checks, approval actions, confirmation prompts, and request payloads were preserved during this structural refactor.
- Verification: pending CI for the latest branch head. Browser E2E and MariaDB verification remain outstanding.


### CHG-FE-003 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Parallel extraction of core workspaces

- Extracted Organization, Master Data, Commercial Master Data, Identity & Access, and Sales/Purchasing workspaces into separate `frontend/src/features/<feature>/` folders in one batch.
- Each feature now has its own `components/` implementation and `index.ts` entrypoint; feature-specific local types/configuration moved with the relevant component.
- `App.tsx` now imports and composes these feature boundaries. Shared API transport remains in `frontend/src/lib/api/client.ts`.
- Shared workspace styling remains in `App.css` where selectors are reused across modules; selector-level CSS isolation is a follow-up requiring visual regression checks.
- Verification: latest-head CI/build/lint has not yet run. Browser E2E and MariaDB verification remain outstanding.


### CHG-FE-004 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Feature API, types, config and styles layers

- Extracted domain types for Organization, Master Data, Commercial Master Data, Identity, and Sales/Purchasing into each feature's `types/` folder.
- Extracted endpoint maps for Master Data, Commercial Master Data, Identity, and Sales/Purchasing into each feature's `api/` folder; shared HTTP transport remains centralized.
- Moved Organization module metadata into `features/organization/config/organizationModules.ts`.
- Moved Identity and Sales/Purchasing specific CSS selectors into their feature `styles/` folders.
- Kept shared workspace presentation selectors in `App.css` because they are consumed by multiple features. Hook extraction deferred until behavior-preserving boundaries can be identified.
- Verification: GitHub Actions run #280 passed on commit `c09f29a7b69561c0d35b6ee3c07d30b40b40a60de8d76a28ca4b50c3124f5632`: 59 Laravel tests / 322 assertions passed; frontend lint completed with 10 warnings and 0 errors; TypeScript + Vite production build passed. Browser E2E, MariaDB-specific validation, and visual regression checks remain outstanding.


### CHG-FE-005 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Extract data-loading hooks

- Extracted server-data loading orchestration into custom hooks for Master Data, Commercial Master Data, and Identity.
- Existing API endpoints, request ordering, response mapping, permission gates, and user-facing errors were preserved during extraction.
- Workspace retains local form/UI state and mutation handlers; hooks receive stable React state setters to minimize lifecycle changes.
- No new query/cache dependency introduced. Shared cache/invalidation strategy remains a separate design decision.
- Verification: GitHub Actions run #286 passed on commit `77c96b0c7458364d9de5dad08f80d25c61debdf8f9470f5b77c9e676c369a4dc`: 59 Laravel tests / 322 assertions passed; frontend lint completed with 10 warnings and 0 errors; TypeScript + Vite production build passed. Browser E2E and visual regression checks remain outstanding.


### CHG-FE-006 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Extract loaders for Organization, Sales/Purchasing, and Approval

- Extracted data-loading orchestration into feature-local hooks for Organization, Sales/Purchasing, and Approval.
- Preserved existing endpoints, permission gates, parallel request composition, response mapping, and error messages; workspace mutation and form handlers remain in components.
- No API contract, database, or business-rule changes intended.
- Verification: GitHub Actions run #291 passed on commit `57b557c012275759cd3f2eb753e3db505707c91be8f41af541774e567ae44e74`: 59 Laravel tests / 322 assertions; frontend lint and TypeScript/Vite production build passed. Browser E2E and visual regression checks remain outstanding.


### CHG-FE-007 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Loader dependency and initialization cleanup

- Added all injected state setters to the dependency lists of Master Data, Commercial Master Data, and Identity loader callbacks to satisfy exhaustive dependency checks.
- Changed Sales/Purchasing date defaults to a lazy `useState` initializer so the current date is computed only for the initial state.
- Verification: GitHub Actions run #293 passed on commit `93449d3dc96be588e55e9ce2c3e3d41b20ac297de79b39fd48b7c70d24eeee59`: 59 Laravel tests / 322 assertions; frontend lint completed with 2 warnings and 0 errors; TypeScript + Vite production build passed. Remaining warnings are in the root footer year rendering and Organization periods effect.


### CHG-FE-008 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Organization loader completion and lint cleanup

- Moved Organization branch/currency reference loading and financial-period loading into `useOrganizationLoader`, retaining endpoints, tab conditions, request cleanup guards, and error messages.
- Derived visible periods from current tab/year rather than synchronously clearing state inside an effect.
- Moved footer year calculation out of `App.tsx` render.
- Verification: GitHub Actions run #295 passed on commit `4517840ff954bcd93e46999ba7badd3ea0434e1990fa96f802ef0544864fb376`: 59 Laravel tests / 322 assertions; frontend lint completed with 0 warnings and 0 errors; TypeScript + Vite production build passed. Browser E2E and visual regression remain outstanding.


### CHG-FE-009 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Feature API service boundaries

- Added Organization API service functions for profile updates, configured resource writes, and financial-period creation.
- Added Sales/Purchasing API service functions for order creation and approval submission, preserving the `Idempotency-Key` header.
- Added Approval API service functions for decisions, workflow publishing, and definition/version creation, preserving confirmation and idempotency behavior in the workspace.
- Workspace components now delegate these HTTP operations to feature-local `api/` modules. Shared transport remains `lib/api/client.ts`.
- No endpoint, HTTP method, payload, permission, or business-rule changes intended. CI verification is pending for this commit batch.


### CHG-FE-010 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Additional feature API services

- Added Master Data service for catalog/configuration writes.
- Added Commercial Master Data services for customer/supplier resources and price-list item writes.
- Added Identity service for user and role writes.
- Updated the corresponding workspace components to call feature-local API services; shared transport remains unchanged.
- Intended behavior preserved: existing endpoint selection, HTTP method, payload construction, permission checks, and UI feedback remain in place. CI verification pending.


### CHG-INV-001 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Inventory stock ledger and balance foundation

- Added additive `stock_balances` and append-only `stock_ledger` tables with warehouse, product and optional variant dimensions.
- Added permission-protected paginated balance and ledger reads, plus idempotent manual adjustment-in/out command.
- Stock movements serialize on the warehouse row, update the balance and append the ledger record in one database transaction; issue is rejected when on-hand quantity is insufficient.
- Added inventory stock view/manage permission codes and feature tests for in/out adjustments, negative-stock rejection, and permission/warehouse scope.
- Batch/serial-tracked products are explicitly rejected by this initial endpoint until batch/serial inventory dimensions are implemented. Cost valuation is not calculated; costing decision DEC-001 remains open.
- Verification: CI pending for this branch head. MariaDB runtime and concurrency behavior remain unverified.


### CHG-SALES-001 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Separate Sales and Purchasing feature boundaries

- Replaced the combined Sales/Purchasing API controller with dedicated SalesOrderController and PurchaseOrderController; API route prefixes and payload contracts remain unchanged.
- Split frontend workspace, API client, endpoint constant, loader, types and styles into independent `features/sales` and `features/purchasing` directories.
- Updated App composition to mount SalesWorkspace and PurchasingWorkspace independently. Removed the former combined feature and controller.
- Preserved shared approval workflow submission through the existing workflow endpoint; shared transport and master-data reference endpoints remain shared services.
- Verification pending on the latest branch head. No database schema or endpoint contract change is intended.


### CHG-PUR-001 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Goods Receipt posting to Inventory

- Added Goods Receipt header/line schema and Purchasing API to list and post receipts against approved or partially received Purchase Orders.
- Posting locks the Purchase Order, its lines and destination warehouse; validates branch/gudang scope, product tracking eligibility and outstanding PO quantity; updates PO received quantities, stock balance and append-only stock ledger in one transaction.
- Full/partial receipt updates Purchase Order status to received/partially_received and emits GoodsReceiptPosted outbox event.
- Initial support excludes batch/serial-tracked items and requires destination warehouse in the PO branch. Cost valuation and invoice matching remain deferred.
- CI verification pending.


### CHG-INV-002 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Sales Order stock reservation and release

- Added an additive reservation schema and StockReservation model; the existing stock balance now exposes reserved_quantity and derived available_quantity.
- Added explicit, idempotent reserve and release API commands linked to Sales Order lines and a warehouse in the same branch. Reservation uses warehouse-row serialization and exact six-decimal quantity arithmetic; it does not change physical on_hand or append stock ledger movements.
- Added the inventory.stock.reserve permission. Manual stock issue now checks on_hand >= reserved_quantity + issue_quantity, protecting quantities already allocated to Sales Orders.
- No automatic expiry or backorder is implemented. Release is explicit and supports partial quantity release.
- Fulfillment is executed only through Sales Order-linked Delivery Order posting under CHG-SALES-002; no standalone fulfillment endpoint exists.
- Feature tests cover reserve/release invariants, insufficient availability, invalid Sales Order line ownership, and manual issue protection. GitHub Actions run 48851092815 passed 70 Laravel tests / 389 assertions; React lint and production build passed. MariaDB concurrency and runtime behavior remain unverified.


### CHG-SALES-002 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Delivery Order posting against reservation

- Added Delivery Order header/detail schema and protected list/detail/create/post APIs. This increment supports Sales Order-linked Delivery Orders only; direct Delivery Order policy remains undecided in the source specification.
- Draft creation requires active reservation quantity for the selected Sales Order line and warehouse, supports partial delivery, and accounts for quantity already allocated to other draft Delivery Orders.
- Posting is atomic: it decreases physical on-hand and reserved quantities, increases Sales Order delivered quantity, increases reservation fulfilled quantity, appends one delivery-out stock ledger row per item, and records DeliveryOrderPosted in the transactional outbox.
- Explicit reservation release is blocked from reducing active reserved quantity below the amount already allocated to draft Delivery Orders.
- Feature tests cover partial fulfillment, physical stock decrement, reservation lifecycle, ledger/outbox persistence, duplicate post replay and over-reservation rejection. GitHub Actions run 48851092815 passed 70 Laravel tests / 389 assertions; React lint and production build passed. MariaDB and concurrency tests remain outstanding.


### CHG-INV-003 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Inventory stock workspace

- Added the Persediaan workspace using the existing balances and ledger APIs, with warehouse filtering and server-side pagination.
- Displays on-hand, reserved, and available quantities separately; page-level totals are explicitly labeled as current-page totals.
- Added a permission-gated manual adjustment form. The backend remains authoritative for available-stock validation and batch/serial restrictions.
- Verification is pending on the latest branch head; browser responsive/accessibility checks and live API permission combinations remain outstanding.

### CHG-SALES-003 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Sales reservation and Delivery Order workspace

- Integrated Sales Order selection, explicit reserve, partial/full release, Delivery Order draft creation, and explicit DO posting into the Penjualan workspace.
- Added a scoped reservation list API (GET /api/v1/inventory/reservations) so users can inspect and release active reservations.
- UI actions follow backend permissions and use idempotency keys. Draft DO allocations are excluded from the quantity offered for further delivery.
- Verification is pending on the latest branch head; browser responsive/accessibility checks and end-to-end permission combinations remain outstanding.


### CHG-INV-005 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Stock Transfer

- Implemented source-to-destination warehouse transfer lifecycle: draft ÃƒÂ¢Ã¢â‚¬Â Ã¢â‚¬â„¢ in_transit via DISPATCH ÃƒÂ¢Ã¢â‚¬Â Ã¢â‚¬â„¢ received via RECEIPT.
- Added transfer header/lines and explicit transfer-leg records, permission-protected API routes, transactional stock ledger and outbox effects, and Inventory workspace controls.
- Dispatch rejects quantities exceeding available stock after reservations; it reduces source on-hand and increases source-balance `qty_in_transit`. Receipt validates and reduces that transit quantity, then increases destination on-hand. Both operations are atomic and idempotency-protected.
- Added an additive `qty_in_transit` stock-balance column and per-line transfer-leg references to transfer line, quantity and stock-ledger row. The migration preserves the FK-supporting transfer-header index while replacing header-level leg uniqueness.
- Inventory UI displays in-transit separately from on-hand, reserved and available; transit is excluded from available quantity.
- Supported scope includes tracking_type=none/batch/serial through full Goods Receipt, reservation, Stock Transfer, and Delivery Order. Partial receipt, Stock Opname, valuation, and receipt-discrepancy workflows remain deferred.
- Initial Stock Transfer CI run `48859261894` passed (77 MariaDB tests / 468 assertions). In-transit enhancement CI run `48861574134` passed: MariaDB 10.11 ran 77 tests / 470 assertions; Laravel 13/SQLite and React lint/build also passed.
- Multi-process tests currently verify MariaDB row-lock behavior, not all competing API workflows; end-to-end concurrent API verification remains outstanding.
- Reconciliation now compares on-hand with net ledger movement, reserved quantity with outstanding reservation rows, and in-transit quantity with dispatched-minus-received transfer ledger rows, all per canonical stock dimension. The report is read-only and warehouse-scoped. Stock Opname, valuation/cost adjustment and full browser/UAT acceptance remain outstanding.


### CHG-INV-004 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Inventory concurrency and idempotency audit

- Audited transaction/row-lock paths for Reservation, Goods Receipt, Delivery Order, and Stock Transfer. Findings and acceptance criteria are recorded in `docs/changes/CHG-INV-004-inventory-concurrency-audit.md`.
- Existing tests verify the MariaDB row-lock primitive, not competing API requests using independent processes/connections. API-level concurrency tests remain outstanding.
- Fixed the idempotency crash window by enclosing the key claim, controller execution, and response snapshot in one outer DB transaction; nested controller transactions now share that transaction boundary. Added tests for rollback after downstream failure and payload-hash conflict. Added a MariaDB independent-process test for competing same-key claims and observing the completed response. Added a MariaDB process-termination test: a worker is SIGKILLed after writing the idempotency claim and a business outbox row but before commit; a separate connection must observe both writes rolled back. Full concurrent HTTP middleware requests remain outstanding.
- Stock Transfer receive currently locks destination then source warehouse; evaluate a stable sorted lock order to reduce deadlock risk.


### CHG-INV-004 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Stock Reservation competing-worker test
- Added a MariaDB-only test that starts two independent Laravel application processes simultaneously against one shared stock balance. Both attempt to reserve 4 units while only 5 units are on hand, using different Sales Orders and separate DB connections.
- The test asserts exactly one reservation succeeds, one is rejected, reserved quantity is 4, on-hand remains 5, one reservation record exists, Sales Order reserved quantity totals 4, and no ledger movement is created.
- This verifies service-level concurrency across independent application workers. It does not yet exercise the HTTP middleware/authentication stack. Goods Receipt, Delivery Order, and Stock Transfer competing-command tests remain outstanding.


### CHG-INV-004 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Goods Receipt competing-worker test
- Added `MariaDbGoodsReceiptConcurrencyTest`: two independently bootstrapped Laravel processes start together and invoke `GoodsReceiptController::store` for the same approved PO line. Each requests 7 units from a 10-unit outstanding quantity.
- Assertions require one successful post and one domain rejection; received quantity 7; PO status `partially_received`; one GR header/detail, one stock ledger movement, one outbox event, and one 7-unit stock balance update.
- This is a controller-level multi-process test with independent DB connections and authenticated actors. It does not yet exercise HTTP routing or IdempotencyMiddleware. MariaDB CI verification is pending.
- Remaining concurrency coverage: Delivery Order posting, Stock Transfer dispatch/receive, and full concurrent HTTP requests through idempotency middleware.


## Master ERP scope traceability ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Dokumen Induk v1.2

> Bagian ini adalah inventaris cakupan requirement, bukan klaim bahwa seluruh modul telah diimplementasikan. Dokumen Induk v1.2 menyebut 190 tabel domain sebagai physical-schema baseline; angka tersebut tidak sama dengan jumlah fitur yang harus langsung dimigrasikan. Spesifikasi masih memerlukan validasi bisnis/teknis. Status di bawah didasarkan pada bukti repository yang tercatat pada branch ini. "Belum tercatat/implementasi belum terbukti" berarti tidak boleh dianggap selesai.

| Domain sumber | Submodul / kapabilitas yang wajib dilacak | Status repository saat audit | Gap / catatan |
|---|---|---|---|
| Core & Organization | Company profile, branch, warehouse, currency, exchange rate, financial year/period, document numbering | FOUNDATION / PARTIAL | Company/branch/warehouse/currency/rate/year/period foundation tersedia. Document numbering: sequence per document type/branch/fiscal year, date-based FY lookup, transactional row lock, DB-enforced scope uniqueness, configuration API/UI dan SO/PO consumer integration sudah diimplementasikan dan terverifikasi lokal (SQLite + MariaDB 10.4). Sisa: MariaDB allocation-concurrency verification, legacy null-FY rollout policy, browser UAT. Exchange-rate dan financial-year update serta period close/reopen belum tersedia. |
| Identity & Authorization | Authentication, users, roles, permissions, branch/warehouse scope, device/session | FOUNDATION / PARTIAL | Sanctum SPA, RBAC dan organization scopes tersedia. User device/session governance belum terbukti lengkap. |
| Master Data | Product category, brand, units/conversions, products, variants, barcode, measurement rules, costing config, batch config, customer/supplier/group, supplier products, price lists | FOUNDATION / PARTIAL | Catalog dan commercial master data tersedia. CHG-MD-001: halaman create produk dipisahkan dari modal dan memakai MenuPage shell; form render independen dari state modal; default tipe produk/pelacakan diselaraskan dengan payload; referensi kategori/merek/satuan dimuat tanpa request produk duplikat; retry dan loading submit ditangani; produk dan beberapa varian disimpan dalam satu transaksi. Regression tests lulus di CI run `49148550504` (SQLite, MariaDB 10.11, React lint/build). CI untuk refinements route-shell/loading terbaru dan browser UAT desktop/tablet/mobile masih pending. Product measurement rules dan costing config belum tersedia; costing menunggu DEC-001. Price-list duplicate/tier-overlap policy belum ditetapkan. |
| Sales | Quotation, SO, reservation, DO, Sales Invoice, invoice source allocation, Sales Return, Credit Note, Customer Receipt, Payment Allocation, Sales Commission/Rules | PARTIAL | SO, reservation, DO draft/post tersedia dalam scope terbatas. Quotation, invoice, returns/credit, receipt/allocation, commission belum terbukti tersedia. Direct DO policy belum diputuskan; DO saat ini SO-linked. |
| Purchasing | Purchase Request, RFQ, supplier invitation/quotation, quotation comparison, PO, GR, Purchase Invoice, three-way match/dispute, Purchase Return, Supplier Credit Note, Supplier Credit Settlement (AP application/refund), Supplier Payment/Allocation | PARTIAL | PR/RFQ/quotation comparison/PO/GR/invoice/payment/return/CN memiliki implementasi dan test terpisah; integrated invoice-to-bank E2E tersedia. CHG-PUR-021 menambahkan API regression aplikasi saldo kredit dan refund, termasuk GL, AP, segregasi requester/approver/processor dan saldo. Gap: full PR-to-GR E2E; dispute resolution; return disposition/FIFO edge cases; CN reversal/tax/FX; landed cost; reports/dashboard; MariaDB 10.11 concurrency/populated upgrade; browser E2E/UAT. Lihat Development Registry CHG-PUR-010..021. |
| Inventory & Warehouse | Stock ledger/balance/dimensions, reservation, adjustment, opname, batch/serial, valuation/cost adjustment, transfer, warehouse tasks, pick/pack | PARTIAL | Ledger, balance, adjustment, reservation, transfer dispatch/receive tersedia dalam batasan saat ini. Schema dan canonical resolver stock dimension sudah tersedia; posting Goods Receipt/DO/Stock Transfer/manual adjustment masih membatasi tracking_type=none. Batch/serial posting integration, valuation, cost adjustment, Stock Opname lifecycle, warehouse tasks, picking dan packing belum lengkap. Transfer mendukung tracking_type=none dan full receipt; partial/discrepancy belum didefinisikan. |
| Finance & Accounting | Cash/bank accounts & transactions, bank transfer/reconciliation, COA, journal/lines/source links/reversal, accounting mappings, period closing, AR/AP open items | NOT STARTED / DECISIONS PENDING | Belum ada milestone implementasi domain yang terverifikasi pada registry. Base currency DEC-002 dan accounting/valuation dependencies harus diselesaikan sebelum posting finansial. |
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

### UI/UX coverage traceability ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Pedoman UI/UX v1.0

Pedoman UI/UX mengatur tampilan untuk Dashboard, Master Data, Sales, Purchasing, Inventory, Warehouse, Attendance, Finance, Accounting, Tax, Manufacturing, Fixed Assets, HR & Payroll, Reports, dan Settings. Ini adalah rekomendasi UX, bukan bukti halaman sudah tersedia. Setiap modul harus memiliki inventory halaman dan acceptance evidence untuk list/detail/form/dashboard, permission, loading/empty/error, responsive, accessibility, dan API integration sebelum dinyatakan verified.

### Open decisions mapped to affected domains

- DEC-001: FIFO default (per-product FIFO/MWA capability per Master ERP) affects Master Data costing configuration, Inventory valuation, Manufacturing costing and Accounting mapping.
- DEC-002 base currency: Core & Organization, Finance, Accounting, AR/AP, reporting.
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


## CHG-INV-008 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â MariaDB HTTP idempotency worker harness correction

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


## CHG-CORE-SEQ-001 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Configurable document numbering foundation

- Added additive `document_sequences` schema with document type, optional branch scope, prefix, period format, reset policy, next counter, padding and active flag. Existing migrations were not modified.
- Added `DocumentSequence` model and `DocumentNumberService` allocator. It requires an active outer database transaction, locks the chosen sequence row with `lockForUpdate`, gives branch-specific configuration precedence over a global sequence, and fails closed when no active configuration exists.
- Added feature tests for annual format, branch-specific override, missing configuration, and transaction requirement. Tests have been authored but not run in this environment; no CI result is claimed.
- Important limitation: period/reset semantics are not complete yet. The current schema stores one counter per document type/branch/format/reset-policy scope; calendar-period keyed counters and automatic reset/rollover still need implementation and MariaDB concurrency verification. No journal, Sales Order, or Purchase Order consumer has been switched to this allocator in this change.
- Finance & Accounting and `docs/FINANCE_BANK_TRANSFER_POLICY.md` are not present at the paths expected from the prior conversation on `main`; no bank-transfer/journal integration audit is claimed by this change.


- CHG-CORE-SEQ-001 follow-up: document sequence rows now carry `financial_year_id`; allocation resolves the document date against `financial_years.start_date/end_date`, requires exactly one match, and allocates within that FY-specific sequence. Branch-specific configuration continues to override global configuration. Test coverage was expanded; CI execution is pending.


### CHG-CORE-SEQ-002 verification follow-up ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-13

- GitHub Actions workflow `ERP CI` is active and the PR #5 workflow was retried once (run `49078374410`, attempt 2).
- All three jobs still terminate with failure before any step is recorded: the job step lists are empty, runner IDs are zero, and job-log retrieval returns 404. This is evidence of a job initialization/runner-side failure, not evidence that Laravel, MariaDB or React tests ran or failed.
- The feature tests remain unexecuted. Do not mark the numbering foundation TESTED or COMPLETED based on this workflow attempt.
- Schema review identified an unresolved database invariant: the composite unique index includes nullable `branch_id`; MariaDB and SQLite unique indexes permit multiple rows where a component is NULL. Therefore the index alone does not guarantee a single global sequence per document type/financial year/period/reset scope. Resolve with a cross-database design and tests before accepting configuration writes.
- Legacy sequence rows with null `financial_year_id` remain intentionally unassigned; do not infer their fiscal year. A migration/rollout policy is required before existing sequence data can be used.
- The allocator does not itself enforce financial-period open/closed status. Posting/transaction consumers must enforce the Master ERP Document's financial-period controls; consumer integration remains out of scope for this allocator-only PR.


### CHG-CORE-SEQ-003 verification status ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-13
- Added an additive migration using virtual normalized keys `IFNULL(branch_id, 0)` and `IFNULL(financial_year_id, 0)` so the unique index enforces both branch-specific and global scopes despite nullable source columns.
- Added a feature regression test for duplicate global sequence rejection.
- This is IMPLEMENTED but not TESTED: SQLite and MariaDB 10.11 execution is pending. The existing GitHub Actions retry still fails before job steps initialize; do not promote status until the migration and test pass in both database targets.


### CHG-CORE-SEQ-004 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Regression coverage expansion ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-13
- Added tests for global fallback when a branch-specific sequence does not exist and rejection when a document date matches overlapping financial years.
- Status: IMPLEMENTED, NOT TESTED. CI jobs have no recorded steps/logs; SQLite and MariaDB 10.11 execution remains required.


### CHG-CORE-SEQ-005 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Regression test syntax correction ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-13
- Corrected the fully qualified exception class token in the overlapping-financial-year test after source inspection found an extra namespace separator in the merged file.
- Status: IMPLEMENTED, NOT TESTED. This correction does not establish that the feature test suite or migrations pass.


### CHG-UI-001 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Prevent duplicate page headers
- Updated the global frontend content header so it is rendered only on the Dashboard route. Feature/menu pages continue to use the page header provided by `MenuPage`, avoiding two competing titles and duplicate descriptions on the same screen.
- Scope is presentation-only: no route, API contract, permission, field, or business workflow changed.
- Status: IMPLEMENTED; CI verification for this commit is pending.


### CHG-UI-002 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Form pattern and SweetAlert2 pilot
- Added SweetAlert2 as a frontend dependency and a shared alert utility for success, error, confirmation, and toast feedback.
- Applied the first interaction pilot to Product > Brand: the two-field create form is opened from an explicit action in a compact modal; save success and failure are surfaced through SweetAlert2. The list/table remains on the page.
- Existing endpoint, payload fields, permission checks, and backend validation path are unchanged.
- Scope is intentionally limited to Brand. Other simple forms and complex multi-section forms are not yet migrated; classify and migrate them incrementally after this pilot is reviewed.
- Verification: implementation committed to main; build/CI result must be checked before marking tested.


### CHG-UI-003 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Extend simple-form modal pattern
- Extended the shared compact modal pattern from Brand to Product Categories, Units, and Unit Conversions.
- The list/table stays on the workspace page; users open the create form explicitly from the toolbar. Modal supports close and cancel actions.
- Standardized save success and failure feedback through the shared SweetAlert2 utility for master-data forms.
- Existing API endpoints, payload construction, permission checks, and backend validation calls are retained.
- Complex product, variant, barcode, and batch forms remain inline pending a dedicated page-form migration; they are not classified as simple modals.
- Verification: GitHub Actions for the current main commit is pending; no local build/test claim.

### Identity & Authorization ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â scoped assignment reference correction

- Audit confirmed that `GET /api/v1/identity/scopes` required `identity.users.manage` but returned all company branches and warehouses, unlike the organization list endpoints which apply `visibleTo($user)`.
- Updated the reference endpoint to apply `Branch::visibleTo()` and `Warehouse::visibleTo()`, limiting assignment options to the actor's accessible branches and warehouses (Super Admin retains company-wide visibility through the existing model scopes).
- Added `test_identity_scope_reference_data_is_limited_to_actor_branch_access` to assert inaccessible branch/warehouse records are absent.
- Other audit evidence: Gate permission resolution is registered in `AppServiceProvider::boot()` via `Gate::before`; branch and warehouse models provide `visibleTo()`; the inspected inventory balance, sales order, purchase order and workflow endpoints apply relevant branch/warehouse scope checks.
- Remaining audit risks: batch and serial tracking list endpoints were observed without warehouse visibility predicates; these require relationship-aware scope filtering before Identity & Authorization can be considered complete. User administration index/show and role/permission catalogs are company-wide and require confirmation that the intended administrative model is company-wide rather than branch delegated.
- Verification: source changes and regression test committed; PHPUnit, frontend checks, MariaDB, CI and browser UAT have not been run for this change. Status remains IMPLEMENTED, NOT TESTED.


## Inventory transaction end-to-end audit ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-14

| Flow | Verified source behavior | Assessment |
|---|---|---|
| Goods Receipt | `GoodsReceiptController` locks the Purchase Order and PO lines, checks PO state and branch/warehouse alignment, validates remaining ordered quantity, resolves batch/serial dimensions, updates balances, appends immutable ledger movements, updates PO receipt state, and writes an outbox event inside one transaction. Receipt list is warehouse-scoped. | Core posting path is implemented in source. Runtime/concurrency behavior is not independently tested in this audit. |
| Stock Transfer | `StockTransferController` creates draft transfers, validates both warehouse access and active warehouses, dispatches source stock into in-transit quantity, receives into destination stock, writes separate immutable ledger legs, and emits outbox events. Transfer list is visible when actor can access either endpoint warehouse. | Two-leg lifecycle is represented. Cross-warehouse lock ordering, partial receipt/cancellation policy, and repeated-request behavior require explicit tests and business acceptance. |
| Delivery Order | `DeliveryOrderController` creates draft delivery orders from Sales Order lines and active reservations; posting locks the document/order/lines/reservations/balances, validates reservation and stock sufficiency, decrements on-hand/reserved quantities, updates serial location and Sales Order fulfillment, writes ledger movement and outbox event. | Posting path has transactional controls in source. End-to-end retry, duplicate line/reservation, and concurrent fulfillment tests remain required. |
| Stock Reservation | `StockReservationController` scopes list results by visible warehouse and delegates reserve/release operations to `StockReservationService`. Delivery Order requires an active reservation for the same order line, product, variant, warehouse and stock dimension. | Reservation is linked to fulfillment. Full lifecycle tests across concurrent reserve/release/post remain acceptance requirements. |
| Stock dimension | `StockDimensionService` validates product tracking type, variant ownership, active location ownership, batch-product ownership, and serial-product ownership; serial inherits its linked batch. | Centralized dimension validation exists. Serial tracking lifecycle still needs broader integration coverage. |
| Balance / ledger reconciliation | `InventoryController` compares on-hand with ledger quantity, reserved quantity with active reservation totals, and in-transit quantity with dispatch less receipt totals, restricted to warehouses visible to the actor. | Reconciliation query is present. Mathematical correctness for complex cases (multiple transfers per line, partial receipts, legacy data and reversals) requires fixture-driven tests against MariaDB. |

### Explicit audit boundaries and remaining risks
- No confirmed defect justified a production code change in this source-only pass; no speculative authorization predicate or inventory rule was added.
- Batch and serial master records can exist before a warehouse stock dimension is assigned. Therefore a blanket warehouse filter on batch/serial master lists is not safe without a defined receipt/reference-data access policy.
- The source uses transaction locks for the main posting paths, but this inspection does not prove MariaDB lock behavior or concurrent correctness.
- Required next acceptance evidence: tests for Goods Receipt partial/full receipt and over-receipt; transfer dispatch/receipt including serial and partial receipt policy; reservation concurrency and duplicate fulfillment; Delivery Order retry/idempotency; balance-ledger-reservation-in-transit reconciliation; authorization across source/destination warehouses.
- No PHPUnit, MariaDB runtime, frontend build, browser UAT, or CI run was executed as part of this audit. Do not mark these flows tested or production-ready.


## Inventory regression test inventory ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â follow-up 2026-12-14

A follow-up repository inspection found existing feature and MariaDB concurrency tests that were not enumerated in the initial source audit. This section supersedes any implication that these test files do not exist; it does not claim they have been executed on the current branch head.

### Existing functional coverage
- `GoodsReceiptApiTest`: partial receipt followed by completion, replay with the same idempotency key, over-receipt rejection, and serial receipt into distinct stock dimensions.
- `StockTransferApiTest`: stock dispatch/in-transit/receipt, rejection when dispatch would consume reserved stock, and serial dimension movement from source to destination.
- `StockReservationApiTest`: available quantity, release, over-reservation rejection, wrong-order-line rejection, scoped/filterable listing, batch dimensions, and serial reservation.
- `DeliveryOrderApiTest`: batch and serial fulfillment, one-time stock/reservation consumption, over-reservation fulfillment rejection, multi-line transaction rollback, prevention of multiple draft DOs overallocating one reservation, and protection against releasing already allocated reservation quantity.
- `InventoryStockApiTest`: adjustment in/out, negative-stock rejection, immutable ledger, warehouse scope/permission checks, canonical dimensions, and a reconciliation fixture that independently creates on-hand, reservation, and transfer-dispatch discrepancies and asserts the API reports all three without mutating stock.

### Existing MariaDB concurrency coverage
- `MariaDbGoodsReceiptConcurrencyTest`: competing workers cannot receive more than the PO quantity.
- `MariaDbStockTransferConcurrencyTest`: competing workers cannot dispatch the same transfer twice.
- `MariaDbStockReservationConcurrencyTest`: competing workers cannot reserve more than shared on-hand stock.
- `MariaDbDeliveryOrderConcurrencyTest`: competing workers can post one Delivery Order only once.
- These tests explicitly skip unless the active DB connection is MySQL/MariaDB and `proc_open` is available. The default `phpunit.xml` config uses in-memory SQLite, so the MariaDB tests require the dedicated MariaDB test job/configuration.

### Remaining coverage gaps identified from test method inventory
- No independent-worker concurrency test was found for Stock Transfer receipt; existing transfer concurrency test targets duplicate dispatch.
- No independent-worker concurrency test was found for reservation release competing with fulfillment; existing reservation concurrency test targets reserve against shared stock.
- No independent-worker test found for competing Goods Receipt requests using distinct idempotency keys beyond the existing PO quantity contention scenario.
- Reconciliation functional coverage exists, but its current fixture is a single stock dimension with one transfer dispatch and synthetic reservation/ledger rows; it does not establish multi-transfer/partial-receipt/reversal correctness.
- No test execution result is inferred from file presence. Current-branch PHPUnit, MariaDB job, lint/build, CI and browser UAT evidence must be checked separately before promoting status.



## Inventory concurrency follow-up ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-14

- Added `MariaDbStockTransferReceiptConcurrencyTest`: two independent Laravel worker processes attempt to receive the same in-transit transfer. Assertions cover one accepted receipt, one rejected duplicate, source in-transit returning to zero, destination on-hand increasing once, and exactly two ledger rows, transfer legs and outbox messages across dispatch + receipt.
- Added `MariaDbStockReservationReleaseFulfillmentConcurrencyTest`: an independent worker releases 2 units while another posts a draft Delivery Order for the other 3 units from a 5-unit reservation. Assertions cover final reservation totals (3 fulfilled + 2 released), zero remaining reserved balance, correct on-hand and Sales Order fulfillment.
- Both tests require MySQL/MariaDB plus `proc_open`; SQLite execution is expected to skip them. These are committed test sources, not yet runtime-verified.
- Multi-transfer reconciliation coverage is now added. Partial-receipt and reversal reconciliation remain outstanding because the current transfer API has no such lifecycle operations. No application runtime code or schema was changed.


- Added `InventoryReconciliationMultipleTransfersTest`: creates two independent transfers from one source stock dimension, dispatches both, receives one completely, then introduces a controlled +1 in-transit balance discrepancy. The reconciliation endpoint must report 5 operational in-transit versus 4 derived from the two transfer lines, while on-hand and ledger totals remain equal.
- Scope limitation confirmed from current routes/controller: Stock Transfer exposes draft, dispatch and full receipt only; there is no partial-receipt quantity contract or reversal/cancellation operation. Partial-receipt and reversal reconciliation cannot be asserted through supported business flows until those lifecycles are specified and implemented. No synthetic reversal was introduced.


## Documentation consolidation ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-14

### Governing source documents (inspected)

| Source | Internal version/date | Status stated by source | Governance |
|---|---|---|---|
| Master ERP specification, received as `Dokumen_Induk_ERP_Single_Company_Lengkap_dengan_Diagram_Integrasi_v1_2.docx` | Title page: Version 1.0, 11 December 2026 | Draft specification for business and technical validation | Use title-page Version 1.0 as the recorded version until document owner resolves filename v1_2 vs internal v1.0. Do not silently rename or claim v1.2 is approved. |
| Frontend UI/UX Guide, received as `Pedoman_Design_UI_UX_Frontend_ERP_Single_Company_v1_0.docx` | Title page: Version 1.0, 11 December 2026 | Baseline recommendation; not proof of frontend implementation or production readiness | Governs frontend interaction/layout/accessibility. Master ERP remains authority for business rules, statuses, permissions, API and data. |

The Master ERP source explicitly states the 190-table count is inherited baseline scope, not proof all tables are validated/implemented; the document is not final executable SQL or production-ready before migrations and tests pass.

### Documentation control findings

- Changelog duplicate historical IDs were assigned unique IDs in the 2026-12-14 consolidation entry. Do not reuse retired IDs.
- Source documents were inspected as conversation uploads. Their binary files have not been added to this repository; repository-only contributors must not assume they can access the uploaded attachments. See `docs/SOURCE_DOCUMENT_REGISTER.md` for the controlled source inventory and required follow-up.
- PR #10 remains open against `main`; no workflow run was found for its inspected HEAD at the time of this update. Historical CI run IDs are not evidence for current HEAD.
- No business decision, production schema, API contract, or application behavior was changed by this documentation-only update.


## Inventory regression source review ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-14

| Test source | Static review scope | Evidence state | Remaining gate |
|---|---|---|---|
| `MariaDbStockTransferReceiptConcurrencyTest.php` | Two independent PHP workers race the same transfer receipt; source asserts one successful receipt, one validation rejection, single ledger/transfer-leg/outbox effects and expected source/destination balances. | Test source reviewed; authored, not executed. | PHP syntax check; run on MariaDB 10.11 with `proc_open`; confirm no deadlock/worker timeout and assertions pass. |
| `MariaDbStockReservationReleaseFulfillmentConcurrencyTest.php` | Release 2 units races posting a draft DO for 3 units against a 5-unit reservation; source asserts reservation totals, Sales Order counters, stock and outbox. | Test source reviewed; authored, not executed. | PHP syntax check; run on MariaDB 10.11 with independent workers; confirm assertions and lock behavior pass. |
| `InventoryReconciliationMultipleTransfersTest.php` | Two transfer documents share a stock dimension; one is received, one remains in transit; a deliberate operational balance discrepancy is checked against transfer-derived quantity. | Test source reviewed; authored, not executed. | PHP syntax check and run under supported test database; confirm reconciliation response contract and expected values. |

**CI status for reviewed HEAD:** no GitHub Actions workflow run was returned for the inspected pull-request HEAD, and the combined commit status endpoint returned no status entries. This is absence of CI evidence, not a passing or failing test result. No connected local development device is available in this session, so PHP/Composer/Node commands could not be executed locally.


## PR branch synchronization gate ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-14

- GitHub compare result: `rebuild/erp-end-to-end` is **54 commits ahead / 26 commits behind** `main`; status `diverged`.
- Shared files changed on both sides: `docs/CHANGELOG.md`, `docs/DEVELOPMENT_REGISTRY.md`, and `docs/MASTER_EXECUTION_PLAN.md`. Main additionally changes the bootstrap workflow and frontend App/Inventory workspace, while this branch contains backend sequence/financial-year changes and Inventory regression tests.
- **Do not merge or reset blindly.** Preserve main's newer frontend and workflow work, as well as this branch's backend and test work. Reconcile the three shared docs by retaining both independently authored entries and checking unique Change IDs.
- This session has no connected local development device or safe Git rebase/merge/conflict-resolution action. Branch synchronization and execution are therefore pending; PR #10 remains open. No claim of mergeability or test success is made.
- Next required execution: fetch latest `main`, merge/rebase into the work branch in a local Git checkout, resolve conflicts, run PHP syntax checks, Laravel SQLite tests, MariaDB 10.11 tests, frontend lint/build, and inspect CI results for the resulting exact HEAD.


## PR #10 review and CI refresh ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-14

- PR #10 is open, unmerged, and GitHub reports `mergeable=false`. No submitted reviews or inline review threads were returned by the review endpoints.
- Current PR head `620326f80339f075cc76f2aff35bb170f710cfed0b6ffd11344d29f42c3d9c59`: workflow runs = 0 returned; combined status entries = 0 returned.
- Current main head `5bfe6980ca0176ce7f44b532e28f69e66ec893edb118318c74192b84eea08bdc`: workflow runs = 0 returned; combined status entries = 0 returned. Historical CI runs on older SHAs are not current-head evidence.
- Financial-year controller source review confirms intended serialization points: seeded mutex row for year-range inserts and parent-row lock for period inserts. Still require MariaDB 10.11 concurrency tests, including verification that the lock row exists after fresh install/upgrade and that overlapping concurrent requests cannot both commit.
- No branch sync/rebase, local runtime test, CI pass, review approval or merge has occurred.


## PR #10 state revalidation ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-14

- Latest compare: `rebuild/erp-end-to-end` is 56 commits ahead and 26 commits behind `main`; status remains `diverged`. This supersedes the earlier 50-ahead and 54-ahead snapshots.
- PR #10 remains open and unmerged; current head is `803e915e4f672cd82065d2469aaf3e2efa9a788e00669b11cfd3c003c2f97e05`, with 56 commits and 16 changed files. GitHub reports `mergeable=false`.
- Current PR-head and main-head workflow runs/status checks both returned zero entries. Review submissions and inline review threads are also empty. Absence of results is not a passing CI or review approval.
- No Desktop Commander device is connected, so local Git sync/conflict resolution and runtime test execution remain blocked. No rebase, merge, reset, or PR merge was attempted.


## Documentation branch reconciliation ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-14

- Compared the three shared documentation paths on `main` and `rebuild/erp-end-to-end`: `docs/CHANGELOG.md`, `docs/DEVELOPMENT_REGISTRY.md`, and `docs/MASTER_EXECUTION_PLAN.md`.
- Kept the development-branch versions as the working base because they contain the additional audit, test-inventory, synchronization-gate and feature-roadmap sections. Older main-branch change headings that were superseded by globally unique IDs in the development branch were not reintroduced as duplicate records.
- Preserved the main-branch CI record for run `49148790245` in the Changelog as historical evidence for commit `d15cb982d5caaeb96f496c0468ca80e016baf121`; it is not evidence for either current branch head.
- Refreshed the PR #10 divergence snapshot to 56 commits ahead / 26 behind and head `803e915e4f672cd82065d2469aaf3e2efa9a788e00669b11cfd3c003c2f97e05`.
- This is a documentation-level reconciliation on the development branch only. It does not merge Git histories, resolve code conflicts, or establish test/CI success. A local Git merge and full verification remain required before PR merge.


### Verification follow-up ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-14

- Main commit: `d15cb982d5caaeb96f496c0468ca80e016baf121` (`docs(master-data): update verification registry`).
- GitHub Actions run `49148790245` completed successfully on this exact main commit. All three jobs passed: Laravel tests (SQLite), Laravel tests on MariaDB 10.11, and React TypeScript checks (lint + production build).
- This verifies the repository state at the recorded commit for automated CI. It does not constitute browser UAT, responsive-device acceptance, or production readiness.
- CHG-MD-001 remains TESTED for automated CI evidence only; browser UAT on desktop/tablet/mobile remains open. Do not mark COMPLETED until that acceptance is recorded.

## CHG-INV-022 ? Inventory Stock Reservation workspace integration

| Area | Change | Evidence | Status / remaining gate |
|---|---|---|---|
| Frontend route | `/inventory/stock-reservation` now renders a dedicated reservation list inside `InventoryWorkspace`; it no longer falls through to the generic unavailable state. | `frontend/src/features/inventory/InventoryWorkspace.tsx` | IMPLEMENTED; browser UAT pending. |
| Read API | Uses existing server-paginated `GET /api/v1/inventory/reservations` and optional warehouse filter. | `StockReservationController::index`; existing `StockReservationApiTest::test_reservation_index_is_permission_gated_scoped_and_filterable` | Existing backend API test source; prior CI evidence remains tied to its recorded commit. |
| Release action | Partial/full release uses existing endpoint and idempotency key. UI checks positive quantity not exceeding outstanding quantity and only renders action for `inventory.stock.reserve`. | `StockReservationController::release`; `StockReservationService::release`; existing reservation API/protection tests | Backend remains authoritative for Gate, branch/warehouse access and transaction invariants. |
| Business invariants | UI shows reserved, fulfilled, released and outstanding quantities. Reservation does not issue stock or change physical on-hand. | Existing `StockReservationApiTest` assertions | No business rule or API change. |
| Verification | `npm run lint`: 0 errors, 15 warnings; `npm run build`: passed; Vite bundle warning remains. | Local run on `rebuild/erp-end-to-end` worktree | No browser UAT or new UI automation claimed. |

Reservation creation intentionally remains in Sales Fulfillment because that flow already provides the Sales Order line and warehouse context. The Inventory reservation page is for visibility and release management, not an alternate reservation-creation path.


## COA standard baseline ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-14

- User direction: use a standard/general-purpose COA baseline.
- CHG-ERP-009 defines five account classes (ASSET, LIABILITY, EQUITY, REVENUE, EXPENSE), explicit DEBIT/CREDIT normal balance (contra accounts permitted), company-wide unique string account codes, acyclic parent hierarchy, no hard deletion, and company-wide COA scope.
- This is a conventional ERP baseline aligned with accrual accounting and SAK/PSAK presentation concepts; accounting standards do not prescribe one universal account-code catalogue. Detailed starter accounts are not seeded without approval.
- Slice A is COA master only. Journals, posting, GL, mappings and downstream operational integration remain excluded. DEC-002 remains open for monetary journals.


## Accounting mapping contract ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â CHG-ERP-010 (2026-12-14)

| Area | Contract decision | Status / gate |
|---|---|---|
| General Journal to COA | Every journal line references a COA account ID; backend validates active/postable leaf account on save and posting; grouping accounts cannot receive postings. | Proposed contract only; journal schema/API/UI not implemented. |
| Automated source mapping | Dedicated configurable, effective-dated, versioned source-event/effect mapping resolves debit/credit legs to COA accounts. | Proposed contract only; no mapping tables/resolver/API/UI implemented. |
| Resolution behavior | Deterministic specificity; ambiguous or missing required mapping fails closed; no implicit suspense/default account. | Mapping dimensions, precedence, fallback and overlap policy require approval. |
| Provenance/idempotency | Preserve source event/effect and mapping version; database uniqueness prevents duplicate accounting effects beyond HTTP idempotency TTL. | Exact event identity and physical unique key require schema design. |
| Posting | Manual and generated journals share one centralized posting service, period guard, audit and outbox transaction contract. | Depends on CHG-ERP-004/007 and MariaDB concurrency verification. |
| Operational event catalogue | Goods Receipt, Purchase Invoice, Supplier Payment, Purchase Return, Sales Invoice, Customer Receipt, Sales Return, stock adjustment are candidate events only. | No debit/credit pairs approved. DEC-001/002/003/004/009 remain relevant blockers. |

CHG-ERP-010 is documentation-only. It does not authorize journal or mapping implementation until account taxonomy, monetary policy, event treatment, mapping dimensions/precedence, fallback, period lock and permission decisions are approved.


## Finance & Accounting ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â COA API Slice A (2026-12-14)

| Capability | Change in branch `feature/accounting-coa-api-slice` | Acceptance still pending |
|---|---|---|
| COA schema | Company-wide `chart_of_accounts` table; unique account code; nullable self-FK parent; five account classes; normal balance; control and active flags. | MariaDB migration execution and rollback verification. |
| COA model | Parent/children relationships and leaf-account postability helper. | Journal posting service must call and enforce postability server-side. |
| COA API | Authenticated list/search/filter/paginate, detail with immediate hierarchy, create and update endpoints. | CI Laravel suite and MariaDB 10.11 suite passed at `2139b630`; dedicated concurrent duplicate-code/hierarchy tests, expanded API contract review and browser UAT remain pending. |
| COA permissions | `accounting.coa.view` and `accounting.coa.manage` seeded through IdentityPermissionSeeder. | Verify permission assignment and Gate behavior in tests. |
| Hierarchy integrity | Reject self-parent and descendant-parent cycles during update; FK restricts deleting referenced parent. | Concurrent hierarchy updates and parent-child delete policy require tests; no delete endpoint is exposed. |

This is the first application-code slice only. It does not implement journal entries, account mappings, posting, GL, default account seeds or operational integrations. No test/CI result is claimed until run against this branch.


## COA hierarchy concurrency regression test ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â CHG-ERP-017 (2026-12-14)

- Added a dedicated PHPUnit group `mariadb-concurrency`, excluded from the ordinary suite and invoked after a fresh migration in the MariaDB 10.11 CI job.
- Added an independent-process test for opposing parent moves. Workers synchronize at a socket barrier, discard inherited PDO state, reconnect independently, and invoke the existing `ChartOfAccountController::update` transaction/mutex path.
- Expected result: exactly one request returns 200, the opposing cycle-forming request returns 422, and the committed graph contains exactly one parent edge.
- The test is authored but not yet verified by CI on this branch. It does not cover child-create versus move, rollback injection, missing mutex, migration rollback, middleware/route binding, or browser UAT. No production application code or schema changed.


## Finance & Accounting ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â COA frontend workspace follow-up (2026-12-14)

- PR #32 adds the API-backed Chart of Accounts workspace under `frontend/src/features/accounting/`, with list/search/filter/server pagination, detail, create and update. It reuses the authenticated user from `App.tsx`; UI controls are gated by `accounting.coa.view` and `accounting.coa.manage`, while backend authorization remains authoritative.
- Parent-account choices load on demand from the existing paginated COA list API. Edit choices exclude the current account and descendants known to the loaded parent graph; backend cycle validation remains authoritative. No delete control is exposed because no delete API exists.
- A stale-request lifecycle issue was corrected: list filter/page changes no longer trigger unmount invalidation for detail/edit/parent requests; invalidation now occurs on component unmount.
- Verification on exact PR #32 head `402b7cd38427c33d4a2c7ceaf4d97504036bda4f185c8d6fa41d1088fbc41501`: CI run `49239299509` passed Laravel tests, MariaDB 10.11 tests including isolated COA hierarchy concurrency and mutex migration rollback/reapply, and React lint/production build.
- Acceptance remains open: independent code review, browser UAT, responsive/accessibility checks, and permission-combination verification. PR #32 is stacked on PR #31 and must not be merged independently. The COA foundation gate is not considered accepted by CI alone; General Journal remains blocked.


## Execution decision ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â COA browser UAT deferred; Document Numbering audit started (2026-12-14)

- User explicitly directed that the COA browser UAT be skipped for now so it does not block subsequent work. Record browser UAT as **DEFERRED / SKIPPED BY USER**, not PASSED, TESTED, ACCEPTED, or COMPLETED. Do not hold unrelated feature analysis behind this item. Independent code review, responsive/accessibility checks, and permission-combination verification remain separate open acceptance items unless explicitly deferred later.
- Next execution scope follows `docs/MASTER_EXECUTION_PLAN.md` immediate recommendation: audit Document Numbering / Document Sequence, including schema uniqueness, financial-year date boundaries, MariaDB concurrency, and Sales Order / Purchase Order consumers.
- Initial source inspection on `main` confirms `DocumentNumberService::next()` requires an active transaction, resolves exactly one financial year by document date, selects a branch-specific sequence before the company-wide fallback, and locks the selected sequence row with `lockForUpdate()`. Sales Order and Purchase Order creation call this service inside their transaction.
- Initial risks to verify before any change: both SO and PO accept caller-supplied `document_no` and bypass sequence allocation when non-empty; both allocation helpers catch configuration/runtime errors and silently substitute UUID-based `SO-DRAFT-` / `PO-DRAFT-` numbers. Determine whether this fallback and manual override are explicitly allowed by approved requirements and existing tests; do not change behavior until the contract is confirmed.
- Document Sequence administration checks duplicate scope in application code before insert; verify the actual MariaDB unique index and concurrent create behavior. Also verify period-format/reset semantics, financial-year overlap protection, inactive/missing sequence behavior, and rollback/retry behavior.
- This is an audit in progress, not a finding of confirmed defect or a completed verification. No application code, schema, or business rule changed in this step.


## Document Numbering audit ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â source and test review (2026-12-14)

- Reviewed `DocumentNumberService`, `DocumentSequenceController`, `FinancialYearController`, `DocumentSequence` / `FinancialYear` models, Sales Order and Purchase Order create/update paths, `DocumentNumberServiceTest`, and `DocumentSequenceApiTest` on `main`.
- Confirmed by source: allocator requires an existing caller transaction; finds exactly one financial year containing the document date; prefers a branch-specific active sequence and falls back to the global sequence; locks the selected sequence row; increments and saves the counter; formats the result from prefix, configured period, and padded counter.
- Existing unit/feature coverage includes financial-year allocation and backdating, adjacent year boundary dates, overlap rejection at allocation time, branch precedence/global fallback, missing sequence, caller transaction requirement, duplicate global sequence rejection, and API permission/default/update behavior.
- Existing financial-year controller serializes date-range creation using the `organization_date_range_locks` mutex and rejects overlapping date ranges. Period creation locks the parent financial-year row and rejects duplicate period codes and overlapping periods.
- Coverage gaps from inspected tests: no identified MariaDB independent-process concurrency test for simultaneous number allocation or concurrent sequence creation; no explicit test of branch-specific duplicate sequence unique enforcement; no consumer-level SO/PO tests in the inspected sources for rollback/retry allocation behavior or fallback-number semantics. These are findings about the inspected test files, not proof no such tests exist elsewhere.
- Consumer behavior confirmed: SO and PO accept optional caller-supplied `document_no`; when provided, automatic allocation is bypassed. Their allocator helpers catch `RuntimeException` / `InvalidArgumentException` and return UUID-based draft identifiers. This may be an intentional migration compatibility path; policy must be confirmed before changing it.
- The master specification leaves DEC-011 open: branch-level numbering and document prefix policy are owned by Operations + Finance. The same specification requires uniqueness for operational document numbers, with either `UNIQUE(document_no)` or `UNIQUE(branch_id, document_no)` depending on the approved sequence policy. Therefore global-vs-branch uniqueness and manual override/fallback behavior cannot be finalized by code inference alone.
- Next safe technical action: inspect the exact `document_sequences` and SO/PO migration constraints and add MariaDB concurrency/rollback tests only after confirming the intended scope semantics. No application code or schema changed during this review.



## Document Numbering audit ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â migration constraints verified (2026-12-14)

- Continued the audit on `feature/accounting-coa-frontend-workspace` and inspected the exact migrations `2026_12_13_080000_create_document_sequences_table.php`, `2026_12_13_090000_add_financial_year_scope_to_document_sequences.php`, and `2026_12_13_100000_enforce_document_sequence_scope_uniqueness.php`.
- Physical schema contract confirmed: sequence identity is unique on `document_type + branch scope + financial-year scope + period_format + reset_policy`. The final migration adds generated virtual columns `branch_scope_key = IFNULL(branch_id, 0)` and `financial_year_scope_key = IFNULL(financial_year_id, 0)`, then enforces `document_sequences_effective_scope_unique`. This makes nullable global/legacy scope values participate in uniqueness instead of relying on nullable-column unique-index behavior.
- This index covers both global and branch-specific sequence rows. Existing `DocumentNumberServiceTest` explicitly verifies duplicate global sequence rejection; the branch-specific duplicate case is not explicitly asserted in that test file, although it is covered by the same database index definition.
- Expanded test inventory check: `DocumentNumberIntegrationTest` already covers SO/PO configured numbering, branch-specific precedence, SO/PO draft fallback when the financial year or sequence is absent (SO has both cases; PO has no-financial-year fallback), and client-supplied SO `document_no` override. Correct the earlier narrow inventory: these consumer/fallback/manual-override behaviors are already tested; rollback/retry behavior is not established by that integration test.
- Enumerated all feature-test filenames matching Document/Sequence/MariaDb on this branch. There is no dedicated `MariaDbDocumentNumberConcurrencyTest` or equivalent filename in that inventory. Thus independent-process sequence-allocation/concurrent sequence-creation coverage remains unverified and is a valid test-coverage candidate, not a confirmed runtime defect.
- Important contract constraint remains: DEC-011 is open in the master specification, so do not change SO/PO manual override, draft fallback, or operational document-number uniqueness scope until Operations + Finance approve the policy. The sequence-table unique index described above is distinct from the separate SO/PO document-number uniqueness decision.
- No application code, migrations, or business behavior changed in this audit step. No new tests were authored or run. The findings above supersede the narrower test-inventory statements in the preceding audit entry where they conflict.


## Document Numbering ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â MariaDB concurrency and rollback proof (2026-12-14)

- Added `backend/tests/Feature/MariaDbDocumentNumberConcurrencyTest.php` under the existing `mariadb-concurrency` group. It uses two forked independent processes and fresh database connections to allocate from the same sequence concurrently; asserts unique consecutive numbers and the final counter. A second test verifies that rolling back the caller transaction does not consume the sequence value.
- Extended the existing MariaDB CI concurrency step to run the new test alongside the COA concurrency suite. No production service, schema, migration, or document-number policy changed.
- First CI attempt `49245956622` exposed only an incorrect test-fixture expectation: the formatter correctly uses the configured financial-year name, while the fixture had a different name. The fixture was corrected to `FY2026`; no production-code change was needed.
- Verification on exact head `309db9e7e2fe21c6f0379f3daab75d5710af49f3ada8c88c67533b47449f46a1`: CI run `49246181887` passed all three jobs. Laravel suite passed (143 tests, 898 assertions); MariaDB 10.11 suite passed; the isolated MariaDB concurrency group passed all 6 tests / 27 assertions, including both new Document Number tests; frontend lint and production build passed.
- This verifies serialized allocation for two simultaneous consumers of an existing sequence and rollback behavior on MariaDB 10.11. It does not yet prove concurrent creation of duplicate sequence configuration rows or end-to-end SO/PO transaction rollback/retry behavior.
- DEC-011 remains open. Do not change caller-supplied document-number overrides, draft fallback semantics, or operational document-number uniqueness scope until Operations + Finance approve the numbering policy.


## Document Numbering ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â concurrent sequence-configuration uniqueness proof (2026-12-14)

- Extended `backend/tests/Feature/MariaDbDocumentNumberConcurrencyTest.php` with an independent-process race in which two workers attempt to create the same branch-scoped sequence configuration.
- The test asserts the database unique index permits exactly one insert, rejects the competing duplicate, and leaves exactly one matching configuration row. This exercises the physical sequence-scope uniqueness constraint under MariaDB concurrency; it does not settle operational SO/PO document-number uniqueness.
- CI run `49246581588` on exact code head `195877d21938d60aa9ea584035fa0c9063f002ec5c18dc41c27cb0117bbe1b5e` passed all three jobs: Laravel suite 143 passed / 898 assertions; MariaDB 10.11 suite passed; isolated MariaDB concurrency group 7 passed / 35 assertions; React TypeScript checks, lint and production build passed.
- The concurrency group now proves simultaneous allocation, duplicate branch-sequence creation rejection, and caller-transaction rollback behavior. No production service, migration, schema, API, or numbering policy changed.
- DEC-011 remains open. Manual SO/PO document-number overrides, draft fallback, and operational document-number unique-key scope remain unchanged pending Operations + Finance approval.


## COA frontend ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â form dialog accessibility implementation (2026-12-14)

- Addressed the form modal accessibility review finding in `frontend/src/features/accounting/components/ChartOfAccountsPage.tsx`: the create/edit form container now exposes `role="dialog"`, `aria-modal="true"`, `aria-labelledby="coa-form-title"`, and a programmatic focus target.
- Added keyboard handling for Escape (closes when not saving) and Tab/Shift+Tab focus cycling within the dialog. Initial focus moves to the first enabled form control; cleanup removes the document listener and restores focus to the previously active element.
- The Detail panel retains its existing dialog semantics. No API, backend authorization, accounting rules, or database schema changed.
- Commit `cc612f6558280c9c07729a4a132b5abb3bb656e86416fd7486e4df670d3cee06`. Automated CI for this exact UI change and actual browser/assistive-technology verification are still pending; do not mark accessibility acceptance complete yet.
- MariaDB concurrency proof from run `49248408446` passed: 7 tests / 35 assertions, including independent allocation, duplicate branch-sequence insert rejection, and transaction rollback. The stricter duplicate assertion in test commit `d617159528eaa7e49e09696596da890963bc1833fd0192d6b77d7836cbb8bac6` was also included in a subsequent successful MariaDB run.


## COA frontend ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â accessibility dialog CI verification (2026-12-14)

- CI run `49248939642` on exact PR #32 head `57c9d138c005e3ad69168efde055a78b4b9b621dc22868937c741d39fdfb88f1` completed successfully in all three jobs: Laravel tests, React TypeScript checks (including lint/build), and Laravel tests on MariaDB 10.11.
- This verifies automated compatibility of the dialog semantics/focus/keyboard implementation and the documentation changes at that exact head. It is not browser-level assistive-technology evidence; COA browser UAT remains DEFERRED / SKIPPED BY USER.
- PR #32 remains open and unmerged, stacked on PR #31.

## Cross-workstream audit ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Organization date-range and Inventory reconciliation (2026-12-14)

- Core & Organization source review on the current feature branch confirms `FinancialYearController::store()` serializes financial-year range writes using the persistent `organization_date_range_locks` row (`lockForUpdate()`) inside a transaction, then checks overlap before insert. `storePeriod()` locks the parent FinancialYear row before duplicate period-code and date-overlap checks. This supersedes older repository notes that described year/period overlap validation as query-then-insert without serialization on this branch; branch/main differences must be kept explicit.
- Existing `OrganizationApiTest` / `FinancialMasterDataApiTest` prove sequential overlap rejection. No independent-process MariaDB race test for overlapping financial-year creation or overlapping period creation was identified in the inspected test inventory. This is a concurrency-test gap, not a confirmed runtime defect; the mutex implementation is present.
- Inventory & Warehouse source review confirms a read-only `GET /api/v1/inventory/reconciliation` endpoint and InventoryWorkspace route. The endpoint compares on-hand vs ledger net, reserved vs active reservation net, and in-transit vs transfer-dispatch less receipt quantities; it filters to warehouses visible to the authenticated user and supports warehouse/product filters and pagination.
- Existing `InventoryReconciliationMultipleTransfersTest` exercises two separate transfer lines/transfers, one received and one still in transit, and verifies a deliberate +1 in-transit discrepancy is reported. Stock transfer source confirms one dispatch/receipt lifecycle per transfer aggregate (draft -> in_transit -> received) and ledger links by source line. No business rule or reconciliation SQL changed in this audit.
- Next independent delivery candidate: add MariaDB independent-process tests for financial-year overlap serialization and period overlap serialization, using the existing mutex/parent-row lock path; retain all COA UAT deferral status. No application code or schema changed in this audit entry.


## Finance & Accounting ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â COA Detail dialog accessibility follow-up (2026-12-14)

- Updated `frontend/src/features/accounting/components/ChartOfAccountsPage.tsx` so the Detail account dialog now receives initial focus, traps Tab/Shift+Tab within the dialog, closes on Escape, and restores focus to the invoking Detail button when dismissed.
- Kept the existing Add/Edit dialog behavior and all COA API, permission, hierarchy, and accounting rules unchanged.
- The frontend package currently exposes lint and production-build scripts but no dedicated component-test or browser-test script. Therefore this change has source-level implementation only at this point; keyboard interaction, screen-reader behavior, desktop/mobile browser UAT, and post-change CI remain pending.
- Pre-change baseline: CI run `49258245667` succeeded for head `7da6e7682226bdc650b360e3428813eb60df2c96a17ebfe7a8a49f0529129aef`. That run does not validate this follow-up commit.
- PR #31 remains open and must not be accepted or merged until current-head CI, independent review, and the agreed COA UAT matrix are complete.


## Finance & Accounting ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â COA form/input UI refinement (2026-12-14)

- Refined the COA search/filter form, create/edit dialog, checkbox options, pagination selector, and detail dialog presentation using feature-scoped `coa-*` classes and a dedicated stylesheet.
- Added explicit input/select/checkbox class names, visible labels and required indicator, contextual hints, responsive field grids, focus styling, disabled styling, and modal backdrop.
- Kept all API calls, permission checks, COA hierarchy rules, and database behavior unchanged.
- Validation: frontend lint completed with 0 errors and 16 warnings; TypeScript/Vite production build passed; `git diff --check` passed. The bundle-size warning (>500 kB) remains. Browser UAT not performed.
- Working tree changes are uncommitted and unpushed on `test/accounting-coa-mutation-serialization-complete`.


## Accounting ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â baseline COA seeder (2026-12-14)

- Added `backend/database/seeders/ChartOfAccountsSeeder.php` and registered it in `DatabaseSeeder`.
- Baseline hierarchical COA covers ASSET, LIABILITY, EQUITY, REVENUE, EXPENSE; includes cash/bank, AR, inventory, tax, fixed assets, short-/long-term investments, shareholder/investor paid-in capital, retained earnings, declared dividends, dividend payable, and common revenue/expense accounts.
- Seeding is idempotent by `account_code`; it preserves existing row IDs but updates baseline names/classifications/parent relationships. Review custom COA rows with colliding codes before running outside test DB.
- Added `ChartOfAccountsSeederTest` for account coverage, hierarchy links, and rerun idempotency.
- Validation: PHP lint passed; COA seeder and API feature tests passed (8 tests, 30 assertions).
- Not run against local development database. Investor-level ownership/transactions and automatic journal mappings are not implemented by COA seed data; they require dedicated investor/equity subledger and accounting mapping workflows.

## Accounting ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â General Journal requirements mapping (2026-12-14)

- Added `docs/ACCOUNTING_JOURNAL_REQUIREMENTS_MAPPING.md` with JE-001..JE-015 traceability, lifecycle mapping, source-to-accounting event map, logical schema/service responsibilities, proposed API/permission surface, UI/UX mapping, blockers and test/acceptance matrix.
- Mapping is grounded in Dokumen Induk ERP v1.2, Pedoman UI/UX Frontend v1.0 and the existing CHG-ERP-010 General Journal/COA account mapping contract.
- No account pairs or financial policies are inferred. DEC-001/002/003/004/005/006/009 remain open for affected integrations.
- Status: analysis/design artifact only. Journal backend/schema/frontend, posting, reversal, GL, Trial Balance and automatic source integrations are not implemented by this documentation change.
- Next: resolve monetary/period/numbering/permission dependencies, then implement manual General Journal as a vertical slice before enabling source-event mapping one event family at a time.

## Accounting ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â separate Journal Entry and Account Posting Mapping workspaces (2026-12-14)
- Documented manual journal editor separately from automatic source-event mapping configuration in ACCOUNTING_JOURNAL_REQUIREMENTS_MAPPING.md.
- Confirmed Journal Entry frontend route is currently a placeholder; no journal or mapping backend/API/permission exists yet.
- Next implementation: manual Journal Entry vertical slice, then centralized posting/reversal, then mapping configuration and per-event integrations after policy approval.
- Documentation-only update; no runtime feature is claimed complete.

## Accounting ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â General Journal draft implementation (2026-12-14)
- Implemented initial draft-only vertical slice: journal header/lines persistence, API options/list/create, permissions, COA leaf and active validation, date/open-period validation, balanced transaction currency totals, Journal Entry frontend form/list and scoped CSS.
- Reuses existing currencies, company_profile, financial_periods, branches, users, and chart_of_accounts tables. No duplicate organization master schema introduced.
- Journal number allocation and posting are intentionally not implemented yet. Foreign-currency base conversion remains null pending approved exchange-rate direction/rounding policy; no posted GL effects are generated.
- Focused API tests and frontend build are being verified. UAT remains outstanding.

### Verification update ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â General Journal draft slice
- JournalEntryApiTest: 3 passed / 10 assertions.
- Full backend test suite: 137 passed, 17 skipped (MariaDB/MySQL-specific concurrency tests skipped by current test environment).
- Frontend `npm run build`: passed; existing bundle-size advisory remains.
- Migration preview passed; actual migration not yet applied. Browser UAT remains pending.

### CHG-ERP-029 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Account Posting Mapping configuration
- Added `account_posting_mapping_versions` and `account_posting_mapping_legs`; migration `2026_12_14_140000_create_account_posting_mapping_tables` is recorded as applied in the local development database.
- Added AccountPostingMappingVersion/Leg models, API controller, permission codes `accounting.mappings.view/manage`, routes and dedicated React page under Accounting menu.
- Supports draft version creation, active-leaf COA leg validation, activation with effective-date overlap rejection, and read-only resolver preview that fails closed when no unique active mapping matches.
- Preview is account-side configuration only. Source event payload, amount resolver, dimensions, tax policy and debit/credit treatments remain unapproved and are not guessed; mapping is not yet connected to source transactions or Journal Entry posting.
- Verification: 4 focused mapping tests passed (20 assertions); full backend suite 141 passed, 17 skipped (MariaDB/MySQL concurrency requirements); frontend production build passed; `git diff --check` passed. Browser UAT pending.

### CHG-ERP-030 ÃƒÂ¯Ã‚Â¿Ã‚Â½ Normalisasi judul workspace akuntansi
- Menu dan heading Journal Entry diseragamkan menjadi Jurnal Umum; breadcrumb mengikuti label menu.
- Account Posting Mapping diseragamkan menjadi Pemetaan Akun Jurnal pada menu dan heading; deskripsi serta nama permission diperjelas dalam Bahasa Indonesia.
- Tidak ada perubahan API, skema database, maupun lifecycle posting pada perubahan judul ini.

### CHG-ERP-031 ÃƒÂ¯Ã‚Â¿Ã‚Â½ Seeder template pemetaan akun jurnal
- Menambahkan AccountPostingMappingSeeder berisi 12 template versi pertama untuk penjualan, HPP, pembelian, penerimaan pelanggan, pembayaran supplier, material issue, hasil produksi, payroll, penyusutan mesin, setoran modal investor, deklarasi dividen, dan pembayaran dividen.
- Mapping menggunakan account_code COA sebagai referensi stabil, hanya mengambil akun aktif leaf, dan membuat minimal satu DEBIT serta satu CREDIT. Semua template dibuat DRAFT; tidak ada aktivasi otomatis.
- Seeder dipanggil setelah ChartOfAccountsSeeder dan idempotent: versi yang sudah ada serta perubahan manual tidak ditimpa saat dijalankan ulang.
- Template adalah proposal awal, bukan keputusan final perlakuan akuntansi. Formula nominal, tax applicability, mapping per item/kategori, rekening pembayaran, dimensi cabang/gudang, dan kebijakan akuntansi harus direview sebelum aktivasi.
## Accounting shared platform contract review ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â 2026-12-14

- CHG-ERP-006 reviewed the concrete idempotency middleware, outbox publisher/model, document-number service/schema/tests and FinancialPeriod model/API route composition.
- HTTP idempotency is scoped to actor + method + route, hashes the raw request body, and caches successful responses for 24 hours. Reuse for HTTP retry handling only; Accounting requires a durable DB uniqueness constraint for each source-event posting effect independent of this TTL.
- Outbox dispatch may redeliver if a process fails after dispatch but before `published_at`; consumers must be idempotent. No dead-letter/max-attempt cutoff was observed in the inspected publisher.
- DocumentNumberService requires caller-owned transaction, locks the fiscal-year/branch sequence row and supports branch-specific sequence precedence with global fallback. Reuse only after journal numbering policy is approved and sequence configured.
- FinancialPeriod model/master APIs do not establish posting lock/close concurrency. Accounting needs a shared lock/transaction boundary for period close vs journal posting and permissioned, audited close/reopen commands.
- Evidence and bounded review: `docs/changes/CHG-ERP-006-accounting-shared-platform-contract-review.md`. Documentation-only; no app code/schema/API changes and no tests/CI/UAT run.


## CHG-IDENTITY-005 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Generic authentication failure regression (2026-12-14)

| Area | Change | Evidence | Status / remaining gate |
|---|---|---|---|
| Login error disclosure | Added a regression test comparing unknown-email and wrong-password responses; both must return the same HTTP status and identical generic email error. | `AuthenticationTest::test_login_failure_does_not_disclose_whether_email_exists`; `AuthController::login` already emits the same generic validation message for credential failure. | TEST ADDED; CI pending. No production login behavior changed. |
| Security acceptance boundary | The Master ERP Appendix D.3 requires generic login failure messaging. Session listing/revocation, MFA, security-event audit, and employee-linked account requirements remain separate open gaps; D.8 policy decisions must be resolved before implementing policy-dependent controls. | Master ERP Appendix D, D.1-D.8; `docs/AUTHENTICATION.md`; current routes/migrations | Not completed; separate change scope required. |


## CHG-MD-010 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Preferred supplier concurrency verification (2026-12-14)

| Area | Change | Evidence | Status / remaining gate |
|---|---|---|---|
| Preferred supplier per product | Existing API serializes preferred-supplier create/update operations by locking the parent Product row before clearing other preferred links and saving the selected link. Existing feature tests cover sequential replacement and per-product scope. | `CommercialMasterDataController::storeSupplierProduct`; `updateSupplierProduct`; `MasterDataApiTest` | Existing implementation inspected; no runtime behavior changed. |
| Concurrent replacement | Added an independent-process MariaDB test that concurrently marks two different supplier links preferred for the same product and asserts both operations complete while exactly one link remains preferred. | `MariaDbPreferredSupplierConcurrencyTest::test_concurrent_preferred_supplier_updates_leave_exactly_one_preferred_supplier_per_product` | TEST ADDED; CI pending. |
| Scope boundary | No new CRUD, migration, schema, permission or business rule. This verifies the existing product-row mutex contract only. | PR pending | MariaDB 10.11, Laravel, frontend CI and code review remain gates. |


## Finance & Accounting integration - 2026-12-14
- Integrated the preserved COA worktree with current main in integration/accounting-coa-sync.
- Added Journal Entry draft APIs and Account Posting Mapping version/leg APIs, seeders, migrations, permissions, frontend workspaces and tests.
- Mapping templates are draft proposals. Posting lifecycle, source-document accounting integration, tax rules, dimensions and activation policy remain subject to their governing decisions and acceptance.
- Local verification: 143 Laravel tests passed / 798 assertions; 17 tests skipped because MariaDB/MySQL concurrency prerequisites were unavailable in this run. Frontend TypeScript and Vite production build passed; bundle-size warning remains.

## Stock Opname concurrency follow-up ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â CHG-ERP-032-FU-01 (2026-12-15)

- Continued from the existing main implementation; no feature-worktree code was merged and no unrelated dirty files were reverted.
- Added backend/tests/Feature/MariaDbStockOpnameConcurrencyTest.php. The test starts independent Laravel workers for Stock Opname creation and manual adjustment behind a shared barrier, then asserts the warehouse mutex yields either a post-adjustment snapshot or a rejected movement after freeze.
- Verification: PHP syntax check passed; existing StockOpnameApiTest passed (1 test / 17 assertions); frontend npm run build passed (283 modules). The MariaDB concurrency test is authored but not accepted: the local MariaDB invocation did not produce test output and was terminated after hanging. SQLite execution correctly skips this MariaDB-only test. No MariaDB 10.11 result is claimed.
- Source audit confirms freeze guards are called by Goods Receipt, Delivery Order posting, manual adjustment, Stock Transfer dispatch/receive and reservation create/release. This is static call-site evidence, not independent-process race proof for each writer.
- MariaDB snapshot-versus-adjustment concurrency test passed; remaining gates: add independent races for Goods Receipt, Delivery Order, Stock Transfer and reservation operations; duplicate-post race; audit/outbox coverage; browser E2E/UAT; DEC-001 costing approval before valuation-dependent posting; serial lifecycle policy before serial-tracked posting. Stock Opname remains acceptance PARTIAL / not production-ready.

### CHG-ERP-032-FU-01 - MariaDB concurrency verification update (2026-12-16)

- This update supersedes the earlier pending/hung execution note in this follow-up.
- Re-ran the dedicated test against isolated MariaDB database `erp_single_concurrency_test` after adding bounded, non-blocking worker-output collection (60-second worker deadline with captured stdout/stderr on timeout).
- `MariaDbStockOpnameConcurrencyTest`: **1 passed / 14 assertions**; test duration 218.69 seconds, total command duration 222.19 seconds. Both independently bootstrapped workers completed; the test confirmed the expected serialized outcome for Stock Opname snapshot creation versus manual stock adjustment.
- Initial apparent stall was database bootstrap/migration work, not a worker deadlock: `SHOW FULL PROCESSLIST` showed successive DDL statements progressing through the migration set. The dedicated test completed successfully once migrations finished.
- Verification is limited to this race scenario. Duplicate posting, other stock mutation paths, browser E2E/UAT, audit/outbox, and unresolved DEC-001 valuation policy remain open. Stock Opname acceptance remains PARTIAL and is not production-ready.

## Purchasing execution ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â CHG-PUR-002 (2026-12-16)

- Re-audited the Purchasing roadmap against `MASTER_EXECUTION_PLAN.md` and the Master ERP source: PR/approval -> RFQ/supplier invitation -> supplier quotation -> comparison/award -> PO/approval/revision -> GR/partial receipt -> purchase invoice/three-way match/dispute -> purchase return/credit note -> supplier payment/allocation -> AP reconciliation.
- Route audit confirms APIs exist for PR, RFQ, supplier quotations, quotation comparison, PO, GR, purchase invoice, matching/dispute listing. Dedicated Purchasing routes/APIs for Purchase Return and Supplier Credit Note are absent. Supplier Payment/AP open-item endpoints currently live under Accounting, not Purchasing. Dashboard, Payment Allocation and Supplier Outstanding menu routes have no dedicated Purchasing workspace dispatch.
- PR draft creation/update and UI submission for workflow exist. Workflow source adapter already locks and snapshots Purchase Request; approval synchronizes the source status. Added regression test `test_purchase_request_approval_updates_source_status_and_freezes_draft_edits` in `ApprovalWorkflowApiTest` to verify draft -> pending_approval -> approved.
- Verification: focused purchasing baseline before this test: 19 passed / 242 assertions. Updated `ApprovalWorkflowApiTest`: 8 passed / 46 assertions. No purchasing feature behavior or schema was changed in this change.
- Purchasing remains PARTIAL. Next: cover PR/RFQ/supplier quotation lifecycle and PO approval/revision with end-to-end tests; complete missing return/credit-note capabilities only after the remaining DEC-001 return-valuation details, DEC-002/003/004 and Finance posting dependencies are resolved; complete supplier payment/allocation/AP integration and menu/workspace coverage. Do not invent match tolerances, tax, base currency or valuation policy.

- Follow-up lifecycle correction: Purchase Request and Purchase Order draft-update APIs now also allow `revision_required` and `approval_invalidated` source states. Purchasing UI exposes repair/edit and re-approval actions for those states (Sales behavior remains unchanged in the shared workspace).
- Workflow `resubmit` now refreshes branch, amount and currency from adapter-backed source documents before calling the existing locked submission path; generic `document_hash` workflows retain their prior supplied snapshot values.
- Regression coverage: Purchase Request workflow now exercises request-changes -> edit source -> changed estimated total -> resubmit -> approve. `ApprovalWorkflowApiTest`: 8 passed / 56 assertions.
- Purchase Request now reads the company's configured active `base_currency_id` instead of hard-coding IDR; the UI labels the amount as company base currency and renders the returned currency code. Regression uses SGD as the configured base currency. Note: the Organization profile API currently still enforces IDR (DEC-002 is unresolved), so non-IDR base-currency operation is not end-to-end enabled; this change removes the local PR assumption but does not close DEC-002.

## Purchasing lifecycle follow-up ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â CHG-PUR-003 (2026-12-16)

- Added `RfqSupplierQuotationApiTest` to exercise the PR-approved -> RFQ draft -> RFQ issued -> supplier invitation state -> Supplier Quotation draft -> submitted flow.
- Integration coverage verifies PR item snapshotting, invitation state transition (`pending` -> `invited` -> `responded`), historical USD-to-IDR rate snapshot, line/subtotal calculations, outbox events, duplicate quotation rejection, and rejection of a supplier not invited to the RFQ.
- Guard coverage verifies RFQ creation is rejected when its source Purchase Request is not approved.
- Normalized RFQ option labels in the workspace. No outbound email transport was added; UI continues to disclose that RFQ issuance updates invitation state but does not send email.
- Test result: `RfqSupplierQuotationApiTest` 2 passed / 24 assertions. The quotation base currency is still IDR because DEC-002 and the organization-profile implementation remain IDR-constrained; no alternate base currency behavior is claimed.

- Added Purchase Order workflow regression: submit PO -> approver requests changes -> source status becomes `revision_required` -> buyer updates lines/quantity/price -> PO total is refreshed (250 -> 360) -> resubmit creates a new approval snapshot with the revised amount -> approval completes and PO becomes approved.
- `ApprovalWorkflowApiTest`: 9 passed / 70 assertions after this addition. The test covers the PO edit API and workflow source synchronization, not Goods Receipt or invoice posting.
- Final verification for CHG-PUR-003 and PO revision follow-up: focused Purchasing/approval/GR/invoice/comparison/RFQ suite passed 23 tests / 296 assertions. Full backend suite passed 172 tests / 1,091 assertions with 22 DB-specific concurrency tests skipped under the current non-MariaDB test driver. Frontend `npm run build` passed (`tsc -b` and Vite, 283 modules); `git diff --check` passed. MariaDB concurrency, browser E2E and UAT remain outstanding.

### CHG-PUR-004 ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Purchasing route integration for AP workspaces (2026-12-16)
- Confirmed supplier payment, payment allocation, AP open items/outstanding, aging, AP-to-GL reconciliation and payment reversal are already implemented under the Accounting API and AP Subledger workspace. Do not duplicate those services in Purchasing.
- Confirmed `PurchaseInvoiceApiTest::test_approved_matched_invoice_posts_one_immutable_journal_atomically` exercises invoice posting -> AP open item -> partial supplier payment allocation -> aging -> payment reversal -> AP reconciliation. `PurchaseInvoiceApiTest`: 7 passed / 112 assertions.
- Added frontend route dispatch for `/purchasing/supplier-payments`, `/purchasing/payment-allocations`, and `/purchasing/supplier-outstanding` to the existing AP Subledger workspace. Existing backend permission gates (`accounting.ap.view`, `accounting.payments.view/post/reverse`) and branch scope remain authoritative; no permission bypass or new API was added.
- Purchasing aliases open the AP Open Items tab, where the existing supplier payment and allocation form is available; payment history, aging and reconciliation remain accessible as tabs. This is a shared workspace integration, not a separate Purchasing-owned AP ledger.
- Verification: `PurchaseInvoiceApiTest` 7 passed / 112 assertions; frontend `npm run build` passed (TypeScript + Vite, 283 modules). Browser navigation/permission-combination UAT remains pending.
- Purchase Return and Supplier Credit Note remain blocked from posting implementation: the Master ERP source only states traceability and stock/financial correction according to policy; it does not specify return eligibility, quantity/serial/batch disposition, valuation reversal, tax, AP adjustment or approval rules. the remaining DEC-001 return-valuation details, DEC-003/004/009 and accounting source contracts must be resolved before posting behavior is designed.
- Added `PurchaseInvoiceApiTest::test_ap_read_and_supplier_payment_endpoints_enforce_permissions_and_branch_scope`: unauthorised AP/open-items, supplier-payment list and payment options are forbidden; after granting read permissions, foreign-branch open items are excluded from AP open-items, aging and payment list. Updated `PurchaseInvoiceApiTest`: 8 passed / 121 assertions.
- Final backend regression after AP authorization/scope coverage: `php artisan test --stop-on-failure` passed 173 tests / 1,100 assertions; 22 MariaDB/MySQL/process-based concurrency tests were skipped by environment guards. Frontend TypeScript/Vite build passed after Purchasing route dispatch. `git diff --check` passed; Git reports existing mixed line-ending warnings only. No commit created.

## Purchasing matching allocation follow-up - CHG-PUR-005 (2026-12-16)

- Added regression coverage that a Goods Receipt quantity already matched to one Purchase Invoice cannot be allocated again to a second invoice. The test verifies the rejected second match leaves PO invoiced quantity, invoice matching state, allocation rows and disputes unchanged.
- Existing split-invoice allocation coverage remains in PurchaseInvoiceApiTest::test_purchase_invoice_matches_po_and_goods_receipt_and_updates_invoiced_quantity, which allocates one invoice line across two Goods Receipt items.
- No runtime code, schema, API, permission or business rule changed; this change adds a regression test for the existing row-lock and aggregate-allocation guard.
- Verification: PurchaseInvoiceApiTest passed (9 tests / 130 assertions); full backend suite passed (174 tests / 1,109 assertions) with 22 MariaDB/MySQL/process-based concurrency tests skipped by the current test environment. Frontend production build passed (TypeScript build + Vite, 283 modules). MariaDB independent-connection race coverage and browser UAT remain separate gates.
## Purchasing AP navigation follow-up - CHG-PUR-006 (2026-12-16)

- Purchasing Supplier Payment route now opens the AP Subledger payment-history tab directly. Payment Allocation and Supplier Outstanding routes open the Open Items workspace, which contains the supplier/branch invoice allocation form and outstanding balances.
- Added an optional typed initialTab prop to the shared AP Subledger page. The requested payments tab falls back to Open Items when the user lacks accounting.payments.view; AP viewing remains guarded by accounting.ap.view.
- No backend endpoint, permission policy, posting behavior or accounting data model changed.
- Verification: frontend npm run build passed (tsc -b and Vite; 283 modules). Browser route navigation and permission-combination UAT remain pending.
## Purchasing business decisions - CHG-PUR-007 (2026-12-16)

Recorded owner decisions for the Purchasing workstream. These decisions supersede the earlier unresolved status only within the scope explicitly stated below:

- DEC-001 (revised by owner during CHG-PUR-010): FIFO is the default inventory valuation method. The Master ERP capability remains configurable per product as FIFO or Moving Weighted Average; MWA is not the company-wide default. Implement valuation through immutable stock-ledger and valuation history, with effective-dated method configuration and controlled transitions.
- DEC-002: IDR is selected as company base currency. This is a company-level decision; remaining work is to remove conflicting hard-coded assumptions and verify organization profile, FX snapshots, journals and reports end-to-end.
- DEC-003 (revised): Company PKP status is not yet determined. The system supports PPN and PPh, with tax application selected independently per document: no tax, PPN only, PPh only, or PPN + PPh. Do not default a document to a tax type or infer company PKP status. Tax codes/rates require effective dates and transaction snapshots. Statutory rates, tax applicability, input-tax recoverability, withholding treatment, tax rounding, tax-inclusive/exclusive price handling and reporting-period policy remain unapproved; validate applicable rules before enabling automatic tax calculation/posting.
- DEC-004: Purchase invoice price variance tolerance is 0%. This applies to price variance only; quantity allocation remains governed separately by PO/GR quantities and partial receipt/invoice rules. Any override requires an explicit exception/approval policy and must not be silently accepted.
- DEC-009: Approval workflow mode is hybrid (serial and parallel). Thresholds, approver role matrix, document coverage, segregation-of-duties, delegation and SLA/escalation remain unresolved; do not invent approver assignments or monetary limits.
- Purchase Return: previously used goods may be returned conditionally after inspection and special approval. Inspection outcomes, return authorization roles, serial/batch disposition, valuation reversal and supplier credit/AP/tax posting details remain to be specified against source contracts.

Implementation consequence: the selected decisions are accepted design inputs, not evidence that dependent capabilities are complete. Continue only with configurable foundations and behavior supported by verified contracts; retain blockers for unresolved operational/tax/accounting details.

### CHG-PUR-008 - Zero-tolerance price variance regression (2026-12-16)
- Added a regression case for an invoice unit price below the PO unit price. The matching result must be `exception`, retain the signed negative variance, and create an open `UNIT_PRICE_VARIANCE` dispute.
- Together with the existing above-PO variance case and exact-price successful matching coverage, this verifies the selected 0% price tolerance in both variance directions; quantity controls remain separately enforced by PO/GR allocation.
- Runtime matching logic was not changed; this adds regression coverage for the existing behavior under the owner-approved DEC-004.
- Focused verification: `PurchaseInvoiceApiTest` passed 10 tests / 135 assertions. Full backend regression passed: 175 tests / 1,114 assertions; 22 MariaDB/MySQL/process-based concurrency tests skipped by environment guards. Frontend TypeScript/Vite production build passed (283 modules). `git diff --check` passed.


## Purchasing ? CHG-PUR-010 Purchase Return & Supplier Credit Note audit (2026-12-16)

- Audit confirms Purchase Return and Supplier Credit Note have placeholder frontend page files but no dedicated backend controller/model/migration/API/permissions. App route dispatch does not mount a functional workspace for `/purchasing/returns` or `/purchasing/credit-notes`.
- Governing Master ERP source requires traceability and stock/financial correction according to policy; it defines `supplier_credit_notes` header fields only. It does not define the Purchase Return schema, inspection/disposition, quantity ceiling, MWA return valuation, AP credit allocation, tax reversal or detailed approval policy.
- Existing Stock Ledger is immutable; return posting must use compensating source-linked movements and atomic Stock Balance updates. Existing AP open items are invoice-based and supplier payment allocations do not define credit-note application.
- Status: AUDIT COMPLETE / IMPLEMENTATION BLOCKED ON BUSINESS RULES. See `docs/changes/CHG-PUR-010-purchase-return-credit-note-design.md` for the proposed boundary, exact gaps and implementation sequence. No runtime behavior changed.


## Purchasing decision revision - CHG-PUR-010 (2026-12-16)

- Owner revised DEC-001: FIFO is the default inventory valuation method. The Master ERP per-product choice of FIFO or Moving Weighted Average remains supported; MWA is no longer the company-wide default.
- Return valuation mechanics for original FIFO layers, previously issued/consumed goods, and non-traceable returned goods remain open and must be specified before stock posting implementation.

## CHG-PUR-010 Supplier Credit Note origin decision

- Owner approves two Supplier Credit Note origin paths: (1) from a posted Purchase Return, as the primary goods-return path; and (2) standalone financial correction without a Purchase Return for supported financial-only reasons (e.g. subsequent price correction, supplier discount, service/late-delivery compensation, or invoice correction without goods return).
- Return-derived Credit Notes link to the posted Purchase Return; any stock effect is owned by the Purchase Return disposition, not the Credit Note. Standalone Credit Notes require reason/evidence, link to the Purchase Invoice when invoice-related, and must not create stock movements.
- Draft Credit Notes do not affect AP. AP effects begin only after posting and explicit allocation. Posted Credit Notes are immutable and corrected through reversal/counter-document. Paid-invoice cases require supplier credit/refund handling rather than negative invoice outstanding.
- Open before implementation: multi-return/multi-invoice cardinality, allocation ordering and partial allocation, paid-invoice refund/carry-forward, approval authority/thresholds, tax/GL/journal and period-lock rules, document sequence and reversal mechanics.

## CHG-PUR-010 multi-invoice Credit Note allocation decision

- Owner approves one posted Supplier Credit Note may be allocated across multiple Purchase Invoices. Allocations are separate invoice-level records and support partial allocation.
- Backend must transactionally/concurrently enforce that aggregate active allocations never exceed the available posted Credit Note amount. Draft Credit Notes cannot be allocated and do not affect AP. Allocation history is auditable; deallocation/reversal requires a controlled explicit action.
- Still open: multiple Purchase Returns per Credit Note, multiple Credit Notes per Purchase Return, allocation priority, cross-currency/FX, paid-invoice refund and supplier credit carry-forward, journal/reversal and period-lock rules.

## CHG-PUR-010 return eligibility clarification

- Owner confirms that goods that have been partially consumed are not eligible for Purchase Return; backend eligibility validation must reject these lines before posting.
- Owner approves return of goods previously issued from the warehouse but never used and still physically intact, subject to inspection and special approval by an authorized approver other than the requester (SoD).
- Eligibility must distinguish never-issued/unused goods, previously issued but never-used/intact goods, and partially consumed goods. The first two may proceed subject to their applicable controls; partially consumed goods must be rejected. Mandatory evidence fields, approver roles, and special-approval workflow placement remain open.

## CHG-PUR-010 owner approval and technical validation (2026-12-15)

- Owner approved all 46 consolidated Purchase Return & Supplier Credit Note policy recommendations. The complete approved list is recorded in `docs/changes/CHG-PUR-010-purchase-return-credit-note-design.md` section 5.13.
- Initial repository validation confirms no dedicated Purchase Return/Supplier Credit Note migrations, models, API controllers/routes or granular permissions; both frontend pages remain placeholders.
- Reusable foundations exist: Goods Receipt source lines, immutable Stock Ledger with source/cost/idempotency fields, Stock Balance with quarantine/damaged quantities, AP invoice open items/payment allocations, versioned account posting mappings, immutable posted journals, and generic approval workflow.
- Critical gaps: no FIFO cost-layer or MWA valuation engine/per-product method configuration found; no Supplier Credit Note/AP credit balance/refund schema; no tax model/migration or working tax journal path; no explicit quarantine status dimension; no dedicated return/credit/refund permissions or reconciliation.
- Status: owner policy approval complete; initial technical validation complete; transactional implementation remains blocked until additive domain schema/services and valuation/AP/GL/tax/approval contracts are designed. No runtime code/schema/API/UI changes made in this validation step.


### CHG-PUR-010 Ã¢â‚¬â€ technical validation continuation (2026-12-16)
- Inspected Goods Receipt, Stock Ledger, Stock Balance, StockDimensionService, stock-dimension migrations, Stock Opname posting, approval tables and Purchase Invoice journal preview.
- Confirmed Goods Receipt currently posts quantity but does not snapshot unit/total cost; receipt items have no cost snapshot, and no FIFO layer/consumption-allocation service or per-product valuation-method persistence was found in the inspected repository.
- Confirmed quarantine is currently represented by `qty_quarantine`/`qty_damaged` subtraction from available stock, while stock dimensions do not encode condition. A condition dimension must reconcile these legacy columns to prevent double counting.
- Recorded required contracts for valuation layers, condition-aware dimensions, serialized return reservations, immutable posting, Supplier Credit Note/AP allocations, mapped accounting/tax and MariaDB concurrency acceptance in `docs/changes/CHG-PUR-010-purchase-return-credit-note-design.md` section 5.16.
- No runtime code, migration, API, permission, UI or database data changed in this validation continuation. No tests/build/UAT were run for this documentation update. Return valuation remains blocked until source-backed acquisition cost and FIFO consumption provenance exist.


### CHG-PUR-010 Ã¢â‚¬â€ purchase cost source mapping (2026-12-16)
- Mapped actual persisted fields across PO, Supplier Quotation, Quotation Comparison Offer, Purchase Invoice, three-way match, Goods Receipt Item and Stock Ledger.
- Confirmed quotation/comparison prices are not actual acquisition cost; PO and invoice lines do not yet provide a complete landed-cost/tax allocation snapshot; invoice creation sets tax_total to zero; Goods Receipt does not persist unit/total cost.
- Added a proposed fail-closed receipt-cost resolver contract and consolidated owner/accounting decisions still needed in CHG-PUR-010 section 5.17. No policy was silently assumed for tax capitalization, landed-cost allocation, provisional receipt valuation or FX date.
- No runtime code, migration, API, permission, UI or database data changed. No tests/build/UAT run for this documentation-only slice.


### CHG-PUR-010 ? owner approval of receipt-cost resolver (2026-12-16)

Owner approved all six receipt-cost resolver decisions recorded in design section 5.18: Goods Receipt may post quantity with pending valuation; final goods cost comes from posted and three-way-matched Purchase Invoice lines; landed costs (freight, insurance, customs, handling) use explicit documents and allocation evidence; recoverable tax is excluded and non-recoverable tax included subject to validated tax configuration; Purchase Invoice FX snapshot is authoritative with later FX differences handled separately; and later cost variances are allocated between remaining and consumed quantities only through traceable layer-consumption provenance. Missing evidence is a controlled exception, never a guessed cost. Approval closes the owner-decision gate only; implementation and technical acceptance remain outstanding.


### CHG-PUR-010 ? inventory valuation persistence foundation (2026-12-16)
- Added per-product `valuation_method` defaulting to FIFO, Goods Receipt Item pending/resolved quantity state, receipt-cost resolution snapshots, FIFO cost layer records, immutable layer movement history and Stock Ledger-to-layer consumption allocations.
- Added Eloquent models and receipt-item cost-resolution relation. Goods Receipt still posts quantity only; no cost layer is created and no historic cost is inferred.
- Focused validation: GoodsReceiptApiTest 3/52 assertions; DeliveryOrderApiTest, InventoryStockApiTest, StockTransferApiTest and StockOpnameApiTest 17/159 assertions; `git diff --check` passed.
- This is persistence foundation only. Resolver, FIFO/MWA runtime, outbound integration, DB-level immutability, condition-aware inventory, Purchase Return and AP/GL remain outstanding.

- CHG-PUR-010: Added first executable FIFO receipt-cost resolver slice for posted/matched invoice allocations; creates immutable resolution, cost layer and receipt movement atomically for supported non-serial FIFO dimensions. Focused test: 1 passed / 10 assertions. Not yet API-integrated or concurrency-validated; tax, MWA, serial and outbound consumption remain open.

- CHG-PUR-010: Added permissioned, branch-scoped, idempotent receipt-cost resolution endpoint and immutable valuation audit events. Existing `purchasing.invoices.manage` permission is reused. Permission, branch scope, resolver idempotency, and audit immutability covered by feature tests; focused Purchasing invoice/GR suite: 16 passed / 207 assertions. No automatic journal-post hook or FIFO outbound consumption yet.

### CHG-PUR-010 - delivery FIFO issue integration and test recovery (2026-12-16)
- Integrated FIFO cost-layer planning into Delivery Order posting for dimensions with resolved layers; writes base cost to Stock Ledger and immutable per-layer consumption/movement evidence.
- Transitional exception: dimensions without resolved valuation layers may still issue physical stock with null cost. Inventory valuation/COGS is therefore not complete.
- Recreated below-PO-price variance and duplicate-GR-allocation regressions. Duplicate allocation currently returns HTTP 409.
- Full backend suite after regression recovery: 173 passed / 1,039 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped by environment guards. Frontend production build passed (283 modules); `git diff --check` passed.
- Delivery tests do not seed resolved FIFO layers; resolver endpoint tests have been recreated and pass for idempotency/audit immutability, permission denial and branch scope. FIFO consumption service is tested against a resolved layer, including idempotent replay; Delivery Order API plus resolved-layer valuation is not yet proven end-to-end. MWA, serials, transfer/adjustment/opname valuation movements and MariaDB concurrency are not accepted yet.

### CHG-PUR-010 - FIFO consumption replay integrity (2026-12-16)
- Hardened FifoCostLayerConsumptionService replay handling: an existing Stock Ledger event is accepted as an idempotent replay only when the full per-layer consumption and movement evidence matches layer IDs, quantities, unit/total costs, movement direction and source references. Partial or mismatched evidence now fails closed.
- Added a regression that retries with altered quantity/cost evidence and verifies rejection; PurchaseInvoiceApiTest: 8 passed / 59 assertions.
- Full backend suite: 173 passed / 1,040 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped by environment guards. Resolved-layer Delivery Order API end-to-end coverage remains outstanding.


### CHG-PUR-010 - Delivery Order FIFO end-to-end test (2026-12-16)
- Added DeliveryOrderApiTest that seeds source-backed posted receipt/invoice valuation evidence and a resolved FIFO layer, posts a Delivery Order via API, then verifies Stock Ledger unit/total cost, layer depletion, cost consumption and immutable delivery_out movement.
- Focused DeliveryOrderApiTest: 8 passed / 70 assertions. Full backend suite: 174 passed / 1,050 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped by environment guards.
- The feature test seeds resolver output records directly; resolver endpoint is separately tested. MariaDB concurrency and MWA/serial/transfer/adjustment/opname valuation remain open.

### CHG-PUR-010 - Stock Transfer FIFO provenance audit (2026-12-16)
- Audited StockTransferController and transfer persistence/tests against the newly introduced FIFO cost layers.
- Confirmed dispatch and receipt still write quantity-only Stock Ledger events with no unit/total cost and no source-layer allocation evidence. Existing transfer tests do not exercise valued layers.
- Recorded a transfer valuation contract in CHG-PUR-010 section 5.25: immutable source-layer allocations at dispatch, in-transit provenance, child FIFO layers at destination receipt, cost-bearing ledger events, replay integrity, and MariaDB concurrency coverage.
- No runtime/schema/API/UI changes were made in this audit slice. Stock Transfer FIFO valuation remains open; Purchase Return remains gated.
### CHG-PUR-010 - FIFO Stock Transfer provenance implementation (2026-12-16)
- Added transfer cost allocation persistence, source-layer lineage on destination FIFO layers, and one-way allocation settlement guards.
- Integrated FIFO layer dispatch/receipt into StockTransferController transactions: dispatch removes source layer quantity and records transfer_out; receipt creates destination child layers at original cost/date and records transfer_in. Both Stock Ledger legs now carry resolved base unit/total cost when source valuation layers exist.
- Legacy dimensions with no resolved layers still transfer with null cost; partially resolved but insufficient layers fail closed.
- Validation: StockTransferApiTest 3/36; FIFO transfer service-level test 1/15. Full backend suite previously 174/1050 with 22 concurrency tests skipped; rerun pending after the final implementation/test change. Controller-level resolved-layer test and MariaDB concurrency remain open.- Final regression rerun after the FIFO transfer slice: full backend suite 175 passed / 1,065 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped. StockTransferApiTest 3/36; partial-layer transfer valuation service test 1/15. Controller-level valued-layer transfer and MariaDB concurrency remain explicit gaps.- Additional controller-level valued FIFO transfer test added: API create Ã¢â€ â€™ partial FIFO dispatch Ã¢â€ â€™ receipt into a different warehouse. Verifies ledger unit/total cost, source remainder, destination child provenance, allocation settlement and no duplicate evidence on same-key replays (1 passed / 26 assertions). Latest full backend suite: 176 passed / 1,091 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped.
### CHG-PUR-010 - FIFO outbound adjustment / Stock Opname cost evidence (2026-12-16)
- Generalized FIFO outbound layer consumption for source-specific Stock Ledger events.
- Manual stock adjustment out and negative Stock Opname variance now consume resolved FIFO layers atomically and persist ledger base cost plus immutable consumption/layer movement evidence. Existing Delivery Order behavior retained.
- Positive adjustments/opname variance remain quantity-only with no fabricated cost; this is an explicit valuation gap pending approved source/cost/GL policy. No-layer legacy dimensions remain transitional null-cost; partially valued insufficient layers fail closed.
- Validation: manual adjustment test 1/9; Stock Opname negative variance test 1/14; latest full suite 178 passed / 1,114 assertions, 22 concurrency tests skipped.
### CHG-PUR-010 - Inventory valuation reconciliation endpoint (2026-12-16)
- Added read-only `GET /api/v1/inventory/valuation-reconciliation`, permission-gated by `inventory.stock.view` and restricted by visible warehouse scope. Reports physical quantity, open FIFO valued quantity/value, quantity gap, and posted GR pending valuation quantity, with warehouse/product filters.
- Diagnostic only: no automatic adjustment. Does not yet reconcile GL, quarantine/damaged buckets or MWA.
- Focused test: 1 passed / 10 assertions; full regression pending.- Frontend `/inventory/stock-valuation` now renders the read-only valuation reconciliation view with warehouse/product ID filters and server pagination; gated by `inventory.stock.view`. `npm run build` passed (283 modules).
- CHG-PUR-010: product master create/update now rejects unsupported `mwa` valuation_method and accepts `fifo` only until MWA valuation balances and adjustments are implemented; covered by MasterDataApiTest.

- CHG-PUR-010 MWA scope accepted: per warehouse + product; variants/batches/locations within a warehouse share the average. Added immutable MWA movement history, locked warehouse/product balance, receipt resolution and outbound integration for Delivery Order, manual adjustment out and negative Stock Opname. Product master still rejects MWA until transfer/reconciliation/serial/opening-stock and MariaDB concurrency are covered.


- CHG-PUR-010: inbound manual stock adjustment now requires a source document reference and explicit base-currency unit cost; FIFO persists a dedicated cost layer + immutable adjustment movement, MWA updates the warehouse/product moving-average balance and records linked movement evidence. Positive Stock Opname variance valuation, MWA DO/transfer API E2E coverage, full reconciliation and MariaDB validation remain open.

- CHG-PUR-010: added MWA Delivery Order and Stock Transfer dispatch/receipt API-level tests proving ledger valuation and warehouse/product moving-average balances; SQLite tests pass, MariaDB concurrency remains unverified.
- Latest CHG-PUR-010 backend regression: 189 passed / 1,210 assertions; 22 environment-guarded MariaDB/MySQL/process-concurrency tests skipped.

- CHG-PUR-010: positive Stock Opname variance requires source-backed unit cost and posts FIFO/MWA inbound valuation; MWA warehouse/product reconciliation is now a separate paginated scope endpoint/UI table, preventing repeated aggregate values per stock dimension.

- CHG-PUR-010: serial-linked MWA receipt valuation now resolves to warehouse/product aggregate with Goods Receipt serial traceability; FIFO serial layer allocation remains pending and is fail-closed.

- CHG-PUR-010: Purchase Return first vertical slice is implemented (posted-GR sourcing, inspection/SoD, approval quantity reservation, FIFO/MWA stock valuation posting, lifecycle API and UI). Supplier Credit Note/AP/GL/refund/reversal and constrained disposition/serial cases remain incomplete.
- Latest full backend regression after CHG-PUR-010 Purchase Return slice: 196 passed / 1,283 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped.

- CHG-PUR-010: Supplier Credit Note first vertical slice implemented: configured sequential numbering, multi-return reservation, manual multi-invoice AP allocation, supplier credit balance, immutable balance movements and mapped journal posting. Foreign currency/tax, hybrid approval, refunds, applications, reversal and reconciliation remain open.
- Latest full backend regression: 198 passed / 1,317 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped. Frontend build: 285 modules.

- CHG-PUR-010 continued: API-only Supplier Credit Balance application and Supplier Refund request/approval/processing added with semantic GL mapping, locked balances, AP caps, CN-level remaining-credit cap, SoD and immutable settlement evidence. Dedicated E2E tests and UI remain outstanding.
- Regression: 198 passed / 1,317 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped; frontend build 285 modules.

- CHG-PUR-010 migration hardening: checked migration identifiers from `2026_12_16_100000` onward; shortened generated/oversized FK and index identifiers, repaired MySQL FK-supporting-index replacement order and partial-DDL recovery. MySQL migrations through `2026_12_16_190000` now apply; full backend 198 passed / 1,317 assertions, 22 concurrency tests skipped.


## Purchasing UI and Supplier Credit Settlement Ã¢â‚¬â€ CHG-PUR-011 (2026-12-16)

- Work branch: `feat/purchasing-ui-ux-credit-settlement` (created from the current local `main` working tree; all pre-existing uncommitted changes retained).
- Added a dedicated Supplier Credit Settlement UI below the Supplier Outstanding workspace, covering AP credit application and Supplier Refund request/approval/processing. The UI uses the existing API contracts and permission codes; refund source branch selection is supplied by the branch-scoped refund options endpoint.
- Added `GET /api/v1/purchasing/supplier-refunds` with pagination and branch filtering, and extended refund options to return posted Credit Notes with available credit for authorized refund users.
- Added a shared visual baseline for existing purchasing workspace forms, labels, controls, tables, focus states and mobile layout. This improves shared presentation but does not yet prove every Purchasing page meets all UI/UX acceptance criteria.
- Verification on this worktree: frontend build passed (286 modules); Purchasing-focused backend test selection passed (45 tests / 454 assertions; 2 environment-guarded concurrency tests skipped); PHP syntax checks passed; supplier-refund route list verified. `npm run lint` completed with 0 errors and 50 repository-wide warnings (warnings include pre-existing React purity/effect/dependency findings; full warning attribution is not yet audited).
- Pending after CHG-PUR-021: full Purchasing screen-by-screen audit, browser E2E, comprehensive branch-isolation tests, MariaDB concurrency, responsive/accessibility UAT and DEC-009 workflow integration. Dedicated AP credit application/refund lifecycle API tests and settlement-to-GL/AP journal reconciliation now have focused SQLite regression evidence in CHG-PUR-021; MariaDB and operational UAT acceptance remain open. Status: IN PROGRESS / NOT PRODUCTION-READY.


## Local working-tree audit Ã¢â‚¬â€ CHG-ERP-033 (2026-12-16)
- Recorded audit snapshot and current worktree evidence in `docs/changes/CHG-ERP-033-local-working-tree-audit.md`.
- Branch `feat/purchasing-ui-ux-credit-settlement` and local/remote `main` share HEAD `940074f`; working tree contains 58 tracked modified and 84 untracked paths. Provenance of earlier local edits cannot be reliably attributed from current Git history.
- Full backend SQLite suite: 199 passed / 1,327 assertions / 22 environment-guarded concurrency tests skipped. Frontend build passed (287 modules); lint 0 errors / 50 warnings; `git diff --check` no whitespace errors.
- MariaDB 10.11 migration/upgrade/concurrency, browser E2E, accessibility/responsive and business UAT remain not verified. No code/schema/database changes or Git integration performed by this audit.
- Status: AUDIT SNAPSHOT RECORDED / REMEDIATION PENDING.


## MariaDB fresh-install validation â€” CHG-ERP-034 (2026-12-16)
- Verified local MariaDB 10.4.32 and PHP process-extension availability. The configured operational database `erp_single` was inspected read-only and not used for migration/testing.
- Fresh isolated MariaDB 10.4.32 schema: all 61 migrations completed successfully. Same-timestamp migration groups executed in lexical order without a fresh-install failure.
- Concurrency suite attempt was interrupted after 708.40 seconds with exit -1 and no final summary. Do not count as passed. `pcntl` is unavailable on this Windows runtime; Linux/CI with MariaDB 10.11 remains required.
- Disposable schema and temporary test config were removed. Upgrade-path, rollback/data-preservation and concurrency acceptance remain open.
- Status: FRESH INSTALL PASS ON LOCAL VERSION / CONCURRENCY VALIDATION INCOMPLETE. See `docs/changes/CHG-ERP-034-mariadb-migration-validation.md`.


### CHG-ERP-035 - MariaDB concurrency CI test selection (2026-12-16)
- Corrected PHPUnit group tagging across all 13 MariaDb*ConcurrencyTest.php classes; dedicated group discovery now lists 22 tests including the two Chart of Account hierarchy concurrency classes.
- PHP syntax checks passed and diff check is clean. MariaDB 10.11 runtime results are still pending CI execution.
- No workflow or database changes; no commit/push.

- Historical GitHub Actions run #1595 on commit 940074f used MariaDB 10.11.20: 163 general MariaDB tests / 1,017 assertions and 7 dedicated concurrency-group tests / 35 assertions passed. This predates CHG-ERP-035; current expanded group (22 tests) remains to be executed in CI.

## Inventory valuation integrity audit - CHG-ERP-036 (2026-12-16)

- Read-only inspection confirms FIFO layer consumption/transfer provenance and MWA warehouse-product balance/movement vertical slices exist. Goods Receipt posts quantity first; invoice matching later resolves receipt costs.
- Gap: resolver-created FIFO receipt movement and MWA receipt movement do not link to the original Goods Receipt Stock Ledger event. Partial invoice allocation therefore needs an explicit reconciliation/linkage design.
- Gap: no inventory valuation-to-GL journal posting path was identified in the inspected transaction/service call paths. Accounting event timing and account mappings must be approved before implementation; do not infer them.
- Resolver currently blocks non-zero tax totals, writes zero discount/tax/landed-cost components, and leaves serial FIFO/unsupported lines pending. Reversal and historical correction acceptance remains open.
- Focused regression command passed 44 tests / 447 assertions on local SQLite in-memory. MariaDB 10.11 concurrency, complete GL reconciliation, browser E2E and business UAT remain pending.
- Detailed audit: `docs/changes/CHG-ERP-036-inventory-valuation-integrity-audit.md`. Status: AUDIT COMPLETE / IMPLEMENTATION NOT STARTED; Inventory remains PARTIAL.

## Receipt cost linkage and inventory reconciliation design - CHG-ERP-036A (2026-12-16)

- Master ERP source reopened: Version 1.0 / Draft. Relevant rules: BR-INV-004/005/006, BR-COST-001/002, BR-PUR-002, section 5.1 integration contract, section 16.2 scenario 14 and section 16.3 valuation-to-GL reconciliation. DEC-001/002/003 remain open.
- Goods Receipt may emit multiple Stock Ledger rows for one receipt item (serial/dimension units); three-way match permits partial/many-to-many invoice allocation. A single FK on receipt cost resolution is insufficient.
- Proposed many-to-many receipt valuation â†” ledger allocation design is documented but not migrated. Serial FIFO/MWA quantitative allocation and provenance semantics require Inventory/Purchasing/Finance approval.
- GL event timing, GRNI, account mappings, tax/landed-cost, price variance and reversal rules are not approved in inspected source. No journal posting implementation should start until Finance confirms them.
- No code/schema/API/permission/frontend/operational DB changed. Inventory remains PARTIAL. Detail: `docs/changes/CHG-ERP-036A-receipt-cost-linkage-design.md`.

### CHG-ERP-036A decision-status clarification
Current Master Execution Plan records high-level owner selections: FIFO default with per-product FIFO/MWA (DEC-001), IDR base currency (DEC-002), configurable per-document no tax/PPN/PPh/both (DEC-003). Detailed costing transition, FX integration, company PKP, tax code/rates, recoverability, withholding, rounding and tax period policies remain open. Inventory accounting event timing, GRNI, account mapping, price variance and reversal contract remain unapproved. Do not characterize DEC-001/002/003 as wholly undecided.

## CHG-ERP-036B â€” Serial costing policy implementation (2026-12-16)

- Owner-approved policy: MWA serial valuation is pooled by warehouse/product; serial is traceability only. FIFO serial invoice matching explicitly selects the serials covered by the invoice allocation.
- Added serial-selection persistence for three-way match allocations, backend validation, FIFO per-serial receipt cost layers, and receipt Stock Ledger provenance. Added serial selector to Purchase Invoice matching UI.
- MWA remains aggregate and does not assign aggregate movement cost to an arbitrary serial ledger row.
- Verification: PurchaseInvoiceApiTest 22 passed / 204 assertions; GoodsReceiptApiTest 3 passed / 52 assertions; frontend production build passed (287 modules). Test DB is SQLite in-memory.
- Remaining acceptance: MariaDB 10.11 fresh install/upgrade/concurrency, sequential multi-invoice serial allocations, serial lifecycle outside receipt, reconciliation, reversals, GL contract, browser E2E and business UAT. Inventory remains PARTIAL.

## CHG-ERP-036C â€” MariaDB serial costing validation (2026-12-16)

- Hardened serial allocation duplicate detection with a locking read; retained row locks on selected receipt serial links.
- Fixed two MWA test fixtures to include required stock dimensions in outbound and transfer Stock Ledger rows.
- MariaDB 10.4.32 isolated schema: 62/62 migrations Ran; target migration rollback/reapply succeeded; constraints verified; PurchaseInvoiceApiTest 22 passed / 211 assertions.
- SQLite full regression 200 passed / 1,344 assertions / 22 skipped. PHP lint passed; targeted Oxlint 0 errors / 2 warnings; diff check clean of whitespace errors.
- MariaDB 10.11, independent-connection concurrency, upgrade path, serial lifecycle, GL reconciliation and UAT remain unverified. No operational database change; no commit/push/branch change.


## CHG-PUR-012 â€” Purchase Invoice multi-item form (2026-12-16)

**Status: FRONTEND MULTI-ITEM DRAFT FORM IMPLEMENTED / P1 THREE-WAY MATCHING STILL IN PROGRESS.**

- Replaced the single product/quantity/price inputs with repeatable invoice detail rows. Each row captures product, unit, invoice quantity and unit price; users can add/remove rows (minimum one row).
- The create request now sends all rows in the existing items[] API contract. Backend validation already accepts 1â€“500 invoice items; no API/schema/migration change was required.
- Existing matching UI continues to allocate invoice lines to PO items and posted GR items, with per-invoice-line quantity totals, variance exception generation and FIFO serial selection. It still selects one compatible PO at the matching workspace level; cross-PO matching within one invoice is not yet exposed in the UI. Dispute handling remains read-only.
- Verification: npm run build PASS (TypeScript + Vite, 287 modules); targeted Oxlint 0 errors / 2 warnings (Date initializer purity and set-state-in-effect, pre-existing patterns); git diff --check PASS for the changed frontend file.
- Not verified: browser interaction/UAT, multi-PO selection UI, dispute resolution workflow, complete tolerance/exception lifecycle, AP/GL integration and MariaDB concurrency. P1 remains PARTIAL; no claim of Purchasing completion.
- Only frontend/src/features/purchasing/components/PurchaseInvoiceWorkspace.tsx changed for this slice. No backend/API/schema/operational DB change. No commit/push/branch switch.


## CHG-PUR-013 â€” Three-Way Matching multi-PO allocation (2026-12-16)

**Status: MULTI-PO MATCHING UI AND REGRESSION IMPLEMENTED / DISPUTE OVERRIDE REMAINS BLOCKED.**

- Updated Purchase Invoice matching workspace to load compatible Purchase Orders and their Goods Receipts across all pages, then select a PO independently for each allocation row. One invoice line can now be split across receipt lines from different compatible POs.
- Compatibility remains constrained by supplier, branch, currency, exchange-rate snapshot and received/partially-received PO status. PO item selection is constrained by invoice product and unit; Goods Receipt selection is constrained to the selected PO item and posted receipt.
- Existing backend match contract remains unchanged; it already accepts allocation rows with distinct PO item and GR item IDs. Added a feature regression proving one invoice line can allocate across two POs.
- DEC-004: Master Execution Plan narrative records owner-selected 0% price variance tolerance; implementation continues to create exception for any positive or negative price difference. The DEC-004 table still contains a generic 'do not invent tolerance' blocker, so that contradictory status text needs reconciliation. No new threshold was introduced.
- Dispute resolution/override is intentionally not implemented: current schema supports status/resolved_by/resolved_at and immutable event history, but no verified approval authority matrix or exception override workflow is defined. Do not auto-approve an exception or bypass AP controls.
- Verification: PurchaseInvoiceApiTest **23 passed / 218 assertions** (local SQLite in-memory); frontend TypeScript/Vite build **PASS**, 287 modules; targeted Oxlint **0 errors / 2 warnings**; git diff --check **PASS** for implementation/test files.
- Not verified: browser E2E, MariaDB concurrency, multi-PO UI manual UAT, dispute approval lifecycle and downstream AP/GL. P1 remains PARTIAL.
- No schema/migration/operational DB change. No commit/push/branch switch.

### CHG-PUR-014 â€” AP payment, GL reconciliation and reversal regression (2026-12-16)
- Added `SupplierPaymentApiTest` covering posted invoice-origin AP/GL fixture, supplier payment allocation, AP balance settlement, AP-vs-GL reconciliation, payment reversal, AP restoration, reversal journal and duplicate-reversal rejection.
- Verification: focused suite **39 passed / 329 assertions** (SQLite in-memory), including PurchaseInvoice, SupplierPayment, JournalEntry, account mapping and approval workflow tests.
- Test fixture seeds the originating invoice journal and AP Open Item directly; it does not call the Purchase Invoice `post-journal` endpoint. Full Purchasing-to-GL API E2E, partial/multiple payments, MariaDB 10.11 concurrency, bank reconciliation and UAT remain open.
- No production logic/schema/operational DB change; no commit/push/branch switch. See `docs/changes/CHG-PUR-014-ap-payment-gl-reconciliation-regression.md`.

### CHG-PUR-015 â€” Purchase Invoice actual GL posting and AP creation regression (2026-12-16)
- Added a focused feature test that creates active category inventory mapping, active AP control posting mapping, open financial period and journal sequence; creates and matches a Purchase Invoice; moves it to approved state; then calls the actual `POST /api/v1/purchasing/purchase-invoices/{id}/post-journal` endpoint.
- Verified the endpoint creates a posted `purchase_invoice` journal, debits the mapped inventory account, credits the mapped AP control account, creates the AP Open Item with matching original/outstanding amount, emits `PurchaseInvoicePosted` outbox event, and rejects duplicate posting.
- The test sets invoice status to `approved` directly; the full approval workflow is covered separately by `ApprovalWorkflowApiTest`, but this new test does not itself submit/approve through the workflow API.
- Combined verification: `php artisan test --filter='PurchaseInvoiceApiTest|SupplierPaymentApiTest|JournalEntryApiTest|ProductCategoryAccountMappingApiTest|ApprovalWorkflowApiTest'` â€” **40 passed / 342 assertions**, SQLite in-memory, exit code 0.
- Alongside CHG-PUR-014, payment allocation/reversal and AP-vs-GL reconciliation are independently exercised. These test slices do not yet form one continuous test method from invoice posting through payment/reversal.
- Remaining: integrated single-scenario invoice-post-to-payment-to-reversal, partial/multi-invoice allocations, bank reconciliation, MariaDB 10.11 concurrency, browser E2E and UAT. Foreign currency/tax/discount/landed-cost and inventory valuation-to-GL remain separately blocked/unproven.
- No production application logic, API/schema/migration or operational database changed. No branch switch, commit or push. See `docs/changes/CHG-PUR-015-purchase-invoice-gl-posting-ap-regression.md`.


## CHG-PUR-018 â€” Approval workflow integrated into Purchase Invoice-to-Bank E2E (2026-12-16)

**Status: FOCUSED SQLITE API E2E PASS / ACCEPTANCE IN PROGRESS.**

- Replaced direct approval-state mutation in the integrated Purchase Invoice posting/payment/bank test with actual approval request submit and distinct approver decision APIs.
- Published branch-scoped serial workflow with self-approval prevention; AP clerk submits, separate branch-authorized approver approves, and AP clerk resumes GL posting/payment/reconciliation.
- Focused suite: **30 passed / 328 assertions**, SQLite in-memory, exit code 0.
- Test-only change. MariaDB 10.11 fresh install/upgrade/concurrency, browser E2E, responsive/accessibility and business UAT remain open. Synthetic CSV only; FX/tax/discount/landed-cost, inventory valuation-to-GL and full reversal lifecycle remain outside scope. Purchasing/AP remains PARTIAL.
- No operational DB write, commit, push or branch switch. Detail: `docs/changes/CHG-PUR-018-purchase-invoice-approval-workflow-e2e.md`.


## CHG-PUR-019 â€” Supplier Payment reversal after closed bank reconciliation (2026-12-16)

**Status: FOCUSED SQLITE API E2E PASS / ACCEPTANCE IN PROGRESS.**

- Integrated actual Supplier Payment reversal after the December statement batch has been matched/closed, using an open next-period reversal date.
- Verified reversal journal bank debit, restored AP outstanding balance and AP-vs-GL reconciliation. Original December match and closing snapshot remain unchanged.
- Matched the reversal journal line against a synthetic January bank statement and closed the January reconciliation batch.
- Focused suite: **30 passed / 349 assertions**, SQLite in-memory. Integrated test: **1 passed / 58 assertions**.
- Test/documentation only. Same-period/uncleared payment cancellation, chargeback and live bank integration policy remain unverified. MariaDB 10.11, browser E2E and UAT remain open. Purchasing/AP remains PARTIAL.
- Detail: `docs/changes/CHG-PUR-019-supplier-payment-reversal-after-bank-close.md`.

## MariaDB Purchasing/AP/Bank regression â€” CHG-PUR-020 (2026-12-16)

- Local MariaDB server version was queried directly: **10.4.32-MariaDB**. This does not satisfy the CI MariaDB 10.11 acceptance target.
- Created isolated schema `erp_single_chgpur020_mariadb_audit`; current migration set **62/62 Ran**. The focused test runner's own database refresh also completed successfully.
- Initial focused run had 26 passes / 4 failures, all due only to string-scale differences for DECIMAL values in AP reconciliation assertions. Updated those test assertions to compare numeric values, retaining compatibility with SQLite and MariaDB.
- Final focused command: `php artisan test --filter='PurchaseInvoiceApiTest|SupplierPaymentApiTest|BankReconciliationAuditEventTest|BankReconciliationCarryForwardTest'` â€” **30 passed / 349 assertions**, MariaDB 10.4.32, exit 0.
- PHP syntax checks passed for both touched test files; `git diff --check` passed with the existing CRLF/LF warning.
- No production application logic, schema, migration, API contract or permission changed. Operational `erp_single` was not targeted. Audit schema cleanup is pending explicit approval.
- MariaDB 10.11, independent-process concurrency, populated upgrade/data preservation, browser E2E and business UAT remain open. Purchasing/AP remains PARTIAL; not production-ready.
- Detail: `docs/changes/CHG-PUR-020-mariadb-purchasing-ap-bank-regression.md`.


## Purchasing â€” Supplier Credit Settlement / CHG-PUR-021 (2026-12-16)

- **Module status:** Supplier Credit Settlement API slice SELESAI TERBATAS; Purchasing overall remains PARTIAL.
- Added backend/tests/Feature/SupplierCreditSettlementApiTest.php covering actual AP credit application and supplier refund endpoints.
- The first test run exposed an application defect: both AP credit application and refund processing attempted DecimalAmount::subtractAmounts('0', amount) to create a negative settlement movement, but the helper rejects negative subtraction. This caused HTTP 500. Corrected movement delta construction in SupplierCreditNoteController to use signed decimal strings; balance subtraction remains non-negative and guarded.
- Verification: focused test **2 passed / 27 assertions**; combined Purchasing regression **51 passed / 615 assertions**, SQLite in-memory, exit 0. PHP syntax passed. git diff --check found no whitespace errors in tracked diffs; existing line-ending warnings remain.
- Covered: AP outstanding reduction, supplier credit balance reduction, journal posting, movement ledger, over-application rejection, refund request, self-approval rejection, distinct processor, refund posting, duplicate processing rejection.
- Still open: MariaDB 10.11 and independent-process concurrency, populated upgrade, comprehensive branch isolation, browser E2E, responsive/accessibility and business UAT; live bank transfer confirmation/reconciliation.
- Detail: docs/changes/CHG-PUR-021-supplier-credit-settlement-api-regression.md.


### Revalidasi CHG-PUR-021 â€” Supplier Credit Settlement / Purchasing regression (2026-12-16)
- Run ulang regression terpilih mencakup PR, RFQ/Quotation, Comparison, GR, Purchase Invoice, Purchase Return, Supplier Payment, Approval Workflow dan Supplier Credit Settlement.
- Hasil terbaru: **52 passed / 628 assertions**, SQLite in-memory, exit code 0. Hasil 51/615 sebelumnya tetap menjadi histori; 52/628 adalah hasil validasi terbaru.
- Supplier Credit Settlement API slice **SELESAI TERBATAS**; Purchasing keseluruhan tetap **PARTIAL**. MariaDB 10.11/concurrency, populated upgrade, branch-isolation matrix, browser E2E, responsive/accessibility dan UAT belum terbukti.
- Tidak ada source code, schema, migration, database operasional, branch atau commit yang diubah pada revalidasi ini.


### Status reconciliation â€” Purchase Return draft editing (CHG-PUR-010 / 2026-12-16)
- Audit menemukan catatan historis `Purchase Return draft editing is not implemented` pada CHG-PUR-010 Â§5.36 sudah kedaluwarsa. Fitur edit draft sudah tersedia di backend (`PUT /purchase-returns/{id}`) dan UI `PurchaseReturnWorkspace.tsx`; dokumen non-draft immutable.
- Verifikasi terbaru: `php artisan test --filter=PurchaseReturnApiTest` â€” **7 passed / 92 assertions**, SQLite in-memory, exit code 0.
- Status: Purchase Return draft edit **SELESAI TERBATAS**. Purchase Return accounting/E2E acceptance tetap **PARTIAL**.
- Gap yang tetap terbuka: Stock Disposal untuk damaged/scrap, Quarantine Release, FIFO multi-cost-layer return, FIFO serial provenance, tax/GL/financial-period/audit completion dan MariaDB concurrency.


### CHG-PUR-022 â€” Purchase Return UI draft-edit action wiring (2026-12-16)
- Build awal menemukan `startEdit()` sudah tersedia tetapi tidak dipanggil oleh UI (`TS6133`), sehingga pengguna tidak memiliki tombol untuk membuka draft ke mode edit dan TypeScript build gagal.
- Menambahkan tombol **Edit** pada baris Purchase Return berstatus `draft`, menghubungkannya ke `startEdit(row.id)`, serta tombol **Batal Edit** untuk keluar dari mode edit. Label tombol submit berubah menjadi **Simpan Perubahan** ketika mengedit.
- Backend API tidak diubah. Perilaku edit tetap memakai `PUT /api/v1/purchasing/purchase-returns/{id}` dan validasi backend bahwa hanya draft yang dapat diedit.
- Verifikasi: `npm run build` â€” PASS, TypeScript + Vite, 287 modules transformed, exit code 0. `php -l PurchaseReturnController.php` â€” PASS. `php artisan test --filter=PurchaseReturnApiTest` â€” **7 passed / 92 assertions**, SQLite in-memory, exit code 0. Regression gabungan Purchasing â€” **52 passed / 628 assertions**, SQLite in-memory, exit code 0. `git diff --check` â€” exit 0; Git masih menampilkan warning line-ending CRLF/LF pada working tree.
- Status: Purchase Return draft editing UI/API **SELESAI TERBATAS**. Purchase Return accounting acceptance dan Purchasing keseluruhan tetap **PARTIAL**.
- Tidak ada migration/schema/database operasional yang diubah. Tidak ada commit/push/merge/branch switch/reset/clean/stash.

Detail implementasi dan validasi CHG-PUR-022: `docs/changes/CHG-PUR-022-purchase-return-ui-draft-edit.md`.


## Inventory & Warehouse â€” Stock Disposal API / CHG-INV-005 (2026-12-16)

- **Status:** Backend API vertical slice **SELESAI TERBATAS**; Inventory & Warehouse overall remains **PARTIAL**.
- Implemented additive Stock Disposal header/item/event schema, models, API controller/routes and granular `inventory.disposals.*` permissions.
- Lifecycle: create draft with damaged-stock reservation â†’ independent inspection with evidence â†’ requester submit â†’ separate approver â†’ separate poster â†’ immutable Stock Ledger/valuation posting; draft/submitted cancellation releases reservations.
- Posting rechecks damaged bucket and active reservations under warehouse/dimension locks, enforces Stock Opname freeze, decrements `on_hand` and `qty_damaged`, and records `stock_disposal_out`. FIFO layer consumption and MWA outbound movement evidence are written atomically. Serial stock and FIFO stock without valued layers are fail-closed.
- Verification: `StockDisposalApiTest` **4 passed / 43 assertions**; combined `StockDisposalApiTest|StockOpnameApiTest|PurchaseReturnApiTest|InventoryStockApiTest` **21 passed / 227 assertions**, SQLite in-memory. PHP syntax PASS; 9 routes registered; `git diff --check` exit 0 with existing CRLF/LF warnings.
- Not delivered: frontend workspace/browser E2E, GL journal and financial-period posting, reversal lifecycle, condition-aware stock dimension redesign, MariaDB 10.11 independent-connection concurrency/populated upgrade, accessibility and business UAT. Quarantine Release remains open.
- No operational database access/write, commit, push, merge, branch switch, reset, clean or stash. Branch `feat/purchasing-ui-ux-credit-settlement`, HEAD `940074f`.
- Detail: `docs/changes/CHG-INV-005-stock-disposal-api-workflow.md`.


## Inventory & Warehouse â€” Stock Condition Subledger Foundation / CHG-INV-006 (2026-12-16)

- **Status:** Schema/domain service foundation **SELESAI TERBATAS**; condition workflow and Inventory acceptance remain **PARTIAL**.
- Design choice: normalized `stock_condition_balances` keyed by existing `stock_dimension_id`, not a condition field in the canonical dimension key. Condition is an orthogonal state balance; existing FIFO layer identity is preserved.
- Added condition balances (`available`, `quarantine`, `damaged`), immutable source-linked condition movement table, models, StockDimension relations and `StockConditionBalanceService`.
- Migration backfills legacy `on_hand - qty_quarantine - qty_damaged`, quarantine and damaged values. It fails closed on missing stock dimensions or legacy blocked quantity exceeding on-hand. No clamping or invented quantity.
- Service locks physical balance and condition rows; condition reclassification preserves physical on-hand, rejects insufficient source quantity and syncs legacy `qty_quarantine`/`qty_damaged` mirrors.
- Verification: **41 passed / 421 assertions** for condition service, Stock Disposal, Stock Opname, Inventory Stock, Stock Transfer, Goods Receipt, Delivery Order and Purchase Return, SQLite in-memory. PHP syntax PASS.
- **Not cut over:** all inventory quantity writers still need integration and reconciliation. In particular Purchase Return, Stock Disposal, Goods Receipt, Inventory Adjustment, Delivery Order, Stock Transfer and Stock Opname must maintain condition rows atomically. Legacy availability accessor remains active. Quarantine Release must stay disabled until the writer matrix and reconciliation pass.
- MariaDB 10.11 populated upgrade/independent-connection concurrency, frontend, browser E2E and UAT remain open. No operational DB migration was run; no commit/push/branch switch/reset/clean/stash.
- Detail: `docs/changes/CHG-INV-006-stock-condition-subledger-foundation.md`.


## Inventory & Warehouse â€” Stock Condition Writer Integration / CHG-INV-007 (2026-12-16)

- **Status:** Application writer integration **SELESAI TERBATAS**; Quarantine Release and Inventory acceptance remain **PARTIAL**.
- All backend physical `on_hand` mutation paths now call `StockConditionBalanceService`: Goods Receipt, Inventory Adjustment, Delivery Order, Stock Transfer dispatch/receipt, Stock Opname positive/negative variance, Purchase Return and Stock Disposal.
- Inbound stock is assigned to available/quarantine/damaged by the source transaction; outbound stock consumes its corresponding condition. Physical `on_hand`, normalized condition quantities and transitional legacy mirrors are changed atomically.
- Source-linked immutable condition movement events are recorded for physical inbound/outbound and condition reclassification. Available outbound can enforce active reservation headroom.
- The service fails closed if `available + quarantine + damaged != on_hand` or legacy quarantine/damaged mirrors diverge.
- Verification: **43 passed / 428 assertions**, SQLite in-memory, for condition service, Stock Disposal, Stock Opname, Inventory Stock, Stock Transfer, Goods Receipt, Delivery Order and Purchase Return. PHP syntax PASS; `git diff --check` exit 0 with existing line-ending warnings.
- Availability accessor still uses legacy mirrors; do not drop legacy columns yet. Quarantine Release API/UI and reservation/inspection/approval lifecycle remain unimplemented. MariaDB 10.11 populated upgrade/independent-connection concurrency, reconciliation, browser E2E, accessibility and UAT remain open.
- No operational DB migration was executed; no commit/push/branch switch/reset/clean/stash.
- Detail: `docs/changes/CHG-INV-007-stock-condition-writer-integration.md`.


## FIFO serial issue/transfer integration tests â€” CHG-ERP-036D (2026-12-17)

- Added API-level Delivery Order coverage for consuming an explicitly reserved serial's resolved FIFO layer. Assertions cover the posted issue ledger cost, immutable layer consumption/movement, layer depletion, reservation fulfillment, zero on-hand and serial location clearing.
- Added API-level Stock Transfer coverage for a valued FIFO serial across dispatch/in-transit/receipt. Assertions cover transfer-out and transfer-in cost, source-layer depletion, in-transit allocation provenance, destination child-layer linkage/cost, and serial location transition.
- Test fixtures include the receipt resolution and immutable receipt ledger/movement provenance. No production application logic, schema, migration, API, permission or frontend behavior changed; the FIFO serial Purchase Return guard remains fail-closed.
- Verification: focused SQLite **3 passed / 51 assertions**; focused local MariaDB **10.4.32: 3 passed / 51 assertions**, exit 0; full SQLite backend suite **220 passed / 1,596 assertions**, exit 0; PHP syntax checks passed. MariaDB 10.11 and independent-process concurrency remain unverified because local Windows PHP has no `pcntl` and WSL has no installed Linux distribution.
- Browser E2E, serial FIFO Purchase Return, reversal/correction, inventory-to-GL reconciliation and UAT remain open. Inventory & Warehouse remains PARTIAL.
- Detail: `docs/changes/CHG-ERP-036D-fifo-serial-issue-transfer-e2e.md`.


## FIFO serial Purchase Return allocation ? CHG-ERP-037A (2026-12-17)

- **Status:** Serial allocation API/schema/UI **SELESAI TERBATAS**; end-to-end FIFO serial Purchase Return remains **PARTIAL and not postable**.
- Added `purchase_return_item_serials` as a child allocation relation from Purchase Return item to the exact Goods Receipt serial link. Existing aggregate item quantity and existing Purchase Return behavior are retained.
- FIFO serial products require a whole-number return quantity and the same count of selected receipt serial links. Validation confirms the serial belongs to the selected receipt line/product and remains in its original Goods Receipt stock dimension and warehouse.
- Approval repeats location and duplicate-allocation validation while locking source line, receipt serial link, serial and dimension. Draft editing replaces allocation children transactionally.
- UI exposes eligible receipt serials, indicates serials that have moved, and restores selections for draft edit.
- Existing FIFO serial `post()` guard intentionally remains. This slice does not quarantine, decrement on-hand, consume the original FIFO layer, dispatch to supplier, or post GL/AP. Those are later acceptance steps.
- Verification: `PurchaseReturnApiTest` **9 passed / 104 assertions**, SQLite in-memory; frontend `npm run build` PASS (287 modules); PHP syntax PASS. Migration exercised under `RefreshDatabase`; no operational database migration executed.
- MariaDB independent-connection concurrency, browser E2E, quarantine/dispatch integration, FIFO layer consumption, credit-note/accounting reconciliation and UAT remain open.
- Detail: `docs/changes/CHG-ERP-037A-fifo-serial-purchase-return-allocation.md`.


## FIFO serial Purchase Return quarantine ? CHG-ERP-037B (2026-12-17)

- **Status:** Approval-time quarantine transition **SELESAI TERBATAS**; full FIFO serial Purchase Return remains **PARTIAL / not postable**.
- During approval, each selected serial unit is moved from the `available` to `quarantine` condition bucket using `StockConditionBalanceService::reclassify`, with immutable movement provenance to Purchase Return, item, serial and Goods Receipt serial link.
- Revalidation and locking cover the original receipt dimension, serial identity, Stock Opname freeze and serial Stock Balance. Approval fails if the unit is missing, reserved, already quarantined/damaged, or not available.
- Quarantine does not change physical on-hand, serial current dimension, Stock Ledger or FIFO cost layers. Existing availability calculations exclude quarantine and damaged quantities, preventing ordinary reservation and transfer dispatch of the quarantined unit.
- No `serial_numbers.status` transition was added because that nullable field has no established lifecycle contract. No quarantine release path was added.
- FIFO serial `post()` remains guarded. Supplier Return Dispatch, outbound Stock Ledger and original FIFO layer consumption belong to CHG-ERP-037C.
- Verification: `PurchaseReturnApiTest` **10 passed / 120 assertions**, SQLite in-memory; combined Purchase Return/Stock Transfer/Delivery Order/Stock Condition regression **31 passed / 305 assertions**; full backend SQLite suite **223 passed / 1,624 assertions, 22 MariaDB/MySQL concurrency skips**. PHP syntax and `git diff --check` PASS. MariaDB independent-connection concurrency, browser E2E, supplier dispatch, FIFO layer consumption, accounting reconciliation and UAT remain open.
- Detail: `docs/changes/CHG-ERP-037B-fifo-serial-purchase-return-quarantine.md`.

## FIFO serial Supplier Return Dispatch - CHG-ERP-037C (2026-12-17)

- **Status:** Backend dispatch vertical slice **SELESAI TERBATAS**; complete workflow remains **PARTIAL**.
- Added a dedicated supplier-return dispatch header and serial detail schema, unique dispatch-per-return and allocation/ledger links, `purchasing.returns.dispatch`, and idempotent dispatch endpoint.
- Dispatch is atomic and full-allocation only. It validates original Goods Receipt serial dimension, quarantine, zero reservation, one-unit physical balance and exact original FIFO layer; then appends outbound Stock Ledger, consumes the original layer, decreases quarantine/on-hand, clears serial current dimension, and preserves dispatch evidence.
- Purchase Return remains approved. Supplier Credit Note/AP/GL are independent. Existing serial `post()` guard remains fail-closed.
- Verification: `PurchaseReturnApiTest` **11 passed / 135 assertions**, SQLite; syntax checks passed. MariaDB independent-connection concurrency, frontend dispatch UI, browser E2E, reversal/reconciliation, credit-note integration and UAT remain open.
- Detail: `docs/changes/CHG-ERP-037C-fifo-serial-supplier-return-dispatch.md`.
## Supplier Return Dispatch regression - CHG-ERP-037D (2026-12-17)

- **Status:** Dispatch atomicity regression **SELESAI TERBATAS**; overall serial Purchase Return remains **PARTIAL / not production-ready**.
- Added two-serial regression where one original FIFO layer becomes unavailable after approval. Dispatch fails closed with no header/outbound ledger; both serials remain quarantined at their original dimensions and no valid layer is consumed.
- Verification: `PurchaseReturnApiTest` **12 passed / 152 assertions**; combined Purchase Return/Stock Transfer/Delivery Order/Stock Condition regression **33 passed / 337 assertions**, SQLite in-memory. Full backend SQLite suite **225 passed / 1,655 assertions; 22 skipped**, exit code 0. MariaDB concurrency, UI/E2E, reversal, accounting integration and UAT remain open.
- Receipt-to-dispatch production lineage is not yet proven by this test fixture because serial FIFO layers are seeded directly. Build a full receipt-cost-resolution fixture before claiming this coverage.
- Detail: `docs/changes/CHG-ERP-037D-supplier-return-dispatch-regression.md`.
## Supplier Return Dispatch FIFO provenance guard - CHG-ERP-037E (2026-12-17)

- **Status:** Receipt-ledger provenance validation **SELESAI TERBATAS**; full receipt-to-dispatch workflow remains **PARTIAL**.
- Dispatch now locks and validates exactly one receipt cost-layer movement and its immutable Goods Receipt Stock Ledger source. Receipt ID, receipt line, serial stock dimension, warehouse and product must all match.
- Dispatch tests seed Goods Receipt ledger and receipt movement evidence and retain the two-serial atomicity regression.
- Verification: `PurchaseReturnApiTest` **12 passed / 152 assertions**, SQLite in-memory.
- Limitation: fixture seeds receipt evidence directly; it does not yet create the FIFO serial layer through actual Purchase Invoice matching and `ReceiptCostResolver`. MariaDB concurrency, UI/E2E, reversal, accounting integration and UAT remain open.
- Detail: `docs/changes/CHG-ERP-037E-supplier-return-dispatch-fifo-provenance.md`.
## FIFO serial Supplier Return Dispatch - CHG-ERP-037F (2026-12-17)

- **Status:** Receipt-cost-resolution-to-dispatch integration fixture **SELESAI TERBATAS**; complete workflow remains **PARTIAL / not production-ready**.
- Replaced direct FIFO layer seeding in both dispatch regressions with actual Purchase Invoice three-way matching using explicit serial IDs, followed by posted invoice ReceiptCostResolver::resolvePostedInvoice() execution.
- Positive dispatch now asserts resolver-created cost layer provenance and unit cost; atomicity regression uses two resolver-created serial layers.
- Verification: PurchaseReturnApiTest **12 passed / 156 assertions**; combined regression **33 passed / 344 assertions**; full backend SQLite suite **225 passed / 1,663 assertions; 22 MariaDB/MySQL concurrency skips**, exit 0.
- MariaDB concurrency, frontend UI/E2E, reversal/correction, accounting credit-note integration and UAT remain open.
- Detail: docs/changes/CHG-ERP-037F-invoice-resolution-to-supplier-return-dispatch.md.

## CHG-PUR-023 - Purchasing integrated regression checkpoint (2026-12-17)
- Focused Purchasing/AP/Bank/Approval regression: **57 passed / 669 assertions**, SQLite in-memory, exit 0.
- Frontend production build PASS (287 modules); Oxlint **0 errors / 50 warnings**.
- Coverage includes PR approval, RFQ/quotation, comparison, invoice matching/approval/posting, Purchase Return/serial dispatch, credit settlement, payment/reversal and bank reconciliation. This is a grouped regression checkpoint, not one continuous PR-to-bank scenario.
- CHG-ERP-037G MariaDB run remains incomplete: isolated validation schema migration stalled during PHPUnit `RefreshDatabase`; identified test process stopped. Operational `erp_single` was not targeted.
- MariaDB 10.11/concurrency, full browser E2E, responsive/accessibility and UAT remain open. Purchasing remains PARTIAL.
- Detail: `docs/changes/CHG-PUR-023-purchasing-integrated-regression-checkpoint.md`.