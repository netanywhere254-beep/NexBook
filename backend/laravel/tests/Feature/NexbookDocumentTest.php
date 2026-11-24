<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NexbookDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_create_edit_and_restore_a_document_revision(): void
    {
        [$user, $organization] = $this->workspace();

        $created = $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/documents', [
                'title' => 'Meeting notes',
                'content' => "# Planning\n\nLaunch checklist",
                'format' => 'markdown',
                'tags' => ['meetings', 'planning'],
            ])->assertCreated()->assertJsonPath('data.version', 1);

        $id = $created->json('data.id');

        $updated = $this->putJson("/nexbook/documents/{$id}", [
            'title' => 'Meeting notes - updated',
            'content' => 'Updated action points',
            'format' => 'plain',
        ])->assertOk()->assertJsonPath('data.version', 2);

        $this->assertSame('Updated action points', $updated->json('data.content'));

        $history = $this->getJson("/nexbook/documents/{$id}/revisions")
            ->assertOk()->assertJsonCount(2, 'data');

        $firstRevisionId = $history->json('data.1.id');

        $this->postJson("/nexbook/documents/{$id}/revisions/{$firstRevisionId}/restore")
            ->assertOk()
            ->assertJsonPath('data.version', 3)
            ->assertJsonPath('data.title', 'Meeting notes')
            ->assertJsonPath('data.format', 'markdown');
    }

    public function test_document_cannot_be_read_or_exported_from_another_organization(): void
    {
        [$owner, $organization] = $this->workspace();
        $created = $this->actingAs($owner)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/documents', [
                'title' => 'Private notes',
                'content' => 'Confidential',
            ])->assertCreated();

        $documentId = $created->json('data.id');
        [$otherUser, $otherOrganization] = $this->workspace('Other Workspace');

        $this->actingAs($otherUser)->withSession(['active_organization_id' => $otherOrganization->id])
            ->getJson("/nexbook/documents/{$documentId}")
            ->assertNotFound();

        $this->get("/nexbook/documents/{$documentId}/export?format=txt")
            ->assertNotFound();
    }

    public function test_document_can_be_exported_as_text_and_word_compatible_rtf(): void
    {
        [$user, $organization] = $this->workspace();
        $created = $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/documents', [
                'title' => 'Quick note',
                'content' => "First line\nSecond line",
                'format' => 'plain',
            ])->assertCreated();

        $id = $created->json('data.id');

        $this->get("/nexbook/documents/{$id}/export?format=txt")
            ->assertOk()
            ->assertHeader('content-type', 'text/plain; charset=utf-8')
            ->assertSeeText('First line');

        $this->get("/nexbook/documents/{$id}/export?format=rtf")
            ->assertOk()
            ->assertHeader('content-type', 'application/rtf; charset=utf-8')
            ->assertSeeText('\\rtf1');

        $this->get("/nexbook/documents/{$id}/export?format=docx")
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->assertDownload('quick-note.docx');
    }

    private function workspace(string $name = 'Primary Workspace'): array
    {
        static $sequence = 0;
        $sequence++;

        $user = User::create([
            'name' => 'Document User',
            'email' => "documents{$sequence}@example.test",
            'password' => 'password',
            'status' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $organization = Organization::create([
            'name' => $name,
            'slug' => 'workspace-' . $sequence,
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
