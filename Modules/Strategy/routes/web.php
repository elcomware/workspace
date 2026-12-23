<?php

use Illuminate\Support\Facades\Route;
use Modules\Strategy\Http\Controllers\B4wAttainmentPolicyController;
use Modules\Strategy\Http\Controllers\B4wCompanyIssueController;
use Modules\Strategy\Http\Controllers\B4wCompanyRulesController;
use Modules\Strategy\Http\Controllers\B4wCompanyScorecardController;
use Modules\Strategy\Http\Controllers\ContributionController;
use Modules\Strategy\Http\Controllers\IndicatorSourceController;
use Modules\Strategy\Http\Controllers\InitiativeController;
use Modules\Strategy\Http\Controllers\KpiController;
use Modules\Strategy\Http\Controllers\ObjectiveController;
use Modules\Strategy\Http\Controllers\PerspectiveController;
use Modules\Strategy\Http\Controllers\ReviewController;
use Modules\Strategy\Http\Controllers\StrategyController;

Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/strategy')
    ->name('strategy.')
    ->group(function (): void {
        Route::get('/', [StrategyController::class, 'index'])->name('index');
        Route::get('/b4w/company/{plan}', B4wCompanyScorecardController::class)->where('plan', '[1-9][0-9]{0,17}')->name('b4w.company.show');
        Route::get('/b4w/company/{plan}/rules', [B4wCompanyRulesController::class, 'show'])->where('plan', '[1-9][0-9]{0,17}')->name('b4w.company.rules');
        Route::get('/b4w/company/{plan}/rules/indicators', [B4wCompanyRulesController::class, 'indicators'])->where('plan', '[1-9][0-9]{0,17}')->middleware('throttle:60,1,b4w-rules-picker')->name('b4w.company.rules.indicators');
        Route::post('/b4w/company/{plan}/rules', [B4wCompanyRulesController::class, 'store'])->where('plan', '[1-9][0-9]{0,17}')->middleware('throttle:10,1,b4w-rules-write')->name('b4w.company.rules.store');
        Route::post('/b4w/company/{plan}/attainment-policy', B4wAttainmentPolicyController::class)->where('plan', '[1-9][0-9]{0,17}')->middleware('throttle:10,1')->name('b4w.company.attainment-policy');
        Route::post('/b4w/company/{plan}/review', [B4wCompanyIssueController::class, 'review'])->where('plan', '[1-9][0-9]{0,17}')->middleware('throttle:10,1')->name('b4w.company.review');
        Route::post('/b4w/company/{plan}/publications', [B4wCompanyIssueController::class, 'store'])->where('plan', '[1-9][0-9]{0,17}')->middleware('throttle:10,1')->name('b4w.company.issue');
        Route::get('/contributions', [ContributionController::class, 'index'])->name('contributions.index');
        Route::get('/contributions/choices', [ContributionController::class, 'choices'])->name('contributions.choices');
        Route::post('/contributions', [ContributionController::class, 'store'])->name('contributions.store');
        Route::post('/contributions/{contribution}/revise', [ContributionController::class, 'revise'])->whereNumber('contribution')->name('contributions.revise');
        Route::post('/contributions/{contribution}/submit', [ContributionController::class, 'submit'])->whereNumber('contribution')->name('contributions.submit');
        Route::post('/contributions/{contribution}/decide', [ContributionController::class, 'decide'])->whereNumber('contribution')->name('contributions.decide');
        Route::post('/contributions/{contribution}/checkins', [ContributionController::class, 'checkin'])->whereNumber('contribution')->name('contributions.checkins.store');
        Route::post('/contribution-checkins/{entry}/decide', [ContributionController::class, 'decideCheckin'])->whereNumber('entry')->name('contributions.checkins.decide');
        Route::post('/plans', [StrategyController::class, 'storePlan'])->name('plans.store');
        Route::put('/plans/{plan}', [StrategyController::class, 'updatePlan'])->whereNumber('plan')->name('plans.update');

        // Balanced Scorecard perspectives
        Route::post('/plans/{plan}/perspectives', [PerspectiveController::class, 'store'])->whereNumber('plan')->name('perspectives.store');
        Route::put('/perspectives/{perspective}', [PerspectiveController::class, 'update'])->whereNumber('perspective')->name('perspectives.update');

        // OKRs: objectives, key results, check-ins, cause-effect map links
        Route::post('/okrs', [ObjectiveController::class, 'store'])->name('okrs.store');
        Route::put('/okrs/{objective}', [ObjectiveController::class, 'update'])->whereNumber('objective')->name('okrs.update');
        Route::post('/okrs/{objective}/key-results', [ObjectiveController::class, 'storeKeyResult'])->whereNumber('objective')->name('krs.store');
        Route::put('/key-results/{keyResult}', [ObjectiveController::class, 'updateKeyResult'])->whereNumber('keyResult')->name('krs.update');
        Route::post('/key-results/{keyResult}/checkins', [ObjectiveController::class, 'storeCheckin'])->whereNumber('keyResult')->name('krs.checkins.store');
        Route::post('/plans/{plan}/links', [ObjectiveController::class, 'storeLink'])->whereNumber('plan')->name('links.store');
        Route::delete('/links/{link}', [ObjectiveController::class, 'destroyLink'])->whereNumber('link')->name('links.destroy');

        // KPI library, readings & CSV import
        Route::post('/kpis', [KpiController::class, 'store'])->name('kpis.store');
        Route::put('/kpis/{kpi}', [KpiController::class, 'update'])->whereNumber('kpi')->name('kpis.update');
        Route::get('/kpis/{kpi}/source-choices', [IndicatorSourceController::class, 'choices'])->whereNumber('kpi')->name('kpis.sources.choices');
        Route::post('/kpis/{kpi}/source-periods', [IndicatorSourceController::class, 'store'])->whereNumber('kpi')->name('kpis.sources.store');
        Route::post('/kpis/{kpi}/readings', [KpiController::class, 'storeReading'])->whereNumber('kpi')->name('kpis.readings.store');
        Route::post('/kpis/import', [KpiController::class, 'importCsv'])->name('kpis.import');

        // Strategic initiatives portfolio (linked to Delivery via contract)
        Route::post('/initiatives', [InitiativeController::class, 'store'])->name('initiatives.store');
        Route::put('/initiatives/{initiative}', [InitiativeController::class, 'update'])->whereNumber('initiative')->name('initiatives.update');
        Route::delete('/initiatives/{initiative}', [InitiativeController::class, 'destroy'])->whereNumber('initiative')->name('initiatives.destroy');

        // Quarterly strategy reviews & Document Studio export
        Route::post('/reviews', [ReviewController::class, 'store'])->name('reviews.store');
        Route::put('/reviews/{review}', [ReviewController::class, 'update'])->whereNumber('review')->name('reviews.update');
        Route::post('/reviews/{review}/export', [ReviewController::class, 'export'])->whereNumber('review')->name('reviews.export');

        // Legacy planning-desk routes (kept intact for existing consumers & tests)
        Route::post('/plans/{plan}/goals', [StrategyController::class, 'storeGoal'])->whereNumber('plan')->name('goals.store');
        Route::put('/plans/{plan}/goals/{goal}', [StrategyController::class, 'updateGoal'])->whereNumber('plan')->name('goals.update');
        Route::post('/plans/{plan}/stakes', [StrategyController::class, 'storeStake'])->whereNumber('plan')->name('stakes.store');
        Route::put('/plans/{plan}/stakes/{stake}', [StrategyController::class, 'updateStake'])->whereNumber('plan')->name('stakes.update');
        Route::post('/plans/{plan}/positions', [StrategyController::class, 'storePosition'])->whereNumber('plan')->name('positions.store');
        Route::post('/plans/{plan}/checks', [StrategyController::class, 'storeCheck'])->whereNumber('plan')->name('checks.store');
        Route::post('/stakes/{stake}/readings', [StrategyController::class, 'storeReading'])->name('stakes.readings.store');
        Route::post('/objectives', [StrategyController::class, 'storeObjective'])->name('objectives.store');
        Route::post('/measurements', [StrategyController::class, 'storeMeasurement'])->name('measurements.store');
        Route::post('/stakeholders', [StrategyController::class, 'storeStakeholder'])->name('stakeholders.store');
        Route::put('/stakeholders/{stakeholder}', [StrategyController::class, 'updateStakeholder'])->whereNumber('stakeholder')->name('stakeholders.update');
    });
