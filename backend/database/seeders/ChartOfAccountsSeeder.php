<?php

namespace Database\Seeders;

use App\Models\ChartOfAccount;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Baseline Indonesian company chart of accounts.
 *
 * Idempotent: account_code is the stable key. Existing account IDs and
 * references are preserved; names, classifications and hierarchy are aligned
 * with this baseline when the seeder is rerun.
 */
class ChartOfAccountsSeeder extends Seeder
{
    /**
     * @var array<int, array{code:string,name:string,type:string,balance:string,parent:?string,control:bool}>
     */
    private const ACCOUNTS = [
        // ASSETS
        ['code' => '1000', 'name' => 'ASET', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => null, 'control' => true],
        ['code' => '1100', 'name' => 'Aset Lancar', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1000', 'control' => true],
        ['code' => '1110', 'name' => 'Kas dan Setara Kas', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1100', 'control' => true],
        ['code' => '1111', 'name' => 'Kas Kecil', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1110', 'control' => false],
        ['code' => '1112', 'name' => 'Kas Besar', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1110', 'control' => false],
        ['code' => '1113', 'name' => 'Bank - Operasional', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1110', 'control' => false],
        ['code' => '1114', 'name' => 'Bank - Payroll', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1110', 'control' => false],
        ['code' => '1115', 'name' => 'Deposito Jangka Pendek', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1110', 'control' => false],
        ['code' => '1120', 'name' => 'Piutang Usaha', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1100', 'control' => true],
        ['code' => '1121', 'name' => 'Piutang Usaha - Customer', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1120', 'control' => false],
        ['code' => '1122', 'name' => 'Cadangan Kerugian Piutang', 'type' => 'ASSET', 'balance' => 'CREDIT', 'parent' => '1120', 'control' => false],
        ['code' => '1130', 'name' => 'Piutang Non-Usaha', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1100', 'control' => true],
        ['code' => '1131', 'name' => 'Piutang Karyawan', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1130', 'control' => false],
        ['code' => '1132', 'name' => 'Piutang kepada Pihak Berelasi', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1130', 'control' => false],
        ['code' => '1140', 'name' => 'Persediaan', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1100', 'control' => true],
        ['code' => '1141', 'name' => 'Persediaan Bahan Baku', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1140', 'control' => false],
        ['code' => '1142', 'name' => 'Persediaan Barang Dalam Proses', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1140', 'control' => false],
        ['code' => '1143', 'name' => 'Persediaan Barang Jadi', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1140', 'control' => false],
        ['code' => '1144', 'name' => 'Persediaan Barang Dagang', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1140', 'control' => false],
        ['code' => '1145', 'name' => 'Persediaan Suku Cadang dan Bahan Penolong', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1140', 'control' => false],
        ['code' => '1150', 'name' => 'Pajak Dibayar di Muka', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1100', 'control' => true],
        ['code' => '1151', 'name' => 'PPN Masukan', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1150', 'control' => false],
        ['code' => '1152', 'name' => 'PPh Dibayar di Muka', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1150', 'control' => false],
        ['code' => '1160', 'name' => 'Biaya Dibayar di Muka', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1100', 'control' => true],
        ['code' => '1161', 'name' => 'Sewa Dibayar di Muka', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1160', 'control' => false],
        ['code' => '1162', 'name' => 'Asuransi Dibayar di Muka', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1160', 'control' => false],
        ['code' => '1200', 'name' => 'Investasi', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1000', 'control' => true],
        ['code' => '1210', 'name' => 'Investasi Jangka Pendek', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1200', 'control' => true],
        ['code' => '1211', 'name' => 'Investasi Surat Berharga Jangka Pendek', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1210', 'control' => false],
        ['code' => '1220', 'name' => 'Investasi Jangka Panjang', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1200', 'control' => true],
        ['code' => '1221', 'name' => 'Investasi pada Entitas Anak', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1220', 'control' => false],
        ['code' => '1222', 'name' => 'Investasi pada Entitas Asosiasi', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1220', 'control' => false],
        ['code' => '1223', 'name' => 'Investasi pada Pihak Lain', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1220', 'control' => false],
        ['code' => '1300', 'name' => 'Aset Tetap', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1000', 'control' => true],
        ['code' => '1310', 'name' => 'Tanah', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1300', 'control' => false],
        ['code' => '1320', 'name' => 'Bangunan', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1300', 'control' => false],
        ['code' => '1330', 'name' => 'Mesin dan Peralatan', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1300', 'control' => false],
        ['code' => '1340', 'name' => 'Kendaraan', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1300', 'control' => false],
        ['code' => '1350', 'name' => 'Peralatan Kantor', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1300', 'control' => false],
        ['code' => '1390', 'name' => 'Akumulasi Penyusutan Aset Tetap', 'type' => 'ASSET', 'balance' => 'CREDIT', 'parent' => '1300', 'control' => true],
        ['code' => '1391', 'name' => 'Akumulasi Penyusutan Bangunan', 'type' => 'ASSET', 'balance' => 'CREDIT', 'parent' => '1390', 'control' => false],
        ['code' => '1392', 'name' => 'Akumulasi Penyusutan Mesin dan Peralatan', 'type' => 'ASSET', 'balance' => 'CREDIT', 'parent' => '1390', 'control' => false],
        ['code' => '1393', 'name' => 'Akumulasi Penyusutan Kendaraan', 'type' => 'ASSET', 'balance' => 'CREDIT', 'parent' => '1390', 'control' => false],
        ['code' => '1394', 'name' => 'Akumulasi Penyusutan Peralatan Kantor', 'type' => 'ASSET', 'balance' => 'CREDIT', 'parent' => '1390', 'control' => false],
        ['code' => '1400', 'name' => 'Aset Tidak Berwujud dan Lainnya', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1000', 'control' => true],
        ['code' => '1410', 'name' => 'Aset Tidak Berwujud', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1400', 'control' => false],
        ['code' => '1420', 'name' => 'Aset Pajak Tangguhan', 'type' => 'ASSET', 'balance' => 'DEBIT', 'parent' => '1400', 'control' => false],

        // LIABILITIES
        ['code' => '2000', 'name' => 'LIABILITAS', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => null, 'control' => true],
        ['code' => '2100', 'name' => 'Liabilitas Jangka Pendek', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2000', 'control' => true],
        ['code' => '2110', 'name' => 'Utang Usaha', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2100', 'control' => true],
        ['code' => '2111', 'name' => 'Utang Usaha - Supplier', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2110', 'control' => false],
        ['code' => '2120', 'name' => 'Utang Beban', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2100', 'control' => true],
        ['code' => '2121', 'name' => 'Utang Gaji dan Upah', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2120', 'control' => false],
        ['code' => '2122', 'name' => 'Utang Bonus dan Insentif', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2120', 'control' => false],
        ['code' => '2123', 'name' => 'Utang Bunga', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2120', 'control' => false],
        ['code' => '2124', 'name' => 'Utang Dividen', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2120', 'control' => false],
        ['code' => '2130', 'name' => 'Utang Pajak', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2100', 'control' => true],
        ['code' => '2131', 'name' => 'PPN Keluaran', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2130', 'control' => false],
        ['code' => '2132', 'name' => 'Utang PPh 21', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2130', 'control' => false],
        ['code' => '2133', 'name' => 'Utang PPh 23', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2130', 'control' => false],
        ['code' => '2134', 'name' => 'Utang PPh 25/29', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2130', 'control' => false],
        ['code' => '2140', 'name' => 'Pendapatan Diterima di Muka', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2100', 'control' => false],
        ['code' => '2150', 'name' => 'Uang Muka Pelanggan', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2100', 'control' => false],
        ['code' => '2160', 'name' => 'Utang kepada Pemegang Saham/Pihak Berelasi', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2100', 'control' => false],
        ['code' => '2200', 'name' => 'Liabilitas Jangka Panjang', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2000', 'control' => true],
        ['code' => '2210', 'name' => 'Pinjaman Bank Jangka Panjang', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2200', 'control' => false],
        ['code' => '2220', 'name' => 'Utang Pembiayaan', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2200', 'control' => false],
        ['code' => '2230', 'name' => 'Liabilitas Sewa', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2200', 'control' => false],
        ['code' => '2240', 'name' => 'Liabilitas Imbalan Kerja', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2200', 'control' => false],
        ['code' => '2250', 'name' => 'Liabilitas Pajak Tangguhan', 'type' => 'LIABILITY', 'balance' => 'CREDIT', 'parent' => '2200', 'control' => false],

        // EQUITY / INVESTOR CAPITAL
        ['code' => '3000', 'name' => 'EKUITAS', 'type' => 'EQUITY', 'balance' => 'CREDIT', 'parent' => null, 'control' => true],
        ['code' => '3100', 'name' => 'Modal Pemilik dan Pemegang Saham', 'type' => 'EQUITY', 'balance' => 'CREDIT', 'parent' => '3000', 'control' => true],
        ['code' => '3110', 'name' => 'Modal Disetor', 'type' => 'EQUITY', 'balance' => 'CREDIT', 'parent' => '3100', 'control' => true],
        ['code' => '3111', 'name' => 'Modal Saham Biasa', 'type' => 'EQUITY', 'balance' => 'CREDIT', 'parent' => '3110', 'control' => false],
        ['code' => '3112', 'name' => 'Modal Saham Preferen', 'type' => 'EQUITY', 'balance' => 'CREDIT', 'parent' => '3110', 'control' => false],
        ['code' => '3113', 'name' => 'Setoran Modal Investor', 'type' => 'EQUITY', 'balance' => 'CREDIT', 'parent' => '3110', 'control' => false],
        ['code' => '3120', 'name' => 'Tambahan Modal Disetor / Agio Saham', 'type' => 'EQUITY', 'balance' => 'CREDIT', 'parent' => '3100', 'control' => false],
        ['code' => '3130', 'name' => 'Uang Muka Setoran Modal', 'type' => 'EQUITY', 'balance' => 'CREDIT', 'parent' => '3100', 'control' => false],
        ['code' => '3200', 'name' => 'Saldo Laba', 'type' => 'EQUITY', 'balance' => 'CREDIT', 'parent' => '3000', 'control' => true],
        ['code' => '3210', 'name' => 'Laba Ditahan', 'type' => 'EQUITY', 'balance' => 'CREDIT', 'parent' => '3200', 'control' => false],
        ['code' => '3220', 'name' => 'Laba/Rugi Tahun Berjalan', 'type' => 'EQUITY', 'balance' => 'CREDIT', 'parent' => '3200', 'control' => false],
        ['code' => '3300', 'name' => 'Distribusi kepada Pemilik', 'type' => 'EQUITY', 'balance' => 'DEBIT', 'parent' => '3000', 'control' => true],
        ['code' => '3310', 'name' => 'Dividen Diumumkan', 'type' => 'EQUITY', 'balance' => 'DEBIT', 'parent' => '3300', 'control' => false],
        ['code' => '3320', 'name' => 'Prive Pemilik', 'type' => 'EQUITY', 'balance' => 'DEBIT', 'parent' => '3300', 'control' => false],
        ['code' => '3400', 'name' => 'Komponen Ekuitas Lainnya', 'type' => 'EQUITY', 'balance' => 'CREDIT', 'parent' => '3000', 'control' => true],
        ['code' => '3410', 'name' => 'Cadangan Umum', 'type' => 'EQUITY', 'balance' => 'CREDIT', 'parent' => '3400', 'control' => false],
        ['code' => '3420', 'name' => 'Penghasilan Komprehensif Lain', 'type' => 'EQUITY', 'balance' => 'CREDIT', 'parent' => '3400', 'control' => false],

        // REVENUE
        ['code' => '4000', 'name' => 'PENDAPATAN', 'type' => 'REVENUE', 'balance' => 'CREDIT', 'parent' => null, 'control' => true],
        ['code' => '4100', 'name' => 'Pendapatan Usaha', 'type' => 'REVENUE', 'balance' => 'CREDIT', 'parent' => '4000', 'control' => true],
        ['code' => '4110', 'name' => 'Penjualan Barang', 'type' => 'REVENUE', 'balance' => 'CREDIT', 'parent' => '4100', 'control' => false],
        ['code' => '4120', 'name' => 'Pendapatan Jasa', 'type' => 'REVENUE', 'balance' => 'CREDIT', 'parent' => '4100', 'control' => false],
        ['code' => '4130', 'name' => 'Pendapatan Proyek', 'type' => 'REVENUE', 'balance' => 'CREDIT', 'parent' => '4100', 'control' => false],
        ['code' => '4140', 'name' => 'Pendapatan Sewa', 'type' => 'REVENUE', 'balance' => 'CREDIT', 'parent' => '4100', 'control' => false],
        ['code' => '4200', 'name' => 'Retur dan Potongan Penjualan', 'type' => 'REVENUE', 'balance' => 'DEBIT', 'parent' => '4000', 'control' => true],
        ['code' => '4210', 'name' => 'Retur Penjualan', 'type' => 'REVENUE', 'balance' => 'DEBIT', 'parent' => '4200', 'control' => false],
        ['code' => '4220', 'name' => 'Diskon Penjualan', 'type' => 'REVENUE', 'balance' => 'DEBIT', 'parent' => '4200', 'control' => false],
        ['code' => '4300', 'name' => 'Pendapatan Lain-lain', 'type' => 'REVENUE', 'balance' => 'CREDIT', 'parent' => '4000', 'control' => true],
        ['code' => '4310', 'name' => 'Pendapatan Bunga', 'type' => 'REVENUE', 'balance' => 'CREDIT', 'parent' => '4300', 'control' => false],
        ['code' => '4320', 'name' => 'Keuntungan Selisih Kurs', 'type' => 'REVENUE', 'balance' => 'CREDIT', 'parent' => '4300', 'control' => false],
        ['code' => '4330', 'name' => 'Keuntungan Pelepasan Aset', 'type' => 'REVENUE', 'balance' => 'CREDIT', 'parent' => '4300', 'control' => false],
        ['code' => '4340', 'name' => 'Pendapatan Dividen Investasi', 'type' => 'REVENUE', 'balance' => 'CREDIT', 'parent' => '4300', 'control' => false],

        // EXPENSES
        ['code' => '5000', 'name' => 'BEBAN POKOK DAN BIAYA LANGSUNG', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => null, 'control' => true],
        ['code' => '5100', 'name' => 'Harga Pokok Penjualan', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5000', 'control' => true],
        ['code' => '5110', 'name' => 'HPP Barang Dagang', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5100', 'control' => false],
        ['code' => '5120', 'name' => 'Biaya Bahan Baku Terpakai', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5100', 'control' => false],
        ['code' => '5130', 'name' => 'Biaya Tenaga Kerja Langsung', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5100', 'control' => false],
        ['code' => '5140', 'name' => 'Biaya Overhead Pabrik', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5100', 'control' => false],
        ['code' => '5200', 'name' => 'Beban Operasional', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => null, 'control' => true],
        ['code' => '5210', 'name' => 'Beban Gaji dan Tunjangan', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5200', 'control' => false],
        ['code' => '5220', 'name' => 'Beban Sewa', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5200', 'control' => false],
        ['code' => '5230', 'name' => 'Beban Listrik, Air, dan Internet', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5200', 'control' => false],
        ['code' => '5240', 'name' => 'Beban Transportasi dan Perjalanan', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5200', 'control' => false],
        ['code' => '5250', 'name' => 'Beban Pemasaran', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5200', 'control' => false],
        ['code' => '5260', 'name' => 'Beban Administrasi dan Umum', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5200', 'control' => false],
        ['code' => '5270', 'name' => 'Beban Penyusutan', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5200', 'control' => false],
        ['code' => '5280', 'name' => 'Beban Pemeliharaan dan Perbaikan', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5200', 'control' => false],
        ['code' => '5290', 'name' => 'Beban Pajak dan Perizinan', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5200', 'control' => false],
        ['code' => '5300', 'name' => 'Beban Keuangan', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => null, 'control' => true],
        ['code' => '5310', 'name' => 'Beban Bunga Pinjaman', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5300', 'control' => false],
        ['code' => '5320', 'name' => 'Kerugian Selisih Kurs', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5300', 'control' => false],
        ['code' => '5330', 'name' => 'Kerugian Pelepasan Aset', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => '5300', 'control' => false],
        ['code' => '5400', 'name' => 'Beban Pajak Penghasilan', 'type' => 'EXPENSE', 'balance' => 'DEBIT', 'parent' => null, 'control' => false],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $idsByCode = [];

            foreach (self::ACCOUNTS as $account) {
                $record = ChartOfAccount::query()->updateOrCreate(
                    ['account_code' => $account['code']],
                    [
                        'account_name' => $account['name'],
                        'account_type' => $account['type'],
                        'normal_balance' => $account['balance'],
                        'is_control_account' => $account['control'],
                        'is_active' => true,
                    ]
                );

                $idsByCode[$account['code']] = $record->id;
            }

            foreach (self::ACCOUNTS as $account) {
                ChartOfAccount::query()
                    ->whereKey($idsByCode[$account['code']])
                    ->update([
                        'parent_id' => $account['parent'] === null
                            ? null
                            : $idsByCode[$account['parent']],
                    ]);
            }
        });

        $this->command?->info('Chart of Accounts seeded: '.count(self::ACCOUNTS).' accounts.');
    }
}
