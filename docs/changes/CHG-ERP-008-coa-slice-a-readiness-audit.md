# CHG-ERP-008 — Chart of Accounts Slice A Repository Readiness Audit

- Date: 2026-12-14
- Status: BOUNDED SOURCE REVIEW — implementation not started
- Baseline: `main` at review time
- Related: CHG-ERP-004, CHG-ERP-005, CHG-ERP-006, CHG-ERP-007
- Objective: verify repository conventions and prerequisites for the first Accounting Core slice (Chart of Accounts).

## 1. Executive result

**COA Slice A is not ready for application implementation.** The repository has reusable organization, currency, identity/permission and master-data CRUD patterns, but the inspected `main` tree does not contain a COA/account model, accounting migration, accounting API controller/route, or accounting permission codes.

The remaining blockers are not merely technical:
- COA taxonomy, code format, hierarchy and control-account policy are not approved.
- DEC-002 base currency remains unresolved.
- Accounting audit requirements and permission names need an approved design.
- Account classification/reporting requirements for GL, P&L, Balance Sheet and Cash Flow need confirmation.

This review therefore records the exact reuse patterns and the minimum decisions required. It does not create an account schema or seed speculative account codes.

## 2. Verified repository conventions

### 2.1 Company and branch context

Inspected:
- `backend/app/Models/CompanyProfile.php`
- `backend/app/Models/Branch.php`
- `backend/app/Models/User.php`
- `backend/database/migrations/2026_12_11_080000_create_core_organization_tables.php`
- `backend/database/migrations/2026_12_11_090000_create_identity_authorization_tables.php`

Observed:
- Company profile is a singleton row (`singleton_key = 1`) and references optional `base_currency_id`.
- Branch codes are company-wide unique; warehouses are branch-scoped.
- User access is represented through `user_branch` and `user_warehouse`.
- `User::isSuperAdmin()`, `hasPermission()`, `canAccessBranch()` and `canAccessWarehouse()` provide existing authorization primitives.
- No COA-specific company/branch scope or account-dimension convention was found in the inspected files.

Design implication:
- Do not automatically make COA branch-specific. The company-wide versus branch-specific account policy must be explicit; operational branch reporting can be a journal-line dimension if approved.
- Do not treat frontend branch selection as authorization. Any branch/dimension access on journal operations must be checked server-side.

### 2.2 Permission and role conventions

Inspected:
- `backend/app/Models/Permission.php`
- `backend/app/Models/Role.php`
- `backend/database/migrations/2026_12_11_090000_create_identity_authorization_tables.php`
- `backend/database/seeders/IdentityPermissionSeeder.php`
- `backend/app/Http/Controllers/Api/V1/RoleController.php`

Observed:
- Permission codes are unique strings (maximum 120 characters in migration); permission records contain name and module.
- Role-permission is many-to-many with timestamps.
- Seeder uses `Permission::updateOrCreate(['code' => ...])`.
- API controllers authorize through `Gate::authorize('<permission-code>')`.
- Super-admin bypass is implemented in the User permission method.
- Current permission seeder includes organization financial-period/currency/exchange-rate/document-sequence permissions but no Accounting, COA, journal, posting, reversal or GL/TB permissions.

Design implication:
- Add Accounting permission codes through the existing seeder convention only after the permission matrix is approved.
- Separate view/manage/draft/post/reverse/period-close/reopen capabilities; do not collapse all financial operations into a generic manage permission.
- Exact names and role assignments remain an approval item, not inferred here.

### 2.3 Master-data CRUD and API conventions

Inspected:
- `backend/app/Http/Controllers/Api/V1/CurrencyController.php`
- `backend/app/Http/Controllers/Api/V1/MasterDataController.php`
- `backend/app/Http/Controllers/Api/V1/BranchController.php`
- `backend/app/Http/Controllers/Api/V1/CompanyProfileController.php`
- `backend/routes/api.php`
- `backend/tests/Feature/MasterDataApiTest.php`
- `backend/tests/Feature/CoreOrganizationSchemaTest.php`

Observed:
- Controllers use Form Request-style inline `$request->validate()`, `Gate::authorize()`, Eloquent models and Laravel response envelopes with `success`, `data`, and `meta.timestamp`.
- Paginated list responses use `paginate()`; some endpoints return a pagination object and others return items plus explicit pagination metadata.
- Unique codes are validated at request level and should also be protected by database unique constraints.
- Update endpoints use `Rule::unique(...)->ignore($model->id)`.
- Existing master data generally uses `is_active` flags rather than hard deletion.
- Route group is authenticated by Sanctum and uses API v1 prefix.
- Feature tests use `RefreshDatabase`, `actingAs(..., 'web')`, HTTP JSON requests, status assertions and database assertions.

