<?php

namespace App\Http\Controllers;

use App\Services\Nexisp\FinancialReportingService;
use App\Services\Nexisp\NexbookCsvExportService;
use App\Services\Nexisp\NexbookXlsxExportService;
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

    public function trialBalanceXlsx(Request $request, FinancialReportingService $reports, NexbookXlsxExportService $xlsx)
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('view', $organization);
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
        ]);
        $rows = $reports->trialBalance((int) $organization->id, $data['from'], $data['to'], strtoupper($data['currency'] ?? 'KES'))
            ->map(fn (array $row) => [
                $row['code'], $row['name'], $row['type'],
                ['value' => $row['debits'], 'type' => 'number'],
                ['value' => $row['credits'], 'type' => 'number'],
                ['value' => $row['balance'], 'type' => 'number'],
            ]);
        return $xlsx->download('nexbook-trial-balance-' . $data['from'] . '-to-' . $data['to'] . '.xlsx',
            'Trial Balance', ['Account code', 'Account name', 'Account type', 'Debits', 'Credits', 'Balance'], $rows);
    }

    public function incomeStatementXlsx(Request $request, FinancialReportingService $reports, NexbookXlsxExportService $xlsx)
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('view', $organization);
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
        ]);
        $report = $reports->incomeStatement((int) $organization->id, $data['from'], $data['to'], strtoupper($data['currency'] ?? 'KES'));
        $rows = [
            ['Summary', 'Revenue', '', ['value' => $report['revenue'], 'type' => 'number']],
            ['Summary', 'Expenses', '', ['value' => $report['expenses'], 'type' => 'number']],
            ['Summary', 'Net profit', '', ['value' => $report['net_profit'], 'type' => 'number']],
        ];
        foreach ($report['accounts'] as $account) {
            $rows[] = ['Account', $account['code'], $account['name'], ['value' => $account['balance'], 'type' => 'number']];
        }
        return $xlsx->download('nexbook-income-statement-' . $data['from'] . '-to-' . $data['to'] . '.xlsx',
            'Income Statement', ['Section', 'Account / metric', 'Account name', 'Amount'], $rows);
    }

    public function balanceSheetXlsx(Request $request, FinancialReportingService $reports, NexbookXlsxExportService $xlsx)
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::forUser($request->user())->authorize('view', $organization);
        $data = $request->validate([
            'as_at' => ['required', 'date_format:Y-m-d'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
        ]);
        $report = $reports->balanceSheet((int) $organization->id, $data['as_at'], strtoupper($data['currency'] ?? 'KES'));
        $rows = [
            ['Summary', 'Assets', ['value' => $report['assets'], 'type' => 'number']],
            ['Summary', 'Liabilities', ['value' => $report['liabilities'], 'type' => 'number']],
            ['Summary', 'Equity', ['value' => $report['equity'], 'type' => 'number']],
            ['Summary', 'Current earnings', ['value' => $report['current_earnings'], 'type' => 'number']],
            ['Summary', 'Total equity', ['value' => $report['total_equity'], 'type' => 'number']],
            ['Summary', 'Liabilities and equity', ['value' => $report['liabilities_and_equity'], 'type' => 'number']],
            ['Summary', 'Balance check', $report['balance_check']],
            ['Summary', 'Difference', ['value' => $report['balance_difference'], 'type' => 'number']],
        ];
        foreach ($report['accounts'] as $account) {
            $rows[] = ['Account', $account['code'] . ' ' . $account['name'], ['value' => $account['balance'], 'type' => 'number']];
        }
        return $xlsx->download('nexbook-balance-sheet-' . $data['as_at'] . '.xlsx',
            'Balance Sheet', ['Section', 'Account / metric', 'Amount'], $rows);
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
            ['SUMMARY', 'Balance check', $report['balance_check']],
            ['SUMMARY', 'Difference', $report['balance_difference']],
        ];
        foreach ($report['accounts'] as $account) {
            $rows[] = ['ACCOUNT', $csv->safeText($account['code'] . ' ' . $account['name']), $account['balance']];
        }
        return $csv->download('nexbook-balance-sheet-' . $data['as_at'] . '.csv',
            ['Row type', 'Account / metric', 'Amount'], $rows);
    }
}
