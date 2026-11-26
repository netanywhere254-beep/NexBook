<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CsvTransactionMappingTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_transaction_mapping_validates_source_rows_without_posting_financial_data(): void
    {
        Storage::fake('local');
        [$user, $organization] = $this->workspace('CSV Mapping Workspace');
        $created = $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/files', [
                'file' => UploadedFile::fake()->createWithContent('bank-export.csv', "Posted,Details,DebitCredit,Ref\n2026-11-01,Office supplies,-1250.00,TX-1\n2026-11-02,Internet,2400.00,TX-2"),
            ])->assertCreated();

        $id = $created->json('data.id');
        $this->postJson("/nexbook/files/{$id}/csv-transaction-mapping", [
            'mapping' => ['date' => 'Posted', 'description' => 'Details', 'amount' => 'DebitCredit', 'reference' => 'Ref'],
        ])->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.total_rows', 2)
            ->assertJsonPath('data.preview_rows.0.amount', '-1250.00')
            ->assertJsonPath('data.preview_rows.1.reference', 'TX-2');

        $invalid = $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/files', [
                'file' => UploadedFile::fake()->createWithContent('bad-bank-export.csv', "Posted,Details,Amount\n01/11/2026,,12.345"),
            ])->assertCreated();
        $badId = $invalid->json('data.id');

        $this->postJson("/nexbook/files/{$badId}/csv-transaction-mapping", [
            'mapping' => ['date' => 'Posted', 'description' => 'Details', 'amount' => 'Amount'],
        ])->assertOk()
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.issues.0.field', 'date')
            ->assertJsonPath('data.issues.1.field', 'description')
            ->assertJsonPath('data.issues.2.field', 'amount');
    }

    public function test_csv_transaction_mapping_is_tenant_scoped_and_requires_real_columns(): void
    {
        Storage::fake('local');
        [$user, $organization] = $this->workspace('CSV Mapping Owner');
        $created = $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/files', [
                'file' => UploadedFile::fake()->createWithContent('bank.csv', "Date,Description,Amount\n2026-11-01,Sale,10.00"),
            ])->assertCreated();
        $id = $created->json('data.id');

        $this->postJson("/nexbook/files/{$id}/csv-transaction-mapping", [
            'mapping' => ['date' => 'Missing', 'description' => 'Description', 'amount' => 'Amount'],
        ])->assertStatus(422);

        [$otherUser, $otherOrganization] = $this->workspace('Other CSV Mapping Workspace');
        $this->actingAs($otherUser)->withSession(['active_organization_id' => $otherOrganization->id])
            ->postJson("/nexbook/files/{$id}/csv-transaction-mapping", [
                'mapping' => ['date' => 'Date', 'description' => 'Description', 'amount' => 'Amount'],
            ])->assertNotFound();
    }

    private function workspace(string $name): array
    {
        static $sequence = 0;
        $sequence++;
        $user = User::create([
            'name' => 'CSV Mapping User',
            'email' => "mapping{$sequence}@example.test",
            'password' => 'password',
            'status' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $organization = Organization::create([
            'name' => $name,
            'slug' => 'csv-mapping-' . $sequence,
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
