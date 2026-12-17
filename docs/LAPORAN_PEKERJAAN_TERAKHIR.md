# Laporan Pekerjaan Terakhir — ERP Single Company

**Tanggal snapshot:** 2026-12-16  
**Basis:** pemeriksaan working tree lokal, `docs/MASTER_EXECUTION_PLAN.md`, `docs/DEVELOPMENT_REGISTRY.md`, `docs/ERP_ROUTE_CAPABILITY_INVENTORY.md`, catatan CHG terkait, serta pemetaan route di `frontend/src/App.tsx`.  
**Status laporan:** BASELINE AUDIT — pekerjaan belum dinyatakan selesai.

> Dokumen ini adalah baseline status pekerjaan lokal. Status hanya boleh diubah menjadi **SELESAI** setelah implementasi, pengujian, integrasi, dan acceptance untuk ruang lingkup terkait benar-benar memiliki bukti. Status menu atau keberadaan file tidak cukup sebagai bukti.

## 1. Definisi status

- **SELESAI TERBATAS**: ruang lingkup fondasi yang disebutkan sudah diimplementasikan dan memiliki bukti pengujian yang tercatat; bukan berarti seluruh modul bisnis selesai atau production-ready.
- **PARTIAL**: sebagian kode/alur tersedia, tetapi masih ada gap fungsional, integrasi, kontrol, pengujian atau acceptance.
- **BELUM**: belum ditemukan bukti implementasi operasional dan acceptance yang cukup.

## 2. Ringkasan status modul

| Modul/domain | Status snapshot | Catatan |
|---|---|---|
| Project foundation & API | SELESAI TERBATAS | Laravel 12, React 19/TypeScript/Vite, API v1, SPA auth foundation dan frontend shell tersedia. Deployment/operasional production belum diterima. |
| Core & Organization | PARTIAL | Company profile, branch, warehouse, currency, exchange rate, financial year/period tersedia. Exchange-rate/year update API dan period close/reopen belum lengkap; overlap/concurrency dan browser UAT pending. |
| Identity & Authorization | PARTIAL | Sanctum, RBAC, user/role/permission dan branch/warehouse scope tersedia. Session/deployment verification, seluruh endpoint authorization dan scope/IDOR tests belum lengkap. |
| Master Data Catalog | PARTIAL | Category, brand, unit/conversion, product, variant, barcode, batch config tersedia. Costing FIFO default dan per-product FIFO/MWA serta method transition sesuai DEC-001 belum selesai/diterima; advanced measurement dan tiered pricing belum terbukti. |
| Commercial Master Data | PARTIAL | Customer/supplier/group, supplier-product, preferred supplier, price-list header/item tersedia. Duplicate/overlap price policy belum diputuskan; browser E2E/UAT pending. |
| Shared Services & Workflow | PARTIAL | Idempotency, outbox, workflow version/routing, approval inbox dan SO/PO adapters tersedia. Adapter dokumen lain, cleanup job, department/SLA/delegation, worker operations dan email/push belum lengkap. |
| Inventory & Warehouse | PARTIAL | Stock dimensions/balance/ledger, reservation, GR/DO, transfer in-transit, batch/serial/location, reconciliation, stock opname dan valuation foundation tersedia. Costing, concurrency, audit/outbox, GL reconciliation, warehouse tasks dan UAT masih memiliki gap. |
| Sales | PARTIAL | Sales Order multi-item, draft lifecycle, approval dan Delivery Order fulfillment tersedia. Quotation, invoice, return, credit note, customer payment/allocation, AR dan order-to-cash E2E belum diterima. |
| Purchasing | PARTIAL | PR, RFQ, supplier quotation/comparison, PO, GR, purchase invoice, return, supplier credit note, AP/payment dan credit settlement memiliki implementasi bertahap. Three-way match, E2E, refund/settlement-to-GL, reversal, concurrency dan UAT belum lengkap. |
| Finance & Accounting | PARTIAL | COA, journal workspace, posting mapping, AP, supplier payment/reversal foundation dan bank reconciliation tersedia. AR, cash/bank lifecycle, period close, FX/base currency, tax posting dan end-to-end subledger-to-GL reconciliation belum diterima. |
| Document Numbering | PARTIAL | Allocator berdasarkan document type/branch/financial year dan SO/PO integration tersedia. Konsumen dokumen lain, legacy NULL-FY policy, formatting/backdating decisions, MariaDB concurrency dan konfigurasi penuh pending. |
| Tax | BELUM | Belum ada bukti cukup untuk tax master, calculation, PPN/withholding, posting, reporting dan integrasi transaksi. |
| Manufacturing | BELUM | BOM, routing, production order, WIP, material consumption, finished goods dan production costing belum terbukti tersedia. |
| Fixed Assets | BELUM | Asset register, acquisition, depreciation, transfer, disposal, revaluation dan GL lifecycle belum terbukti tersedia. |
| HR, Attendance & Payroll | BELUM | Employee, attendance, shift, leave, overtime, payroll, approval, payslip dan journal belum terbukti sebagai alur operasional. |
| Reporting & Dashboard | BELUM | KPI dan financial/operational reports yang memiliki sumber, scope, drill-down dan rekonsiliasi belum diterima. |
| Settings & Administration | PARTIAL | Organization, identity dan approval administration tersedia. Domain settings, audit log, print templates, notification providers dan konfigurasi lintas modul belum lengkap. |
| Cross-module integration & production readiness | BELUM | E2E, UAT, security review, full reconciliation, backup/restore, deployment runbook dan release approval belum terbukti. |

## 3. Rincian gap dan acceptance per modul

### 3.1 Project foundation & API — SELESAI TERBATAS

**Tersedia:** Laravel 12/PHP 8.2, React 19, TypeScript 7, Vite 8, API v1 response/request tracing foundation, frontend shell dan SPA authentication foundation.

**Gap:** konsistensi error contract dan authorization harus dinilai per endpoint; deployment domain/session, observability, backup/restore, disaster recovery dan production deployment belum diterima.

### 3.2 Core & Organization — PARTIAL

**Tersedia:** company profile, branches, warehouses, currencies, exchange rates, financial years/periods, organization workspace dan access scopes.

**Gap:** exchange-rate update API belum ada; financial-year update API belum ada; period close/reopen lifecycle belum lengkap; overlap validation memerlukan concurrency-safe acceptance MariaDB; close/reopen policy dan browser UAT pending.

### 3.3 Identity & Authorization — PARTIAL

**Tersedia:** Sanctum SPA login/logout/current identity, RBAC, users, roles, permissions, custom roles dan branch/warehouse scope assignment.

**Gap:** session refresh setelah role change, deployment cookie/CSRF/domain, per-action Gate/Policy coverage, IDOR dan branch/warehouse isolation untuk seluruh read/write endpoints serta browser UAT belum lengkap.

### 3.4 Master Data Catalog — PARTIAL

**Tersedia:** category, brand, units/conversions, products, variants, barcodes, product UOM conversion dan batch configuration.

