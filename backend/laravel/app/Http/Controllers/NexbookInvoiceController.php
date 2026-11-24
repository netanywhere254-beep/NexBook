<?php

namespace App\Http\Controllers;

use App\Models\NexbookInvoice;
use App\Models\NexispAccount;
use App\Services\Nexisp\NexbookInvoiceService;
use App\Services\Nexisp\NexispChartOfAccountsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class NexbookInvoiceController extends Controller
{
    public function editor(): \Illuminate\View\View
    {
        return view('nexbook.invoice-studio');
    }

    public function initializeAccounts(Request $request, NexispChartOfAccountsService $service): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        $membership = $request->user()->organizations()->whereKey($organization->id)->first();
        abort_unless($membership && in_array($membership->pivot->role, ['owner', 'admin'], true), 403);

        $service->ensureDefaults((int) $organization->id);

        return $this->accountOptions($request);
    }

    public function accountOptions(Request $request): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('view', $organization);
        $accounts = NexispAccount::query()
            ->where('organization_id', $organization->id)
            ->where('is_active', true)
            ->whereIn('type', ['asset', 'liability', 'revenue', 'income'])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'type']);

        return response()->json(['data' => $accounts]);
    }

    public function index(Request $request): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('view', $organization);
        $query = NexbookInvoice::query()
            ->where('organization_id', $organization->id)
            ->with('lines')
            ->latest('id');

        if ($request->filled('status')) {
            $request->validate(['status' => ['string', 'in:draft,issued,partially_paid,paid,void']]);
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('search')) {
            $request->validate(['search' => ['string', 'max:120']]);
            $term = trim($request->string('search')->toString());
            $query->where(function ($builder) use ($term): void {
                $builder->where('invoice_number', 'like', '%' . addcslashes($term, '%_\\') . '%')
                    ->orWhere('customer_name', 'like', '%' . addcslashes($term, '%_\\') . '%')
                    ->orWhere('customer_email', 'like', '%' . addcslashes($term, '%_\\') . '%');
            });
        }

        return response()->json($query->paginate(min(max((int) $request->query('per_page', 20), 1), 100)));
    }

    public function show(Request $request, int $invoice): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('view', $organization);
        $record = NexbookInvoice::query()
            ->where('organization_id', $organization->id)
            ->with(['lines.revenueAccount', 'journalEntry.lines.account'])
            ->findOrFail($invoice);

        return response()->json(['data' => $record]);
    }

    public function print(Request $request, int $invoice): View
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('view', $organization);
        $record = NexbookInvoice::query()
            ->where('organization_id', $organization->id)
            ->with(['lines.revenueAccount', 'journalEntry.lines.account'])
            ->findOrFail($invoice);

        return view('nexbook.invoice-print', [
            'invoice' => $record,
            'organization' => $organization,
        ]);
    }

    public function store(Request $request, NexbookInvoiceService $service): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('update', $organization);
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'min:1', 'max:160'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'customer_user_id' => ['nullable', 'integer', 'min:1'],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'tax_rate_basis_points' => ['nullable', 'integer', 'between:0,10000'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.revenue_account_id' => ['required', 'integer', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
            'lines.*.unit_price' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'lines.*.tax_code' => ['nullable', 'string', 'max:40'],
        ]);

        $invoice = $service->createDraft((int) $organization->id, $data, (int) $request->user()->id);

        return response()->json(['data' => $invoice], 201);
    }

    public function issue(Request $request, int $invoice, NexbookInvoiceService $service): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('update', $organization);
        $data = $request->validate([
            'receivable_account_id' => ['required', 'integer', 'min:1'],
            'tax_payable_account_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $issued = $service->issue(
            (int) $organization->id,
            $invoice,
            (int) $data['receivable_account_id'],
            isset($data['tax_payable_account_id']) ? (int) $data['tax_payable_account_id'] : null,
            (int) $request->user()->id,
        );

        return response()->json(['data' => $issued]);
    }
}
