<?php

namespace App\\Http\\Controllers;

use App\\Services\\Nexisp\\FinancialReportingService;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Gate;
use Illuminate\\Validation\\ValidationException;

class NexbookFinancialReportController extends Controller
{
    public function trialBalance(Request $request, FinancialReportingService $reports): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('view', $organization);
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
        ]);
        return response()->json(['data' => $reports->trialBalance(
            (int) $organization->id, $data['from'], $data['to'], strtoupper($data['currency'] ?? 'KES')
        )]);
    }

    public function incomeStatement(Request $request, FinancialReportingService $reports): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('view', $organization);
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
        ]);
        return response()->json(['data' => $reports->incomeStatement(
            (int) $organization->id, $data['from'], $data['to'], strtoupper($data['currency'] ?? 'KES')
        )]);
    }

    public function balanceSheet(Request $request, FinancialReportingService $reports): JsonResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('view', $organization);
        $data = $request->validate([
            'as_at' => ['required', 'date_format:Y-m-d'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
        ]);
        return response()->json(['data' => $reports->balanceSheet(
            (int) $organization->id, $data['as_at'], strtoupper($data['currency'] ?? 'KES')
        )]);
    }
}