**Gap:** DEC-001 mensyaratkan FIFO default dan FIFO/MWA per produk; costing config dan transisi metode belum diterima penuh. Advanced measurement/tiered pricing belum memiliki bukti implementasi operasional. Perlu MariaDB dan browser E2E.

### 3.5 Commercial Master Data — PARTIAL

**Tersedia:** customer/supplier, groups, supplier-product, preferred supplier dan price-list header/items.

**Gap:** kebijakan duplicate dan overlapping effective-date price list belum diputuskan; perlu validasi pemakaian price list di Sales/Purchasing, browser E2E dan UAT.

### 3.6 Shared Services & Workflow — PARTIAL

**Tersedia:** idempotency, transactional outbox foundation, workflow definition/version, routing, serial/parallel approval, reject/revision/resubmit, inbox dan SO/PO source adapters.

**Gap:** source adapter untuk dokumen lain, department/SLA/delegation policy, scheduled idempotency cleanup, outbox worker retry/monitoring dan email/push delivery belum selesai. Perlu uji stale snapshot dan perubahan sumber untuk semua tipe dokumen.

### 3.7 Inventory & Warehouse — PARTIAL

**Tersedia:** stock dimensions/balances/ledger, reservation/release, Goods Receipt, Delivery Order stock fulfillment, Stock Transfer in-transit, batch/serial/location foundation, reconciliation, Stock Opname dan FIFO/MWA valuation slices.

**Gap:**
- Stock Opname: independent-connection MariaDB race (create vs stock movement dan duplicate post), freeze guard di semua mutation path, audit/outbox, document numbering, cut-off policy dan UAT.
- FIFO: legacy dimensions tanpa valuation layer masih dapat memiliki cost null pada jalur tertentu; positive variance dan seluruh jalur issue/return/transfer harus memiliki cost evidence konsisten.
- MWA: acceptance seluruh receipt/issue/adjustment/opname/transfer, serial-linked behavior dan concurrency belum lengkap.
- Warehouse: putaway, bin/rack, picking, packing dan warehouse tasks belum operasional lengkap.
- Inventory valuation terhadap GL belum direkonsiliasi dan diterima menyeluruh.

### 3.8 Sales — PARTIAL

**Tersedia:** multi-item Sales Order, draft create/list/detail/edit, approval integration, stock reservation dan Delivery Order fulfillment/serial trace foundation.

**Gap:** quotation workflow, Sales Invoice, Sales Return, Customer Credit Note, Customer Payment, allocation, AR/outstanding, tax/revenue/COGS posting dan Sales-to-cash E2E belum diterima. Dashboard/reporting belum memiliki KPI yang direkonsiliasi.

### 3.9 Purchasing — PARTIAL

**Tersedia:** Purchase Request, RFQ, Supplier Quotation, Quotation Comparison, Purchase Order, Goods Receipt, Purchase Invoice, Purchase Return, Supplier Credit Note, AP open items, Supplier Payment/allocation foundation, Supplier Credit Balance application dan Supplier Refund flow.

**Gap:** PR-to-PO E2E; three-way match dan tolerance/exception; return disposition/serial; supplier credit foreign currency/tax/approval; settlement/refund-to-AP/GL reconciliation; reversal; branch isolation; MariaDB concurrency; browser E2E/accessibility/responsive UAT.

### 3.10 Finance & Accounting — PARTIAL

**Tersedia:** COA hierarchy, Journal Entry workspace, Account Posting Mapping, AP subledger, supplier payment/reversal foundation, bank statement import/lines dan Bank Reconciliation.

**Gap:** journal draft/validate/post/reverse acceptance; journal numbering; base currency/FX (DEC-002); period close control; AR subledger; AP-to-supplier-to-GL reconciliation; cash/bank lifecycle; bank matching/adjustment/reopen/carry-forward UAT; tax posting; inventory valuation-to-GL; concurrency.

### 3.11 Document Numbering — PARTIAL

**Tersedia:** sequence allocator scoped by document type, branch/global fallback dan financial year, date-based FY resolution, transactional row locking, SO/PO final number integration dan Organization configuration UI/API.

**Gap:** semua konsumen dokumen belum terintegrasi; legacy NULL-FY cleanup/rollout; FY label separator dan closed-FY backdating policy; MariaDB 10.11 concurrency; dedicated placeholder page bukan bukti UI konfigurasi aktif.

### 3.12 Tax — BELUM

Belum ada bukti memadai untuk tax code/master lifecycle, PPN keluaran/masukan, withholding, calculation/rounding, tax posting, reporting dan integrasi Sales/Purchase Invoice/Credit Note. Aturan wajib ditetapkan berdasarkan keputusan bisnis dan regulasi yang berlaku.

### 3.13 Manufacturing — BELUM

Belum ada bukti memadai untuk BOM, routing/work center, production order, material issue/consumption, WIP, finished goods receipt, production costing dan integrasi Inventory/GL.

### 3.14 Fixed Assets — BELUM

Belum ada bukti memadai untuk asset register, acquisition/capitalization, depreciation policy/schedule/posting, transfer, disposal, revaluation dan reconciliation. DEC-005 perlu diselesaikan.

### 3.15 HR, Attendance & Payroll — BELUM

Belum ada bukti memadai untuk employee master, employment, attendance/clock, shift, leave, overtime, payroll calculation/approval, payslip dan payroll journal. DEC-006/007 dan regulasi Indonesia harus ditinjau.

### 3.16 Reporting & Dashboard — BELUM

Dashboard shell/quick links tidak sama dengan laporan operasional. Belum ada acceptance KPI Sales/Purchasing/Inventory, P&L, Balance Sheet, Cash Flow, AR/AP aging, inventory-to-GL, drill-down, permission dan branch scope yang direkonsiliasi.

### 3.17 Settings & Administration — PARTIAL

**Tersedia:** company profile, branches, currencies, warehouses, users, roles, permissions dan approval workflow configuration.

**Gap:** inventory/accounting/tax/payment/attendance/HR/payroll settings, notification provider/preferences/history, print templates, audit log dan effective-dated configuration belum dipetakan/diterima penuh.

### 3.18 Cross-module integration & production readiness — BELUM

Belum ada acceptance E2E seluruh proses, security review, UAT, MariaDB target verification lengkap, backup/restore test, deployment/rollback runbook dan release approval.

## 4. Kondisi frontend dan route

`frontend/src/App.tsx` memetakan sejumlah route ke workspace aktif: Master Data, Commercial Master Data, Organization, Identity, Sales, Purchasing, Inventory, Approval dan sebagian Accounting.

Tetap terdapat banyak menu yang jatuh ke generic `MenuPage`. Workspace dispatch tidak otomatis berarti seluruh capability pada route tersebut selesai. Inventaris `docs/ERP_ROUTE_CAPABILITY_INVENTORY.md` adalah snapshot terdahulu (196 menu leaf, 45 workspace dispatch, 151 fallback pada saat snapshot dibuat); angka ini tidak boleh diperlakukan sebagai hasil hitung terkini tanpa regenerasi.

