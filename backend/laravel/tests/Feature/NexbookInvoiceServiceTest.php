<?php

namespace Tests\Feature;

use App\Models\NexbookInvoice;
use App\Models\NexispAccount;
use App\Models\Organization;
use App\Models\User;
use App\Services\Nexisp\NexbookInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class NexbookInvoiceServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_draft_is_numbered_and_issue_posts_balanced_journal_atomically(): void
    {
        [$organization, $receivable, $revenue, $taxPayable] = $this->accounts();

        $service = app(NexbookInvoiceService::class);
        $draft = $service->createDraft($organization->id, [
            'customer_name' => 'Sample Home Customer',
            'customer_email' => 'customer@example.test',
            'issue_date' => '2026-11-22',
            'due_date' => '2026-12-06',
            'currency' => 'KES',
            'tax_rate_basis_points' => 1600,
            'lines' => [
                [
                    'revenue_account_id' => $revenue->id,
                    'description' => 'Home internet subscription',
                    'quantity' => '2',
                    'unit_price' => '100.00',
                ],
            ],
        ]);

        $this->assertSame('NB-2026-000001', $draft->invoice_number);
        $this->assertSame('draft', $draft->status);
        $this->assertSame('200.00', $draft->subtotal);
        $this->assertSame('32.00', $draft->tax_total);
        $this->assertSame('232.00', $draft->total);

        $issued = $service->issue($organization->id, $draft->id, $receivable->id, $taxPayable->id);

        $this->assertSame('issued', $issued->status);
        $this->assertNotNull($issued->journal_entry_id);
        $this->assertSame('posted', $issued->journalEntry->status);
        $this->assertSame('KES', $issued->journalEntry->currency);
        $this->assertCount(3, $issued->journalEntry->lines);
        $this->assertDatabaseHas('audit_logs', [
            'organization_id' => $organization->id,
            'action' => 'nexbook.invoice.issued',
            'subject_id' => (string) $issued->id,
        ]);

        $debits = $issued->journalEntry->lines->sum(fn ($line) => (float) $line->debit);
        $credits = $issued->journalEntry->lines->sum(fn ($line) => (float) $line->credit);
        $this->assertEquals(232.00, $debits);
        $this->assertEquals(232.00, $credits);
    }

    public function test_invoice_issue_is_idempotently_rejected_after_first_issue(): void
    {
        [$organization, $receivable, $revenue] = $this->accounts();
        $service = app(NexbookInvoiceService::class);
        $draft = $service->createDraft($organization->id, [
            'customer_name' => 'Sample Customer',
            'issue_date' => '2026-11-22',
            'due_date' => '2026-11-22',
            'lines' => [[
                'revenue_account_id' => $revenue->id,
                'description' => 'Installation',
                'quantity' => '1',
                'unit_price' => '500.00',
            ]],
        ]);

        $service->issue($organization->id, $draft->id, $receivable->id);

        $this->expectException(ValidationException::class);
        $service->issue($organization->id, $draft->id, $receivable->id);
    }

    public function test_invoice_lines_cannot_reference_another_organizations_revenue_account(): void
    {
        [$organization] = $this->accounts();
        $other = Organization::create([
            'name' => 'Foreign ISP',
            'slug' => 'foreign-isp',
            'type' => 'isp',
            'status' => 'active',
        ]);
        $foreignRevenue = $this->account($other->id, '4100', 'Foreign Revenue', 'revenue', 'credit');

        $this->expectException(ValidationException::class);
        app(NexbookInvoiceService::class)->createDraft($organization->id, [
            'customer_name' => 'Sample Customer',
            'issue_date' => '2026-11-22',
            'due_date' => '2026-11-22',
            'lines' => [[
                'revenue_account_id' => $foreignRevenue->id,
                'description' => 'Cross tenant attempt',
                'quantity' => '1',
                'unit_price' => '100.00',
            ]],
        ]);
    }

    public function test_invoice_studio_and_account_options_are_scoped_to_active_organization(): void
    {
        [$organization, $receivable, $revenue, $taxPayable] = $this->accounts();
        $foreign = Organization::create([
            'name' => 'Other ISP',
            'slug' => 'other-isp-invoice-ui',
            'type' => 'isp',
            'status' => 'active',
        ]);
        $foreignRevenue = $this->account($foreign->id, '4100', 'Foreign Revenue', 'revenue', 'credit');

        $user = User::create([
            'name' => 'Invoice UI User',
            'email' => 'invoice-ui@example.test',
            'password' => 'password',
            'status' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->organizations()->attach($organization->id, [
            'role' => 'owner',
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $invoice = app(NexbookInvoiceService::class)->createDraft($organization->id, [
            'customer_name' => 'Printable Customer',
            'issue_date' => '2026-11-24',
            'due_date' => '2026-12-01',
            'lines' => [[
                'revenue_account_id' => $revenue->id,
                'description' => 'Printable service',
                'quantity' => '1',
                'unit_price' => '250.00',
            ]],
        ]);
        $foreignInvoice = app(NexbookInvoiceService::class)->createDraft($foreign->id, [
            'customer_name' => 'Foreign Printable Customer',
            'issue_date' => '2026-11-24',
            'due_date' => '2026-12-01',
            'lines' => [[
                'revenue_account_id' => $foreignRevenue->id,
                'description' => 'Foreign service',
                'quantity' => '1',
                'unit_price' => '250.00',
            ]],
        ]);

        $this->actingAs($user)->withSession(['active_organization_id' => $organization->id])
            ->get('/nexbook/invoice-studio')
            ->assertOk()
            ->assertSee('Invoice Studio');

        $this->get("/nexbook/invoices/{$invoice->id}/print")
            ->assertOk()
            ->assertSee('Printable Customer')
            ->assertSee($invoice->invoice_number)
            ->assertSee('Printable service');
        $this->get("/nexbook/invoices/{$foreignInvoice->id}/print")->assertNotFound();

        $this->getJson('/nexbook/accounts/options')
            ->assertOk()
            ->assertJsonFragment(['id' => $revenue->id, 'code' => '4100', 'name' => 'Internet Revenue', 'type' => 'revenue'])
            ->assertJsonMissing(['id' => $foreignRevenue->id]);

        $invoiceExport = $this->get('/nexbook/exports/invoices.xlsx?from=2026-11-24&to=2026-11-24')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $archive = new \ZipArchive();
        $exportPath = $invoiceExport->baseResponse->getFile()->getPathname();
        $this->assertSame(true, $archive->open($exportPath));
        $worksheet = $archive->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('Printable Customer', $worksheet);
        $this->assertStringNotContainsString('Foreign Printable Customer', $worksheet);
        $archive->close();
        @unlink($exportPath);
    }

    public function test_only_owner_or_admin_can_initialize_the_default_chart_of_accounts(): void
    {
        $organization = Organization::create([
            'name' => 'New ISP',
            'slug' => 'new-isp-chart',
            'type' => 'isp',
            'status' => 'active',
        ]);
        $owner = User::create([
            'name' => 'Chart Owner',
            'email' => 'chart-owner@example.test',
            'password' => 'password',
            'status' => 'active',
        ]);
        $owner->forceFill(['email_verified_at' => now()])->save();
        $owner->organizations()->attach($organization->id, [
            'role' => 'owner', 'status' => 'active', 'joined_at' => now(),
        ]);

        $this->actingAs($owner)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/accounts/initialize')
            ->assertOk()
            ->assertJsonFragment(['code' => '4100', 'name' => 'Internet Subscription Revenue', 'type' => 'revenue'])
            ->assertJsonFragment(['code' => '1200', 'name' => 'Accounts Receivable', 'type' => 'asset']);

        $member = User::create([
            'name' => 'Chart Member',
            'email' => 'chart-member@example.test',
            'password' => 'password',
            'status' => 'active',
        ]);
        $member->forceFill(['email_verified_at' => now()])->save();
        $member->organizations()->attach($organization->id, [
            'role' => 'member', 'status' => 'active', 'joined_at' => now(),
        ]);

        $this->actingAs($member)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/accounts/initialize')
            ->assertForbidden();
    }

    public function test_invoice_rejects_line_amounts_that_could_overflow_integer_arithmetic(): void
    {
        [$organization, , $revenue] = $this->accounts();

        $this->expectException(ValidationException::class);
        app(NexbookInvoiceService::class)->createDraft($organization->id, [
            'customer_name' => 'Boundary Test Customer',
            'issue_date' => '2026-11-24',
            'due_date' => '2026-11-24',
            'lines' => [[
                'revenue_account_id' => $revenue->id,
                'description' => 'Oversized invoice line',
                'quantity' => '9999.999',
                'unit_price' => '999999999.99',
            ]],
        ]);
    }

    public function test_non_admin_member_cannot_create_or_issue_invoices(): void
    {
        [$organization, $receivable, $revenue] = $this->accounts();
        $draft = app(NexbookInvoiceService::class)->createDraft($organization->id, [
            'customer_name' => 'Permission Test Customer',
            'issue_date' => '2026-11-24',
            'due_date' => '2026-11-24',
            'lines' => [[
                'revenue_account_id' => $revenue->id,
                'description' => 'Monthly service',
                'quantity' => '1',
                'unit_price' => '100.00',
            ]],
        ]);

        $member = User::create([
            'name' => 'Invoice Member',
            'email' => 'invoice-member-permissions@example.test',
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
            ->postJson('/nexbook/invoices', [
                'customer_name' => 'Attempted Customer',
                'issue_date' => '2026-11-24',
                'due_date' => '2026-11-24',
                'lines' => [[
                    'revenue_account_id' => $revenue->id,
                    'description' => 'Attempted service',
                    'quantity' => '1',
                    'unit_price' => '50.00',
                ]],
            ])->assertForbidden();

        $this->postJson("/nexbook/invoices/{$draft->id}/issue", [
            'receivable_account_id' => $receivable->id,
        ])->assertForbidden();

        $this->assertDatabaseHas('nexbook_invoices', [
            'id' => $draft->id,
            'status' => 'draft',
            'journal_entry_id' => null,
        ]);
    }


    public function test_invoice_draft_uses_tax_studio_and_snapshots_the_effective_rule(): void
    {
        [$organization, $receivable, $revenue, $taxPayable] = $this->accounts();
        $jurisdiction = \App\Models\NexbookTaxJurisdiction::create([
            'country_code' => 'KE', 'subdivision_code' => '', 'name' => 'Test jurisdiction',
            'currency' => 'KES', 'is_active' => true,
        ]);
        \App\Models\NexbookOrganizationTaxProfile::create([
            'organization_id' => $organization->id, 'jurisdiction_id' => $jurisdiction->id,
            'taxpayer_type' => 'business',
        ]);
        $rule = \App\Models\NexbookTaxRule::create([
            'jurisdiction_id' => $jurisdiction->id, 'tax_code' => 'TEST16', 'name' => 'Test standard tax',
            'rate_basis_points' => 1600, 'is_inclusive' => false, 'is_compound' => false,
            'effective_from' => '2026-01-01', 'effective_to' => null, 'rule_version' => 3,
            'legal_reference' => 'Synthetic test rule', 'source_url' => 'https://example.test/rule',
            'status' => 'published',
        ]);

        $service = app(NexbookInvoiceService::class);
        $draft = $service->createDraft($organization->id, [
            'customer_name' => 'Tax Studio Customer', 'issue_date' => '2026-11-24',
            'due_date' => '2026-12-01', 'currency' => 'KES',
            'lines' => [[
                'revenue_account_id' => $revenue->id, 'description' => 'Taxable service',
                'quantity' => '1', 'unit_price' => '100.00', 'tax_code' => 'TEST16',
            ]],
        ]);

        $line = $draft->lines->first();
        $this->assertSame('100.00', $draft->subtotal);
        $this->assertSame('16.00', $draft->tax_total);
        $this->assertSame('116.00', $draft->total);
        $this->assertSame('TEST16', $line->tax_code);
        $this->assertSame($rule->id, $line->tax_rule_id);
        $this->assertSame(3, $line->tax_rule_version);
        $this->assertSame(1600, $line->tax_rate_basis_points);
        $this->assertSame('16.00', $line->tax_amount);
        $this->assertSame('Synthetic test rule', $line->tax_legal_reference);
        $this->assertSame('https://example.test/rule', $line->tax_source_url);
        $this->assertSame('tax_studio', $draft->metadata['tax_mode']);
        $this->assertSame('KE', $draft->metadata['tax_snapshot']['jurisdiction']['country_code']);
        $this->assertSame(3, $draft->metadata['tax_snapshot']['lines'][0]['rule_version']);
        $this->assertSame('16.00', $draft->metadata['tax_snapshot']['lines'][0]['tax']);

        \App\Models\NexbookTaxRule::create([
            'jurisdiction_id' => $jurisdiction->id, 'tax_code' => 'TEST16', 'name' => 'Future test tax',
            'rate_basis_points' => 1800, 'is_inclusive' => false, 'is_compound' => false,
            'effective_from' => '2027-01-01', 'effective_to' => null, 'rule_version' => 4,
            'legal_reference' => 'Future synthetic test rule', 'source_url' => 'https://example.test/future',
            'status' => 'published',
        ]);
        $this->assertSame('16.00', $draft->fresh('lines')->lines->first()->tax_amount);
        $this->assertSame(3, $draft->fresh('lines')->lines->first()->tax_rule_version);

        $issued = $service->issue($organization->id, $draft->id, $receivable->id, $taxPayable->id);
        $this->assertSame('issued', $issued->status);
        $this->assertSame('116.00', $issued->journalEntry->lines->firstWhere('account_id', $receivable->id)->debit);
        $this->assertSame('100.00', $issued->journalEntry->lines->firstWhere('account_id', $revenue->id)->credit);
        $this->assertSame('16.00', $issued->journalEntry->lines->firstWhere('account_id', $taxPayable->id)->credit);
    }

    public function test_tax_studio_invoice_rejects_missing_rule_instead_of_falling_back_to_manual_zero(): void
    {
        [$organization, , $revenue] = $this->accounts();
        $jurisdiction = \App\Models\NexbookTaxJurisdiction::create([
            'country_code' => 'KE', 'subdivision_code' => '', 'name' => 'Test jurisdiction',
            'currency' => 'KES', 'is_active' => true,
        ]);
        \App\Models\NexbookOrganizationTaxProfile::create([
            'organization_id' => $organization->id, 'jurisdiction_id' => $jurisdiction->id,
            'taxpayer_type' => 'business',
        ]);

        $this->expectException(ValidationException::class);
        app(NexbookInvoiceService::class)->createDraft($organization->id, [
            'customer_name' => 'No Rule Customer', 'issue_date' => '2026-11-24',
            'due_date' => '2026-11-24',
            'lines' => [[
                'revenue_account_id' => $revenue->id, 'description' => 'Unmapped service',
                'quantity' => '1', 'unit_price' => '100.00', 'tax_code' => 'UNKNOWN',
            ]],
        ]);
    }


    public function test_invoice_tax_studio_snapshots_inclusive_tax_as_net_revenue_and_tax_liability(): void
    {
        [$organization, $receivable, $revenue, $taxPayable] = $this->accounts();
        $jurisdiction = \App\Models\NexbookTaxJurisdiction::create([
            'country_code' => 'KE', 'subdivision_code' => '', 'name' => 'Inclusive test jurisdiction',
            'currency' => 'KES', 'is_active' => true,
        ]);
        \App\Models\NexbookOrganizationTaxProfile::create([
            'organization_id' => $organization->id, 'jurisdiction_id' => $jurisdiction->id,
            'taxpayer_type' => 'business',
        ]);
        \App\Models\NexbookTaxRule::create([
            'jurisdiction_id' => $jurisdiction->id, 'tax_code' => 'INCL10', 'name' => 'Inclusive test tax',
            'rate_basis_points' => 1000, 'is_inclusive' => true, 'is_compound' => false,
            'effective_from' => '2026-01-01', 'rule_version' => 1, 'status' => 'published',
        ]);

        $draft = app(NexbookInvoiceService::class)->createDraft($organization->id, [
            'customer_name' => 'Inclusive Tax Customer', 'issue_date' => '2026-11-24',
            'due_date' => '2026-11-24',
            'lines' => [[
                'revenue_account_id' => $revenue->id, 'description' => 'Tax-inclusive service',
                'quantity' => '1', 'unit_price' => '110.00', 'tax_code' => 'INCL10',
            ]],
        ]);

        $line = $draft->lines->first();
        $this->assertSame('100.00', $draft->subtotal);
        $this->assertSame('10.00', $draft->tax_total);
        $this->assertSame('110.00', $draft->total);
        $this->assertSame('100.00', $line->line_total);
        $this->assertSame('110.00', $line->gross_total);
        $this->assertTrue($line->tax_inclusive);

        $issued = app(NexbookInvoiceService::class)->issue($organization->id, $draft->id, $receivable->id, $taxPayable->id);
        $this->assertSame('100.00', $issued->journalEntry->lines->firstWhere('account_id', $revenue->id)->credit);
        $this->assertSame('10.00', $issued->journalEntry->lines->firstWhere('account_id', $taxPayable->id)->credit);
    }

    private function accounts(): array
    {
        $organization = Organization::create([
            'name' => 'NetPulse WiFi',
            'slug' => 'netpulse-wifi',
            'type' => 'isp',
            'status' => 'active',
        ]);

        return [
            $organization,
            $this->account($organization->id, '1200', 'Accounts Receivable', 'asset', 'debit'),
            $this->account($organization->id, '4100', 'Internet Revenue', 'revenue', 'credit'),
            $this->account($organization->id, '2200', 'Tax Payable', 'liability', 'credit'),
        ];
    }

    private function account(int $organizationId, string $code, string $name, string $type, string $normalBalance): NexispAccount
    {
        return NexispAccount::create([
            'organization_id' => $organizationId,
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'normal_balance' => $normalBalance,
            'is_active' => true,
        ]);
    }
}
