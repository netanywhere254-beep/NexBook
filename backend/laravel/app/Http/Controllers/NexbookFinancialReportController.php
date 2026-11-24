<?php

namespace App\Http\Controllers;

use App\Services\Nexisp\FinancialReportingService;
use App\Services\Nexisp\NexbookCsvExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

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

    public function trialBalanceCsv(Request $request, FinancialReportingService $reports, NexbookCsvExportService $csv)
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('view', $organization);
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
        ]);
        $rows = $reports->trialBalance(
            (int) $organization->id, $data['from'], $data['to'], strtoupper($data['currency'] ?? 'KES')
        )->map(fn (array $row) => [
            $csv->safeText($row['code']), $csv->safeText($row['name']), $row['type'],
            $row['debits'], $row['credits'], $row['balance'],
        ]);
        return $csv->download('nexbook-trial-balance-' . $data['from'] . '-to-' . $data['to'] . '.csv',
            ['Account code', 'Account name', 'Type', 'Debits', 'Credits', 'Balance'], $rows);
    }

    public function incomeStatementCsv(Request $request, FinancialReportingService $reports, NexbookCsvExportService $csv)
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('view', $organization);
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
        ]);
        $report = $reports->incomeStatement(
            (int) $organization->id, $data['from'], $data['to'], strtoupper($data['currency'] ?? 'KES')
        );
        $rows = [
            ['SUMMARY', 'Revenue', '', '', $report['revenue']],
            ['SUMMARY', 'Expenses', '', '', $report['expenses']],
            ['SUMMARY', 'Net profit', '', '', $report['net_profit']],
        ];
        foreach ($report['accounts'] as $account) {
            $rows[] = ['ACCOUNT', $csv->safeText($account['code']), $csv->safeText($account['name']),
                $account['type'], $account['balance']];
        }
        return $csv->download('nexbook-income-statement-' . $data['from'] . '-to-' . $data['to'] . '.csv',
            ['Row type', 'Account code / metric', 'Account name', 'Type', 'Amount'], $rows);
    }

    public function balanceSheetCsv(Request $request, FinancialReportingService $reports, NexbookCsvExportService $csv)
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('view', $organization);
        $data = $request->validate([
            'as_at' => ['required', 'date_format:Y-m-d'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
        ]);
        $report = $reports->balanceSheet(
            (int) $organization->id, $data['as_at'], strtoupper($data['currency'] ?? 'KES')
        );
        $rows = [
            ['SUMMARY', 'Assets', $report['assets']],
            ['SUMMARY', 'Liabilities', $report['liabilities']],
            ['SUMMARY', 'Equity', $report['equity']],
            ['SUMMARY', 'Current earnings', $report['current_earnings']],
            ['SUMMARY', 'Total equity', $report['total_equity']],
            ['SUMMARY', 'Liabilities and equity', $report['liabilities_and_equity']],
        ];
        foreach ($report['accounts'] as $account) {
            $rows[] = ['ACCOUNT', $csv->safeText($account['code'] . ' ' . $account['name']), $account['balance']];
        }
        return $csv->download('nexbook-balance-sheet-' . $data['as_at'] . '.csv',
            ['Row type', 'Account / metric', 'Amount'], $rows);
    }
}
