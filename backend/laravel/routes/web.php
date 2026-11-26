<?php

use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\NexbookCreditNoteController;
use App\Http\Controllers\NexbookCreditRefundExportController;
use App\Http\Controllers\NexbookCustomerStatementController;
use App\Http\Controllers\NexbookDocumentController;
use App\Http\Controllers\NexbookFileController;
use App\Http\Controllers\NexbookExportController;
use App\Http\Controllers\NexbookFinancialReportController;
use App\Http\Controllers\NexbookInvoiceController;
use App\Http\Controllers\NexbookPaymentController;
use App\Http\Controllers\NexbookPaymentRefundController;
use App\Http\Controllers\NexbookReceivablesAgingController;
use App\Http\Controllers\NexbookResumeController;
use App\Http\Controllers\NexbookTaxController;
use App\Http\Controllers\OrganizationContextController;
use App\Http\Controllers\PasswordRecoveryController;
use App\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'application' => 'NexBook',
]));

Route::get('/login', fn () => view('auth.portal', ['mode' => 'login']))->name('login');
Route::get('/register', fn () => view('auth.portal', ['mode' => 'register']))->name('register');

Route::prefix('auth')->group(function (): void {
    Route::post('/register', [SessionController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/login', [SessionController::class, 'login'])->middleware('throttle:5,1');
    Route::post('/forgot-password', [PasswordRecoveryController::class, 'sendLink'])->middleware('throttle:3,1');
    Route::get('/reset-password/{token}', [PasswordRecoveryController::class, 'showResetForm'])->name('password.reset');

    Route::middleware('auth')->group(function (): void {
        Route::get('/me', [SessionController::class, 'me']);
        Route::get('/email/verification-required', fn () => response()->json([
            'message' => 'Verify your email address to access your workspace.',
        ]))->name('verification.notice');
        Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
            ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
        Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
            ->middleware('throttle:6,1')->name('verification.send');
        Route::post('/organization', [SessionController::class, 'selectOrganization']);
        Route::get('/organization/context', [OrganizationContextController::class, 'show'])
            ->middleware(['verified', 'organization.active']);
        Route::post('/logout', [SessionController::class, 'logout']);
    });
});

// All business data endpoints require a verified user and server-validated active tenant.
Route::middleware(['auth', 'verified', 'organization.active'])->prefix('nexbook')->group(function (): void {
    Route::get('/', fn () => view('nexbook.workspace'))->middleware('throttle:60,1');
    Route::get('/workspace', fn () => view('nexbook.workspace'))->middleware('throttle:60,1');
    Route::get('/invoice-studio', [NexbookInvoiceController::class, 'editor'])->middleware('throttle:60,1');
    Route::get('/receipt-studio', [NexbookPaymentController::class, 'editor'])->middleware('throttle:60,1');
    Route::get('/payments', [NexbookPaymentController::class, 'index'])->middleware('throttle:40,1');
    Route::post('/payments', [NexbookPaymentController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/payments/{payment}/print', [NexbookPaymentController::class, 'print'])->whereNumber('payment')->middleware('throttle:30,1');
    Route::get('/accounts/options', [NexbookInvoiceController::class, 'accountOptions'])->middleware('throttle:30,1');
    Route::post('/accounts/initialize', [NexbookInvoiceController::class, 'initializeAccounts'])->middleware('throttle:5,1');
    Route::get('/invoices', [NexbookInvoiceController::class, 'index'])->middleware('throttle:60,1');
    Route::post('/invoices', [NexbookInvoiceController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/invoices/{invoice}', [NexbookInvoiceController::class, 'show'])->whereNumber('invoice')->middleware('throttle:60,1');
    Route::get('/invoices/{invoice}/print', [NexbookInvoiceController::class, 'print'])->whereNumber('invoice')->middleware('throttle:30,1');
    Route::post('/invoices/{invoice}/issue', [NexbookInvoiceController::class, 'issue'])->whereNumber('invoice')->middleware('throttle:10,1');

    Route::get('/file-studio', [NexbookFileController::class, 'editor'])->middleware('throttle:60,1');
    Route::get('/files', [NexbookFileController::class, 'index'])->middleware('throttle:40,1');
    Route::post('/files', [NexbookFileController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/files/{file}/text', [NexbookFileController::class, 'textContent'])->whereNumber('file')->middleware('throttle:30,1');
    Route::get('/files/{file}/csv-preview', [NexbookFileController::class, 'previewCsv'])->whereNumber('file')->middleware('throttle:10,1');
    Route::post('/files/{file}/csv-transaction-mapping', [NexbookFileController::class, 'mapCsvTransactions'])->whereNumber('file')->middleware('throttle:10,1');
    Route::patch('/files/{file}/text', [NexbookFileController::class, 'updateText'])->whereNumber('file')->middleware('throttle:20,1');
    Route::get('/files/{file}/download', [NexbookFileController::class, 'download'])->whereNumber('file')->middleware('throttle:20,1');
    Route::delete('/files/{file}', [NexbookFileController::class, 'destroy'])->whereNumber('file')->middleware('throttle:10,1');

    Route::get('/resume-studio', [NexbookResumeController::class, 'editor'])->middleware('throttle:60,1');
    Route::get('/resumes', [NexbookResumeController::class, 'index'])->middleware('throttle:40,1');
    Route::post('/resumes', [NexbookResumeController::class, 'store'])->middleware('throttle:15,1');
    Route::get('/resumes/{resume}', [NexbookResumeController::class, 'show'])->whereNumber('resume')->middleware('throttle:40,1');
    Route::get('/resumes/{resume}/export', [NexbookResumeController::class, 'export'])->whereNumber('resume')->middleware('throttle:20,1');
    Route::put('/resumes/{resume}', [NexbookResumeController::class, 'update'])->whereNumber('resume')->middleware('throttle:20,1');
    Route::delete('/resumes/{resume}', [NexbookResumeController::class, 'destroy'])->whereNumber('resume')->middleware('throttle:10,1');

    Route::get('/tax-studio', [NexbookTaxController::class, 'editor'])->middleware('throttle:60,1');
    Route::get('/tax/jurisdictions', [NexbookTaxController::class, 'jurisdictions'])->middleware('throttle:30,1');
    Route::get('/tax/rules', [NexbookTaxController::class, 'rules'])->middleware('throttle:30,1');
    Route::get('/tax/profile', [NexbookTaxController::class, 'profile'])->middleware('throttle:30,1');
    Route::put('/tax/profile', [NexbookTaxController::class, 'updateProfile'])->middleware('throttle:10,1');
    Route::post('/tax/calculate', [NexbookTaxController::class, 'calculate'])->middleware('throttle:30,1');

    Route::get('/writer', [NexbookDocumentController::class, 'editor'])->middleware('throttle:60,1');
    Route::get('/documents', [NexbookDocumentController::class, 'index'])->middleware('throttle:60,1');
    Route::post('/documents', [NexbookDocumentController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/documents/{document}', [NexbookDocumentController::class, 'show'])->whereNumber('document')->middleware('throttle:60,1');
    Route::put('/documents/{document}', [NexbookDocumentController::class, 'update'])->whereNumber('document')->middleware('throttle:30,1');
    Route::delete('/documents/{document}', [NexbookDocumentController::class, 'destroy'])->whereNumber('document')->middleware('throttle:10,1');
    Route::get('/documents/{document}/revisions', [NexbookDocumentController::class, 'revisions'])->whereNumber('document')->middleware('throttle:30,1');
    Route::post('/documents/{document}/revisions/{revision}/restore', [NexbookDocumentController::class, 'restoreRevision'])
        ->whereNumber('document')->whereNumber('revision')->middleware('throttle:10,1');
    Route::get('/documents/{document}/export', [NexbookDocumentController::class, 'export'])->whereNumber('document')->middleware('throttle:20,1');

    Route::get('/reports', fn () => view('nexbook.reports'))->middleware('throttle:30,1');
    Route::get('/reports/trial-balance', [NexbookFinancialReportController::class, 'trialBalance'])->middleware('throttle:30,1');
    Route::get('/reports/income-statement', [NexbookFinancialReportController::class, 'incomeStatement'])->middleware('throttle:30,1');
    Route::get('/reports/balance-sheet', [NexbookFinancialReportController::class, 'balanceSheet'])->middleware('throttle:30,1');
    Route::get('/reports/trial-balance.csv', [NexbookFinancialReportController::class, 'trialBalanceCsv'])->middleware('throttle:20,1');
    Route::get('/reports/income-statement.csv', [NexbookFinancialReportController::class, 'incomeStatementCsv'])->middleware('throttle:20,1');
    Route::get('/reports/balance-sheet.csv', [NexbookFinancialReportController::class, 'balanceSheetCsv'])->middleware('throttle:20,1');
    Route::get('/reports/trial-balance.xlsx', [NexbookFinancialReportController::class, 'trialBalanceXlsx'])->middleware('throttle:10,1');
    Route::get('/reports/income-statement.xlsx', [NexbookFinancialReportController::class, 'incomeStatementXlsx'])->middleware('throttle:10,1');
    Route::get('/reports/balance-sheet.xlsx', [NexbookFinancialReportController::class, 'balanceSheetXlsx'])->middleware('throttle:10,1');
    Route::get('/customer-statement', [NexbookCustomerStatementController::class, 'show'])->middleware('throttle:30,1');
    Route::get('/receivables-ageing', [NexbookReceivablesAgingController::class, 'show'])->middleware('throttle:30,1');
    Route::post('/credit-notes', [NexbookCreditNoteController::class, 'store'])->middleware('throttle:20,1');
    Route::post('/payment-refunds', [NexbookPaymentRefundController::class, 'store'])->middleware('throttle:20,1');

    Route::get('/exports/customer-statement.csv', [NexbookExportController::class, 'customerStatement'])->middleware('throttle:20,1');
    Route::get('/exports/receivables-ageing.csv', [NexbookExportController::class, 'receivablesAging'])->middleware('throttle:20,1');
    Route::get('/exports/invoices.csv', [NexbookExportController::class, 'invoices'])->middleware('throttle:20,1');
    Route::get('/exports/receipts.csv', [NexbookExportController::class, 'receipts'])->middleware('throttle:20,1');
    Route::get('/exports/invoices.xlsx', [NexbookExportController::class, 'invoicesXlsx'])->middleware('throttle:10,1');
    Route::get('/exports/receipts.xlsx', [NexbookExportController::class, 'receiptsXlsx'])->middleware('throttle:10,1');
    Route::get('/exports/credit-notes.csv', [NexbookCreditRefundExportController::class, 'creditNotes'])->middleware('throttle:20,1');
    Route::get('/exports/refunds.csv', [NexbookCreditRefundExportController::class, 'refunds'])->middleware('throttle:20,1');
});
