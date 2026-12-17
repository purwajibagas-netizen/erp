# CHG-PUR-021 — Supplier Credit Settlement API regression and negative movement fix

**Tanggal:** 2026-12-16  
**Modul:** Purchasing — Supplier Credit Settlement (AP Credit Application & Supplier Refund)  
**Status:** FOCUSED SQLITE API REGRESSION PASS / MODULE ACCEPTANCE PARTIAL

## Ruang lingkup

- Menambahkan backend/tests/Feature/SupplierCreditSettlementApiTest.php.
- Menguji aplikasi Supplier Credit Balance ke AP Open Item melalui API aktual.
- Menguji permintaan refund, pemisahan requester/approver/processor, posting jurnal dan pengurangan saldo melalui API aktual.
- Memastikan penolakan over-application, self-approval, processor yang sama dengan approver, serta pemrosesan refund duplikat.
- Memastikan supplier_credit_settlement_movements menyimpan delta negatif dan saldo setelah transaksi.

## Defect ditemukan dan diperbaiki

Pengujian awal menemukan dua endpoint gagal saat hendak mencatat movement negatif:

- POST /api/v1/purchasing/supplier-credit-balances/apply
- POST /api/v1/purchasing/supplier-refunds/{id}/process

Kedua jalur membentuk amount_delta dengan DecimalAmount::subtractAmounts('0', amount). Helper tersebut secara eksplisit menolak hasil negatif dan melempar InvalidArgumentException, sehingga request berakhir HTTP 500.

Perbaikan pada backend/app/Http/Controllers/Api/V1/SupplierCreditNoteController.php mengganti pembentukan delta movement menjadi representasi signed decimal ('-'.$amount). Pengurangan saldo aktual tetap memakai DecimalAmount::subtractAmounts(balance, amount) dan tetap dilindungi validasi saldo mencukupi. Tidak ada perubahan schema atau API contract.

## Bukti pengujian

- PHP syntax check untuk controller dan test baru: PASS.
- Test khusus php artisan test --filter=SupplierCreditSettlementApiTest: **2 passed / 27 assertions**, SQLite in-memory, exit code 0.
- Regression Purchasing gabungan:
  php artisan test --filter='PurchaseRequestApiTest|RfqSupplierQuotationApiTest|QuotationComparisonApiTest|GoodsReceiptApiTest|PurchaseInvoiceApiTest|PurchaseReturnApiTest|SupplierPaymentApiTest|ApprovalWorkflowApiTest|SupplierCreditSettlementApiTest'
  **51 passed / 615 assertions**, SQLite in-memory, exit code 0.
- git diff --check: tidak menemukan whitespace error pada tracked diff; Git menampilkan warning line-ending CRLF/LF yang sudah ada di working tree.

## Status penerimaan

**Supplier Credit Settlement API slice — SELESAI TERBATAS.** Bukti mencakup posting aplikasi kredit, pengurangan AP, jurnal aplikasi, permintaan refund, segregasi approval, jurnal refund, pengurangan saldo dan movement ledger.

**Modul Purchasing secara keseluruhan — PARTIAL.** Belum membuktikan MariaDB 10.11, independent-process concurrency, populated database upgrade, branch-isolation matrix menyeluruh, browser E2E, responsive/accessibility dan business UAT. Integrasi refund dengan konfirmasi transfer bank eksternal/live bank belum ada. Settlement tidak boleh dinyatakan production-ready berdasarkan test ini saja.

## File berubah

- backend/app/Http/Controllers/Api/V1/SupplierCreditNoteController.php
- backend/tests/Feature/SupplierCreditSettlementApiTest.php
- docs/DEVELOPMENT_REGISTRY.md
- docs/CHANGELOG.md
- docs/LAPORAN_PEKERJAAN_TERAKHIR.md

Tidak ada migration, schema, permission catalog, route contract atau database operasional yang diubah. Tidak ada commit, push, merge, branch switch, reset, clean atau stash.


## Revalidasi lokal lanjutan (2026-12-16)

- Menjalankan ulang regression gabungan setelah audit modul Pembelian: `php artisan test --filter='PurchaseRequestApiTest|RfqSupplierQuotationApiTest|QuotationComparisonApiTest|GoodsReceiptApiTest|PurchaseInvoiceApiTest|PurchaseReturnApiTest|SupplierPaymentApiTest|ApprovalWorkflowApiTest|SupplierCreditSettlementApiTest'`.
- Hasil aktual terbaru: **52 passed / 628 assertions**, SQLite in-memory, exit code 0 (durasi 11.44 detik). Ini menggantikan angka 51/615 sebagai hasil run terbaru; ruang lingkup test tetap regression API terpilih, bukan seluruh test suite.
- Test settlement khusus tetap mencakup aplikasi kredit dan refund: **2 test lulus** dalam run gabungan. Modul slice Supplier Credit Settlement dicatat **SELESAI TERBATAS**; acceptance modul Purchasing keseluruhan tetap **PARTIAL**.
- Tidak ada source code, schema, migration, database operasional, branch, atau commit yang diubah pada revalidasi ini.