Design implication:
- COA endpoints should follow the existing API v1 envelope, pagination and Gate conventions, but add database constraints as the final integrity boundary.
- Historical account references must remain stable. Deactivation is preferable to destructive deletion once an account is referenced by a journal.
- Account hierarchy requires cycle prevention beyond the simple self-parent check currently used by product categories; ancestor/descendant validation and concurrency behavior must be specified.

### 2.4 Financial period and numbering foundations

Inspected:
- `backend/app/Http/Controllers/Api/V1/FinancialYearController.php`
- `backend/app/Models/FinancialPeriod.php`
- `backend/app/Services/DocumentNumberService.php` (reviewed in CHG-ERP-006)
- Relevant financial year/period and document sequence migrations.

Observed:
- Financial year insertion uses a persistent mutex row to serialize overlapping date-range writes.
- Period insertion locks the parent financial-year row before checking overlap.
- Existing period master APIs create years/periods but do not implement Accounting posting/close controls.
- DocumentNumberService requires a caller-owned transaction and uses sequence row locking.

Design implication:
- COA CRUD is independent of period-close policy, but journal posting is not.
- Do not reuse period master CRUD as a posting guard.
- Journal numbering reuse remains conditional on approved numbering policy and configured sequence.

### 2.5 Audit evidence

Inspected the repository tree for Accounting and audit-related model/migration/controller artifacts and inspected the stock-ledger immutability pattern.

Observed:
- `StockLedger` blocks model updates and deletes and directs corrections to reversal/adjustment movements.
- No dedicated general-purpose accounting audit model/service or Accounting-specific audit implementation was identified in the inspected tree.
- This bounded search is not proof that no audit logging exists in framework hooks, infrastructure or external sinks.

Design implication:
- Before journal implementation, identify whether an existing audit facility can satisfy actor/action/entity/reason/correlation requirements. If not, design the accounting audit record explicitly.
- Do not assume the immutable StockLedger model pattern is sufficient for journal audit, permissions or source-effect traceability.

## 3. COA implementation readiness matrix

| Concern | Existing foundation | Readiness |
|---|---|---|
| Company identity | Singleton CompanyProfile | Reusable; account ownership/scope policy still needed |
| Branch access | User branch/warehouse pivots and access helpers | Reusable; COA branch dimension policy unresolved |
| Permission framework | Permission, Role, Gate, seeder | Reusable; Accounting permission matrix absent |
| API CRUD convention | Currency/MasterData/Branch controllers | Reusable |
| Code uniqueness | Request validation + unique indexes in master data | Reusable pattern; COA uniqueness scope not decided |
| Hierarchy | ProductCategory parent/children relation | Partial pattern only; full cycle prevention needed |
| Soft deactivation | `is_active` in master data | Reusable concept; historical account constraints needed |
| Audit | StockLedger model immutability | Insufficient evidence for accounting audit requirements |
| Currency | CompanyProfile optional base currency + Currency | Base currency not selected; DEC-002 open |
| Period control | FinancialYear/FinancialPeriod master | Not a posting guard |
| Numbering | DocumentNumberService | Reusable after journal numbering approval |
| COA schema/API/permissions | No matching Accounting artifacts found in inspected tree | Absent |

## 4. Required decisions before Slice A coding

1. COA account taxonomy: account type/classification and normal balance.
2. Account code format, uniqueness scope, length and whether codes may be changed after use.
3. Hierarchy policy: whether parent/group accounts may post; allowed depth; cycle prevention.
4. Control-account designation and restrictions (AP, AR, inventory, cash/bank, tax etc.) — categories only; no account mapping is inferred.
5. Company-wide versus branch-specific account scope.
6. Account activation/deactivation and historical reference behavior.
7. Reporting classification needed for GL, Trial Balance, P&L, Balance Sheet and Cash Flow.
8. Permission matrix and audit fields/actions.
9. DEC-002 base currency remains a blocker for monetary journal implementation, but does not necessarily block non-monetary COA master CRUD if its scope is explicitly limited.

## 5. Proposed bounded Slice A deliverables after approval

- COA migration(s) with database-enforced code uniqueness and foreign-key/hierarchy integrity.
- Account model and parent/children relations.
- Service-level validation for parent cycles and posting eligibility.
- Read/create/update/deactivate API operations with server-side permission checks.
- Permission seeder additions with distinct COA view/manage capabilities.
- Feature tests for authorization, duplicate codes, hierarchy cycles, parent posting restrictions, deactivation with historical references, and company/branch scope.
- MariaDB verification for unique/hierarchy concurrency behavior where applicable.

No production account codes or default chart will be seeded until taxonomy is approved. No journal or monetary behavior is part of this slice.

## 6. Verification boundary

This report is a bounded source review based on the named files and repository tree at review time. No application code, schema, migration, API, permission, frontend or configuration was changed. No tests, CI, migrations, browser UAT or production checks were run for this documentation change. The review is not a complete audit of all runtime hooks or external audit infrastructure.
