# Frontend Architecture & Feature Folder Convention

Dokumen ini menetapkan aturan struktur kode frontend ERP Single Company. Berlaku untuk semua modul dan fitur baru, serta menjadi target refactor bertahap bagi fitur lama.

## Prinsip wajib

1. Setiap modul atau fitur bisnis harus memiliki direktori sendiri di `frontend/src/features/<feature-name>/`.
2. Komponen, halaman, API/service, types, hooks, dan styles yang hanya digunakan oleh fitur tersebut harus tinggal di direktori fitur itu. Jangan menaruh business logic fitur di `App.tsx`.
3. `App.tsx` hanya menjadi composition/root entry untuk merangkai layout dan fitur, bukan tempat implementasi fitur.
4. Komponen yang benar-benar dipakai lintas modul berada di `components/` atau `app/layouts/`; jangan memindahkan komponen khusus fitur ke shared hanya karena ingin dipakai ulang di satu tempat.
5. API client bersama berada di `lib/api/`. Endpoint wrapper dan kontrak data khusus fitur berada di dalam folder fitur.
6. Types khusus fitur berada di `features/<feature>/types/`; jangan membuat satu file types global yang menjadi tempat semua model modul.
7. CSS khusus fitur berada di `features/<feature>/styles/`; token dan style global tetap berada di `styles/` atau `index.css`.
8. Jangan membuat barrel export yang berlebihan. `index.ts` boleh digunakan sebagai public boundary fitur.
9. Gunakan TypeScript ketat dan hindari `any`. Jangan menduplikasi API client, autentikasi, permission checking, atau design primitives.
10. Refactor fitur lama dilakukan bertahap per modul, menjaga kontrak API, business rules, permission, dan perilaku UI. Jangan melakukan refactor massal tanpa alasan dan verifikasi.

## Struktur standar

```text
frontend/src/
  app/
    layouts/
    providers/
    router/
  components/
    ui/
    data-display/
    feedback/
    form/
  features/
    notifications/
      api/
      components/
      hooks/
      pages/
      styles/
      types/
      index.ts
    approval/
      api/
      components/
      hooks/
      pages/
      styles/
      types/
      index.ts
    sales/
    purchasing/
    master-data/
  lib/
    api/
    auth/
    permissions/
  styles/
    tokens/
    themes/
  types/
  utils/
```

Folder yang tidak diperlukan oleh suatu fitur boleh tidak dibuat. Jangan membuat file kosong hanya untuk melengkapi template.

## Aturan batas tanggung jawab

| Lokasi | Tanggung jawab |
|---|---|
| `features/<feature>/pages` | Page-level composition dan interaksi halaman fitur |
| `features/<feature>/components` | Komponen UI yang khusus untuk fitur |
| `features/<feature>/api` | Pemanggilan endpoint dan pemetaan response fitur |
| `features/<feature>/hooks` | State dan lifecycle reusable dalam fitur |
| `features/<feature>/types` | DTO dan model TypeScript fitur |
| `features/<feature>/styles` | Style khusus fitur |
| `components/` | Komponen presentasi lintas fitur tanpa business logic modul |
| `lib/api` | Transport/API client bersama |
| `app/layouts` | Sidebar, topbar, breadcrumb, dan shell global |

## Implementasi awal: Notifications

Fitur notifikasi menjadi contoh penerapan konvensi ini:

- `features/notifications/api/notificationsApi.ts`
- `features/notifications/components/NotificationCenter.tsx`
- `features/notifications/styles/notifications.css`
- `features/notifications/types/notification.ts`
- `features/notifications/index.ts`

API transport bersama diekstrak ke `lib/api/client.ts` dan digunakan oleh aplikasi lama serta fitur notifikasi. Integrasi root hanya memasang `NotificationCenter` pada topbar.

## Standar UI/UX

Setiap halaman/fitur harus menangani state yang relevan: initial/loading, success, empty, no results, validation error, server/network error, permission denied, dan read-only. Semua kontrol harus memiliki label dan focus state yang terlihat; tindakan harus memberi feedback dan mencegah double submit. Responsif mengikuti breakpoint desktop, tablet, dan mobile pada Pedoman Design UI/UX.

List besar menggunakan pagination/filter server-side. Permission dan data scope tetap diverifikasi backend; frontend hanya mengatur visibilitas dan affordance.

## Migrasi fitur yang sudah ada

Kode lama saat ini masih memiliki beberapa workspace yang didefinisikan di `App.tsx` dan style lama di `App.css`. Itu tidak dianggap sebagai pola yang boleh diikuti fitur baru. Ekstraksi dilakukan bertahap per fitur saat disentuh untuk pekerjaan berikutnya, tanpa mengubah behavior atau kontrak API secara tidak sengaja.


## Implementasi berikutnya: Approval

Approval workspace telah diekstrak bertahap dari `App.tsx` ke:

- `features/approval/components/ApprovalWorkspace.tsx`
- `features/approval/styles/approval.css`
- `features/approval/index.ts`

`App.tsx` sekarang hanya mengimpor dan merangkai `ApprovalWorkspace`. Komponen menggunakan API transport bersama dari `lib/api/client.ts`. Endpoint workflow, permission checks, konfirmasi keputusan/publikasi, dan payload yang ada dipertahankan. Ekstraksi ini belum memisahkan API wrapper, hooks, dan DTO ke file terpisah karena perubahan dibatasi pada pemindahan komponen dan style tanpa mengubah perilaku.


## Ekstraksi workspace lintas fitur

