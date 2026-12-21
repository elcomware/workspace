<?php

use Illuminate\Support\Facades\Route;
use Modules\Payroll\Http\Controllers\PayrollController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/payroll')
    ->name('payroll.')
    ->group(function (): void {
        Route::get('/', [PayrollController::class, 'index'])->name('index');
        Route::post('/components', [PayrollController::class, 'storeComponent'])->name('components.store');
        Route::post('/runs', [PayrollController::class, 'storeRun'])->name('runs.store');
        Route::post('/vouchers', [PayrollController::class, 'storeVoucher'])->name('vouchers.store');
        Route::post('/vouchers/{payslip}/decision', [PayrollController::class, 'decideVoucher'])->whereNumber('payslip')->name('vouchers.decide');
        Route::post('/vouchers/{payslip}/payment', [PayrollController::class, 'payVoucher'])->whereNumber('payslip')->name('vouchers.pay');
    });
