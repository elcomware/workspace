<?php

use Illuminate\Support\Facades\Route;
use Modules\Finance\Http\Controllers\BankReconciliationController;
use Modules\Finance\Http\Controllers\BankStatementComparisonController;
use Modules\Finance\Http\Controllers\BankStatementImportController;
use Modules\Finance\Http\Controllers\BankTransactionMatchController;
use Modules\Finance\Http\Controllers\BooksController;
use Modules\Finance\Http\Controllers\CashScenarioController;
use Modules\Finance\Http\Controllers\DraftInvoiceTaxEstimateController;
use Modules\Finance\Http\Controllers\FinanceController;
use Modules\Finance\Http\Controllers\InvoiceTaxConfigurationReviewController;
use Modules\Finance\Http\Controllers\ManagementBalanceSheetController;
use Modules\Finance\Http\Controllers\ManagementProfitAndLossController;
use Modules\Finance\Http\Controllers\PostedCashBridgeController;
use Modules\Finance\Http\Controllers\PostedCashMovementsController;
use Modules\Finance\Http\Controllers\ReceivablesDueController;
use Modules\Finance\Http\Controllers\ReceivingInstructionsController;
use Modules\Finance\Http\Controllers\RecordedBankReconciliationEvidenceController;
use Modules\Finance\Http\Controllers\RecordedBankReconciliationHistoryController;
use Modules\Finance\Http\Controllers\ReviewedDraftInvoiceTaxEstimateController;
use Modules\Finance\Http\Middleware\EnsureFinanceRead;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/finance')
    ->name('finance.')
    ->group(function (): void {
        Route::get('/', [FinanceController::class, 'index'])->middleware(EnsureFinanceRead::class)->name('index');
        Route::get('/receivables-due', ReceivablesDueController::class)->middleware(EnsureFinanceRead::class)->name('receivables-due');
        Route::get('/receiving-instructions', [ReceivingInstructionsController::class, 'index'])->name('receiving-instructions.index');
        Route::get('/receiving-instructions/latest', [ReceivingInstructionsController::class, 'latest'])->name('receiving-instructions.latest');
        Route::post('/receiving-instructions', [ReceivingInstructionsController::class, 'store'])->name('receiving-instructions.store');
        Route::get('/receiving-instructions/{version}/review', [ReceivingInstructionsController::class, 'review'])->whereNumber('version')->name('receiving-instructions.review');
        Route::post('/receiving-instructions/{version}/decision', [ReceivingInstructionsController::class, 'decide'])->whereNumber('version')->name('receiving-instructions.decide');
        Route::post('/receiving-instructions/{version}/revoke', [ReceivingInstructionsController::class, 'revoke'])->whereNumber('version')->name('receiving-instructions.revoke');
        Route::post('/invoices', [FinanceController::class, 'storeInvoice'])->name('invoices.store');
        Route::post('/invoices/issue', [FinanceController::class, 'issueInvoices'])->name('invoices.issue');
        Route::put('/invoices/{invoice}', [FinanceController::class, 'updateInvoice'])->whereNumber('invoice')->name('invoices.update');
        Route::post('/invoices/{invoice}/payments', [FinanceController::class, 'storePayment'])->whereNumber('invoice')->name('invoices.payments.store');
        Route::get('/tax-estimate-policies/{version}/review', [InvoiceTaxConfigurationReviewController::class, 'show'])->whereNumber('version')->name('tax-estimate-policies.review.show');
        Route::post('/tax-estimate-policies/{version}/review', [InvoiceTaxConfigurationReviewController::class, 'store'])->whereNumber('version')->name('tax-estimate-policies.review.store');
        Route::post('/tax-estimate-policies/{version}/review/decision', [InvoiceTaxConfigurationReviewController::class, 'decide'])->whereNumber('version')->name('tax-estimate-policies.review.decide');
        Route::get('/tax-estimate-policies', [DraftInvoiceTaxEstimateController::class, 'policies'])->name('tax-estimate-policies.index');
        Route::post('/tax-estimate-policies', [DraftInvoiceTaxEstimateController::class, 'storePolicy'])->name('tax-estimate-policies.store');
        Route::get('/invoices/{invoice}/tax-estimate', [DraftInvoiceTaxEstimateController::class, 'showEstimate'])->whereNumber('invoice')->name('invoices.tax-estimate.show');
        Route::post('/invoices/{invoice}/tax-estimate', [DraftInvoiceTaxEstimateController::class, 'storeEstimate'])->whereNumber('invoice')->name('invoices.tax-estimate.store');
        Route::get('/tax-estimate-policies/{version}/internal-use', [ReviewedDraftInvoiceTaxEstimateController::class, 'policy'])->whereNumber('version')->name('tax-estimate-policies.internal-use.show');
        Route::post('/tax-estimate-policies/{version}/internal-use/activate', [ReviewedDraftInvoiceTaxEstimateController::class, 'activate'])->whereNumber('version')->name('tax-estimate-policies.internal-use.activate');
        Route::post('/tax-estimate-policies/{version}/internal-use/revoke', [ReviewedDraftInvoiceTaxEstimateController::class, 'revoke'])->whereNumber('version')->name('tax-estimate-policies.internal-use.revoke');
        Route::get('/invoices/{invoice}/reviewed-tax-estimates', [ReviewedDraftInvoiceTaxEstimateController::class, 'history'])->whereNumber('invoice')->name('invoices.reviewed-tax-estimates.index');
        Route::post('/invoices/{invoice}/reviewed-tax-estimates', [ReviewedDraftInvoiceTaxEstimateController::class, 'store'])->whereNumber('invoice')->name('invoices.reviewed-tax-estimates.store');
        Route::post('/journal', [FinanceController::class, 'storeJournal'])->name('journal.store');

        Route::post('/entries', [BooksController::class, 'storeEntry'])->name('entries.store');
        Route::put('/entries/{entry}', [BooksController::class, 'updateEntry'])->whereNumber('entry')->name('entries.update');
        Route::post('/entries/{entry}/reverse', [BooksController::class, 'reverseEntry'])->whereNumber('entry')->name('entries.reverse');
        Route::post('/entries/{entry}/discard', [BooksController::class, 'discardEntry'])->whereNumber('entry')->name('entries.discard');
        Route::post('/accounts', [BooksController::class, 'storeAccount'])->name('accounts.store');
        Route::put('/accounts/{account}', [BooksController::class, 'renameAccount'])->whereNumber('account')->name('accounts.rename');
        Route::post('/accounts/{account}/active', [BooksController::class, 'setAccountActive'])->whereNumber('account')->name('accounts.active');
        Route::post('/periods/next-year', [BooksController::class, 'nextYear'])->name('periods.next-year');
        Route::post('/periods/{period}/close', [BooksController::class, 'closePeriod'])->whereNumber('period')->name('periods.close');
        Route::post('/periods/{period}/reopen', [BooksController::class, 'reopenPeriod'])->whereNumber('period')->name('periods.reopen');
        Route::post('/bank-statements/preview', [BankStatementImportController::class, 'preview'])->name('bank-statements.preview');
        Route::post('/bank-statements/commit', [BankStatementImportController::class, 'commit'])->name('bank-statements.commit');
        Route::post('/bank-statements/comparison', BankStatementComparisonController::class)->name('bank-statements.comparison');
        Route::post('/bank-reconciliations/preview', [BankReconciliationController::class, 'preview'])->name('bank-reconciliations.preview');
        Route::post('/bank-reconciliations', [BankReconciliationController::class, 'store'])->name('bank-reconciliations.store');
        Route::get('/bank-reconciliations', [BankReconciliationController::class, 'history'])->name('bank-reconciliations.history');
        Route::get('/bank-reconciliations/history', RecordedBankReconciliationHistoryController::class)->middleware(EnsureFinanceRead::class)->name('bank-reconciliations.history-page');
        Route::get('/bank-reconciliations/{record}/evidence', RecordedBankReconciliationEvidenceController::class)->whereNumber('record')->middleware(EnsureFinanceRead::class)->name('bank-reconciliations.evidence');
        Route::get('/bank-matches/candidates', [BankTransactionMatchController::class, 'candidates'])->name('bank-matches.candidates');
        Route::post('/bank-matches', [BankTransactionMatchController::class, 'store'])->name('bank-matches.store');
        Route::delete('/bank-matches', [BankTransactionMatchController::class, 'destroy'])->name('bank-matches.destroy');
        Route::get('/reports/balance-sheet', [ManagementBalanceSheetController::class, 'show'])->middleware(EnsureFinanceRead::class)->name('reports.balance-sheet');
        Route::get('/export/balance-sheet', [ManagementBalanceSheetController::class, 'export'])->middleware(EnsureFinanceRead::class)->name('export.balance-sheet');
        Route::get('/export/balance-sheet.xlsx', [ManagementBalanceSheetController::class, 'exportWorkbook'])->middleware(EnsureFinanceRead::class)->name('export.balance-sheet.xlsx');
        Route::post('/reports/cash-scenario', CashScenarioController::class)->middleware([EnsureFinanceRead::class, 'throttle:6,1,finance.cash-scenario'])->name('reports.cash-scenario');
        Route::get('/reports/cash-bridge', PostedCashBridgeController::class)->middleware([EnsureFinanceRead::class, 'throttle:12,1,finance.cash-bridge'])->name('reports.cash-bridge');
        Route::get('/reports/cash-movements', [PostedCashMovementsController::class, 'show'])->middleware(EnsureFinanceRead::class)->name('reports.cash-movements');
        Route::get('/export/cash-movements', [PostedCashMovementsController::class, 'export'])->middleware(EnsureFinanceRead::class)->name('export.cash-movements');
        Route::get('/export/cash-movements.xlsx', [PostedCashMovementsController::class, 'exportWorkbook'])->middleware(EnsureFinanceRead::class)->name('export.cash-movements.xlsx');
        Route::get('/reports/profit-and-loss', [ManagementProfitAndLossController::class, 'show'])->middleware(EnsureFinanceRead::class)->name('reports.profit-and-loss');
        Route::get('/export/profit-and-loss', [ManagementProfitAndLossController::class, 'export'])->middleware(EnsureFinanceRead::class)->name('export.profit-and-loss');
        Route::get('/export/profit-and-loss.xlsx', [ManagementProfitAndLossController::class, 'exportWorkbook'])->middleware(EnsureFinanceRead::class)->name('export.profit-and-loss.xlsx');
        Route::get('/export/ledger', [BooksController::class, 'exportLedger'])->middleware(EnsureFinanceRead::class)->name('export.ledger');
        Route::get('/export/trial-balance', [BooksController::class, 'exportTrialBalance'])->middleware(EnsureFinanceRead::class)->name('export.trial-balance');
    });
