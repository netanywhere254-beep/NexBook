<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NexbookResumeTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_create_and_update_a_resume(): void
    {
        [$user, $organization] = $this->workspace();

        $created = $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/resumes', [
                'title' => 'Network Engineer CV',
                'template_key' => 'professional',
                'content' => [
                    'personal' => ['name' => 'Sample Candidate', 'email' => 'candidate@example.test'],
                    'summary' => 'Network and systems professional.',
                    'experience' => [],
                    'education' => [],
                    'skills' => ['Routing', 'Linux'],
                ],
            ])->assertCreated()->assertJsonPath('data.version', 1);

        $id = $created->json('data.id');

        $this->putJson("/nexbook/resumes/{$id}", [
            'title' => 'Network Engineer CV 2026',
            'template_key' => 'modern',
            'content' => [
                'summary' => 'Updated professional summary.',
                'experience' => [],
                'education' => [],
                'skills' => ['Routing', 'Linux', 'Security'],
            ],
        ])->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.template_key', 'modern');

        $this->getJson('/nexbook/resumes')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Network Engineer CV 2026');

        $this->get("/nexbook/resumes/{$id}/export")
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->assertDownload('network-engineer-cv-2026.docx');
    }

    public function test_resume_cannot_be_read_updated_or_deleted_by_another_organization(): void
    {
        [$owner, $organization] = $this->workspace('First Workspace');
        $created = $this->actingAs($owner)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/resumes', [
                'title' => 'Private CV',
                'template_key' => 'classic',
                'content' => ['summary' => 'Private information'],
            ])->assertCreated();

        $id = $created->json('data.id');
        [$otherUser, $otherOrganization] = $this->workspace('Second Workspace');

        $this->actingAs($otherUser)->withSession(['active_organization_id' => $otherOrganization->id])
            ->getJson("/nexbook/resumes/{$id}")->assertNotFound();

        $this->get("/nexbook/resumes/{$id}/export")->assertNotFound();

        $this->putJson("/nexbook/resumes/{$id}", [
            'title' => 'Stolen CV',
            'template_key' => 'modern',
            'content' => ['summary' => 'Tampered'],
        ])->assertNotFound();

        $this->deleteJson("/nexbook/resumes/{$id}")->assertNotFound();
    }

    private function workspace(string $name = 'Primary Workspace'): array
    {
        static $sequence = 0;
        $sequence++;

        $user = User::create([
            'name' => 'Resume User',
            'email' => "resume{$sequence}@example.test",
            'password' => 'password',
            'status' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $organization = Organization::create([
            'name' => $name,
            'slug' => 'resume-workspace-' . $sequence,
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
