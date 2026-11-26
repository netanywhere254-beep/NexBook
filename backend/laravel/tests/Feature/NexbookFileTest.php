<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NexbookFileTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_upload_download_and_delete_a_private_file(): void
    {
        Storage::fake('local');
        [$user, $organization] = $this->workspace();

        $created = $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/files', [
                'file' => UploadedFile::fake()->createWithContent('meeting-notes.txt', 'Private meeting notes'),
            ])->assertCreated();

        $id = $created->json('data.id');
        $this->get('/nexbook/file-studio')->assertOk()->assertSee('Text editing is available');
        $this->get("/nexbook/files/{$id}/download")->assertOk()->assertHeader('x-content-type-options', 'nosniff');

        $opened = $this->getJson("/nexbook/files/{$id}/text")
            ->assertOk()
            ->assertJsonPath('data.content', 'Private meeting notes');
        $hash = $opened->json('data.sha256');

        $this->patchJson("/nexbook/files/{$id}/text", [
            'content' => 'Updated meeting notes',
            'expected_sha256' => $hash,
        ])->assertOk()
            ->assertJsonPath('data.size_bytes', strlen('Updated meeting notes'));

        $this->patchJson("/nexbook/files/{$id}/text", [
            'content' => 'Stale overwrite',
            'expected_sha256' => $hash,
        ])->assertStatus(409);

        $this->getJson("/nexbook/files/{$id}/text")
            ->assertOk()
            ->assertJsonPath('data.content', 'Updated meeting notes');
        $this->deleteJson("/nexbook/files/{$id}")->assertNoContent();
        $this->getJson('/nexbook/files')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_file_download_is_not_accessible_from_another_organization(): void
    {
        Storage::fake('local');
        [$owner, $organization] = $this->workspace('File Owner');
        $created = $this->actingAs($owner)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/files', [
                'file' => UploadedFile::fake()->createWithContent('private.txt', 'Secret content'),
            ])->assertCreated();

        $id = $created->json('data.id');
        [$otherUser, $otherOrganization] = $this->workspace('Other File Workspace');

        $this->actingAs($otherUser)->withSession(['active_organization_id' => $otherOrganization->id])
            ->get("/nexbook/files/{$id}/download")
            ->assertNotFound();

        $this->getJson("/nexbook/files/{$id}/text")->assertNotFound();
        $this->patchJson("/nexbook/files/{$id}/text", [
            'content' => 'Unauthorised edit',
            'expected_sha256' => str_repeat('a', 64),
        ])->assertNotFound();
    }


    public function test_csv_preview_returns_source_columns_and_flags_malformed_rows_without_importing_data(): void
    {
        Storage::fake('local');
        [$user, $organization] = $this->workspace('CSV Preview Workspace');

        $created = $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/files', [
                'file' => UploadedFile::fake()->createWithContent('transactions.csv', "Date,Description,Amount\\n2026-11-01,Office supplies,1250.00\\n2026-11-02,Internet,2400.00"),
            ])->assertCreated();

        $id = $created->json('data.id');
        $this->getJson("/nexbook/files/{$id}/csv-preview")
            ->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.total_rows', 2)
            ->assertJsonPath('data.rows.0.Description', 'Office supplies')
            ->assertJsonPath('data.rows.1.Amount', '2400.00')
            ->assertJsonPath('data.notice', 'Preview only. No accounting records have been created or changed.');

        $malformed = $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/files', [
                'file' => UploadedFile::fake()->createWithContent('broken.csv', "Date,Description,Amount\\n2026-11-03,Only two values"),
            ])->assertCreated();

        $badId = $malformed->json('data.id');
        $this->getJson("/nexbook/files/{$badId}/csv-preview")
            ->assertOk()
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.row_errors.0.row', 2);
    }

    public function test_csv_preview_rejects_duplicate_headers_and_cross_tenant_access(): void
    {
        Storage::fake('local');
        [$user, $organization] = $this->workspace('CSV Owner Workspace');

        $created = $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/files', [
                'file' => UploadedFile::fake()->createWithContent('duplicate.csv', "Name,name\\nAlice,Smith"),
            ])->assertCreated();

        $id = $created->json('data.id');
        $this->getJson("/nexbook/files/{$id}/csv-preview")->assertStatus(422);

        [$otherUser, $otherOrganization] = $this->workspace('Other CSV Workspace');
        $this->actingAs($otherUser)->withSession(['active_organization_id' => $otherOrganization->id])
            ->getJson("/nexbook/files/{$id}/csv-preview")
            ->assertNotFound();
    }

    private function workspace(string $name = 'Primary Workspace'): array
    {
        static $sequence = 0;
        $sequence++;

        $user = User::create([
            'name' => 'File User',
            'email' => "file{$sequence}@example.test",
            'password' => 'password',
            'status' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $organization = Organization::create([
            'name' => $name,
            'slug' => 'file-workspace-' . $sequence,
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
