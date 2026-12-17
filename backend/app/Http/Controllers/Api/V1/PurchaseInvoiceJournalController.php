<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApOpenItem;
use App\Models\FinancialPeriod;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\OutboxMessage;
use App\Models\PurchaseInvoice;
use App\Services\Accounting\PurchaseInvoiceJournalPreviewService;
use App\Services\DocumentNumberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchaseInvoiceJournalController extends Controller
{
    public function post(Request $request, PurchaseInvoice $purchaseInvoice, PurchaseInvoiceJournalPreviewService $previewService, DocumentNumberService $numberService): JsonResponse
    {
        Gate::authorize('accounting.journals.post');
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $purchaseInvoice->branch_id), 403);

        $journal = DB::transaction(function () use ($request, $purchaseInvoice, $previewService, $numberService): JournalEntry {
            $invoice = PurchaseInvoice::query()->lockForUpdate()->findOrFail($purchaseInvoice->id);
            abort_unless($invoice->status === 'approved' && $invoice->matching_status === 'matched', 409, 'Purchase Invoice harus matched dan approved sebelum diposting.');
            abort_if($invoice->journal_entry_id !== null || JournalEntry::query()->where('source_type', 'purchase_invoice')->where('source_id', $invoice->id)->exists(), 409, 'Purchase Invoice sudah memiliki jurnal.');

            $preview = $previewService->preview($invoice);
            $period = FinancialPeriod::query()->lockForUpdate()->findOrFail($preview['journal']['period_id']);
            $journalDate = $invoice->invoice_date->toDateString();
            abort_unless($period->status === 'open' && $journalDate >= $period->start_date->toDateString() && $journalDate <= $period->end_date->toDateString(), 409, 'Periode keuangan telah ditutup atau tidak lagi mencakup tanggal invoice.');
            try {
                $journalNo = $numberService->next('journal_entry', (int) $invoice->branch_id, Carbon::parse($invoice->invoice_date));
            } catch (\RuntimeException|\InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['journal_no' => 'Nomor jurnal belum dapat dialokasikan. Pastikan tahun fiskal dan sequence journal_entry aktif sudah dikonfigurasi.']);
            }

            $postedAt = now();
            $entry = JournalEntry::query()->create([
                'journal_no' => $journalNo,
                'branch_id' => $invoice->branch_id,
                'period_id' => $preview['journal']['period_id'],
                'journal_date' => $preview['journal']['journal_date'],
                'description' => 'Posting Purchase Invoice '.$invoice->document_no,
                'currency_id' => $invoice->currency_id,
                'exchange_rate' => $invoice->exchange_rate,
                'status' => 'posted',
                'source_type' => 'purchase_invoice',
                'source_id' => $invoice->id,
                'posted_at' => $postedAt,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            foreach ($preview['lines'] as $index => $line) {
                $isDebit = $line['side'] === 'DEBIT';
                JournalLine::query()->create([
                    'journal_entry_id' => $entry->id,
                    'line_no' => $index + 1,
                    'account_id' => $line['account_id'],
                    'branch_id' => $invoice->branch_id,
                    'currency_id' => $invoice->currency_id,
                    'foreign_debit' => $isDebit ? $line['amount'] : '0.0000',
                    'foreign_credit' => $isDebit ? '0.0000' : $line['amount'],
                    'base_debit' => $isDebit ? $line['amount'] : '0.0000',
                    'base_credit' => $isDebit ? '0.0000' : $line['amount'],
                    'description' => $line['description'],
                    'supplier_id' => $isDebit ? null : $invoice->supplier_id,
                    'created_by' => $request->user()->id,
                    'updated_by' => $request->user()->id,
                ]);
            }

            $invoice->update(['status' => 'posted', 'journal_entry_id' => $entry->id, 'posted_at' => $postedAt]);
            $apLine = collect($preview['lines'])->first(fn (array $line): bool => $line['side'] === 'CREDIT');
            abort_unless($apLine !== null, 409, 'Akun kontrol AP tidak ditemukan pada preview jurnal.');
            ApOpenItem::query()->create([
                'purchase_invoice_id' => $invoice->id,
                'supplier_id' => $invoice->supplier_id,
                'branch_id' => $invoice->branch_id,
                'currency_id' => $invoice->currency_id,
                'ap_account_id' => $apLine['account_id'],
                'invoice_date' => $invoice->invoice_date,
                'due_date' => $invoice->due_date,
                'original_amount' => $invoice->grand_total,
                'outstanding_amount' => $invoice->grand_total,
                'status' => 'open',
            ]);
            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'PurchaseInvoicePosted',
                'aggregate_type' => 'purchase_invoice',
                'aggregate_id' => (string) $invoice->id,
                'payload' => ['purchase_invoice_id' => $invoice->id, 'journal_entry_id' => $entry->id, 'journal_no' => $journalNo],
                'occurred_at' => $postedAt,
                'available_at' => $postedAt,
            ]);

            return $entry->load(['lines.account:id,account_code,account_name', 'period:id,period_code', 'currency:id,code,name']);
        }, 3);

        return response()->json(['success' => true, 'data' => $journal, 'meta' => ['timestamp' => now()->toISOString()]], 201);
    }

    public function preview(Request $request, PurchaseInvoice $purchaseInvoice, PurchaseInvoiceJournalPreviewService $previewService): JsonResponse
    {
        Gate::authorize('accounting.journals.view');
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $purchaseInvoice->branch_id), 403);

        return response()->json([
            'success' => true,
            'data' => $previewService->preview($purchaseInvoice),
            'meta' => ['timestamp' => now()->toISOString()],
        ]);
    }
}
