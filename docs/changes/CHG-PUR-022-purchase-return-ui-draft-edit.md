# CHG-PUR-022 — Purchase Return UI draft-edit action wiring

**Tanggal:** 2026-12-16  
**Modul:** Purchasing — Purchase Return  
**Status:** UI/API draft-edit slice SELESAI TERBATAS

## Masalah yang ditemukan

- Backend `PurchaseReturnController::update` dan route `PUT /api/v1/purchasing/purchase-returns/{id}` telah tersedia.
- Komponen `PurchaseReturnWorkspace.tsx` telah memiliki fungsi `startEdit()` dan state `editingId`, tetapi fungsi tersebut tidak dipanggil dari UI.
- Akibatnya, TypeScript build gagal dengan `TS6133: 'startEdit' is declared but its value is never read`, dan pengguna tidak memiliki tombol untuk membuka draft ke mode edit.

## Perubahan

- Menambahkan tombol **Edit** hanya pada baris dokumen dengan status `draft`.
- Tombol memanggil `startEdit(row.id)`, memuat detail melalui endpoint show, lalu mengisi form dari data draft.
- Menambahkan tombol **Batal Edit** untuk keluar dari mode edit tanpa menyimpan perubahan.
- Label submit menjadi **Simpan Perubahan** saat `editingId` aktif.
- Update tetap menggunakan API backend yang sudah ada; tidak mengubah API contract, business logic, permission, schema atau migration.
- Dokumen selain draft tetap tidak dapat diedit berdasarkan validasi backend.

## Verifikasi

- Sebelum perubahan: `npm run build` gagal karena `startEdit` tidak digunakan.
- Setelah perubahan: `npm run build` — **PASS**, TypeScript + Vite, 287 modules transformed, exit code 0.
- `php -l backend/app/Http/Controllers/Api/V1/PurchaseReturnController.php` — **PASS**.
- `php artisan test --filter=PurchaseReturnApiTest` — **7 passed / 92 assertions**, SQLite in-memory, exit code 0.
- Combined Purchasing regression — **52 passed / 628 assertions**, SQLite in-memory, exit code 0.
- `git diff --check` — exit code 0; Git menampilkan warning line-ending CRLF/LF yang sudah ada pada working tree.

## Status penerimaan

- Purchase Return draft editing UI/API: **SELESAI TERBATAS**.
- Purchase Return accounting/E2E acceptance: **PARTIAL**.
- Modul Purchasing keseluruhan: **PARTIAL**, bukan production-ready.

## Pekerjaan Purchase Return yang masih terbuka

- Dedicated Stock Disposal workflow untuk damaged/scrap.
- Quarantine Release workflow.
- FIFO return untuk Goods Receipt line dengan multiple cost layers; perlu kebijakan alokasi source layer yang deterministik, tidak boleh menebak atau merata-ratakan cost.
- FIFO serial return sampai provenance cost per serial tersedia.
- Tax snapshots/corrections, Purchase Return GL posting/mapping, financial-period controls, audit event history dan MariaDB concurrency.

## Keamanan perubahan repository

- Tidak ada database operasional yang disentuh.
- Tidak ada migration/schema/API contract/permission catalog yang diubah.
- Tidak ada commit, push, merge, branch switch, reset, clean atau stash.
- Working tree yang sudah ada tetap dipertahankan.