Dalam satu batch refactor, lima workspace dipindahkan dari `App.tsx` ke feature boundary masing-masing:

- `features/organization/` — `OrganizationWorkspace` beserta konfigurasi field dan modul organisasi.
- `features/master-data/` — `MasterDataWorkspace`.
- `features/commercial-master-data/` — `CommercialMasterDataWorkspace`.
- `features/identity/` — `IdentityWorkspace` beserta tipe role, permission, dan user.
- `features/sales-purchasing/` — `SalesPurchasingWorkspace` beserta tipe order line.

Masing-masing memiliki `components/` dan `index.ts`. `App.tsx` menjadi composition root yang mengimpor workspace melalui entrypoint fitur. API transport tetap menggunakan `lib/api/client.ts`. CSS workspace yang masih dipakai lintas fitur tetap berada di stylesheet bersama; pemisahan CSS lanjutan perlu audit selector agar tidak memutus tampilan.


## Lapisan internal feature

Setelah workspace dipisahkan, setiap fitur inti mulai memiliki batas internal yang eksplisit:

- `types/` untuk tipe domain dan DTO yang digunakan fitur.
- `api/` untuk endpoint map atau kontrak akses API fitur; transport HTTP tetap di `lib/api/client.ts`.
- `config/` untuk konfigurasi domain seperti daftar modul organisasi.
- `styles/` untuk selector yang benar-benar spesifik fitur; selector umum workspace tetap menjadi shared styling.
- `components/` untuk komposisi UI fitur.

Pada batch ini, Organization, Master Data, Commercial Master Data, Identity, dan Sales/Purchasing sudah memiliki pemisahan tipe; Master Data, Commercial Master Data, Identity, dan Sales/Purchasing memiliki endpoint map terpisah; konfigurasi modul Organization dipindahkan ke `config/`; style Identity dan Sales/Purchasing dipindahkan ke folder masing-masing. Hook extraction akan dilakukan ketika state/data-loading dapat dipisah tanpa mengubah lifecycle dan request ordering.


## Custom hooks untuk server-state loading

Batch berikutnya memisahkan orkestrasi pemuatan data dari workspace pada tiga fitur:

- `features/master-data/hooks/useMasterDataLoader.ts`
- `features/commercial-master-data/hooks/useCommercialMasterDataLoader.ts`
- `features/identity/hooks/useIdentityLoader.ts`

Hook mempertahankan endpoint, parsing response, kondisi permission, pesan error, dan urutan request yang telah ada. Workspace tetap memiliki local UI state dan aksi mutasi/form. Pola ini merupakan tahap transisi; setter state masih diinjeksi dari workspace agar lifecycle dan bentuk data tidak berubah. Pemisahan ke server-state cache/query belum dilakukan karena repository saat ini belum menetapkan library/cache strategy yang terverifikasi.


## Batch CHG-FE-006 — data-loading hooks lintas fitur

Pemisahan orkestrasi data diteruskan ke tiga fitur tambahan:

- `features/organization/hooks/useOrganizationLoader.ts`
- `features/sales-purchasing/hooks/useSalesPurchasingLoader.ts`
- `features/approval/hooks/useApprovalLoader.ts`

Hook mengelola lifecycle pemuatan dan mempertahankan endpoint, permission gate, request paralel, response mapping, serta pesan error yang sudah digunakan workspace. Workspace tetap bertanggung jawab atas mutasi, form, dan interaksi pengguna. Setter state diinjeksikan dari workspace sebagai langkah migrasi tanpa memperkenalkan state/cache layer baru. Notification Center sudah memiliki pemisahan API dan komponen tersendiri.


### Penyelesaian lint dan Organization reference loader

- Tahun footer di `App.tsx` dihitung pada module initialization, bukan saat render.
- Visibilitas daftar periode Organization diturunkan dari tab dan tahun terpilih; effect tidak lagi melakukan state reset sinkron.
- Pemuatan referensi cabang, mata uang, dan periode dipindahkan ke `features/organization/hooks/useOrganizationLoader.ts`, termasuk cleanup guard untuk mencegah update state dari request yang sudah tidak relevan.
- Seluruh pemuatan data Organization kini berada pada feature hook; komponen tetap mengelola form, mutasi, dan presentasi.


## Feature API service extraction

Feature-specific HTTP operations belong in each feature's `api/` directory and should call the shared transport from `lib/api/client.ts`. The workspace component should coordinate UI state and invoke feature service functions rather than construct feature endpoint requests inline. Current service boundaries include:

- Organization: profile update, generic configured resource save, and financial-period creation in `features/organization/api/organizationApi.ts`.
- Sales/Purchasing: order draft creation and approval submission in `features/sales-purchasing/api/salesPurchasingApi.ts`.
- Approval: decision recording, workflow version publishing, and definition/version creation in `features/approval/api/approvalApi.ts`.

Keep request payloads, HTTP methods, headers (including idempotency keys), and response handling consistent with the existing API contract when moving operations. The shared `api()` client remains the only HTTP transport.


Additional feature API service boundaries:

- Master Data writes are delegated through `features/master-data/api/masterDataApi.ts`.
- Commercial Master Data writes, including price-list item create/update, are delegated through `features/commercial-master-data/api/commercialMasterDataApi.ts`.
- Identity user and role writes are delegated through `features/identity/api/identityApi.ts`.

Keep read-side loaders and mutation services feature-local. Components should retain form state, permission gating, and user feedback; services should encapsulate endpoint invocation and request construction where appropriate.
