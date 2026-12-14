<?php

namespace Tests\Feature;

use App\Models\AccountPostingMappingVersion;
use App\Models\AccountPostingMappingLeg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\AccountPostingMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Tests\TestCase;

class AccountPostingMappingSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_mapping_templates_are_seeded_as_drafts_with_valid_coa_legs(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        $this->seed(AccountPostingMappingSeeder::class);

        $this->assertSame(12, AccountPostingMappingVersion::query()->count());
        $this->assertSame(12, AccountPostingMappingVersion::query()->where('status', 'draft')->count());
        $this->assertSame(26, AccountPostingMappingLeg::query()->count());

        $dividend = AccountPostingMappingVersion::query()
            ->with('legs.account')
            ->where('mapping_code', 'DIVIDEND-DECLARATION')
            ->firstOrFail();

        $this->assertSame('finance.dividend.declared', $dividend->source_event_key);
        $this->assertSame('draft', $dividend->status);
        $this->assertSame(['3310', '2124'], $dividend->legs->pluck('account.account_code')->all());
    }

    public function test_mapping_seeder_is_idempotent_and_does_not_overwrite_existing_configuration(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        $this->seed(AccountPostingMappingSeeder::class);

        $mapping = AccountPostingMappingVersion::query()
            ->where('mapping_code', 'INVESTOR-CAPITAL-CONTRIBUTION')
            ->firstOrFail();
        $mapping->update(['mapping_name' => 'Nama yang sudah ditinjau pengguna']);

        $this->seed(AccountPostingMappingSeeder::class);

        $this->assertSame(12, AccountPostingMappingVersion::query()->count());
        $this->assertSame(26, AccountPostingMappingLeg::query()->count());
        $this->assertSame(
            'Nama yang sudah ditinjau pengguna',
            $mapping->fresh()->mapping_name
        );
    }
}
