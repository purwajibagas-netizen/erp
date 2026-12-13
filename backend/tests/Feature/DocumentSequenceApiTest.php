<?php

namespace Tests\Feature;

use App\Models\DocumentSequence;
use App\Models\FinancialYear;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentSequenceApiTest extends TestCase
{
    use RefreshDatabase;

    private function actor(array $permissions): User
    {
        $user = User::create(['name' => 'Sequence Admin', 'email' => 'sequences@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'SEQUENCE_ADMIN', 'name' => 'Sequence Admin']);
        foreach ($permissions as $code) {
            $permission = Permission::create(['code' => $code, 'name' => $code, 'module' => 'organization']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        return $user;
    }

    private function financialYear(): FinancialYear
    {
        return FinancialYear::query()->create([
            'name' => 'FY2026/2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'status' => 'open',
        ]);
    }

    public function test_index_requires_view_permission(): void
    {
        $user = $this->actor([]);

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/organization/document-sequences')
            ->assertForbidden();
    }

    public function test_index_lists_configured_sequences(): void
    {
        $financialYear = $this->financialYear();
        DocumentSequence::query()->create([
            'document_type' => 'journal',
            'branch_id' => null,
            'financial_year_id' => $financialYear->id,
            'prefix' => 'JRN',
            'period_format' => 'year',
            'reset_policy' => 'year',
            'next_number' => 1,
            'padding' => 6,
            'is_active' => true,
        ]);
        $user = $this->actor(['organization.document-sequences.view']);

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/organization/document-sequences?document_type=journal')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.document_type', 'journal')
            ->assertJsonPath('data.0.prefix', 'JRN');
    }

    public function test_store_requires_manage_permission(): void
    {
        $financialYear = $this->financialYear();
        $user = $this->actor(['organization.document-sequences.view']);

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/organization/document-sequences', [
                'document_type' => 'sales_order',
                'financial_year_id' => $financialYear->id,
                'prefix' => 'SO',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('document_sequences', 0);
    }

    public function test_store_creates_sequence_with_defaults(): void
    {
        $financialYear = $this->financialYear();
        $user = $this->actor(['organization.document-sequences.manage']);

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/organization/document-sequences', [
                'document_type' => 'sales_order',
                'financial_year_id' => $financialYear->id,
                'prefix' => 'SO',
            ])
            ->assertCreated()
            ->assertJsonPath('data.document_sequence.period_format', 'year')
            ->assertJsonPath('data.document_sequence.reset_policy', 'year')
            ->assertJsonPath('data.document_sequence.next_number', 1)
            ->assertJsonPath('data.document_sequence.padding', 6)
            ->assertJsonPath('data.document_sequence.is_active', true);

        $this->assertDatabaseHas('document_sequences', [
            'document_type' => 'sales_order',
            'financial_year_id' => $financialYear->id,
            'prefix' => 'SO',
        ]);
    }

    public function test_store_rejects_duplicate_scope(): void
    {
        $financialYear = $this->financialYear();
        $user = $this->actor(['organization.document-sequences.manage']);
        $payload = [
            'document_type' => 'sales_order',
            'financial_year_id' => $financialYear->id,
            'prefix' => 'SO',
        ];

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/organization/document-sequences', $payload)
            ->assertCreated();

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/organization/document-sequences', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('document_type');
    }

    public function test_store_requires_financial_year(): void
    {
        $user = $this->actor(['organization.document-sequences.manage']);

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/organization/document-sequences', [
                'document_type' => 'journal',
                'prefix' => 'JRN',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('financial_year_id');
    }

    public function test_update_changes_configuration_but_keeps_scope_immutable(): void
    {
        $financialYear = $this->financialYear();
        $sequence = DocumentSequence::query()->create([
            'document_type' => 'sales_order',
            'branch_id' => null,
            'financial_year_id' => $financialYear->id,
            'prefix' => 'SO',
            'period_format' => 'year',
            'reset_policy' => 'year',
            'next_number' => 1,
            'padding' => 6,
            'is_active' => true,
        ]);
        $user = $this->actor(['organization.document-sequences.manage']);

        $this->actingAs($user, 'web')
            ->patchJson('/api/v1/organization/document-sequences/'.$sequence->id, [
                'prefix' => 'SLS',
                'padding' => 4,
                'is_active' => false,
                'document_type' => 'sales_order_hijack',
                'financial_year_id' => 999999,
            ])
            ->assertOk()
            ->assertJsonPath('data.document_sequence.prefix', 'SLS')
            ->assertJsonPath('data.document_sequence.padding', 4)
            ->assertJsonPath('data.document_sequence.is_active', false)
            ->assertJsonPath('data.document_sequence.document_type', 'sales_order')
            ->assertJsonPath('data.document_sequence.financial_year_id', $financialYear->id);
    }

    public function test_update_rejects_decreasing_next_number(): void
    {
        $financialYear = $this->financialYear();
        $sequence = DocumentSequence::query()->create([
            'document_type' => 'journal',
            'branch_id' => null,
            'financial_year_id' => $financialYear->id,
            'prefix' => 'JRN',
            'period_format' => 'year',
            'reset_policy' => 'year',
            'next_number' => 42,
            'padding' => 6,
            'is_active' => true,
        ]);
        $user = $this->actor(['organization.document-sequences.manage']);

        $this->actingAs($user, 'web')
            ->patchJson('/api/v1/organization/document-sequences/'.$sequence->id, [
                'next_number' => 7,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('next_number');
    }

    public function test_show_returns_single_sequence(): void
    {
        $financialYear = $this->financialYear();
        $sequence = DocumentSequence::query()->create([
            'document_type' => 'purchase_order',
            'branch_id' => null,
            'financial_year_id' => $financialYear->id,
            'prefix' => 'PO',
            'period_format' => 'year',
            'reset_policy' => 'year',
            'next_number' => 1,
            'padding' => 6,
            'is_active' => true,
        ]);
        $user = $this->actor(['organization.document-sequences.view']);

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/organization/document-sequences/'.$sequence->id)
            ->assertOk()
            ->assertJsonPath('data.document_sequence.id', $sequence->id)
            ->assertJsonPath('data.document_sequence.financial_year.name', 'FY2026/2027');
    }
}
