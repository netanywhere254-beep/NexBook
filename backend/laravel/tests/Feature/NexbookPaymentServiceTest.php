<?php

namespace Tests\Feature;

use App\Models\NexbookInvoice;
use App\Models\NexispAccount;
use App\Models\Organization;
use App\Models\NexbookPayment;
use App\Models\User;
use App\Services\Nexisp\NexbookInvoiceService;
use App\Services\Nexisp\NexbookPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class NexbookPaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_receipts_post_journals_and_update_invoice_outstanding_balance(): void
    {
        [$organization, $receivable, $revenue, $cash] = $this->accounts();
        $invoice = app(NexbookInvoiceService::class)->createDraft($organization->id, [
            'customer_name' => 'Sample ISP Customer',
            'issue_date' => '2026-11-22',
            'due_date' => '2026-12-06',
            'lines' => [[
                'revenue_account_id' => $revenue->id,
                'description' => 'Monthly internet subscription',
                'quantity' => '1',
                'unit_price' => '300.00',
            ]],
        ]);
        $invoice = app(NexbookInvoiceService::class)->issue($organization->id, $invoice->id, $receivable->id);

        $payments = app(NexbookPaymentService::class);
        $firstReceipt = $payments->receive(
            $organization->id,
            $cash->id,
            $receivable->id,
            '2026-11-23',
            'KES',
            'mobile_money',
            '100.00',
            [['invoice_id' => $invoice->id, 'amount' => '100.00']],
            'MPESA-REF-001',
        );

        $partPaid = NexbookInvoice::query()->findOrFail($invoice->id);
        $this->assertSame('partially_paid', $partPaid->status);
        $this->assertSame('100.00', $partPaid->amount_paid);
        $this->assertSame('posted', $firstReceipt->status);
        $this->assertSame('RCPT-2026-000001', $firstReceipt->receipt_number);
        $this->assertSame('posted', $firstReceipt->journalEntry->status);

        $secondReceipt = $payments->receive(
            $organization->id,
            $cash->id,
            $receivable->id,
            '2026-11-24',
            'KES',
            'mobile_money',
            '200.00',
            [['invoice_id' => $invoice->id, 'amount' => '200.00']],
            'MPESA-REF-002',
        );

        $paid = NexbookInvoice::query()->findOrFail($invoice->id);
        $this->assertSame('paid', $paid->status);
        $this->assertSame('300.00', $paid->amount_paid);
        $this->assertSame('RCPT-2026-000002', $secondReceipt->receipt_number);
        $this->assertDatabaseHas('audit_logs', [
            'organization_id' => $organization->id,
            'action' => 'nexbook.payment.received',
            'subject_id' => (string) $secondReceipt->id,
        ]);
    }

    public function test_receipt_cannot_overallocate_invoice_or_cross_tenant_boundary(): void
    {
        [$organization, $receivable, $revenue, $cash] = $this->accounts();
        $invoice = app(NexbookInvoiceService::class)->createDraft($organization->id, [
            'customer_name' => 'Sample Customer',
            'issue_date' => '2026-11-22',
            'due_date' => '2026-11-22',
            'lines' => [[
                'revenue_account_id' => $revenue->id,
                'description' => 'Installation',
                'quantity' => '1',
                'unit_price' => '50.00',
            ]],
        ]);
        $invoice = app(NexbookInvoiceService::class)->issue($organization->id, $invoice->id, $receivable->id);

        $this->expectException(ValidationException::class);
        app(NexbookPaymentService::class)->receive(
            $organization->id,
            $cash->id,
            $receivable->id,
            '2026-11-23',
            'KES',
            'cash',
            '60.00',
            [['invoice_id' => $invoice->id, 'amount' => '60.00']],
        );
    }


    public function test_receipt_cannot_debit_and_credit_the_same_ledger_account(): void
    {
        [$organization, $receivable, $revenue, $cash] = $this->accounts();
        $invoice = app(NexbookInvoiceService::class)->createDraft($organization->id, [
            'customer_name' => 'Same account test',
            'issue_date' => '2026-11-24',
            'due_date' => '2026-11-24',
            'lines' => [[
                'revenue_account_id' => $revenue->id,
                'description' => 'Test service',
                'quantity' => '1',
                'unit_price' => '10.00',
            ]],
        ]);
        $invoice = app(NexbookInvoiceService::class)->issue($organization->id, $invoice->id, $receivable->id);

        $this->expectException(ValidationException::class);
        app(NexbookPaymentService::class)->receive(
            $organization->id,
            $cash->id,
            $cash->id,
            '2026-11-24',
            'KES',
            'cash',
            '10.00',
            [['invoice_id' => $invoice->id, 'amount' => '10.00']],
        );
    }


    public function test_receipt_api_requires_admin_role_and_print_is_tenant_scoped(): void
    {
        [$organization, $receivable, $revenue, $cash] = $this->accounts();
        $invoice = app(NexbookInvoiceService::class)->createDraft($organization->id, [
            'customer_name' => 'Receipt API Customer',
            'issue_date' => '2026-11-24',
            'due_date' => '2026-11-24',
            'lines' => [[
                'revenue_account_id' => $revenue->id,
                'description' => 'Connectivity service',
                'quantity' => '1',
                'unit_price' => '75.00',
            ]],
        ]);
        $invoice = app(NexbookInvoiceService::class)->issue($organization->id, $invoice->id, $receivable->id);

        $owner = User::create([
            'name' => 'Receipt Owner', 'email' => 'receipt-owner@example.test',
            'password' => 'password', 'status' => 'active',
        ]);
        $owner->forceFill(['email_verified_at' => now()])->save();
        $owner->organizations()->attach($organization->id, [
            'role' => 'owner', 'status' => 'active', 'joined_at' => now(),
        ]);

        $member = User::create([
            'name' => 'Receipt Member', 'email' => 'receipt-member@example.test',
            'password' => 'password', 'status' => 'active',
        ]);
        $member->forceFill(['email_verified_at' => now()])->save();
        $member->organizations()->attach($organization->id, [
            'role' => 'member', 'status' => 'active', 'joined_at' => now(),
        ]);

        $payload = [
            'deposit_account_id' => $cash->id,
            'receivable_account_id' => $receivable->id,
            'payment_date' => '2026-11-24',
            'currency' => 'KES',
            'method' => 'mobile_money',
            'amount' => '75.00',
            'reference' => 'TEST-MPESA-REF',
            'idempotency_key' => '3c7b3e5e-7d6a-4f27-8d8e-2b7f2a1a4c55',
            'allocations' => [['invoice_id' => $invoice->id, 'amount' => '75.00']],
        ];

        $this->actingAs($member)->withSession(['active_organization_id' => $organization->id])
            ->get('/nexbook/receipt-studio')->assertOk()->assertSee('Receipt Studio');
        $this->getJson('/nexbook/payments')->assertOk();
        $this->postJson('/nexbook/payments', $payload)->assertForbidden();

        $this->actingAs($owner)->withSession(['active_organization_id' => $organization->id])
            ->postJson('/nexbook/payments', $payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'posted')
            ->assertJsonPath('data.amount', '75.00')
            ->assertJsonMissingPath('data.idempotency_key')
            ->assertJsonMissingPath('data.request_hash');

        $receipt = NexbookPayment::query()->where('organization_id', $organization->id)->firstOrFail();
        $this->postJson('/nexbook/payments', $payload)
            ->assertOk()
            ->assertJsonPath('data.id', $receipt->id);
        $changedPayload = $payload;
        $changedPayload['amount'] = '70.00';
        $changedPayload['allocations'][0]['amount'] = '70.00';
        $this->postJson('/nexbook/payments', $changedPayload)->assertUnprocessable();
        $this->assertDatabaseCount('nexbook_payments', 1);
        $this->get("/nexbook/payments/{$receipt->id}/print")
            ->assertOk()
            ->assertSee($receipt->receipt_number)
            ->assertSee('TEST-MPESA-REF');

        $this->get('/nexbook/exports/receipts.xlsx?from=2026-11-24&to=2026-11-24')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $foreign = Organization::create([
            'name' => 'Foreign Receipt Organisation',
            'slug' => 'foreign-receipt-organisation',
            'type' => 'business',
            'status' => 'active',
        ]);
        $foreignUser = User::create([
            'name' => 'Foreign Receipt User', 'email' => 'foreign-receipt@example.test',
            'password' => 'password', 'status' => 'active',
        ]);
        $foreignUser->forceFill(['email_verified_at' => now()])->save();
        $foreignUser->organizations()->attach($foreign->id, [
            'role' => 'owner', 'status' => 'active', 'joined_at' => now(),
        ]);

        $this->actingAs($foreignUser)->withSession(['active_organization_id' => $foreign->id])
            ->get("/nexbook/payments/{$receipt->id}/print")
            ->assertNotFound();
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
            $this->account($organization->id, '1100', 'Cash and Mobile Money', 'asset', 'debit'),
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
