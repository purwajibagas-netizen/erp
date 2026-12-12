<?php

namespace App\Services\Accounting;

use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\JournalReversal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JournalPostingService
{
    public function post(JournalEntry $entry): JournalEntry
    {
        return DB::transaction(function () use ($entry): JournalEntry {
            $entry = JournalEntry::query()->with('period')->lockForUpdate()->findOrFail($entry->id);

            if ($entry->status !== 'draft') {
                throw ValidationException::withMessages(['status' => ['Hanya jurnal draft yang dapat diposting.']]);
            }
            if ($entry->period->status !== 'open'
                || $entry->journal_date->lt($entry->period->start_date)
                || $entry->journal_date->gt($entry->period->end_date)) {
                throw ValidationException::withMessages(['period_id' => ['Tanggal jurnal harus berada dalam periode keuangan yang masih terbuka.']]);
            }

            $lines = JournalLine::query()->where('journal_entry_id', $entry->id)->lockForUpdate()->get();
            if ($lines->count() < 2) {
                throw ValidationException::withMessages(['lines' => ['Jurnal harus memiliki minimal dua baris.']]);
            }

            $debit = '0.0000';
            $credit = '0.0000';
            foreach ($lines as $line) {
                $lineDebit = (string) $line->base_debit;
                $lineCredit = (string) $line->base_credit;
                if (($lineDebit === '0.0000' && $lineCredit === '0.0000')
                    || (bccomp($lineDebit, '0', 4) < 0)
                    || (bccomp($lineCredit, '0', 4) < 0)
                    || (bccomp($lineDebit, '0', 4) > 0 && bccomp($lineCredit, '0', 4) > 0)) {
                    throw ValidationException::withMessages(['lines' => ['Setiap baris harus memiliki nilai debit atau kredit positif, tidak keduanya.']]);
                }
                if (!$line->account->is_active) {
                    throw ValidationException::withMessages(['lines' => ['Akun nonaktif tidak dapat digunakan untuk posting.']]);
                }
                $debit = bcadd($debit, $lineDebit, 4);
                $credit = bcadd($credit, $lineCredit, 4);
            }

            if (bccomp($debit, $credit, 4) !== 0 || bccomp($debit, '0', 4) <= 0) {
                throw ValidationException::withMessages(['lines' => ['Total debit dan kredit harus sama dan lebih besar dari nol.']]);
            }

            $entry->forceFill(['status' => 'posted', 'posted_at' => now()])->save();

            return $entry->fresh(['lines.account', 'period', 'branch']);
        }, 3);
    }

    public function reverse(JournalEntry $entry, User $actor, string $reason, string $journalNo): JournalEntry
    {
        return DB::transaction(function () use ($entry, $actor, $reason, $journalNo): JournalEntry {
            $original = JournalEntry::query()->with('lines')->lockForUpdate()->findOrFail($entry->id);
            if ($original->status !== 'posted') {
                throw ValidationException::withMessages(['status' => ['Hanya jurnal posted yang dapat dibalik.']]);
            }
            if ($original->reversal()->exists()) {
                throw ValidationException::withMessages(['journal' => ['Jurnal ini sudah memiliki jurnal reversal.']]);
            }
            $period = $original->period()->lockForUpdate()->firstOrFail();
            if ($period->status !== 'open') {
                throw ValidationException::withMessages(['period_id' => ['Periode jurnal asal sudah ditutup. Reversal harus dilakukan pada periode terbuka melalui proses yang sesuai.']]);
            }

            $reversal = JournalEntry::query()->create([
                'journal_no' => $journalNo,
                'branch_id' => $original->branch_id,
                'period_id' => $original->period_id,
                'journal_date' => now()->toDateString(),
                'description' => 'Reversal '.$original->journal_no.': '.$reason,
                'currency_id' => $original->currency_id,
                'exchange_rate' => $original->exchange_rate,
                'status' => 'draft',
                'source_type' => 'journal_reversal',
                'source_id' => $original->id,
                'reversed_entry_id' => $original->id,
            ]);

            foreach ($original->lines as $line) {
                $reversal->lines()->create([
                    'line_no' => $line->line_no,
                    'account_id' => $line->account_id,
                    'branch_id' => $line->branch_id,
                    'currency_id' => $line->currency_id,
                    'foreign_debit' => $line->foreign_credit,
                    'foreign_credit' => $line->foreign_debit,
                    'base_debit' => $line->base_credit,
                    'base_credit' => $line->base_debit,
                    'description' => $line->description,
                    'customer_id' => $line->customer_id,
                    'supplier_id' => $line->supplier_id,
                ]);
            }

            $this->post($reversal);
            JournalReversal::query()->create([
                'original_journal_id' => $original->id,
                'reversal_journal_id' => $reversal->id,
                'reason' => $reason,
                'reversed_at' => now(),
                'reversed_by' => $actor->id,
            ]);

            return $reversal->fresh(['lines.account', 'period', 'branch']);
        }, 3);
    }
}
