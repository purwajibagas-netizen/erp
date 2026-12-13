<?php

namespace Tests\Feature;

use App\Models\BankTransfer;
use App\Models\BankTransferAccountMapping;
use App\Models\CashBankAccount;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BankTransferSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $code): CashBankAccount
    {
        $currency = Currency::query()->firstOrCreate(
            ['code' => 'IDR'],
            ['name' => 'Rupiah', 'decimal_places' => 2]
        );
        $gl = ChartOfAccount::query()->create([
            'account_code' => 'GL-'.$code,
            'account_name' => 'Bank '.$code,
            'account_type' => 'asset',
            'normal_balance' => 'debit',
        ]);

        return CashBankAccount::query()->create([
            'code' => $code,
            'name' => 'Bank '.$code,
            'account_type' => 'bank',
            'currency_id' => $currency->id,
            'gl_account_id' => $gl->id,
        ]);
    }

    public function test_bank_transfer_lifecycle_and_multi_branch_scope_schema_exists(): void
    {
        $this->assertTrue(Schema::hasColumns('bank_transfers', [
            'approval_request_id',
            'journal_entry_id',
            'reversal_journal_entry_id',
            'external_bank_reference',
            'posted_at',
            'settlement_confirmed_at',
            'settlement_confirmed_by',
            'reversed_at',
            'reversed_by',
            'reversal_reason',
        ]));
        $this->assertTrue(Schema::hasColumns('approval_request_branch_scopes', [
            'approval_request_id', 'branch_id',
        ]));
        $this->assertTrue(Schema::hasColumns('bank_transfer_account_mappings', [
            'mapping_key', 'account_id',
        ]));
    }

    public function test_external_bank_reference_is_unique_per_source_account_and_nullable(): void
    {
        $source = $this->account('BANK-SOURCE');
        $destination = $this->account('BANK-DEST');
        $currencyId = $source->currency_id;

        $base = [
            'from_account_id' => $source->id,
            'to_account_id' => $destination->id,
            'transfer_date' => '2026-12-13',
            'currency_id' => $currencyId,
            'amount' => '100.0000',
            'fee_amount' => '0.0000',
            'status' => 'draft',
        ];

        BankTransfer::query()->create($base + ['transfer_no' => 'BT-SCHEMA-001']);
        BankTransfer::query()->create($base + ['transfer_no' => 'BT-SCHEMA-002']);

        BankTransfer::query()->create($base + [
            'transfer_no' => 'BT-SCHEMA-003',
            'external_bank_reference' => 'EXT-REF-001',
        ]);

        $this->expectException(QueryException::class);
        BankTransfer::query()->create($base + [
            'transfer_no' => 'BT-SCHEMA-004',
            'external_bank_reference' => 'EXT-REF-001',
        ]);
    }

    public function test_bank_transfer_account_mapping_resolves_chart_of_account(): void
    {
        $account = ChartOfAccount::query()->create([
            'account_code' => 'GL-FEE-001',
            'account_name' => 'Bank Administration Expense',
            'account_type' => 'expense',
            'normal_balance' => 'debit',
        ]);

        $mapping = BankTransferAccountMapping::query()->create([
            'mapping_key' => 'bank_transfer_fee_expense',
            'account_id' => $account->id,
        ]);

        $this->assertSame($account->id, $mapping->account()->firstOrFail()->id);
    }
}
