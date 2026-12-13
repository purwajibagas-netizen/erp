# ERP Route-to-Capability Inventory

> Snapshot generated from `frontend/src/menu/menu.ts`, `frontend/src/App.tsx`, `backend/routes/api.php`, and `IdentityPermissionSeeder.php` on branch `audit/erp-system-wide-hardening`. This is a routing and catalog inventory, not a claim that mapped workspaces implement every business capability.

## Summary

- Menu leaf routes: **196**.
- Routes dispatched by App to an active feature workspace or shared workspace: **43**.
- Routes falling through to `MenuPage`: **153**.
- A workspace dispatch is not equivalent to completed UI/API/business process acceptance. In particular, broad `/inventory/*` dispatches to one shared workspace and requires per-tab verification.
- Permissions below are seeded codes associated with the workspace domain. They must still be verified against the actual per-resource API Gate/Policy and branch/warehouse data scope.

## Route inventory

| Menu label | Path | UI dispatch | API namespace evidence | Permission codes to verify |
|---|---|---|---|---|
| Dashboard | `/dashboard` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Business Overview | `/dashboard/business-overview` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Sales Summary | `/dashboard/sales-summary` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Purchasing Summary | `/dashboard/purchasing-summary` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Inventory Summary | `/dashboard/inventory-summary` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Financial Summary | `/dashboard/financial-summary` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Daftar Produk | `/master-data/products/list` | MasterDataWorkspace | /api/v1/master-data/* | master-data.products.view; master-data.catalog.view; master-data.units.view |
| Tambah Produk | `/master-data/products/create` | MasterDataWorkspace | /api/v1/master-data/* | master-data.products.view; master-data.catalog.view; master-data.units.view |
| Kategori Produk | `/master-data/products/categories` | MasterDataWorkspace | /api/v1/master-data/* | master-data.products.view; master-data.catalog.view; master-data.units.view |
| Brand | `/master-data/products/brands` | MasterDataWorkspace | /api/v1/master-data/* | master-data.products.view; master-data.catalog.view; master-data.units.view |
| Variant | `/master-data/products/variants` | MasterDataWorkspace | /api/v1/master-data/* | master-data.products.view; master-data.catalog.view; master-data.units.view |
| Satuan | `/master-data/products/units` | MasterDataWorkspace | /api/v1/master-data/* | master-data.products.view; master-data.catalog.view; master-data.units.view |
| Konversi Satuan | `/master-data/products/unit-conversions` | MasterDataWorkspace | /api/v1/master-data/* | master-data.products.view; master-data.catalog.view; master-data.units.view |
| Advanced Measurement | `/master-data/products/advanced-measurement` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Harga Jual Bertingkat | `/master-data/products/tiered-pricing` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Batch Configuration | `/master-data/products/batch-configuration` | MasterDataWorkspace | /api/v1/master-data/* | master-data.products.view; master-data.catalog.view; master-data.units.view |
| Daftar Pelanggan | `/master-data/customers/list` | CommercialMasterDataWorkspace | /api/v1/master-data/* | master-data.customers.view; master-data.suppliers.view |
| Grup Pelanggan | `/master-data/customers/groups` | CommercialMasterDataWorkspace | /api/v1/master-data/* | master-data.customers.view; master-data.suppliers.view |
| Customer Price List | `/master-data/customers/price-lists` | CommercialMasterDataWorkspace | /api/v1/master-data/* | master-data.customers.view; master-data.suppliers.view |
| Daftar Supplier | `/master-data/suppliers/list` | CommercialMasterDataWorkspace | /api/v1/master-data/* | master-data.customers.view; master-data.suppliers.view |
| Grup Supplier | `/master-data/suppliers/groups` | CommercialMasterDataWorkspace | /api/v1/master-data/* | master-data.customers.view; master-data.suppliers.view |
| Supplier Products | `/master-data/suppliers/products` | CommercialMasterDataWorkspace | /api/v1/master-data/* | master-data.customers.view; master-data.suppliers.view |
| Satuan Pengukuran | `/master-data/measurement-units` | MasterDataWorkspace | /api/v1/master-data/* | master-data.products.view; master-data.catalog.view; master-data.units.view |
| Kategori | `/master-data/categories` | MasterDataWorkspace | /api/v1/master-data/* | master-data.products.view; master-data.catalog.view; master-data.units.view |
| Brand | `/master-data/brands` | MasterDataWorkspace | /api/v1/master-data/* | master-data.products.view; master-data.catalog.view; master-data.units.view |
| Dashboard Penjualan | `/sales/dashboard` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Quotation | `/sales/quotations` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Sales Order | `/sales/orders` | SalesWorkspace | /api/v1/sales/* | sales.orders.view; sales.delivery-orders.view |
| Delivery Order | `/sales/delivery-orders` | SalesWorkspace | /api/v1/sales/* | sales.orders.view; sales.delivery-orders.view |
| Sales Invoice | `/sales/invoices` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Sales Return | `/sales/returns` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Credit Note | `/sales/credit-notes` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Customer Payment | `/sales/customer-payments` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Payment Allocation | `/sales/payment-allocations` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Customer Outstanding | `/sales/customer-outstanding` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Sales Price List | `/sales/price-lists` | CommercialMasterDataWorkspace | /api/v1/master-data/* | master-data.customers.view; master-data.suppliers.view |
| Sales Commission | `/sales/commissions` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Sales Reports | `/sales/reports` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Dashboard Pembelian | `/purchasing/dashboard` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Purchase Request | `/purchasing/requests` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Request for Quotation | `/purchasing/rfqs` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Supplier Quotation | `/purchasing/supplier-quotations` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Quotation Comparison | `/purchasing/quotation-comparison` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Purchase Order | `/purchasing/orders` | PurchasingWorkspace | /api/v1/purchasing/* | purchasing.orders.view; purchasing.receipts.view |
| Goods Receipt | `/purchasing/goods-receipts` | PurchasingWorkspace | /api/v1/purchasing/* | purchasing.orders.view; purchasing.receipts.view |
| Purchase Invoice | `/purchasing/invoices` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Purchase Return | `/purchasing/returns` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Supplier Credit Note | `/purchasing/credit-notes` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Supplier Payment | `/purchasing/supplier-payments` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Payment Allocation | `/purchasing/payment-allocations` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Supplier Outstanding | `/purchasing/supplier-outstanding` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Purchasing Reports | `/purchasing/reports` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Inventory Dashboard | `/inventory/dashboard` | InventoryWorkspace (shared dispatch; per-tab mapping requires audit) | /api/v1/inventory/* | inventory.stock.view; inventory.transfers.view |
| Stock Overview | `/inventory/stock-overview` | InventoryWorkspace (shared dispatch; per-tab mapping requires audit) | /api/v1/inventory/* | inventory.stock.view; inventory.transfers.view |
| Stock Ledger | `/inventory/stock-ledger` | InventoryWorkspace (shared dispatch; per-tab mapping requires audit) | /api/v1/inventory/* | inventory.stock.view; inventory.transfers.view |
| Stock Adjustment | `/inventory/stock-adjustment` | InventoryWorkspace (shared dispatch; per-tab mapping requires audit) | /api/v1/inventory/* | inventory.stock.view; inventory.transfers.view |
| Stock Transfer | `/inventory/stock-transfer` | InventoryWorkspace (shared dispatch; per-tab mapping requires audit) | /api/v1/inventory/* | inventory.stock.view; inventory.transfers.view |
| Stock Opname | `/inventory/stock-opname` | InventoryWorkspace (shared dispatch; per-tab mapping requires audit) | /api/v1/inventory/* | inventory.stock.view; inventory.transfers.view |
| Stock Reservation | `/inventory/stock-reservation` | InventoryWorkspace ? reservation list and permission-gated partial/full release | GET /api/v1/inventory/reservations; POST /api/v1/inventory/reservations/{reservation}/release | inventory.stock.view; inventory.stock.reserve |
| Batch/Lot Tracking | `/inventory/batch-tracking` | InventoryWorkspace (shared dispatch; per-tab mapping requires audit) | /api/v1/inventory/* | inventory.stock.view; inventory.transfers.view |
| Serial Number Tracking | `/inventory/serial-tracking` | InventoryWorkspace (shared dispatch; per-tab mapping requires audit) | /api/v1/inventory/* | inventory.stock.view; inventory.transfers.view |
| Stock Valuation | `/inventory/stock-valuation` | InventoryWorkspace (shared dispatch; per-tab mapping requires audit) | /api/v1/inventory/* | inventory.stock.view; inventory.transfers.view |
| Reorder Management | `/inventory/reorder-management` | InventoryWorkspace (shared dispatch; per-tab mapping requires audit) | /api/v1/inventory/* | inventory.stock.view; inventory.transfers.view |
| Inventory Reports | `/inventory/reports` | InventoryWorkspace (shared dispatch; per-tab mapping requires audit) | /api/v1/inventory/* | inventory.stock.view; inventory.transfers.view |
| Warehouse List | `/warehouse/list` | OrganizationWorkspace | /api/v1/organization/* | organization.profile.view; organization.branches.view; organization.currencies.view; organization.warehouses.view |
| Warehouse Locations | `/warehouse/locations` | InventoryWorkspace (shared dispatch; per-tab mapping requires audit) | /api/v1/inventory/* | inventory.stock.view; inventory.transfers.view |
| Bin/Rack Management | `/warehouse/bins` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Putaway | `/warehouse/putaway` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Picking | `/warehouse/picking` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Packing | `/warehouse/packing` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Internal Transfer | `/warehouse/internal-transfer` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Warehouse Reports | `/warehouse/reports` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Dashboard Absensi | `/attendance/dashboard` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Presensi Harian | `/attendance/daily` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Clock In/Out | `/attendance/clock` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Rekap Kehadiran | `/attendance/summary` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Kalender Absensi | `/attendance/calendar` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Jadwal Kerja | `/attendance/work-schedules` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Shift Management | `/attendance/shifts` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Shift Assignment | `/attendance/shift-assignments` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Shift Rotation | `/attendance/shift-rotations` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Attendance Rules | `/attendance/rules` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Toleransi Keterlambatan | `/attendance/late-tolerance` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Lembur | `/attendance/overtime` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Pengajuan Izin | `/attendance/leave-permissions` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Persetujuan Izin | `/attendance/leave-approvals` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Pengajuan Cuti | `/attendance/leave-requests` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Persetujuan Cuti | `/attendance/leave-request-approvals` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Saldo Cuti | `/attendance/leave-balances` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Hari Libur | `/attendance/holidays` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Hari Kerja | `/attendance/work-days` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Lokasi Kerja | `/attendance/work-locations` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Attendance Device/Integration | `/attendance/devices` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Koreksi Absensi | `/attendance/corrections` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Approval Absensi | `/attendance/approvals` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Monitoring Kehadiran | `/attendance/monitoring` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Laporan Absensi | `/attendance/reports` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Dashboard Keuangan | `/finance/dashboard` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Kas & Bank | `/finance/cash-bank` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Cash In | `/finance/cash-in` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Cash Out | `/finance/cash-out` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Bank Transfer | `/finance/bank-transfers` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Bank Reconciliation | `/finance/bank-reconciliation` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| AR | `/finance/ar` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| AP | `/finance/ap` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Customer Receipts | `/finance/customer-receipts` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Supplier Payments | `/finance/supplier-payments` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Payment Methods | `/finance/payment-methods` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Financial Reports | `/finance/reports` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Dashboard Akuntansi | `/accounting/dashboard` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Chart of Accounts | `/accounting/chart-of-accounts` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Journal Entry | `/accounting/journal-entries` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| General Ledger | `/accounting/general-ledger` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Trial Balance | `/accounting/trial-balance` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Profit & Loss | `/accounting/profit-loss` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Balance Sheet | `/accounting/balance-sheet` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Cash Flow | `/accounting/cash-flow` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Financial Period | `/accounting/financial-periods` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Period Closing | `/accounting/period-closing` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Accounting Reports | `/accounting/reports` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Tax Dashboard | `/tax/dashboard` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Tax Profile | `/tax/profile` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Tax Types | `/tax/types` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Tax Codes | `/tax/codes` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Tax Rates | `/tax/rates` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Tax Rules | `/tax/rules` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Input Tax | `/tax/input` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Output Tax | `/tax/output` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Tax Transactions | `/tax/transactions` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Tax Reports | `/tax/reports` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Manufacturing Dashboard | `/manufacturing/dashboard` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| BOM | `/manufacturing/bom` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Production Order | `/manufacturing/production-orders` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Material Planning | `/manufacturing/material-planning` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Material Issue | `/manufacturing/material-issue` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| WIP | `/manufacturing/wip` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Production Receipt | `/manufacturing/production-receipts` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| By-product | `/manufacturing/by-products` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Scrap & Waste | `/manufacturing/scrap-waste` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Manufacturing Reports | `/manufacturing/reports` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Asset List | `/fixed-assets/list` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Asset Categories | `/fixed-assets/categories` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Asset Acquisition | `/fixed-assets/acquisitions` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Asset Depreciation | `/fixed-assets/depreciation` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Asset Transfer | `/fixed-assets/transfers` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Asset Disposal | `/fixed-assets/disposals` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Asset Reports | `/fixed-assets/reports` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Dashboard HR | `/hr-payroll/dashboard` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Employee | `/hr-payroll/employees` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Employee Documents | `/hr-payroll/employee-documents` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Departments | `/hr-payroll/departments` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Positions | `/hr-payroll/positions` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Organization Structure | `/hr-payroll/organization-structure` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Employment Contracts | `/hr-payroll/contracts` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Salary Components | `/hr-payroll/salary-components` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Payroll | `/hr-payroll/payroll` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Payroll Period | `/hr-payroll/periods` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Payroll Calculation | `/hr-payroll/calculation` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Payroll Approval | `/hr-payroll/approval` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Payslip | `/hr-payroll/payslips` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| HR Reports | `/hr-payroll/reports` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Sales Reports | `/reports/sales` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Purchasing Reports | `/reports/purchasing` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Inventory Reports | `/reports/inventory` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Warehouse Reports | `/reports/warehouse` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Attendance Reports | `/reports/attendance` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| HR Reports | `/reports/hr` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Payroll Reports | `/reports/payroll` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Financial Reports | `/reports/financial` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Accounting Reports | `/reports/accounting` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Tax Reports | `/reports/tax` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Manufacturing Reports | `/reports/manufacturing` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Custom Reports | `/reports/custom` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Company Profile | `/settings/company-profile` | OrganizationWorkspace | /api/v1/organization/* | organization.profile.view; organization.branches.view; organization.currencies.view; organization.warehouses.view |
| Branch Management | `/settings/branches` | OrganizationWorkspace | /api/v1/organization/* | organization.profile.view; organization.branches.view; organization.currencies.view; organization.warehouses.view |
| User Management | `/settings/users` | IdentityWorkspace | /api/v1/identity/* | identity.users.view; identity.roles.view |
| Roles | `/settings/roles` | IdentityWorkspace | /api/v1/identity/* | identity.users.view; identity.roles.view |
| Permissions | `/settings/permissions` | IdentityWorkspace | /api/v1/identity/* | identity.users.view; identity.roles.view |
| Numbering & Document Sequence | `/settings/numbering` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Currency | `/settings/currencies` | OrganizationWorkspace | /api/v1/organization/* | organization.profile.view; organization.branches.view; organization.currencies.view; organization.warehouses.view |
| Units | `/settings/units` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Tax Settings | `/settings/tax` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Payment Settings | `/settings/payments` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Inventory Settings | `/settings/inventory` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Attendance Settings | `/settings/attendance` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| HR Settings | `/settings/hr` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Payroll Settings | `/settings/payroll` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Accounting Settings | `/settings/accounting` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Approval Workflow | `/settings/approval-workflow` | ApprovalWorkspace | /api/v1/workflow/* | workflow.definitions.view |
| Notification Settings | `/settings/notifications` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Email Preferences | `/settings/email-preferences` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Push Preferences & Devices | `/settings/push-preferences` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Email Provider Configuration | `/settings/email-provider` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Notification Delivery History | `/settings/notification-history` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Print Templates | `/settings/print-templates` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |
| Audit Logs | `/settings/audit-logs` | MenuPage fallback | Belum ditemukan dalam dispatch aktif | Belum diverifikasi / belum tersedia |

## System-wide observations

1. The sidebar catalog contains routes that currently fall through to the generic `MenuPage`. This fallback is not a business feature and must remain visibly marked as not implemented.
2. The dashboard formerly displayed the first nine flattened menu leaves regardless of implementation status and user permissions. CHG-ERP-001 replaces this with an explicit allowlist of active workspace shortcuts filtered by the authenticated user's seeded permission codes (or super-admin status).
3. `IdentityPermissionSeeder.php` currently seeds 47 permission codes across identity, organization, master data, sales, purchasing, workflow, inventory and notifications. The remaining menu domains do not yet have matching permission codes in this seeder.
4. API route grouping under `auth:sanctum` does not by itself prove per-action authorization. Each controller action must be checked for Gates/Policies and company/branch/warehouse scoping.
5. No permission code is added by this inventory. New codes require an approved permission matrix in the Master ERP Document and synchronized seeder, backend authorization, role assignment UI, frontend visibility and tests.

## Acceptance follow-up

For every row marked as a workspace, verify:
- exact page-to-tab/component mapping (no broad catch-all dispatch that silently opens the wrong tab);
- matching API endpoint and request/response schema;
- view/manage permission checks in UI and backend;
- branch/warehouse scoping;
- loading, empty, error, validation, submit and retry states;
- server-side filtering/pagination where applicable;
- create/edit/detail/post/cancel lifecycle and transaction invariants;
- automated tests and browser UAT.

For every row marked `MenuPage fallback`, keep it marked as not implemented until its source process, policy, API, permission, database, UI and tests have been delivered together.


### Route addition after CHG-INV-023

- `/inventory/reconciliation` ? InventoryWorkspace read-only reconciliation report; GET `/api/v1/inventory/reconciliation`; permission `inventory.stock.view`.
