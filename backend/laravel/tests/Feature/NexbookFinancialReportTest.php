<?php

namespace Tests\Feature;

use App\Models\NexispAccount;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NexbookFinancialReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_statements_are_available_to_active_members_and_scoped_to_the_active_tenant(): void
    {
        $organization = Organization::create([
            'name' => 'Report Tenant', 'slug' => 'report-tenant', 'type' => 'business', 'status' => 'active',
        ]);
        $foreign = Organization::create([
            'name' => 'Other Tenant', 'slug' => 'other-report-tenant', 'type' => 'business', 'status' => 'active',
        ]);
        $owner = $this->userFor($organization, 'report-owner@example.test', 'owner');
        NexispAccount::create([
            'organization_id' => $organization->id, 'code' => '1000', 'name' => 'Cash',
            'type' => 'asset', 'normal_balance' => 'debit', 'is_active' => true,
        ]);
        NexispAccount::create([
            'organization_id' => $foreign->id, 'code' => '1000', 'name' => 'Foreign Cash',
            'type' => 'asset', 'normal_balance' => 'debit', 'is_active' => true,
        ]);

        $this->actingAs($owner)->withSession(['active_organization_id' => $organization->id])
            ->get('/nexbook/reports')
            ->assertOk()
            ->assertSee('Financial Reports');

        $this->getJson('/nexbook/reports/trial-balance?from=2026-01-01&to=2026-12-31')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Cash')
            ->assertJsonMissing(['name' => 'Foreign Cash']);

        $this->getJson('/nexbook/reports/income-statement?from=2026-01-01&to=2026-12-31')
            ->assertOk()
            ->assertJsonPath('data.currency', 'KES');

        $this->get('/nexbook/reports/trial-balance.csv?from=2026-01-01&to=2026-12-31')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->getJson('/nexbook/reports/balance-sheet?as_at=2026-12-31')
            ->assertOk()
            ->assertJsonPath('data.assets', '0.00');
    }

    public function test_financial_report_rejects_invalid_date_ranges_and_currency(): void
    {
        $organization = Organization::create([
            'name' => 'Report Validation Tenant', 'slug' => 'report-validation-tenant',
            'type' => 'business', 'status' => 'active',
        ]);
        $owner = $this->userFor($organization, 'report-validation@example.test', 'owner');

        $this->actingAs($owner)->withSession(['active_organization_id' => $organization->id])
            ->getJson('/nexbook/reports/income-statement?from=2026-12-31&to=2026-01-01')
            ->assertUnprocessable();

        $this->getJson('/nexbook/reports/trial-balance?from=2026-01-01&to=2026-12-31&currency=INVALID')
            ->assertUnprocessable();
    }

    private function userFor(Organization $organization, string $email, string $role): User
    {
        $user = User::create(['name' => 'Report User', 'email' => $email, 'password' => 'password', 'status' => 'active']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->organizations()->attach($organization->id, [
            'role' => $role, 'status' => 'active', 'joined_at' => now(),
        ]);
        return $user;
    }
}
