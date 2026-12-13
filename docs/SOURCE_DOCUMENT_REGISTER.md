# Source Document Register — ERP Single Company

**Review date:** 2026-12-14  
**Repository:** `purwajibagas-netizen/erp`  
**Active work branch:** `rebuild/erp-end-to-end`  
**Purpose:** identify authoritative source documents, record their stated versions, and prevent implementation agents from treating filenames or historical notes as approval evidence.

## 1. Governing documents

| Document | Received filename | Version/date stated inside document | Status stated inside document | Authority |
|---|---|---|---|---|
| Master ERP specification and integration diagrams | `Dokumen_Induk_ERP_Single_Company_Lengkap_dengan_Diagram_Integrasi_v1_2.docx` | Title page: Version 1.0; 11 December 2026 | Draft specification for business and technical validation | Business scope, process, field/data model baseline, API, permissions, workflows, integrations, acceptance and implementation dependencies |
| Frontend UI/UX Guide | `Pedoman_Design_UI_UX_Frontend_ERP_Single_Company_v1_0.docx` | Title page: Version 1.0; 11 December 2026 | Recommendation baseline; not proof of implementation, test or production readiness | Frontend interaction, page patterns, responsive behavior, accessibility and UI acceptance |

## 2. Unresolved source metadata

### Master ERP specification version mismatch

- The received filename contains `v1_2`.
- The internal title page states Version 1.0 and Draft status.
- These are conflicting version indicators. This review does not infer that the document is approved as v1.2.
- **Required owner action:** confirm whether the internal version should be revised to 1.2, whether the filename is incorrect, or whether a separate approved v1.2 source exists.
- Until resolved, cite it as “Master ERP specification — internal title-page Version 1.0 (received filename v1_2), Draft”.

### Scope count is not implementation evidence

The Master ERP document states that the 190-table count is inherited baseline scope, not proof that all tables have passed implementation validation. It also states that the schema is not final executable SQL or production-ready until migrations are created, run and tested.

### UI/UX guide boundary

The UI/UX Guide explicitly states that the Master ERP specification remains authoritative for business process, fields, statuses, roles, permissions, API contracts, database and transaction rules. If UI/UX and business specification conflict, stop the conflicting implementation and request a decision. The guide is not proof that any frontend page is complete.

## 3. Repository availability

The two Word documents were available as conversation uploads during the 2026-12-14 documentation review. Their binary contents have **not** been committed to this repository in this change. A fresh clone therefore cannot retrieve the source documents from Git.

Do not claim that the repository is self-contained until owner-approved source files are added. When adding them:
1. Obtain owner confirmation of the Master ERP version mismatch.
2. Preserve the original approved file; do not silently overwrite it.
3. Store under `docs/source/` with a controlled filename.
4. Record SHA-256, approved version, approval date and owner in this register.
5. Update governing links in `ERP_REBUILD_BASELINE.md`, `MASTER_EXECUTION_PLAN.md` and `WORKING_RULES.md`.

## 4. Conflict and decision rules

1. Master ERP specification governs business requirements and transaction semantics.
2. UI/UX Guide governs frontend presentation and interaction only.
3. Repository source, migrations, tests and CI are evidence of implementation, not authority to rewrite requirements.
4. A filename, changelog entry, menu item, route, test source or historical CI run is not proof of current acceptance.
5. When source documents conflict or are incomplete, record the exact conflict and obtain an owner decision. Do not silently reconcile or invent a business rule.
6. Unresolved business decisions DEC-001 through DEC-010 remain blockers wherever the relevant capability depends on them.

## 5. Change control

- Every new change must use a unique Change ID.
- A Change ID identifies one change record and must never be reused for another title.
- Historical ID corrections are recorded in `CHANGELOG.md`; retired IDs must not be reassigned.
- Registry status may be promoted only with evidence tied to a commit and the relevant test/acceptance result.
- Historical CI success must not be represented as verification of a later commit.
