<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NexbookWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_organization_member_can_open_the_workspace(): void
    {
        [$user, $organization] = $this->workspace();

        $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->get('/nexbook')
            ->assertOk()
            ->assertSee('NexBook')
            ->assertSee('Writer &amp; Notes', false)
            ->assertSee('Resume Studio')
            ->assertSee('File Studio');
    }

    private function workspace(): array
    {
        $user = User::create([
            'name' => 'Workspace User',
            'email' => 'workspace@example.test',
            'password' => 'password',
            'status' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $organization = Organization::create([
            'name' => 'Workspace Test',
            'slug' => 'workspace-test',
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
