<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class IdentityPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['code' => 'identity.users.view', 'name' => 'Melihat pengguna', 'module' => 'identity'],
            ['code' => 'identity.users.manage', 'name' => 'Mengelola pengguna', 'module' => 'identity'],
            ['code' => 'identity.roles.view', 'name' => 'Melihat peran dan hak akses', 'module' => 'identity'],
            ['code' => 'identity.roles.manage', 'name' => 'Mengelola peran dan hak akses', 'module' => 'identity'],
            ['code' => 'organization.profile.view', 'name' => 'Melihat profil perusahaan', 'module' => 'organization'],
            ['code' => 'organization.profile.manage', 'name' => 'Mengelola profil perusahaan', 'module' => 'organization'],
            ['code' => 'organization.branches.view', 'name' => 'Melihat cabang', 'module' => 'organization'],
            ['code' => 'organization.branches.manage', 'name' => 'Mengelola cabang', 'module' => 'organization'],
            ['code' => 'organization.warehouses.view', 'name' => 'Melihat gudang', 'module' => 'organization'],
            ['code' => 'organization.warehouses.manage', 'name' => 'Mengelola gudang', 'module' => 'organization'],
            ['code' => 'organization.currencies.view', 'name' => 'Melihat mata uang', 'module' => 'organization'],
            ['code' => 'organization.currencies.manage', 'name' => 'Mengelola mata uang', 'module' => 'organization'],
            ['code' => 'organization.financial-periods.view', 'name' => 'Melihat periode keuangan', 'module' => 'organization'],
            ['code' => 'organization.financial-periods.manage', 'name' => 'Mengelola periode keuangan', 'module' => 'organization'],
            ['code' => 'organization.exchange-rates.view', 'name' => 'Melihat kurs mata uang', 'module' => 'organization'],
            ['code' => 'organization.exchange-rates.manage', 'name' => 'Mengelola kurs mata uang', 'module' => 'organization'],
            ['code' => 'organization.document-sequences.view', 'name' => 'Melihat konfigurasi nomor dokumen', 'module' => 'organization'],
            ['code' => 'organization.document-sequences.manage', 'name' => 'Mengelola konfigurasi nomor dokumen', 'module' => 'organization'],
            ['code' => 'master-data.catalog.view', 'name' => 'Melihat kategori dan merek', 'module' => 'master-data'],
            ['code' => 'master-data.catalog.manage', 'name' => 'Mengelola kategori dan merek', 'module' => 'master-data'],
            ['code' => 'master-data.units.view', 'name' => 'Melihat satuan dan konversi', 'module' => 'master-data'],
            ['code' => 'master-data.units.manage', 'name' => 'Mengelola satuan dan konversi', 'module' => 'master-data'],
            ['code' => 'master-data.products.view', 'name' => 'Melihat produk', 'module' => 'master-data'],
            ['code' => 'master-data.products.manage', 'name' => 'Mengelola produk', 'module' => 'master-data'],
            ['code' => 'master-data.customers.view', 'name' => 'Melihat pelanggan dan price list', 'module' => 'master-data'],
            ['code' => 'master-data.customers.manage', 'name' => 'Mengelola pelanggan dan price list', 'module' => 'master-data'],
            ['code' => 'master-data.suppliers.view', 'name' => 'Melihat supplier dan produk supplier', 'module' => 'master-data'],
            ['code' => 'master-data.suppliers.manage', 'name' => 'Mengelola supplier dan produk supplier', 'module' => 'master-data'],
            ['code' => 'sales.orders.view', 'name' => 'Melihat Sales Order', 'module' => 'sales'],
            ['code' => 'sales.orders.manage', 'name' => 'Mengelola Sales Order', 'module' => 'sales'],
            ['code' => 'sales.delivery-orders.view', 'name' => 'Melihat Delivery Order', 'module' => 'sales'],
            ['code' => 'sales.delivery-orders.manage', 'name' => 'Mengelola Delivery Order', 'module' => 'sales'],
            ['code' => 'purchasing.requests.view', 'name' => 'Melihat Purchase Request', 'module' => 'purchasing'],
            ['code' => 'purchasing.requests.manage', 'name' => 'Mengelola Purchase Request', 'module' => 'purchasing'],
            ['code' => 'purchasing.rfqs.view', 'name' => 'Melihat RFQ', 'module' => 'purchasing'],
            ['code' => 'purchasing.rfqs.manage', 'name' => 'Mengelola RFQ', 'module' => 'purchasing'],
            ['code' => 'purchasing.quotations.view', 'name' => 'Melihat Supplier Quotation', 'module' => 'purchasing'],
            ['code' => 'purchasing.quotations.manage', 'name' => 'Mencatat Supplier Quotation', 'module' => 'purchasing'],
            ['code' => 'purchasing.comparisons.view', 'name' => 'Melihat Quotation Comparison', 'module' => 'purchasing'],
            ['code' => 'purchasing.comparisons.manage', 'name' => 'Mengelola Quotation Comparison', 'module' => 'purchasing'],
            ['code' => 'purchasing.orders.view', 'name' => 'Melihat Purchase Order', 'module' => 'purchasing'],
            ['code' => 'purchasing.orders.manage', 'name' => 'Mengelola Purchase Order', 'module' => 'purchasing'],
            ['code' => 'purchasing.receipts.view', 'name' => 'Melihat Goods Receipt', 'module' => 'purchasing'],
            ['code' => 'purchasing.receipts.manage', 'name' => 'Mencatat Goods Receipt', 'module' => 'purchasing'],
            ['code' => 'purchasing.invoices.view', 'name' => 'Melihat Purchase Invoice', 'module' => 'purchasing'],
            ['code' => 'purchasing.invoices.manage', 'name' => 'Mengelola Purchase Invoice dan matching', 'module' => 'purchasing'],
            ['code' => 'workflow.definitions.view', 'name' => 'Melihat konfigurasi workflow', 'module' => 'workflow'],
            ['code' => 'workflow.definitions.manage', 'name' => 'Mengelola versi workflow', 'module' => 'workflow'],
            ['code' => 'workflow.requests.submit', 'name' => 'Mengajukan approval', 'module' => 'workflow'],
            ['code' => 'workflow.requests.inbox', 'name' => 'Melihat approval inbox', 'module' => 'workflow'],
            ['code' => 'workflow.requests.decide', 'name' => 'Memberikan keputusan approval', 'module' => 'workflow'],
            ['code' => 'inventory.stock.view', 'name' => 'Melihat saldo dan mutasi stok', 'module' => 'inventory'],
            ['code' => 'inventory.stock.manage', 'name' => 'Mencatat penyesuaian stok', 'module' => 'inventory'],
            ['code' => 'inventory.stock.reserve', 'name' => 'Mengelola reservasi stok', 'module' => 'inventory'],
            ['code' => 'inventory.transfers.view', 'name' => 'Melihat transfer stok', 'module' => 'inventory'],
            ['code' => 'inventory.transfers.manage', 'name' => 'Mengelola transfer stok', 'module' => 'inventory'],
            ['code' => 'accounting.coa.view', 'name' => 'Melihat daftar akun COA', 'module' => 'accounting'],
            ['code' => 'accounting.coa.manage', 'name' => 'Mengelola daftar akun COA', 'module' => 'accounting'],
            ['code' => 'accounting.journals.view', 'name' => 'Melihat jurnal umum', 'module' => 'accounting'],
            ['code' => 'accounting.journals.manage', 'name' => 'Membuat dan mengelola draft jurnal', 'module' => 'accounting'],
            ['code' => 'accounting.mappings.view', 'name' => 'Melihat konfigurasi pemetaan akun jurnal', 'module' => 'accounting'],
            ['code' => 'accounting.mappings.manage', 'name' => 'Membuat dan mengaktifkan versi pemetaan akun jurnal', 'module' => 'accounting'],\n            ['code' => 'accounting.taxes.view', 'name' => 'Melihat konfigurasi pajak', 'module' => 'accounting'],\n            ['code' => 'accounting.taxes.manage', 'name' => 'Mengelola konfigurasi pajak', 'module' => 'accounting'],
            ['code' => 'notifications.view', 'name' => 'Melihat notifikasi pribadi', 'module' => 'shared-services'],
        ];

        foreach ($permissions as $permission) {
            Permission::updateOrCreate(
                ['code' => $permission['code']],
                ['name' => $permission['name'], 'module' => $permission['module']]
            );
        }
    }
}
