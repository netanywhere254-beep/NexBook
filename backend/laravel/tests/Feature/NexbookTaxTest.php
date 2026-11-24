<?php

namespace Tests\Feature;

use App\Models\NexbookOrganizationTaxProfile;
use App\Models\NexbookTaxJurisdiction;
use App\Models\NexbookTaxRule;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NexbookTaxTest extends TestCase
{
    use RefreshDatabase;

    public function test_calculator_uses_the_published_rule_effective_on_the_calculation_date(): void
    {
        [$user, $organization] = $this->workspace();
        $jurisdiction = NexbookTaxJurisdiction::create([
            'country_code' => 'KE',
            'subdivision_code' => '',
            'name' => 'Kenya',
            'currency' => 'KES',
            'is_active' => true,
        ]);

        NexbookOrganizationTaxProfile::create([
            'organization_id' => $organization->id,
            'jurisdiction_id' => $jurisdiction->id,
            'taxpayer_type' => 'business',
        ]);

        $firstVersion = NexbookTaxRule::create([
            'jurisdiction_id' => $jurisdiction->id,
            'tax_code' => 'VAT16',
            'name' => 'Test VAT',
            'rate_basis_points' => 1600,
            'is_inclusive' => false,
            'is_compound' => false,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
            'rule_version' => 1,
            'legal_reference' => 'Test-only rule',
            'source_url' => 'https://example.test/tax',
            'status' => 'published',
        ]);

        NexbookTaxRule::create([
            'jurisdiction_id' => $jurisdiction->id,
            'tax_code' => 'VAT16',
            'name' => 'Future test VAT',
            'rate_basis_points' => 1800,
            'is_inclusive' => false,
            'is_compound' => false,
            'effective_from' => '2027-01-01',
            'effective_to' => null,
            'rule_version' => 2,
            'legal_reference' => 'Future test-only rule',
            'source_url' => 'https://example.test/future-tax',
            'status' => 'published',
        ]);

        $firstVersion->update(['status' => 'retired']);

        $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/tax/calculate', [
                'calculation_date' => '2026-11-24',
                'lines' => [[
                    'description' => 'Test service',
                    'amount' => '1000.00',
                    'tax_code' => 'VAT16',
                ]],
            ])->assertOk()
                ->assertJsonPath('data.subtotal', '1000.00')
                ->assertJsonPath('data.tax_total', '160.00')
                ->assertJsonPath('data.total', '1160.00')
                ->assertJsonPath('data.lines.0.rule_version', 1);

        $this->postJson('/nexbook/tax/calculate', [
            'calculation_date' => '2027-02-01',
            'lines' => [[
                'description' => 'Test service',
                'amount' => '1000.00',
                'tax_code' => 'VAT16',
            ]],
        ])->assertOk()
            ->assertJsonPath('data.tax_total', '180.00')
            ->assertJsonPath('data.total', '1180.00')
            ->assertJsonPath('data.lines.0.rule_version', 2);
    }

    public function test_compound_tax_rules_are_rejected_instead_of_miscalculated(): void
    {
        [$user, $organization] = $this->workspace();
        $jurisdiction = NexbookTaxJurisdiction::create([
            'country_code' => 'KE',
            'subdivision_code' => '',
            'name' => 'Kenya',
            'currency' => 'KES',
            'is_active' => true,
        ]);
        NexbookOrganizationTaxProfile::create([
            'organization_id' => $organization->id,
            'jurisdiction_id' => $jurisdiction->id,
            'taxpayer_type' => 'business',
        ]);
        NexbookTaxRule::create([
            'jurisdiction_id' => $jurisdiction->id,
            'tax_code' => 'COMPOUND',
            'name' => 'Compound test tax',
            'rate_basis_points' => 500,
            'is_inclusive' => false,
            'is_compound' => true,
            'effective_from' => '2026-01-01',
            'rule_version' => 1,
            'status' => 'published',
        ]);

        $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/tax/calculate', [
                'calculation_date' => '2026-11-24',
                'lines' => [['amount' => '100.00', 'tax_code' => 'COMPOUND']],
            ])->assertUnprocessable()
                ->assertJsonValidationErrors(['lines.0.tax_code']);
    }

    public function test_tax_profile_and_rules_are_scoped_to_the_active_organization(): void
    {
        [$user, $organization] = $this->workspace('Tax Owner');
        $jurisdiction = NexbookTaxJurisdiction::create([
            'country_code' => 'KE',
            'subdivision_code' => '',
            'name' => 'Kenya',
            'currency' => 'KES',
            'is_active' => true,
        ]);
        NexbookOrganizationTaxProfile::create([
            'organization_id' => $organization->id,
            'jurisdiction_id' => $jurisdiction->id,
            'taxpayer_type' => 'business',
        ]);

        [$otherUser, $otherOrganization] = $this->workspace('Other Tax Workspace');
        $this->actingAs($otherUser)->withSession(['active_organization_id' => $otherOrganization->id])
            ->getJson('/nexbook/tax/profile')
            ->assertOk()
            ->assertJsonPath('data', null);
    }

    public function test_tax_studio_page_and_jurisdiction_lookup_are_available_to_verified_tenant(): void
    {
        [$user, $organization] = $this->workspace();
        NexbookTaxJurisdiction::create([
            'country_code' => 'KE',
            'subdivision_code' => '',
            'name' => 'Kenya Test',
            'currency' => 'KES',
            'is_active' => true,
        ]);

        $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->get('/nexbook/tax-studio')
            ->assertOk()
            ->assertSee('Tax settings & calculator', false);

        $this->getJson('/nexbook/tax/jurisdictions')
            ->assertOk()
            ->assertJsonPath('data.0.country_code', 'KE');
    }

    public function test_tax_rule_lookup_only_returns_published_effective_rules_for_profile_jurisdiction(): void
    {
        [$user, $organization] = $this->workspace();
        $jurisdiction = NexbookTaxJurisdiction::create([
            'country_code' => 'KE',
            'subdivision_code' => '',
            'name' => 'Kenya Test',
            'currency' => 'KES',
            'is_active' => true,
        ]);
        NexbookOrganizationTaxProfile::create([
            'organization_id' => $organization->id,
            'jurisdiction_id' => $jurisdiction->id,
            'taxpayer_type' => 'business',
        ]);
        foreach ([['LIVE', 'published', '2026-01-01'], ['DRAFT', 'draft', '2026-01-01'], ['FUTURE', 'published', '2027-01-01']] as [$code, $status, $from]) {
            NexbookTaxRule::create([
                'jurisdiction_id' => $jurisdiction->id,
                'tax_code' => $code,
                'name' => $code,
                'rate_basis_points' => 500,
                'is_inclusive' => false,
                'is_compound' => false,
                'effective_from' => $from,
                'rule_version' => 1,
                'legal_reference' => 'Updated synthetic source',
                'source_url' => 'https://example.test/tax-source-v2',
                'status' => $status,
            ]);
        }

        NexbookTaxRule::create([
            'jurisdiction_id' => $jurisdiction->id,
            'tax_code' => 'LIVE',
            'name' => 'LIVE updated version',
            'rate_basis_points' => 600,
            'is_inclusive' => false,
            'is_compound' => false,
            'effective_from' => '2026-10-01',
            'rule_version' => 2,
            'legal_reference' => 'Updated synthetic source',
            'source_url' => 'https://example.test/tax-source-v2',
            'status' => 'published',
        ]);

        $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->getJson('/nexbook/tax/rules?calculation_date=2026-11-24')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tax_code', 'LIVE')
            ->assertJsonPath('data.0.rule_version', 2)
            ->assertJsonPath('data.0.rate_basis_points', 600)
            ->assertJsonPath('data.0.legal_reference', 'Updated synthetic source')
            ->assertJsonPath('data.0.source_url', 'https://example.test/tax-source-v2')
            ->assertJsonPath('data.0.is_compound', false);
    }

    public function test_taxpayer_identifier_is_encrypted_at_rest_and_not_exposed_by_profile_api(): void
    {
        [$user, $organization] = $this->workspace();
        $jurisdiction = NexbookTaxJurisdiction::create([
            'country_code' => 'KE',
            'subdivision_code' => '',
            'name' => 'Kenya Test',
            'currency' => 'KES',
            'is_active' => true,
        ]);
        $profile = NexbookOrganizationTaxProfile::create([
            'organization_id' => $organization->id,
            'jurisdiction_id' => $jurisdiction->id,
            'taxpayer_type' => 'business',
            'taxpayer_identifier' => 'PRIVATE-TAX-ID-123',
        ]);

        $this->assertNotSame('PRIVATE-TAX-ID-123', $profile->getRawOriginal('taxpayer_identifier'));
        $this->assertSame('PRIVATE-TAX-ID-123', $profile->fresh()->taxpayer_identifier);

        $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->getJson('/nexbook/tax/profile')
            ->assertOk()
            ->assertJsonMissingPath('data.taxpayer_identifier');
    }

    public function test_updating_tax_profile_without_identifier_preserves_existing_encrypted_identifier(): void
    {
        [$user, $organization] = $this->workspace();
        $jurisdiction = NexbookTaxJurisdiction::create([
            'country_code' => 'KE',
            'subdivision_code' => '',
            'name' => 'Kenya Test',
            'currency' => 'KES',
            'is_active' => true,
        ]);
        NexbookOrganizationTaxProfile::create([
            'organization_id' => $organization->id,
            'jurisdiction_id' => $jurisdiction->id,
            'taxpayer_type' => 'business',
            'taxpayer_identifier' => 'PRIVATE-TAX-ID-456',
        ]);

        $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->putJson('/nexbook/tax/profile', [
                'jurisdiction_id' => $jurisdiction->id,
                'taxpayer_type' => 'business',
            ])->assertOk();

        $this->assertSame(
            'PRIVATE-TAX-ID-456',
            NexbookOrganizationTaxProfile::query()->where('organization_id', $organization->id)->first()->taxpayer_identifier
        );
    }

    public function test_tax_calculator_rejects_amounts_that_exceed_the_safe_integer_range(): void
    {
        [$user, $organization] = $this->workspace('Large Amount Workspace');

        $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/tax/calculate', [
                'calculation_date' => '2026-11-24',
                'lines' => [[
                    'description' => 'Boundary test',
                    'amount' => '1000000000000.00',
                    'tax_code' => 'STANDARD',
                ]],
            ])->assertUnprocessable()
                ->assertJsonValidationErrors(['lines.0.amount']);
    }

    public function test_non_admin_member_cannot_change_organization_tax_profile(): void
    {
        [, $organization] = $this->workspace('Tax Permission Workspace');
        $jurisdiction = NexbookTaxJurisdiction::create([
            'country_code' => 'KE',
            'subdivision_code' => '',
            'name' => 'Kenya Test',
            'currency' => 'KES',
            'is_active' => true,
        ]);
        $member = User::create([
            'name' => 'Tax Member',
            'email' => 'tax-member-permissions@example.test',
            'password' => 'password',
            'status' => 'active',
        ]);
        $member->forceFill(['email_verified_at' => now()])->save();
        $member->organizations()->attach($organization->id, [
            'role' => 'member',
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $this->actingAs($member)->withSession(['active_organization_id' => $organization->id])
            ->putJson('/nexbook/tax/profile', [
                'jurisdiction_id' => $jurisdiction->id,
                'taxpayer_type' => 'business',
                'taxpayer_identifier' => 'UNAUTHORIZED-CHANGE',
            ])->assertForbidden();

        $this->assertDatabaseMissing('nexbook_organization_tax_profiles', [
            'organization_id' => $organization->id,
        ]);
    }


    public function test_published_tax_rule_versions_are_immutable_and_cannot_be_deleted(): void
    {
        $jurisdiction = NexbookTaxJurisdiction::create([
            'country_code' => 'KE', 'subdivision_code' => '', 'name' => 'Immutable test',
            'currency' => 'KES', 'is_active' => true,
        ]);
        $rule = NexbookTaxRule::create([
            'jurisdiction_id' => $jurisdiction->id, 'tax_code' => 'LOCKED', 'name' => 'Published test rule',
            'rate_basis_points' => 1000, 'is_inclusive' => false, 'is_compound' => false,
            'effective_from' => '2026-01-01', 'rule_version' => 1, 'status' => 'published',
        ]);

        try {
            $rule->update(['rate_basis_points' => 2000]);
            $this->fail('A published tax rule must not be edited in place.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        try {
            $rule->delete();
            $this->fail('A published tax rule must not be deleted.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('cannot be deleted', $exception->getMessage());
        }

        $rule->refresh();
        $this->assertSame(1000, $rule->rate_basis_points);
        try {
            $rule->update(['status' => 'retired']);
            $this->fail('A published rule cannot be retired before a successor is published.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('newer effective-dated version', $exception->getMessage());
        }
        NexbookTaxRule::create([
            'jurisdiction_id' => $jurisdiction->id, 'tax_code' => 'LOCKED', 'name' => 'Successor test rule',
            'rate_basis_points' => 1200, 'is_inclusive' => false, 'is_compound' => false,
            'effective_from' => '2027-01-01', 'rule_version' => 2, 'status' => 'published',
        ]);

        $rule->update(['status' => 'retired']);
        $this->assertSame('retired', $rule->fresh()->status);
        try {
            $rule->update(['rate_basis_points' => 3000]);
            $this->fail('A retired published version must remain immutable.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }
        try {
            $rule->delete();
            $this->fail('A retired published version must remain in the audit history.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('cannot be deleted', $exception->getMessage());
        }
    }

    public function test_tax_calculator_rounds_half_minor_units_up_consistently(): void
    {
        [$user, $organization] = $this->workspace('Tax Rounding Workspace');
        $jurisdiction = NexbookTaxJurisdiction::create([
            'country_code' => 'KE',
            'subdivision_code' => '',
            'name' => 'Kenya Rounding Test',
            'currency' => 'KES',
            'is_active' => true,
        ]);
        NexbookOrganizationTaxProfile::create([
            'organization_id' => $organization->id,
            'jurisdiction_id' => $jurisdiction->id,
            'taxpayer_type' => 'business',
        ]);
        NexbookTaxRule::create([
            'jurisdiction_id' => $jurisdiction->id,
            'tax_code' => 'HALFUP',
            'name' => 'Half-minor-unit rounding test',
            'rate_basis_points' => 5000,
            'is_inclusive' => false,
            'is_compound' => false,
            'effective_from' => '2026-01-01',
            'rule_version' => 1,
            'status' => 'published',
        ]);

        $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/tax/calculate', [
                'calculation_date' => '2026-11-24',
                'lines' => [[
                    'description' => 'Half minor unit boundary',
                    'amount' => '0.03',
                    'tax_code' => 'HALFUP',
                ]],
            ])->assertOk()
                ->assertJsonPath('data.subtotal', '0.03')
                ->assertJsonPath('data.tax_total', '0.02')
                ->assertJsonPath('data.total', '0.05');
    }

    private function workspace(string $name = 'Primary Workspace'): array
    {
        static $sequence = 0;
        $sequence++;

        $user = User::create([
            'name' => 'Tax User',
            'email' => "tax{$sequence}@example.test",
            'password' => 'password',
            'status' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $organization = Organization::create([
            'name' => $name,
            'slug' => 'tax-workspace-' . $sequence,
            'type' => 'business',
            'status' => 'active',
        ]);

        $user->organizations()->attach($organization->id, [
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now(),
        ]);

        return [$user, $organization];
    }
}
