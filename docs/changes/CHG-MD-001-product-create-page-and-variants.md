# CHG-MD-001 — Dedicated product creation page and atomic variant creation

## Source and scope
- References: Dokumen Induk ERP Single Company v1.2, section 8.3 Master Data and product/product_variants/product_barcodes schema; Pedoman Design UI/UX Frontend ERP Single Company v1.0, sections 3, 8–10, 13–15.
- Scope: correct the Product > Tambah Produk route so it renders a dedicated page, and make product + multiple stock variants a single atomic API operation.
- No product fields, table definitions, or permission codes are intentionally changed by this change.
- Source/schema discrepancy retained for a separate approved change: the Master ERP Document's detailed `product_variants.variant_name` column says VARCHAR(190), while the current migration uses VARCHAR(150). The current UI/API stay within the existing migration limit; no schema alteration is made here.
- The source also lists a nullable barcode on the variant definition and a separate `product_barcodes` entity. The current implementation keeps barcode persistence in `product_barcodes`; it does not duplicate barcode data into `product_variants`.

## Findings addressed
- The dedicated page previously depended on the legacy product-form visibility state used by the modal/overlay. The page now renders its form from the route mode, independent of modal state.
- The product type select visually defaulted to stock without initializing the submitted form state. The form now initializes `product_type=stock` and `tracking_type=none`.
- The dedicated page now loads only category, brand, and unit references. The previous loader fetched the product list twice during initial load.
- The product create page authorization is evaluated using `master-data.products.manage`; product listing continues to require `master-data.products.view`. Backend authorization remains authoritative.
- The product create response creates the product and all submitted variants in one database transaction. Variant SKU validation rejects duplicates within the request and against existing variants.

## Files
- `frontend/src/features/master-data/components/MasterDataWorkspace.tsx`
- `frontend/src/features/master-data/hooks/useMasterDataLoader.ts`
- `backend/app/Http/Controllers/Api/V1/MasterDataController.php` (atomic variant persistence was already introduced in the preceding implementation)
- `backend/tests/Feature/MasterDataApiTest.php`
- `docs/DEVELOPMENT_REGISTRY.md`
- `docs/CHANGELOG.md`

## Verification plan and status
- Added backend feature coverage for one product with multiple variants in a single request.
- Added backend regression coverage proving duplicate variant SKUs reject the request before a product or partial variants are created.
- GitHub Actions run `49148550504` passed all three jobs after correcting the test to avoid assuming database relation order: Laravel tests (SQLite), Laravel tests (MariaDB 10.11), and React TypeScript checks (lint + production build).
- Later route-shell and loading/retry refinements are included in main commit `d15cb982d5caaeb96f496c0468ca80e016baf121`.
- GitHub Actions run `49148790245` on that exact main commit passed all three jobs: Laravel tests (SQLite), Laravel tests (MariaDB 10.11), and React TypeScript checks (lint + production build).
- Automated CI verification is therefore recorded as TESTED for this main-branch state. Browser UAT on desktop/tablet/mobile remains pending.
- Do not mark this change COMPLETED until browser acceptance has evidence. Browser rendering cannot be verified through repository source inspection alone.