Acceptance frontend untuk setiap fitur: page/tab mapping benar; API contract; permission dan scope; loading/empty/no-results/error/success/validation/read-only/duplicate-submit; search/filter/server pagination; detail status/history; create/edit/post/cancel lifecycle; responsive/accessibility; browser E2E/UAT.

## 5. Bukti pengujian yang tersedia

| Pemeriksaan | Hasil tercatat | Batasan |
|---|---|---|
| Backend full suite | 199 passed, 1,327 assertions, 22 skipped | Menggunakan SQLite in-memory; skipped termasuk concurrency yang memerlukan environment MariaDB/MySQL/proses. |
| Frontend production build | PASS, 287 modules transformed | Build bukan bukti business E2E. |
| Frontend lint | 0 errors, 50 warnings | Warning belum seluruhnya diatribusikan ke perubahan lokal. |
| `git diff --check` | PASS | Ada warning normalisasi CRLF/LF. |
| Fresh migration lokal | 61 migrations PASS pada MariaDB 10.4.32 | Bukan MariaDB 10.11; bukan upgrade-path acceptance. |
| MariaDB concurrency lokal | INCOMPLETE / ABORTED | Batch berhenti tanpa final PHPUnit summary; tidak boleh dihitung lulus. |
| Historical GitHub CI | Commit `940074f`, MariaDB 10.11.20: general 163 passed/1,017 assertions; dedicated group 7 passed/35 assertions | CI historis sebelum perubahan lokal CHG-ERP-035; bukan verifikasi current working tree. |
| CHG-ERP-035 group discovery | 22 test terdeteksi | Belum ada hasil CI untuk seluruh 22 test. |
| Browser E2E, accessibility/responsive UAT, business UAT | NOT RUN | Acceptance pending. |

## 6. Kondisi Git/local

- Branch terakhir terverifikasi: `feat/purchasing-ui-ux-credit-settlement`.
- HEAD terakhir terverifikasi: `940074f`.
- Local `main` dan `origin/main` pada snapshot audit sebelumnya sama-sama `940074f`.
- Working tree snapshot terakhir yang tercatat: 68 tracked modified dan 86 untracked.
- Tidak ada commit/push/merge yang dibuat untuk pekerjaan ini.
- Tidak ada database operasional yang dipakai untuk uji migrasi; validasi fresh install memakai schema audit terisolasi yang kemudian dibersihkan.
- Jumlah file Git tersebut adalah snapshot sebelumnya dan perlu diperiksa ulang sebelum perubahan berikutnya.

## 7. Prioritas pekerjaan berikutnya

1. Audit integritas Inventory valuation: GR/receipt → stock movement → FIFO/MWA → transfer/issue/return/opname → reconciliation.
2. Audit Purchasing: PR → RFQ → quotation → comparison → PO → GR → invoice → AP → payment/refund → GL.
3. Audit Accounting: journal balance, posting mapping, period, idempotency, reversal, bank reconciliation dan subledger-to-GL.
4. Buktikan MariaDB 10.11 fresh install, upgrade, concurrency dan rollback pada environment terisolasi.
5. Tutup authorization, branch/warehouse isolation, IDOR dan audit trail.
6. Tutup Sales order-to-cash dan Warehouse operation.
7. Selesaikan domain Tax, Manufacturing, Fixed Assets, HR/Payroll dan Reporting berdasarkan keputusan sumber.
8. Jalankan browser E2E, accessibility/responsive UAT, business UAT, backup/restore dan release review.

**Urutan alur kritis yang direkomendasikan:**

`Purchase → Goods Receipt → Inventory Valuation → Purchase Invoice → AP → Supplier Payment → Bank → GL`

Jangan memperluas klaim selesai sebelum saldo stok, valuation, hutang supplier, pembayaran, bank dan jurnal dapat direkonsiliasi terhadap transaksi sumber.

## 8. Aturan pembaruan laporan

Laporan ini menjadi dokumen status pekerjaan terakhir dan harus diperbarui setiap kali ada perubahan yang relevan.

- Status PARTIAL hanya boleh menjadi SELESAI jika seluruh acceptance criteria pada ruang lingkup fitur telah dipenuhi dan ada bukti kode, test, integrasi serta UAT yang relevan.
- Hasil build saja tidak cukup untuk mengubah status modul bisnis menjadi SELESAI.
- Test yang skipped, aborted, atau hanya terdeteksi oleh test discovery tidak boleh ditulis sebagai PASS.
- CI historis harus diberi commit SHA dan tidak boleh dianggap memverifikasi working tree yang lebih baru.
- Jika hanya sebagian subfitur selesai, perbarui status subfitur; jangan menaikkan status seluruh modul.
- Catat tanggal, change ID, file/API/migration terdampak, test command dan hasil aktual, gap tersisa, serta keputusan yang belum disetujui.
- Jangan menghapus riwayat gap lama; tandai sebagai resolved dengan referensi bukti dan tanggal.
- Tidak ada commit/push atau perubahan branch tanpa instruksi eksplisit.

**Pernyataan status:** Pada snapshot ini, ERP belum dapat dinyatakan production-ready. Dokumen ini adalah baseline audit lokal untuk melanjutkan dan memperbarui pekerjaan berikutnya.

## 9. CHG-ERP-036 - Inventory valuation integrity audit (2026-12-16)

**Status: AUDIT COMPLETE / IMPLEMENTATION NOT STARTED.** Detail: `docs/changes/CHG-ERP-036-inventory-valuation-integrity-audit.md`.

- Read-only source audit covered FIFO/MWA services, receipt cost resolution, Goods Receipt, Purchase Invoice, Delivery Order, manual adjustment, transfer, Purchase Return, Stock Opname, valuation models/migrations and focused feature tests.
- Confirmed FIFO layer consumption/transfer allocation and MWA warehouse-product balances/movements are implemented in vertical slices.
- Confirmed Goods Receipt records stock quantity first; FIFO/MWA cost resolution occurs later after posted/matched Purchase Invoice. At audit time, receipt movements lacked Stock Ledger linkage. CHG-ERP-036B now links FIFO receipt movements to the matching Goods Receipt ledger row; MWA remains aggregate and does not use an arbitrary single serial ledger link.
- Inspected inventory transaction paths did not reveal an inventory valuation journal posting to GL. Do not claim inventory subledger-to-GL reconciliation until the posting design and evidence exist.
- Resolver still blocks non-zero invoice tax totals and does not allocate discount/tax/landed-cost components. FIFO serial allocations now require explicit selection; unselected serials remain pending valuation.
- Reversal/historical correction lifecycle, MariaDB 10.11 concurrency, sequential multi-invoice serial allocation, serial return/transfer/issue, full accounting reconciliation and browser/business UAT remain unproven.
- Verification: `php artisan test --filter='PurchaseInvoiceApiTest|StockTransferApiTest|StockOpnameApiTest|PurchaseReturnApiTest|DeliveryOrderApiTest'` — **44 passed, 447 assertions**, SQLite in-memory, exit code 0. This is focused regression evidence only.
- No operational database, branch, commit or remote ref changed. Existing unrelated dirty worktree was preserved.
- Inventory & Warehouse status remains **PARTIAL**. CHG-ERP-036 audit is complete; implementation and acceptance are not complete.

