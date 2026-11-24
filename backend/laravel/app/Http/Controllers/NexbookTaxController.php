<?php

namespace App\Http\Controllers;

use App\Models\NexbookOrganizationTaxProfile;
use App\Models\NexbookTaxJurisdiction;
use App\Services\NexbookTaxCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NexbookTaxController extends Controller
{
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
            'lines.*.amount' => ['required', 'string', 'regex:/^\d{1,14}(?:\.\d{1,2})?$/'],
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
