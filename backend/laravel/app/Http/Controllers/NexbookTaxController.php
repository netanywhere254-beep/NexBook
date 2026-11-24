<?php

namespace App\Http\Controllers;

use App\Models\NexbookOrganizationTaxProfile;
use App\Models\NexbookTaxJurisdiction;
use App\Services\NexbookTaxCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class NexbookTaxController extends Controller
{
    public function editor(): \Illuminate\View\View
    {
        return view('nexbook.tax-studio');
    }

    public function jurisdictions(): JsonResponse
    {
        return response()->json(['data' => NexbookTaxJurisdiction::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'country_code', 'subdivision_code', 'name', 'currency'])]);
    }

    public function rules(Request $request): JsonResponse
    {
        $data = $request->validate([
            'calculation_date' => ['sometimes', 'date_format:Y-m-d'],
        ]);
        $organization = $request->attributes->get('activeOrganization');
        $profile = NexbookOrganizationTaxProfile::query()
            ->where('organization_id', $organization->id)
            ->first();

        if (!$profile) {
            return response()->json(['data' => []]);
        }

        $date = $data['calculation_date'] ?? now()->toDateString();
        $rules = \App\Models\NexbookTaxRule::query()
            ->where('jurisdiction_id', $profile->jurisdiction_id)
            ->whereIn('status', ['published', 'retired'])
            ->whereDate('effective_from', '<=', $date)
            ->where(function ($query) use ($date): void {
                $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date);
            })
            ->orderBy('tax_code')
            ->orderByDesc('rule_version')
            ->get(['id', 'tax_code', 'name', 'rate_basis_points', 'is_inclusive', 'is_compound', 'effective_from', 'effective_to', 'rule_version', 'legal_reference', 'source_url'])
            ->groupBy('tax_code')
            ->map(fn ($versions) => $versions->first())
            ->values();

        return response()->json(['data' => $rules, 'calculation_date' => $date]);
    }

    public function profile(Request $request): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        $profile = NexbookOrganizationTaxProfile::query()
            ->with('jurisdiction')
            ->where('organization_id', $organization->id)
            ->first();

        return response()->json(['data' => $profile]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('update', $organization);
        $data = $request->validate([
            'jurisdiction_id' => ['required', 'integer', 'exists:nexbook_tax_jurisdictions,id'],
            'taxpayer_type' => ['required', 'string', 'in:individual,business,nonprofit,other'],
            'tax_regime' => ['nullable', 'string', 'max:80'],
            'taxpayer_identifier' => ['nullable', 'string', 'max:100'],
            'filing_frequency' => ['nullable', 'string', 'in:monthly,quarterly,annually,other'],
            'registration_effective_from' => ['nullable', 'date'],
        ]);

        $jurisdiction = NexbookTaxJurisdiction::query()
            ->whereKey($data['jurisdiction_id'])
            ->where('is_active', true)
            ->firstOrFail();

        $profile = NexbookOrganizationTaxProfile::updateOrCreate(
            ['organization_id' => $organization->id],
            [...$data, 'jurisdiction_id' => $jurisdiction->id]
        );

        return response()->json(['data' => $profile->load('jurisdiction')]);
    }

    public function calculate(Request $request, NexbookTaxCalculator $calculator): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        $data = $request->validate([
            'calculation_date' => ['required', 'date_format:Y-m-d'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.amount' => ['required', 'string', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'],
            'lines.*.tax_code' => ['required', 'string', 'max:40'],
        ]);

        return response()->json([
            'data' => $calculator->calculate(
                (int) $organization->id,
                $data['lines'],
                $data['calculation_date']
            ),
        ]);
    }
}