## 10. CHG-ERP-036A - Receipt cost linkage and reconciliation design (2026-12-16)

**Status: FIRST VERTICAL SLICE IMPLEMENTED / ACCEPTANCE IN PROGRESS.** The earlier CHG-ERP-036A design-only phase was superseded by owner approval and CHG-ERP-036B; see section 11 and the design record section 12.

- Reopened the Master ERP source DOCX and UI/UX guide from Project files. Master source title page identifies Version 1.0 (11 December 2026), Draft. High-level owner selections are recorded for DEC-001 (FIFO default/per-product FIFO-MWA), DEC-002 (IDR base currency), and DEC-003 (configurable per-document tax choice); dependent transition, FX, PKP/tax-code/rate/recoverability/withholding/rounding policies remain open.
- Verified Goods Receipt posts one or more immutable Stock Ledger rows per receipt item, keyed by `source_type=goods_receipt`, `source_id=receipt id`, `source_line_id=receipt item id`.
- Because receipt item ↔ ledger rows can be one-to-many (serial/dimension units), while invoice matching is partial/many-to-many, a single `stock_ledger_id` on receipt cost resolution is not a safe general design.
- The original design proposed a many-to-many receipt valuation ↔ ledger provenance relation. This design-only state was superseded by CHG-ERP-036B: FIFO serial layers now link their receipt movements to selected receipt ledger rows; MWA remains aggregate and does not assign a false individual serial cost.
- Inventory-to-GL event timing, GRNI, account mapping, tax/landed-cost, price variance and reversal policy are not sufficiently defined for journal implementation. Candidate event list and reconciliation contract are documented without inventing debit/credit rules.
- The initial CHG-ERP-036A design phase changed no application code/schema/API/frontend. Subsequent CHG-ERP-036B implementation added the serial-allocation migration and matching API/UI changes; no operational database, branch, commit or remote ref was changed.
- Inventory & Warehouse remains PARTIAL. The serial costing policy blocker is resolved and the first vertical slice is implemented; remaining acceptance and Finance-owned GL decisions are still open.

### CHG-ERP-036A clarification
A follow-up review of the current Master Execution Plan decision update refined DEC status: FIFO default/per-product FIFO-MWA (DEC-001), IDR base currency (DEC-002), and configurable per-document selection of no tax/PPN/PPh/both (DEC-003) have high-level owner selections recorded. Detailed costing transitions, FX integration, PKP/tax code/rates/recoverability/withholding/rounding and reporting remain open. Inventory-to-GL event timing, GRNI, account mapping, price variance and reversal rules remain unapproved. See section 11 in the CHG-ERP-036A design record. This corrects the earlier shorthand that DEC-001/002/003 were wholly unconfirmed.

## 11. CHG-ERP-036B - Approved serial costing policy implementation (2026-12-16)

**Status: FIRST VERTICAL SLICE IMPLEMENTED / ACCEPTANCE IN PROGRESS.** Detail: docs/changes/CHG-ERP-036A-receipt-cost-linkage-design.md, section 12.

- Owner approved MWA serial valuation aggregated by warehouse + product (serial is traceability only) and FIFO serial valuation by explicit serial selection on each invoice matching allocation.
- Added three_way_match_allocation_serials migration/model, API validation for serial membership/count/uniqueness, and Purchase Invoice UI serial selector.
- FIFO resolver creates one cost layer per selected serial stock dimension and links its receipt movement to the corresponding Goods Receipt Stock Ledger row. Non-serial FIFO receipt movement also links its matching ledger row when present.
- MWA remains a single aggregate warehouse/product movement; no individual serial cost layer and no arbitrary serial ledger assignment.
- Verification: PurchaseInvoiceApiTest 22 passed / 211 assertions; GoodsReceiptApiTest 3 passed / 52 assertions; frontend npm run build PASS, 287 modules. SQLite in-memory for backend tests.
- Not yet verified: MariaDB 10.11 fresh install/upgrade/concurrency, serial return/transfer/issue, reconciliation drill-down, reversal/correction, Finance GL/tax/landed-cost contract, browser E2E and business UAT.
- No commit/push/branch switch. Existing unrelated dirty working tree preserved. Inventory & Warehouse remains PARTIAL; this change is not production-ready.

- Additional final regression after serial ID contract refinement: full backend suite **200 passed / 1,344 assertions / 22 skipped**. All skipped tests are MariaDB/MySQL/process-concurrency guarded; they are not passes. Frontend lint: **0 errors / 50 warnings** repository-wide. Final TypeScript/Vite build: **PASS**, 287 modules.

## 12. CHG-ERP-036C - MariaDB validation and serial matching hardening (2026-12-16)

**Status: LOCAL MARIADB 10.4 VALIDATION PASSED / MARIADB 10.11 ACCEPTANCE OPEN.** Detail: `docs/changes/CHG-ERP-036C-mariadb-serial-costing-validation.md`.

- Added `lockForUpdate()` to the existing serial-allocation check after selected receipt serial rows are locked in deterministic order.
- Corrected two MWA test fixtures to provide mandatory Stock Ledger stock dimensions for outbound and transfer source/destination rows. Production constraints were not relaxed.
- Local MariaDB 10.4.32 isolated schema: complete migration set **62/62 Ran**; target migration rollback/reapply succeeded; unique indexes and foreign keys verified.
- MariaDB PurchaseInvoiceApiTest: **22 passed / 211 assertions**.
- Full SQLite regression: **200 passed / 1,344 assertions / 22 skipped**. Skipped cases require MariaDB/MySQL independent-connection concurrency and are not passes.
- PHP syntax checks passed; targeted Oxlint 0 errors / 2 warnings; diff check found no whitespace errors.
- The isolated schema `erp_single_chg036b_audit_20261216` was dropped after validation. Operational database `erp_single` was not modified.
- Still open: MariaDB 10.11 CI and concurrency group, populated upgrade path, serial return/transfer/issue, reversal/correction, inventory-to-GL reconciliation, browser E2E and business UAT. Inventory & Warehouse remains PARTIAL.
- No commit/push/merge/branch switch. Existing local changes preserved.

## 13. CHG-ERP-036C serial lifecycle call-path audit (2026-12-16)

- Delivery Order validates serial dimension/current location and quantity one, then calls FIFO cost planning by stock dimension and persists immutable consumption against the Delivery Order ledger. The path is structurally compatible with per-serial layers, but a combined end-to-end test using a resolved FIFO serial layer remains open.
- Stock Transfer dispatch and receipt use source/destination serial dimensions and FIFO transfer layer allocations. Existing tests cover physical serial transfer and FIFO transfer valuation separately; a combined valued-FIFO-serial transfer E2E test remains open.
- Purchase Return explicitly blocks FIFO serial posting because per-serial source-layer allocation is not implemented; the UI has no serial picker. Keep this guard. Return selection, partial return-to-original-layer mapping, disposition and serial current-dimension behavior need an approved policy before implementation.
- No Purchase Return code was changed in this audit.


## CHG-PUR-012 — Purchase Invoice multi-item form (2026-12-16)

