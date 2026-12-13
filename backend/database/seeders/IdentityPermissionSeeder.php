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
            ['code' => 'purchasing.orders.view', 'name' => 'Melihat Purchase Order', 'module' => 'purchasing'],
            ['code' => 'purchasing.orders.manage', 'name' => 'Mengelola Purchase Order', 'module' => 'purchasing'],
            ['code' => 'purchasing.receipts.view', 'name' => 'Melihat Goods Receipt', 'module' => 'purchasing'],
            ['code' => 'purchasing.receipts.manage', 'name' => 'Mencatat Goods Receipt', 'module' => 'purchasing'],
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
            ['code' => 'notifications.view', 'name' => 'Melihat notifikasi pribadi', 'module' => 'shared-services'],
            ['code' => 'accounting.coa.view', 'name' => 'Melihat bagan akun', 'module' => 'accounting'],
            ['code' => 'accounting.coa.manage', 'name' => 'Mengelola bagan akun', 'module' => 'accounting'],
            ['code' => 'accounting.journals.view', 'name' => 'Melihat jurnal umum', 'module' => 'accounting'],
            ['code' => 'accounting.ledger.view', 'name' => 'Melihat buku besar', 'module' => 'accounting'],
            ['code' => 'accounting.trial-balance.view', 'name' => 'Melihat neraca saldo', 'module' => 'accounting'],
            ['code' => 'accounting.journals.manage', 'name' => 'Membuat jurnal umum', 'module' => 'accounting'],
            ['code' => 'accounting.journals.post', 'name' => 'Memposting jurnal umum', 'module' => 'accounting'],
            ['code' => 'accounting.journals.reverse', 'name' => 'Membalik jurnal umum', 'module' => 'accounting'],
            ['code' => 'finance.cash-bank.view', 'name' => 'Melihat akun dan transaksi kas bank', 'module' => 'finance'],
            ['code' => 'finance.cash-bank.manage', 'name' => 'Mengelola akun dan transaksi kas bank', 'module' => 'finance'],
            ['code' => 'finance.bank-transfers.duplicate.override', 'name' => 'Menyetujui override duplikasi Bank Transfer', 'module' => 'finance'],
            ['code' => 'finance.bank-reconciliation.view', 'name' => 'Melihat rekonsiliasi bank', 'module' => 'finance'],
            ['code' => 'finance.bank-reconciliation.manage', 'name' => 'Mengelola rekonsiliasi bank', 'module' => 'finance'],
            ['code' => 'finance.receipts-payments.view', 'name' => 'Melihat receipt dan supplier payment', 'module' => 'finance'],
            ['code' => 'finance.receipts-payments.manage', 'name' => 'Mengelola receipt dan supplier payment', 'module' => 'finance'],
            ['code' => 'sales.invoices.view', 'name' => 'Melihat Sales Invoice', 'module' => 'sales'],
            ['code' => 'sales.invoices.manage', 'name' => 'Mengelola Sales Invoice', 'module' => 'sales'],
            ['code' => 'purchasing.invoices.view', 'name' => 'Melihat Purchase Invoice', 'module' => 'purchasing'],
            ['code' => 'purchasing.invoices.manage', 'name' => 'Mengelola Purchase Invoice', 'module' => 'purchasing'],
        ];

        foreach ($permissions as $permission) {
            Permission::updateOrCreate(
                ['code' => $permission['code']],
                ['name' => $permission['name'], 'module' => $permission['module']]
            );
        }
    }
}
