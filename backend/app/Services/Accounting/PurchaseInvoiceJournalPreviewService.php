<?php

namespace App\Services\Accounting;

use App\Models\AccountPostingMappingVersion;
use App\Models\ChartOfAccount;
use App\Models\FinancialPeriod;
use App\Models\ProductCategoryAccountMapping;
use App\Models\PurchaseInvoice;
use App\Support\DecimalAmount;
use Illuminate\Validation\ValidationException;

class PurchaseInvoiceJournalPreviewService
{
    public function preview(PurchaseInvoice $invoice): array
    {
        $invoice->loadMissing(['currency', 'supplier', 'items.product.category']);
        if ($invoice->matching_status !== 'matched') {
            throw ValidationException::withMessages(['matching_status' => 'Purchase Invoice harus berstatus matched sebelum preview jurnal.']);
        }
        if ($invoice->status !== 'approved') {
            throw ValidationException::withMessages(['status' => 'Purchase Invoice harus selesai approval AP sebelum preview jurnal posting.']);
        }
        if (DecimalAmount::compareAmounts((string) $invoice->tax_total, '0') !== 0 || $invoice->items->contains(fn ($item) => $item->tax_code_id !== null)) {
            throw ValidationException::withMessages(['tax_total' => 'Preview jurnal ditolak karena konfigurasi dan perhitungan pajak invoice belum tersedia.']);
        }
        $baseCurrencyId = (int) (\DB::table('company_profile')->value('base_currency_id') ?? 0);
        if ($baseCurrencyId === 0 || (int) $invoice->currency_id !== $baseCurrencyId) {
            throw ValidationException::withMessages(['currency_id' => 'Preview jurnal saat ini hanya mendukung mata uang dasar perusahaan. Konversi valuta asing belum diaktifkan.']);
        }
        if (bccomp((string) $invoice->exchange_rate, '1.00000000', 8) !== 0) {
            throw ValidationException::withMessages(['exchange_rate' => 'Kurs invoice mata uang dasar harus bernilai 1.']);
        }
        $date = $invoice->invoice_date->toDateString();
        $period = FinancialPeriod::query()->where('status', 'open')->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->first();
        if (! $period) {
            throw ValidationException::withMessages(['period_id' => 'Tidak ditemukan periode keuangan terbuka yang mencakup tanggal invoice.']);
        }

        $apMapping = AccountPostingMappingVersion::query()->with('legs.account')
            ->where('source_module', 'purchasing')->where('source_event_key', 'purchasing.invoice.posted')
            ->where('effect_key', 'purchase_invoice_inventory_tax_ap')->where('status', 'active')
            ->whereDate('effective_from', '<=', $date)
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
            ->first();
        if (! $apMapping) {
            throw ValidationException::withMessages(['account_mapping' => 'Mapping akun Utang Usaha (AP Control) belum diaktifkan untuk tanggal invoice.']);
        }
        $creditLegs = $apMapping->legs->where('side', 'CREDIT')->values();
        if ($creditLegs->count() !== 1) {
            throw ValidationException::withMessages(['account_mapping' => 'Mapping AP harus memiliki tepat satu akun kredit Utang Usaha.']);
        }
        $apAccount = $creditLegs->first()->account;
        if (! $apAccount || ! $apAccount->isPostable() || $apAccount->account_type !== 'LIABILITY' || $apAccount->normal_balance !== 'CREDIT') {
            throw ValidationException::withMessages(['account_mapping' => 'Akun kredit mapping AP harus COA LIABILITY aktif, leaf account, dengan normal balance CREDIT.']);
        }

        $debitTotals = [];
        $lineDetails = [];
        foreach ($invoice->items as $item) {
            $product = $item->product;
            if (! $product || ! $product->is_active || ! $product->category || ! $product->category->is_active) {
                throw ValidationException::withMessages(["items.{$item->line_no}" => 'Produk dan kategori produk harus aktif.']);
            }
            $categoryMapping = ProductCategoryAccountMapping::query()
                ->with(['inventoryAccount', 'expenseAccount'])
                ->where('category_id', $product->category_id)->where('status', 'active')
                ->whereDate('effective_from', '<=', $date)
                ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
                ->first();
            if (! $categoryMapping) {
                throw ValidationException::withMessages(["items.{$item->line_no}.category_id" => "Mapping akun aktif belum tersedia untuk kategori {$product->category->code} pada tanggal invoice."]);
            }
            $account = $product->is_stock_item ? $categoryMapping->inventoryAccount : $categoryMapping->expenseAccount;
            $field = $product->is_stock_item ? 'inventory_account_id' : 'expense_account_id';
            $expectedType = $product->is_stock_item ? ['ASSET'] : ['EXPENSE'];
            if (! $account || ! $account->isPostable() || ! in_array($account->account_type, $expectedType, true) || $account->normal_balance !== 'DEBIT') {
                throw ValidationException::withMessages(["items.{$item->line_no}.{$field}" => 'Mapping kategori tidak memiliki akun debit aktif yang sesuai dengan tipe produk.']);
            }
            $amount = (string) $item->line_total;
            $debitTotals[$account->id] = DecimalAmount::add($debitTotals[$account->id] ?? '0.0000', $amount);
            $lineDetails[] = [
                'invoice_line_no' => (int) $item->line_no,
                'product_id' => (int) $product->id,
                'product_code' => $product->code,
                'product_name' => $product->name,
                'category_id' => (int) $product->category_id,
                'category_code' => $product->category->code,
                'account_id' => (int) $account->id,
                'account_code' => $account->account_code,
                'account_name' => $account->account_name,
                'side' => 'DEBIT',
                'amount' => $amount,
                'basis' => $product->is_stock_item ? 'inventory' : 'expense',
            ];
        }

        $debitTotal = '0.0000';
        $lines = [];
        foreach ($debitTotals as $accountId => $amount) {
            $account = ChartOfAccount::query()->findOrFail($accountId);
            $debitTotal = DecimalAmount::add($debitTotal, $amount);
            $lines[] = ['account_id' => (int) $account->id, 'account_code' => $account->account_code, 'account_name' => $account->account_name, 'side' => 'DEBIT', 'amount' => $amount, 'description' => 'Purchase Invoice '.$invoice->document_no];
        }
        $creditTotal = (string) $invoice->grand_total;
        if (DecimalAmount::compareAmounts($debitTotal, $creditTotal) !== 0 || DecimalAmount::compareAmounts($creditTotal, (string) $invoice->subtotal) !== 0) {
            throw ValidationException::withMessages(['grand_total' => 'Total debit item dan kredit AP tidak seimbang. Tax atau komponen invoice lain belum dapat dipetakan.']);
        }
        $lines[] = ['account_id' => (int) $apAccount->id, 'account_code' => $apAccount->account_code, 'account_name' => $apAccount->account_name, 'side' => 'CREDIT', 'amount' => $creditTotal, 'description' => 'Utang supplier '.$invoice->supplier->name];

        return [
            'source' => ['type' => 'purchase_invoice', 'id' => (int) $invoice->id, 'document_no' => $invoice->document_no, 'invoice_date' => $date, 'supplier' => $invoice->supplier->name],
            'journal' => ['journal_date' => $date, 'period_id' => (int) $period->id, 'period_code' => $period->period_code, 'branch_id' => (int) $invoice->branch_id, 'currency_id' => (int) $invoice->currency_id, 'currency_code' => $invoice->currency->code, 'exchange_rate' => (string) $invoice->exchange_rate],
            'mapping' => ['ap_mapping_code' => $apMapping->mapping_code, 'ap_mapping_version' => (int) $apMapping->version],
            'lines' => $lines,
            'source_lines' => $lineDetails,
            'totals' => ['debit' => $debitTotal, 'credit' => $creditTotal, 'balanced' => true],
            'posting_allowed' => true,
        ];
    }
}