**Status: FRONTEND MULTI-ITEM DRAFT FORM IMPLEMENTED / P1 THREE-WAY MATCHING STILL IN PROGRESS.**

- Replaced the single product/quantity/price inputs with repeatable invoice detail rows. Each row captures product, unit, invoice quantity and unit price; users can add/remove rows (minimum one row).
- The create request now sends all rows in the existing items[] API contract. Backend validation already accepts 1–500 invoice items; no API/schema/migration change was required.
- Existing matching UI continues to allocate invoice lines to PO items and posted GR items, with per-invoice-line quantity totals, variance exception generation and FIFO serial selection. It still selects one compatible PO at the matching workspace level; cross-PO matching within one invoice is not yet exposed in the UI. Dispute handling remains read-only.
- Verification: npm run build PASS (TypeScript + Vite, 287 modules); targeted Oxlint 0 errors / 2 warnings (Date initializer purity and set-state-in-effect, pre-existing patterns); git diff --check PASS for the changed frontend file.
- Not verified: browser interaction/UAT, multi-PO selection UI, dispute resolution workflow, complete tolerance/exception lifecycle, AP/GL integration and MariaDB concurrency. P1 remains PARTIAL; no claim of Purchasing completion.
- Only frontend/src/features/purchasing/components/PurchaseInvoiceWorkspace.tsx changed for this slice. No backend/API/schema/operational DB change. No commit/push/branch switch.


## CHG-PUR-013 — Three-Way Matching multi-PO allocation (2026-12-16)

**Status: MULTI-PO MATCHING UI AND REGRESSION IMPLEMENTED / DISPUTE OVERRIDE REMAINS BLOCKED.**

- Updated Purchase Invoice matching workspace to load compatible Purchase Orders and their Goods Receipts across all pages, then select a PO independently for each allocation row. One invoice line can now be split across receipt lines from different compatible POs.
- Compatibility remains constrained by supplier, branch, currency, exchange-rate snapshot and received/partially-received PO status. PO item selection is constrained by invoice product and unit; Goods Receipt selection is constrained to the selected PO item and posted receipt.
- Existing backend match contract remains unchanged; it already accepts allocation rows with distinct PO item and GR item IDs. Added a feature regression proving one invoice line can allocate across two POs.
- DEC-004: Master Execution Plan narrative records owner-selected 0% price variance tolerance; implementation continues to create exception for any positive or negative price difference. The DEC-004 table still contains a generic 'do not invent tolerance' blocker, so that contradictory status text needs reconciliation. No new threshold was introduced.
- Dispute resolution/override is intentionally not implemented: current schema supports status/resolved_by/resolved_at and immutable event history, but no verified approval authority matrix or exception override workflow is defined. Do not auto-approve an exception or bypass AP controls.
- Verification: PurchaseInvoiceApiTest **23 passed / 218 assertions** (local SQLite in-memory); frontend TypeScript/Vite build **PASS**, 287 modules; targeted Oxlint **0 errors / 2 warnings**; git diff --check **PASS** for implementation/test files.
- Not verified: browser E2E, MariaDB concurrency, multi-PO UI manual UAT, dispute approval lifecycle and downstream AP/GL. P1 remains PARTIAL.
- No schema/migration/operational DB change. No commit/push/branch switch.

### CHG-PUR-014 — AP payment, GL reconciliation and reversal regression (2026-12-16)
- Added `SupplierPaymentApiTest` covering posted invoice-origin AP/GL fixture, supplier payment allocation, AP balance settlement, AP-vs-GL reconciliation, payment reversal, AP restoration, reversal journal and duplicate-reversal rejection.
- Verification: focused suite **39 passed / 329 assertions** (SQLite in-memory), including PurchaseInvoice, SupplierPayment, JournalEntry, account mapping and approval workflow tests.
- Test fixture seeds the originating invoice journal and AP Open Item directly; it does not call the Purchase Invoice `post-journal` endpoint. Full Purchasing-to-GL API E2E, partial/multiple payments, MariaDB 10.11 concurrency, bank reconciliation and UAT remain open.
- No production logic/schema/operational DB change; no commit/push/branch switch. See `docs/changes/CHG-PUR-014-ap-payment-gl-reconciliation-regression.md`.

### CHG-PUR-015 — Purchase Invoice actual GL posting and AP creation regression (2026-12-16)
- Added a focused feature test that creates active category inventory mapping, active AP control posting mapping, open financial period and journal sequence; creates and matches a Purchase Invoice; moves it to approved state; then calls the actual `POST /api/v1/purchasing/purchase-invoices/{id}/post-journal` endpoint.
- Verified the endpoint creates a posted `purchase_invoice` journal, debits the mapped inventory account, credits the mapped AP control account, creates the AP Open Item with matching original/outstanding amount, emits `PurchaseInvoicePosted` outbox event, and rejects duplicate posting.
- The test sets invoice status to `approved` directly; the full approval workflow is covered separately by `ApprovalWorkflowApiTest`, but this new test does not itself submit/approve through the workflow API.
- Combined verification: `php artisan test --filter='PurchaseInvoiceApiTest|SupplierPaymentApiTest|JournalEntryApiTest|ProductCategoryAccountMappingApiTest|ApprovalWorkflowApiTest'` — **40 passed / 342 assertions**, SQLite in-memory, exit code 0.
- Alongside CHG-PUR-014, payment allocation/reversal and AP-vs-GL reconciliation are independently exercised. These test slices do not yet form one continuous test method from invoice posting through payment/reversal.
- Remaining: integrated single-scenario invoice-post-to-payment-to-reversal, partial/multi-invoice allocations, bank reconciliation, MariaDB 10.11 concurrency, browser E2E and UAT. Foreign currency/tax/discount/landed-cost and inventory valuation-to-GL remain separately blocked/unproven.
- No production application logic, API/schema/migration or operational database changed. No branch switch, commit or push. See `docs/changes/CHG-PUR-015-purchase-invoice-gl-posting-ap-regression.md`.

## 14. CHG-PUR-016 - AP multi-invoice payment and bank reconciliation regression (2026-12-16)

**Status: AP PAGINATION FIXED / PARTIAL PAYMENT AND PAYMENT-TO-BANK RECONCILIATION REGRESSION PASS / ACCEPTANCE IN PROGRESS.**

