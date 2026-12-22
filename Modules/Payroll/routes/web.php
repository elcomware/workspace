<?php

use Illuminate\Support\Facades\Route;
use Modules\Payroll\Http\Controllers\DraftPayrollEstimateController;
use Modules\Payroll\Http\Controllers\PayrollController;
use Modules\Payroll\Http\Controllers\PayrollEmployerConfigurationReviewController;
use Modules\Payroll\Http\Controllers\PayrollParameterConfigurationReviewController;
use Modules\Payroll\Http\Controllers\ReviewedDraftPayrollEstimateController;
use Modules\Payroll\Http\Controllers\ReviewedPayrollDiscoveryController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/payroll')
    ->name('payroll.')
    ->group(function (): void {
        Route::get('/', [PayrollController::class, 'index'])->name('index');
        Route::get('/estimate-setup/parameters/{version}/review', [PayrollParameterConfigurationReviewController::class, 'show'])->whereNumber('version')->name('estimate-setup.parameters.review.show');
        Route::post('/estimate-setup/parameters/{version}/review', [PayrollParameterConfigurationReviewController::class, 'store'])->whereNumber('version')->name('estimate-setup.parameters.review.store');
        Route::post('/estimate-setup/parameters/{version}/review/decision', [PayrollParameterConfigurationReviewController::class, 'decide'])->whereNumber('version')->name('estimate-setup.parameters.review.decide');
        Route::get('/estimate-setup/employers/{version}/review', [PayrollEmployerConfigurationReviewController::class, 'show'])->whereNumber('version')->name('estimate-setup.employers.review.show');
        Route::post('/estimate-setup/employers/{version}/review', [PayrollEmployerConfigurationReviewController::class, 'store'])->whereNumber('version')->name('estimate-setup.employers.review.store');
        Route::post('/estimate-setup/employers/{version}/review/decision', [PayrollEmployerConfigurationReviewController::class, 'decide'])->whereNumber('version')->name('estimate-setup.employers.review.decide');
        Route::get('/estimate-setup', [DraftPayrollEstimateController::class, 'setup'])->name('estimate-setup.index');
        Route::post('/estimate-setup/employers', [DraftPayrollEstimateController::class, 'storeEmployer'])->name('estimate-setup.employers.store');
        Route::post('/estimate-setup/parameters', [DraftPayrollEstimateController::class, 'storeParameter'])->name('estimate-setup.parameters.store');
        Route::post('/estimate-setup/preview', [DraftPayrollEstimateController::class, 'preview'])->name('estimate-setup.preview');
        Route::get('/estimate-setup/{kind}/{version}/internal-use', [ReviewedDraftPayrollEstimateController::class, 'state'])->whereIn('kind', ['employers', 'parameters'])->whereNumber('version')->name('estimate-setup.internal-use.show');
        Route::post('/estimate-setup/{kind}/{version}/internal-use/activate', [ReviewedDraftPayrollEstimateController::class, 'activate'])->whereIn('kind', ['employers', 'parameters'])->whereNumber('version')->name('estimate-setup.internal-use.activate');
        Route::post('/estimate-setup/{kind}/{version}/internal-use/revoke', [ReviewedDraftPayrollEstimateController::class, 'revoke'])->whereIn('kind', ['employers', 'parameters'])->whereNumber('version')->name('estimate-setup.internal-use.revoke');
        Route::get('/reviewed-estimates/discovery', ReviewedPayrollDiscoveryController::class)->name('reviewed-estimates.discovery');
        Route::get('/reviewed-estimates/contracts/{contract}', [ReviewedDraftPayrollEstimateController::class, 'history'])->whereNumber('contract')->name('reviewed-estimates.index');
        Route::post('/reviewed-estimates/contracts/{contract}', [ReviewedDraftPayrollEstimateController::class, 'store'])->whereNumber('contract')->name('reviewed-estimates.store');
        Route::post('/components', [PayrollController::class, 'storeComponent'])->name('components.store');
        Route::post('/runs', [PayrollController::class, 'storeRun'])->name('runs.store');
        Route::post('/vouchers', [PayrollController::class, 'storeVoucher'])->name('vouchers.store');
        Route::post('/vouchers/{payslip}/decision', [PayrollController::class, 'decideVoucher'])->whereNumber('payslip')->name('vouchers.decide');
        Route::post('/vouchers/{payslip}/payment', [PayrollController::class, 'payVoucher'])->whereNumber('payslip')->name('vouchers.pay');
    });
