<?php

namespace Database\Seeders;

use App\Models\AccountPostingMappingLeg;
use App\Models\AccountPostingMappingVersion;
use App\Models\ChartOfAccount;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Draft-only accounting mapping proposals.
 *
 * These templates are deliberately never activated by seeding. Account
 * selection is a starting proposal and must be reviewed against company policy,
 * tax treatment, dimensions and the source amount contract before activation.
 * Existing mapping versions and user-maintained legs are never overwritten.
 */
class AccountPostingMappingSeeder extends Seeder
{
    /**
     * Each leg references a stable COA account_code, not a database ID.
     *
     * @var array<int, array{code:string,name:string,module:string,event:string,effect:string,legs:array<int,array{side:string,account:string,description:string}>}>
     */
    private const TEMPLATES = [
        [
            'code' => 'SALES-INVOICE-RECOGNITION',
            'name' => 'Faktur Penjualan - Piutang, Pendapatan, dan PPN Keluaran',
            'module' => 'sales',
            'event' => 'sales.invoice.posted',
            'effect' => 'invoice_receivable_revenue_tax',
            'legs' => [
                ['side' => 'DEBIT', 'account' => '1121', 'description' => 'Piutang usaha pelanggan'],
                ['side' => 'CREDIT', 'account' => '4110', 'description' => 'Pendapatan penjualan - perlu pemetaan per kategori/item'],
                ['side' => 'CREDIT', 'account' => '2131', 'description' => 'PPN keluaran - hanya bila transaksi memiliki pajak terutang'],
            ],
        ],
        [
            'code' => 'SALES-INVOICE-COGS',
            'name' => 'Faktur Penjualan - Harga Pokok dan Persediaan',
            'module' => 'sales',
            'event' => 'sales.invoice.posted',
            'effect' => 'invoice_cost_of_goods_sold',
            'legs' => [
                ['side' => 'DEBIT', 'account' => '5110', 'description' => 'Harga pokok barang dagang'],
                ['side' => 'CREDIT', 'account' => '1144', 'description' => 'Persediaan barang dagang'],
            ],
        ],
        [
            'code' => 'PURCHASE-INVOICE-AP',
            'name' => 'Faktur Pembelian - Persediaan, PPN Masukan, dan Utang',
            'module' => 'purchasing',
            'event' => 'purchasing.invoice.posted',
            'effect' => 'purchase_invoice_inventory_tax_ap',
            'legs' => [
                ['side' => 'DEBIT', 'account' => '1144', 'description' => 'Persediaan barang dagang - perlu klasifikasi item'],
                ['side' => 'DEBIT', 'account' => '1151', 'description' => 'PPN masukan - hanya untuk pajak yang dapat dikreditkan'],
                ['side' => 'CREDIT', 'account' => '2111', 'description' => 'Utang usaha supplier'],
            ],
        ],
        [
            'code' => 'CUSTOMER-RECEIPT-ALLOCATION',
            'name' => 'Penerimaan Pelanggan - Kas/Bank dan Pelunasan Piutang',
            'module' => 'finance',
            'event' => 'finance.customer-receipt.allocated',
            'effect' => 'customer_receipt_allocation',
            'legs' => [
                ['side' => 'DEBIT', 'account' => '1113', 'description' => 'Bank operasional - sesuaikan rekening pembayaran'],
                ['side' => 'CREDIT', 'account' => '1121', 'description' => 'Piutang usaha pelanggan'],
            ],
        ],
        [
            'code' => 'SUPPLIER-PAYMENT-ALLOCATION',
            'name' => 'Pembayaran Supplier - Pelunasan Utang dan Kas/Bank',
            'module' => 'finance',
            'event' => 'finance.supplier-payment.allocated',
            'effect' => 'supplier_payment_allocation',
            'legs' => [
                ['side' => 'DEBIT', 'account' => '2111', 'description' => 'Utang usaha supplier'],
                ['side' => 'CREDIT', 'account' => '1113', 'description' => 'Bank operasional - sesuaikan rekening pembayaran'],
            ],
        ],
        [
            'code' => 'INVENTORY-MATERIAL-ISSUE-WIP',
            'name' => 'Pengeluaran Bahan Produksi - Persediaan ke Barang Dalam Proses',
            'module' => 'inventory',
            'event' => 'manufacturing.material.issued',
            'effect' => 'material_issue_to_wip',
            'legs' => [
                ['side' => 'DEBIT', 'account' => '1142', 'description' => 'Persediaan barang dalam proses'],
                ['side' => 'CREDIT', 'account' => '1141', 'description' => 'Persediaan bahan baku'],
            ],
        ],
        [
            'code' => 'MANUFACTURING-OUTPUT-RECEIPT',
            'name' => 'Penerimaan Hasil Produksi - Barang Jadi dari WIP',
            'module' => 'manufacturing',
            'event' => 'manufacturing.production-output.received',
            'effect' => 'production_output_receipt',
            'legs' => [
                ['side' => 'DEBIT', 'account' => '1143', 'description' => 'Persediaan barang jadi'],
                ['side' => 'CREDIT', 'account' => '1142', 'description' => 'Persediaan barang dalam proses'],
            ],
        ],
        [
            'code' => 'PAYROLL-APPROVED-BASE',
            'name' => 'Payroll Disetujui - Beban Gaji dan Utang Gaji',
            'module' => 'payroll',
            'event' => 'payroll.run.approved',
            'effect' => 'payroll_gross_salary_accrual',
            'legs' => [
                ['side' => 'DEBIT', 'account' => '5210', 'description' => 'Beban gaji dan tunjangan'],
                ['side' => 'CREDIT', 'account' => '2121', 'description' => 'Utang gaji dan upah'],
            ],
        ],
        [
            'code' => 'FIXED-ASSET-DEPRECIATION-MACHINERY',
            'name' => 'Penyusutan Aset Tetap - Mesin dan Peralatan',
            'module' => 'fixed-assets',
            'event' => 'fixed-assets.depreciation.posted',
            'effect' => 'depreciation_machinery_equipment',
            'legs' => [
                ['side' => 'DEBIT', 'account' => '5270', 'description' => 'Beban penyusutan'],
                ['side' => 'CREDIT', 'account' => '1392', 'description' => 'Akumulasi penyusutan mesin dan peralatan'],
            ],
        ],
        [
            'code' => 'INVESTOR-CAPITAL-CONTRIBUTION',
            'name' => 'Setoran Modal Investor - Kas/Bank dan Ekuitas',
            'module' => 'finance',
            'event' => 'finance.investor-capital.received',
            'effect' => 'investor_capital_contribution',
            'legs' => [
                ['side' => 'DEBIT', 'account' => '1113', 'description' => 'Bank operasional - rekening penerima harus dikonfirmasi'],
                ['side' => 'CREDIT', 'account' => '3113', 'description' => 'Setoran modal investor - klasifikasi legal/modal perlu dikonfirmasi'],
            ],
        ],
        [
            'code' => 'DIVIDEND-DECLARATION',
            'name' => 'Pengumuman Dividen - Distribusi Ekuitas dan Utang Dividen',
            'module' => 'finance',
            'event' => 'finance.dividend.declared',
            'effect' => 'dividend_declaration',
            'legs' => [
                ['side' => 'DEBIT', 'account' => '3310', 'description' => 'Dividen diumumkan'],
                ['side' => 'CREDIT', 'account' => '2124', 'description' => 'Utang dividen'],
            ],
        ],
        [
            'code' => 'DIVIDEND-PAYMENT',
            'name' => 'Pembayaran Dividen - Pelunasan Utang Dividen',
            'module' => 'finance',
            'event' => 'finance.dividend.paid',
            'effect' => 'dividend_payment',
            'legs' => [
                ['side' => 'DEBIT', 'account' => '2124', 'description' => 'Utang dividen'],
                ['side' => 'CREDIT', 'account' => '1113', 'description' => 'Bank operasional - rekening pembayaran harus dikonfirmasi'],
            ],
        ],
    ];