- Updated `frontend/src/features/accounting/components/ApSubledgerPage.tsx` to load all pages of AP Open Items and Supplier Payments via the shared `allCollectionRows` helper. Payment options remain permission-gated. No backend API or response contract changed.
- Added a partial multi-invoice payment regression to `backend/tests/Feature/SupplierPaymentApiTest.php`: first payment allocates 40 + 20 across two invoice-origin AP items, leaving 60 + 80 outstanding; second payment allocates 60 + 80, settling both. AP-vs-GL reconciliation is asserted at 140 and then zero.
- Added a focused integration path: supplier payment API posting → bank statement CSV import → bank journal candidate lookup → journal-line match → reconciliation close. Test verifies the immutable match audit event and AP-vs-GL reconciliation.
- The invoice-origin posted journals and AP Open Items in these regression tests are seeded directly. They do not form a single end-to-end test that invokes Purchase Invoice approval/posting before payment and bank reconciliation.
- Verification: `php artisan test --filter='BankReconciliationAuditEventTest|BankReconciliationCarryForwardTest|SupplierPaymentApiTest'` — **6 passed / 73 assertions**, SQLite in-memory, exit code 0. PHP syntax PASS. Frontend TypeScript/Vite build PASS (287 modules). Targeted Oxlint: 0 errors / 4 warnings. `git diff --check` on touched code paths: PASS.
- No production backend logic, schema, migration, API contract, permission policy or operational database changed. Branch remains `feat/purchasing-ui-ux-credit-settlement`, HEAD `940074f`. No commit, push, merge, reset, clean, stash or branch switch.
- Still open: MariaDB 10.11 fresh-install/upgrade/concurrency, duplicate-submit race, >100-row browser verification, browser E2E, responsive/accessibility and business UAT; integrated Purchase Invoice post-to-payment-to-bank E2E; FX/tax/discount/landed-cost and inventory valuation-to-GL. AP/Purchasing remains **PARTIAL**, not production-ready.
- Detail record: `docs/changes/CHG-PUR-016-ap-multi-invoice-bank-reconciliation-regression.md`.

## 15. CHG-PUR-017 - Integrated Purchase Invoice-to-Bank API E2E (2026-12-16)

**Status: SINGLE-SCENARIO API REGRESSION PASS / ACCEPTANCE IN PROGRESS.**

- Extended `PurchaseInvoiceApiTest::test_approved_matched_invoice_posts_gl_journal_and_creates_ap_open_item_atomically` into one continuous test scenario.
- Scenario creates a Purchase Invoice, matches it to PO/GR, sets its status to approved, calls the actual Purchase Invoice journal posting endpoint, verifies inventory debit/AP control credit and AP Open Item creation, then pays that exact AP Open Item using Supplier Payment API.
- AP-vs-GL reconciliation is asserted at zero after payment. The test then imports a synthetic bank statement CSV with the exact payment bank-credit amount, retrieves the matching payment journal line candidate, matches it and closes the Bank Reconciliation batch. The immutable match audit event and closed batch are verified.
- Verification command: `php artisan test --filter='PurchaseInvoiceApiTest|SupplierPaymentApiTest|BankReconciliationAuditEventTest|BankReconciliationCarryForwardTest'` — **30 passed / 321 assertions**, SQLite in-memory, exit code 0. PHP syntax PASS. Frontend TypeScript/Vite build PASS, 287 modules.
- Approval workflow limitation: this test sets invoice status to `approved` directly. The approval request/decision workflow is covered separately; this integrated scenario does not invoke those workflow APIs. Bank statement is a synthetic CSV, not a live bank integration.
- No production application logic, schema, migration, API contract, permission catalog or operational database changed. No branch switch, commit or push.
- Remaining: MariaDB 10.11 fresh install/upgrade/concurrency; approval API integrated in the same scenario; duplicate-submit race; browser E2E, responsive/accessibility and business UAT; FX/tax/discount/landed-cost and inventory valuation-to-GL. Purchasing/AP remains **PARTIAL**, not production-ready.
- Detail: `docs/changes/CHG-PUR-017-purchase-invoice-to-bank-e2e.md`.


## 16. CHG-PUR-018 — Approval workflow integrated into Purchase Invoice-to-Bank E2E (2026-12-16)

**Status: FOCUSED SQLITE API E2E PASS / ACCEPTANCE IN PROGRESS.**

- Replaced the direct `$invoice->update(['status' => 'approved'])` shortcut in the integrated API test with the actual workflow API lifecycle.
- Created a published branch-scoped serial `purchase_invoice` workflow with self-approval prevention; the AP clerk submits using `workflow.requests.submit`, a separate branch-authorized approver decides using `workflow.requests.decide`, and the test asserts `pending_approval` then `approved` before GL posting.
- The same test continues as the AP clerk through actual Purchase Invoice journal posting, AP Open Item creation, Supplier Payment, AP-vs-GL reconciliation, synthetic bank statement import, payment bank-journal matching and reconciliation close.
- Verification: `php artisan test --filter='PurchaseInvoiceApiTest|SupplierPaymentApiTest|BankReconciliationAuditEventTest|BankReconciliationCarryForwardTest'` — **30 passed / 328 assertions**, SQLite in-memory, exit code 0.
- Only the feature test and documentation were changed. No production app logic, schema, migration, API contract, permission catalog or operational DB changed.
- Remaining: MariaDB 10.11 fresh install/populated upgrade/independent-connection concurrency, browser E2E, responsive/accessibility and business UAT. Bank CSV is synthetic. FX/tax/discount/landed-cost, inventory valuation-to-GL and full reversal lifecycle remain outside scope. Purchasing/AP remains PARTIAL.
- Branch `feat/purchasing-ui-ux-credit-settlement`, HEAD `940074f`; no commit/push/merge/branch switch. Detail: `docs/changes/CHG-PUR-018-purchase-invoice-approval-workflow-e2e.md`.


## 17. CHG-PUR-019 — Supplier Payment reversal after closed bank reconciliation (2026-12-16)

**Status: FOCUSED SQLITE API E2E PASS / ACCEPTANCE IN PROGRESS.**

- Extended the integrated Purchase Invoice-to-Bank scenario to reverse the actual Supplier Payment only after the December statement batch was matched and closed. Reversal uses 2027-01-05 in a new open financial year/period.
- Verified the reversal endpoint posts the opposite bank debit, restores the AP Open Item to open/outstanding 50.0000, and AP-vs-GL remains reconciled at 50.0000.
- Captured and compared the December batch closing snapshot and original matched journal-line reference before/after reversal; both remain unchanged and the December batch remains closed.
- Imported a synthetic January statement with the reversal cash inflow, matched it to the reversal journal bank line and closed the January batch.
- Verification: focused suite `php artisan test --filter='PurchaseInvoiceApiTest|SupplierPaymentApiTest|BankReconciliationAuditEventTest|BankReconciliationCarryForwardTest'` — **30 passed / 349 assertions**, SQLite in-memory, exit code 0. Integrated E2E alone — **1 passed / 58 assertions**.
- Test/documentation-only. No production app logic/schema/API/permission catalog or operational DB changed. Same-period reversal, uncleared payment cancellation, chargeback and live bank integration policy remain open. MariaDB 10.11, browser E2E and business UAT remain open. Purchasing/AP remains PARTIAL.
- Detail: `docs/changes/CHG-PUR-019-supplier-payment-reversal-after-bank-close.md`.

## 18. CHG-PUR-020 — MariaDB Purchasing/AP/Bank integration regression (2026-12-16)

**Status: LOCAL MARIADB 10.4.32 FOCUSED REGRESSION PASS / MARIADB 10.11 ACCEPTANCE OPEN.**

