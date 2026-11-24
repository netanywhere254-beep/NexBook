<?php

namespace App\Http\Controllers;

use App\Models\NexbookPayment;
use App\Services\Nexisp\NexbookPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class NexbookPaymentController extends Controller
{
    public function editor(): View
    {
        return view('nexbook.receipt-studio');
    }

    public function index(Request $request): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('view', $organization);

        $query = NexbookPayment::query()
            ->where('organization_id', $organization->id)
            ->with(['allocations.invoice:id,invoice_number,customer_name', 'receiver:id,name'])
            ->where('status', 'posted')
            ->latest('payment_date')
            ->latest('id');

        if ($request->filled('from') || $request->filled('to')) {
            $request->validate([
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            ]);
            if ($request->filled('from')) $query->whereDate('payment_date', '>=', $request->query('from'));
            if ($request->filled('to')) $query->whereDate('payment_date', '<=', $request->query('to'));
        }

        return response()->json($query->paginate(min(max((int) $request->query('per_page', 25), 1), 100)));
    }

    public function store(Request $request, NexbookPaymentService $service): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('update', $organization);

        $data = $request->validate([
            'deposit_account_id' => ['required', 'integer', 'min:1', 'different:receivable_account_id'],
            'receivable_account_id' => ['required', 'integer', 'min:1'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'idempotency_key' => ['required', 'uuid'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'method' => ['required', 'in:cash,bank_transfer,mobile_money,card,cheque,other'],
            'amount' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,2})?$/'],
            'reference' => ['nullable', 'string', 'max:120'],
            'allocations' => ['required', 'array', 'min:1', 'max:100'],
            'allocations.*.invoice_id' => ['required', 'integer', 'min:1', 'distinct'],
            'allocations.*.amount' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,2})?$/'],
        ]);

        $payment = $service->receive(
            organizationId: (int) $organization->id,
            depositAccountId: (int) $data['deposit_account_id'],
            receivableAccountId: (int) $data['receivable_account_id'],
            paymentDate: $data['payment_date'],
            currency: strtoupper($data['currency']),
            method: $data['method'],
            amount: $data['amount'],
            allocations: $data['allocations'],
            reference: $data['reference'] ?? null,
            actorUserId: (int) $request->user()->id,
            idempotencyKey: $data['idempotency_key'],
        );

        return response()->json(['data' => $payment], $payment->wasRecentlyCreated ? 201 : 200);
    }

    public function print(Request $request, int $payment): View
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('view', $organization);
        $receipt = NexbookPayment::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'posted')
            ->with(['allocations.invoice', 'receiver', 'journalEntry.lines.account'])
            ->findOrFail($payment);

        return view('nexbook.receipt-print', [
            'receipt' => $receipt,
            'organization' => $organization,
        ]);
    }
}
