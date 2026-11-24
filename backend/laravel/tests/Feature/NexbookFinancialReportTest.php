<?php

namespace Tests\Feature;

use App\Models\NexispAccount;
use App\Models\NexispJournalEntry;
use App\Models\NexispJournalLine;
use App\Models\Organization;
use App\Models\User;
use App\Services\Nexisp\NexbookXlsxExportService;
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

        $this->get('/nexbook/reports/trial-balance.xlsx?from=2026-01-01&to=2026-12-31')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertDownload('nexbook-trial-balance-2026-01-01-to-2026-12-31.xlsx');

        $this->getJson('/nexbook/reports/balance-sheet?as_at=2026-12-31')
            ->assertOk()
            ->assertJsonPath('data.assets', '0.00');
    }

    public function test_financial_statements_use_only_posted_entries_within_the_requested_currency_and_dates(): void
    {
        $organization = Organization::create([
            'name' => 'Ledger Report Tenant', 'slug' => 'ledger-report-tenant',
            'type' => 'business', 'status' => 'active',
        ]);
        $owner = $this->userFor($organization, 'ledger-report@example.test', 'owner');

        $cash = $this->account($organization, '1000', 'Cash', 'asset', 'debit');
        $expense = $this->account($organization, '5000', 'Operating expense', 'expense', 'debit');
        $revenue = $this->account($organization, '4000', 'Service revenue', 'revenue', 'credit');

        $posted = NexispJournalEntry::create([
            'organization_id' => $organization->id,
            'created_by' => $owner->id,
            'posted_by' => $owner->id,
            'entry_number' => 'JR-REPORT-001',
            'entry_date' => '2026-05-10',
            'description' => 'Test operating activity',
            'currency' => 'KES',
            'status' => 'posted',
            'posted_at' => now(),
        ]);
        NexispJournalLine::create(['journal_entry_id' => $posted->id, 'account_id' => $cash->id, 'debit' => '70.00', 'credit' => '0.00']);
        NexispJournalLine::create(['journal_entry_id' => $posted->id, 'account_id' => $expense->id, 'debit' => '30.00', 'credit' => '0.00']);
        NexispJournalLine::create(['journal_entry_id' => $posted->id, 'account_id' => $revenue->id, 'debit' => '0.00', 'credit' => '100.00']);

        $draft = NexispJournalEntry::create([
            'organization_id' => $organization->id,
            'created_by' => $owner->id,
            'entry_number' => 'JR-REPORT-DRAFT',
            'entry_date' => '2026-05-11',
            'description' => 'Draft must not appear',
            'currency' => 'KES',
            'status' => 'draft',
        ]);
        NexispJournalLine::create(['journal_entry_id' => $draft->id, 'account_id' => $cash->id, 'debit' => '900.00', 'credit' => '0.00']);

        $usd = NexispJournalEntry::create([
            'organization_id' => $organization->id,
            'created_by' => $owner->id,
            'posted_by' => $owner->id,
            'entry_number' => 'JR-REPORT-USD',
            'entry_date' => '2026-05-12',
            'description' => 'Other currency must not be converted silently',
            'currency' => 'USD',
            'status' => 'posted',
            'posted_at' => now(),
        ]);
        NexispJournalLine::create(['journal_entry_id' => $usd->id, 'account_id' => $cash->id, 'debit' => '500.00', 'credit' => '0.00']);

        $this->actingAs($owner)->withSession(['active_organization_id' => $organization->id])
            ->getJson('/nexbook/reports/trial-balance?from=2026-05-01&to=2026-05-31&currency=KES')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Cash', 'debits' => '70.00'])
            ->assertJsonFragment(['name' => 'Service revenue', 'credits' => '100.00'])
            ->assertJsonFragment(['name' => 'Operating expense', 'debits' => '30.00']);

        $this->getJson('/nexbook/reports/income-statement?from=2026-05-01&to=2026-05-31&currency=KES')
            ->assertOk()
            ->assertJsonPath('data.revenue', '100.00')
            ->assertJsonPath('data.expenses', '30.00')
            ->assertJsonPath('data.net_profit', '70.00');

        $this->getJson('/nexbook/reports/balance-sheet?as_at=2026-05-31&currency=KES')
            ->assertOk()
            ->assertJsonPath('data.assets', '70.00')
            ->assertJsonPath('data.current_earnings', '70.00')
            ->assertJsonPath('data.liabilities_and_equity', '70.00')
            ->assertJsonPath('data.balance_check', 'Balanced')
            ->assertJsonPath('data.balance_difference', '0.00');
    }

    private function account(Organization $organization, string $code, string $name, string $type, string $normalBalance): NexispAccount
    {
        return NexispAccount::create([
            'organization_id' => $organization->id,
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'normal_balance' => $normalBalance,
            'is_active' => true,
        ]);
    }

    public function test_xlsx_export_writes_text_as_text_and_amounts_as_numeric_cells(): void
    {
        $response = app(NexbookXlsxExportService::class)->download(
            'sample.xlsx',
            'Report',
            ['Account name', 'Amount'],
            [['=HYPERLINK("https://example.invalid","open")', ['value' => '12.50', 'type' => 'number']]]
        );

        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('content-type')
        );

        $path = $response->getFile()->getPathname();
        $archive = new \ZipArchive();
        $this->assertSame(true, $archive->open($path));
        $worksheet = $archive->getFromName('xl/worksheets/sheet1.xml');
        $this->assertIsString($worksheet);
        $this->assertStringContainsString('t="inlineStr"', $worksheet);
        $this->assertStringContainsString('=HYPERLINK(', $worksheet);
        $this->assertStringContainsString('<c r="B2" t="n"><v>12.50</v></c>', $worksheet);
        $archive->close();
        @unlink($path);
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