- Revalidated the integrated Purchase Invoice approval/posting → AP Open Item → Supplier Payment → Bank Reconciliation → next-period reversal path on a real local MariaDB server.
- Direct server query reported **10.4.32-MariaDB**. This is not MariaDB 10.11.
- Created isolated schema `erp_single_chgpur020_mariadb_audit`; all **62/62** current migration files completed. The test runner's automatic schema refresh also completed.
- First run: 26 passed / 4 failed. Every failure was a test expectation mismatch for DECIMAL string formatting (e.g. MariaDB `0.0000` versus expected `0`, and `140.0000` versus `140`). Updated only the AP reconciliation test assertions in PurchaseInvoiceApiTest and SupplierPaymentApiTest to compare numeric values independent of serialization scale.
- Final command: `php artisan test --filter='PurchaseInvoiceApiTest|SupplierPaymentApiTest|BankReconciliationAuditEventTest|BankReconciliationCarryForwardTest'` — **30 passed / 349 assertions**, MariaDB 10.4.32, exit 0.
- PHP syntax checks passed for both changed test files. `git diff --check` passed; existing CRLF/LF warning remains.
- No production app logic, migration, schema, API contract, permission or operational database changed. Operational `erp_single` was not targeted. The isolated audit schema remains pending cleanup approval.
- Not verified: MariaDB 10.11 on the current uncommitted tree; independent-process concurrency; populated upgrade/data preservation; browser E2E, responsive/accessibility, live bank integration and business UAT; FX/tax/discount/landed-cost and inventory valuation-to-GL.
- Purchasing/AP remains **PARTIAL**. No production-readiness claim. Branch `feat/purchasing-ui-ux-credit-settlement`, HEAD `940074f`; no commit/push/merge/branch switch.



---

## Update pekerjaan lokal — CHG-PUR-021 Supplier Credit Settlement (2026-12-16)

**Status:** Supplier Credit Settlement API slice SELESAI TERBATAS; modul Purchasing tetap PARTIAL.

### Implementasi dan defect
- Ditambahkan backend/tests/Feature/SupplierCreditSettlementApiTest.php untuk menguji endpoint aplikasi saldo kredit supplier ke AP Open Item dan lifecycle refund.
- Test awal menemukan bug produksi pada pembentukan movement negatif. Dua endpoint memakai DecimalAmount::subtractAmounts('0', amount), padahal helper melarang hasil negatif; akibatnya API mengembalikan HTTP 500. Perbaikan dilakukan pada SupplierCreditNoteController dengan menyimpan delta sebagai signed decimal string.
- Pengurangan saldo aktual tetap menggunakan helper non-negative dan validasi kecukupan saldo.

### Hasil verifikasi
- Test khusus: **2 passed / 27 assertions**, SQLite in-memory.
- Regression Purchasing gabungan: **51 passed / 615 assertions**, SQLite in-memory, exit code 0.
- PHP syntax: PASS.
- git diff --check: tidak ada whitespace error pada tracked diff; warning CRLF/LF existing tetap ada.

### Cakupan yang terbukti
- Aplikasi kredit menurunkan AP outstanding dan Supplier Credit Balance.
- Jurnal aplikasi dan settlement movement tercatat.
- Refund dapat diajukan, tidak mengurangi saldo sebelum diproses, memerlukan approver berbeda, dan processor harus berbeda dari requester/approver.
- Refund posting membuat jurnal, menurunkan saldo, dan menulis movement negatif.
- Over-application, self-approval, approver melakukan processing, serta duplicate processing ditolak.

### Pekerjaan tersisa
- MariaDB 10.11 dan independent-process concurrency.
- Populated database upgrade/data preservation.
- Branch isolation test matrix menyeluruh.
- Browser E2E, responsive/accessibility dan business UAT.
- Live bank transfer confirmation/reconciliation.
- Gap Purchasing lain tetap tercatat di Development Registry dan CHG-PUR-010 sampai CHG-PUR-020.

Detail: docs/changes/CHG-PUR-021-supplier-credit-settlement-api-regression.md.


## Revalidasi regression Purchasing — CHG-PUR-021 (2026-12-16)

- Regression gabungan dijalankan ulang di backend dengan cakupan Purchase Request, RFQ/Supplier Quotation, Quotation Comparison, Goods Receipt, Purchase Invoice, Purchase Return, Supplier Payment, Approval Workflow dan Supplier Credit Settlement.
- Hasil terbaru: **52 passed / 628 assertions**, SQLite in-memory, exit code 0. Hasil sebelumnya 51/615 dipertahankan sebagai histori; hasil terbaru menjadi acuan status saat ini.
- Supplier Credit Settlement API slice dicatat **SELESAI TERBATAS** karena endpoint aplikasi saldo kredit dan refund telah memiliki regression API yang lulus. Modul Purchasing secara keseluruhan tetap **PARTIAL**, bukan production-ready.
- Gate yang masih terbuka: MariaDB 10.11 dan independent-process concurrency, populated database upgrade/data preservation, branch-isolation matrix menyeluruh, browser E2E, responsive/accessibility, live bank transfer confirmation/reconciliation dan business UAT.
- Tidak ada perubahan source code, schema, migration, database operasional, branch, atau commit pada revalidasi ini.


### Status reconciliation — Purchase Return draft editing (CHG-PUR-010 / 2026-12-16)
- Audit menemukan catatan historis `Purchase Return draft editing is not implemented` pada CHG-PUR-010 §5.36 sudah kedaluwarsa. Fitur edit draft sudah tersedia di backend (`PUT /purchase-returns/{id}`) dan UI `PurchaseReturnWorkspace.tsx`; dokumen non-draft immutable.
- Verifikasi terbaru: `php artisan test --filter=PurchaseReturnApiTest` — **7 passed / 92 assertions**, SQLite in-memory, exit code 0.
- Status: Purchase Return draft edit **SELESAI TERBATAS**. Purchase Return accounting/E2E acceptance tetap **PARTIAL**.
- Gap yang tetap terbuka: Stock Disposal untuk damaged/scrap, Quarantine Release, FIFO multi-cost-layer return, FIFO serial provenance, tax/GL/financial-period/audit completion dan MariaDB concurrency.


### CHG-PUR-022 — Purchase Return UI draft-edit action wiring (2026-12-16)
- Build awal menemukan `startEdit()` sudah tersedia tetapi tidak dipanggil oleh UI (`TS6133`), sehingga pengguna tidak memiliki tombol untuk membuka draft ke mode edit dan TypeScript build gagal.
- Menambahkan tombol **Edit** pada baris Purchase Return berstatus `draft`, menghubungkannya ke `startEdit(row.id)`, serta tombol **Batal Edit** untuk keluar dari mode edit. Label tombol submit berubah menjadi **Simpan Perubahan** ketika mengedit.
- Backend API tidak diubah. Perilaku edit tetap memakai `PUT /api/v1/purchasing/purchase-returns/{id}` dan validasi backend bahwa hanya draft yang dapat diedit.
- Verifikasi: `npm run build` — PASS, TypeScript + Vite, 287 modules transformed, exit code 0. `php -l PurchaseReturnController.php` — PASS. `php artisan test --filter=PurchaseReturnApiTest` — **7 passed / 92 assertions**, SQLite in-memory, exit code 0. Regression gabungan Purchasing — **52 passed / 628 assertions**, SQLite in-memory, exit code 0. `git diff --check` — exit 0; Git masih menampilkan warning line-ending CRLF/LF pada working tree.
- Status: Purchase Return draft editing UI/API **SELESAI TERBATAS**. Purchase Return accounting acceptance dan Purchasing keseluruhan tetap **PARTIAL**.
- Tidak ada migration/schema/database operasional yang diubah. Tidak ada commit/push/merge/branch switch/reset/clean/stash.

