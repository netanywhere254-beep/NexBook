<?php

namespace Tests\\Feature;

use App\\Models\\NexbookOrganizationTaxProfile;
use App\\Models\\NexbookTaxJurisdiction;
use App\\Models\\Organization;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

class NexbookTaxProfilePrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_taxpayer_identifier_is_never_returned_by_tax_profile_write_or_read_endpoints(): void
    {
        $user = User::create([
            'name' => 'Privacy Owner',
            'email' => 'tax-profile-privacy@example.test',
            'password' => 'password',
            'status' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $organization = Organization::create([
            'name' => 'Privacy Workspace',
            'slug' => 'tax-profile-privacy-workspace',
            'type' => 'business',
            'status' => 'active',
        ]);
        $user->organizations()->attach($organization->id, [
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $jurisdiction = NexbookTaxJurisdiction::create([
            'country_code' => 'KE',
            'subdivision_code' => '',
            'name' => 'Kenya Test',
            'currency' => 'KES',
            'is_active' => true,
        ]);

        $this->actingAs($user)->withSession([
            'active_organization_id' => $organization->id,
        ]);

        $this->putJson('/nexbook/tax/profile', [
            'jurisdiction_id' => $jurisdiction->id,
            'taxpayer_type' => 'business',
            'taxpayer_identifier' => 'PRIVATE-TAX-ID-DO-NOT-RETURN',
        ])->assertOk()
            ->assertJsonPath('data.jurisdiction.id', $jurisdiction->id)
            ->assertJsonMissingPath('data.taxpayer_identifier')
            ->assertDontSee('PRIVATE-TAX-ID-DO-NOT-RETURN');

        $profile = NexbookOrganizationTaxProfile::query()
            ->where('organization_id', $organization->id)
            ->firstOrFail();

        $this->assertNotSame(
            'PRIVATE-TAX-ID-DO-NOT-RETURN',
            $profile->getRawOriginal('taxpayer_identifier')
        );
        $this->assertSame(
            'PRIVATE-TAX-ID-DO-NOT-RETURN',
            $profile->taxpayer_identifier
        );

        $this->getJson('/nexbook/tax/profile')->assertOk()
            ->assertJsonMissingPath('data.taxpayer_identifier')
            ->assertDontSee('PRIVATE-TAX-ID-DO-NOT-RETURN');
    }
}