    public function run(): void
    {
        $created = 0;
        $skipped = [];

        DB::transaction(function () use (&$created, &$skipped): void {
            $accounts = ChartOfAccount::query()
                ->whereIn('account_code', collect(self::TEMPLATES)->flatMap(
                    fn (array $template) => collect($template['legs'])->pluck('account')
                )->unique())
                ->where('is_active', true)
                ->whereDoesntHave('children')
                ->get()
                ->keyBy('account_code');

            foreach (self::TEMPLATES as $template) {
                $missing = collect($template['legs'])->pluck('account')->unique()
                    ->reject(fn (string $code) => $accounts->has($code))->values();

                if ($missing->isNotEmpty()) {
                    $skipped[] = $template['code'].' (COA tidak tersedia/aktif/leaf: '.$missing->implode(', ').')';
                    continue;
                }

                $mapping = AccountPostingMappingVersion::query()->firstOrCreate(
                    ['mapping_code' => $template['code'], 'version' => 1],
                    [
                        'mapping_name' => $template['name'],
                        'source_module' => $template['module'],
                        'source_event_key' => $template['event'],
                        'event_schema_version' => '1',
                        'effect_key' => $template['effect'],
                        'effective_from' => now()->toDateString(),
                        'effective_to' => null,
                        'status' => 'draft',
                    ]
                );

                if ($mapping->wasRecentlyCreated) {
                    foreach ($template['legs'] as $index => $leg) {
                        AccountPostingMappingLeg::query()->create([
                            'mapping_version_id' => $mapping->id,
                            'line_no' => $index + 1,
                            'side' => $leg['side'],
                            'account_id' => $accounts[$leg['account']]->id,
                            'description' => $leg['description'],
                        ]);
                    }
                    $created++;
                }
            }
        });

        $this->command?->info("Account posting mapping templates created: {$created} (draft only).");
        foreach ($skipped as $message) {
            $this->command?->warn('Skipped '.$message);
        }
    }
}