Detail implementasi dan validasi CHG-PUR-022: `docs/changes/CHG-PUR-022-purchase-return-ui-draft-edit.md`.


---

## CHG-INV-005 — Stock Disposal API workflow (2026-12-16)

**Status:** Backend API vertical slice **SELESAI TERBATAS**; Inventory & Warehouse remains **PARTIAL**.

### Implementasi
- Menambahkan migration `2026_12_16_210000_create_stock_disposal_tables.php`, model `StockDisposal`, `StockDisposalItem`, `StockDisposalEvent`, controller `StockDisposalController`, 9 route API dan permission granular `inventory.disposals.view|manage|inspect|approve|post`.
- Alur: draft → inspeksi dengan evidence → submit → approval terpisah → posting oleh poster terpisah. Draft/submitted dapat dibatalkan dan reservasi damaged stock dilepas.
- Kuantitas disposal hanya dapat berasal dari `qty_damaged`; reservasi dijaga saat create dan diverifikasi ulang saat post. Posting mengurangi `on_hand` dan `qty_damaged` secara atomik, lalu membuat Stock Ledger `stock_disposal_out`.
- FIFO memakai layer consumption dan immutable layer movement. MWA memakai warehouse/product average cost dan immutable MWA movement. Produk serial dan FIFO tanpa layer biaya tervalidasi ditolak.
- Event audit mencatat create, line, inspect, submit, approve, posting per baris, posting final dan cancel.

### Verifikasi
- `php artisan test --filter=StockDisposalApiTest`: **4 passed / 43 assertions**, SQLite in-memory.
- Regression Inventory: **21 passed / 227 assertions** untuk Stock Disposal, Stock Opname, Purchase Return dan Inventory Stock API, SQLite in-memory, exit code 0.
- PHP syntax PASS, 9 API routes terdaftar, `git diff --check` exit 0. Git hanya menampilkan warning konversi line ending CRLF/LF yang sudah ada.

### Batas yang belum selesai
- Belum ada frontend workspace/browser E2E.
- Belum ada GL journal. Nilai disposal hanya tercatat pada Stock Ledger dan FIFO/MWA subledger. Mapping akun, financial-period validation dan rekonsiliasi GL belum diselesaikan.
- Belum ada reversal/counter-disposal, condition-aware stock dimension redesign, Quarantine Release, MariaDB 10.11 concurrency/upgrade, responsive/accessibility dan UAT.
- Inventory & Warehouse tetap PARTIAL; jangan dianggap production-ready.

Detail dan bukti: `docs/changes/CHG-INV-005-stock-disposal-api-workflow.md`.


---

## CHG-INV-006 — Stock Condition Subledger Foundation (2026-12-16)

**Status:** Schema/domain service foundation **SELESAI TERBATAS**. Condition workflow dan Inventory keseluruhan masih **PARTIAL**.

### Keputusan desain
- Memilih normalized condition subledger dengan key `stock_dimension_id` yang sudah ada, bukan menambahkan condition ke canonical key StockDimension. Kondisi adalah state kuantitas, bukan identitas fisik barang; pendekatan ini mempertahankan keterkaitan FIFO cost layer yang sudah ada.
- Menambahkan `stock_condition_balances` dengan kondisi `available`, `quarantine`, `damaged`; `stock_condition_movements` sebagai histori perpindahan kondisi immutable dan source-linked.
- Menambahkan model, relasi pada StockDimension dan `StockConditionBalanceService`.
- Backfill legacy menghitung available = on_hand - quarantine - damaged; migration berhenti jika stock dimension hilang atau blocked quantity melebihi on-hand.
- Reclassification quarantine → available mengunci balance dan condition rows, tidak mengubah physical on-hand, memperbarui mirror legacy dan menulis movement event immutable.

### Verifikasi
- Condition service: **4 test passed**.
- Regression gabungan Inventory: **41 passed / 421 assertions**, SQLite in-memory, exit code 0.
- PHP syntax migration, model, service dan test: PASS.

### Batas / pekerjaan berikut
- Belum cut-over menjadi sumber availability; accessor dan legacy buckets masih aktif.
- Semua penulis stok harus diintegrasikan: Goods Receipt, Inventory Adjustment, Delivery Order, Stock Transfer, Stock Opname, Purchase Return dan Stock Disposal.
- Quarantine Release belum diaktifkan karena writer matrix dan reconciliation belum lengkap.
- MariaDB 10.11 populated upgrade/concurrency, frontend, browser E2E, accessibility dan UAT belum dilakukan.

Detail: `docs/changes/CHG-INV-006-stock-condition-subledger-foundation.md`.


---

## CHG-INV-007 — Stock Condition Writer Integration (2026-12-16)

**Status:** Integrasi seluruh writer kuantitas fisik **SELESAI TERBATAS**; Quarantine Release dan Inventory keseluruhan masih **PARTIAL**.

### Implementasi
- Semua perubahan backend pada `on_hand` dialihkan ke `StockConditionBalanceService`: Goods Receipt, Inventory Adjustment, Delivery Order, Stock Transfer dispatch/receipt, Stock Opname, Purchase Return dan Stock Disposal.
- Penerimaan menambah condition yang sesuai; issue mengurangi condition sumber. Physical on-hand, condition balance dan mirror legacy diperbarui dalam transaksi yang sama.
- Movement kondisi immutable dan source-linked dicatat untuk setiap inbound/outbound/reclassification.
- Outbound available menerapkan pemeriksaan reservation; Delivery Order tetap memakai mekanisme fulfillment reservation yang sudah ada.
- Service memblokir transaksi jika total condition tidak sama dengan physical on-hand atau mirror legacy tidak sinkron.

### Verifikasi
- Regression gabungan: **43 passed / 428 assertions**, SQLite in-memory, exit code 0.
- Cakupan: condition service, Stock Disposal, Stock Opname, Inventory Stock, Stock Transfer, Goods Receipt, Delivery Order dan Purchase Return.
- PHP syntax seluruh controller terkait dan service: PASS. `git diff --check`: exit code 0; warning CRLF/LF existing.

### Batas berikutnya
- Availability masih membaca mirror legacy `qty_quarantine`/`qty_damaged`; kolom tidak boleh dihapus sebelum populated migration dan rekonsiliasi diterima.
- Quarantine Release API/UI belum diimplementasikan.
- MariaDB 10.11 populated upgrade, independent-process concurrency, operational reconciliation, browser E2E, accessibility dan UAT belum diverifikasi.

Detail: `docs/changes/CHG-INV-007-stock-condition-writer-integration.md`.
