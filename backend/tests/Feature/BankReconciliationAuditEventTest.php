<?php

namespace Tests\Feature;

use App\Models\BankReconciliationAuditEvent;
use App\Models\BankStatementImport;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class BankReconciliationAuditEventTest extends TestCase
{
    use RefreshDatabase;

    private function event(): BankReconciliationAuditEvent
    {
        $actor = User::query()->create(['name' => 'Audit Operator', 'email' => 'audit@example.test', 'password' => 'StrongPassword!123']);
        $branch = Branch::query()->create(['code' => 'AUD', 'name' => 'Audit Branch', 'is_active' => true]);
        $account = ChartOfAccount::query()->create([
            'account_code' => '1101', 'account_name' => 'Bank', 'account_type' => 'ASSET',
            'normal_balance' => 'DEBIT', 'cash_bank_type' => 'BANK', 'is_active' => true,
        ]);
        $batch = BankStatementImport::query()->create([
            'bank_account_id' => $account->id, 'branch_id' => $branch->id,
            'statement_start_date' => '2026-12-01', 'statement_end_date' => '2026-12-31',
            'file_name' => 'statement.csv', 'row_count' => 0, 'created_by' => $actor->id,
        ]);

        return BankReconciliationAuditEvent::query()->create([
            'bank_statement_import_id' => $batch->id, 'actor_id' => $actor->id,
            'event_type' => 'imported', 'entity_type' => 'bank_statement_import',
            'entity_id' => $batch->id, 'details' => ['row_count' => 0], 'occurred_at' => now(),
        ]);
    }

    public function test_audit_event_cannot_be_updated_through_eloquent(): void
    {
        $event = $this->event();
        $this->expectException(LogicException::class);
        $event->update(['event_type' => 'tampered']);
    }

    public function test_audit_event_cannot_be_deleted_through_eloquent(): void
    {
        $event = $this->event();
        $this->expectException(LogicException::class);
        $event->delete();
    }
}
