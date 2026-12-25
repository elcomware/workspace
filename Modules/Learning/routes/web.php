<?php

use Illuminate\Support\Facades\Route;
use Modules\Learning\Http\Controllers\AssessmentController;
use Modules\Learning\Http\Controllers\CompletionController;
use Modules\Learning\Http\Controllers\CurriculumController;
use Modules\Learning\Http\Controllers\OfferingController;

Route::middleware(['auth', 'verified', 'org.member'])->prefix('/work/{organization:slug}/learning')->name('learning.')->group(function (): void {
    Route::get('/', [CurriculumController::class, 'index'])->name('index');
    Route::get('/assessments', [AssessmentController::class, 'index'])->name('assessments.index');
    Route::get('/assessments/question-bank', [AssessmentController::class, 'bank'])->name('assessments.bank');
    Route::post('/assessments', [AssessmentController::class, 'save'])->name('assessments.save');
    Route::post('/assessments/{assessment}/publish', [AssessmentController::class, 'publish'])->whereNumber('assessment')->name('assessments.publish');
    Route::get('/marking', [AssessmentController::class, 'marking'])->name('marking.index');
    Route::get('/marking/{attempt}/evidence/{key}', [AssessmentController::class, 'downloadEvidence'])->whereNumber('attempt')->whereUlid('key')->name('marking.evidence');
    Route::post('/marking/{attempt}/mark', [AssessmentController::class, 'mark'])->whereNumber('attempt')->name('marking.mark');
    Route::post('/marking/{attempt}/correct', [AssessmentController::class, 'correct'])->whereNumber('attempt')->name('marking.correct');
    Route::post('/marking/{attempt}/release', [AssessmentController::class, 'release'])->whereNumber('attempt')->name('marking.release');
    Route::get('/offerings', [OfferingController::class, 'index'])->name('offerings.index');
    Route::get('/offerings/training-purchases', [OfferingController::class, 'trainingPurchases'])->name('offerings.training-purchases');
    Route::get('/offerings/{offering}/paid-seats', [OfferingController::class, 'paidSeats'])->whereNumber('offering')->name('offerings.paid-seats');
    Route::post('/offerings/{offering}/paid-seats/{seat}/decision', [OfferingController::class, 'decidePaidSeat'])->whereNumber(['offering', 'seat'])->name('offerings.paid-seats.decision');
    Route::post('/offerings/{offering}/paid-policy', [OfferingController::class, 'paidPolicy'])->whereNumber('offering')->name('offerings.paid-policy');
    Route::get('/offerings/facilitator-candidates', [OfferingController::class, 'facilitatorCandidates'])->name('offerings.facilitator-candidates');
    Route::post('/offerings/{offering}/completion-policy', [OfferingController::class, 'completionPolicy'])->whereNumber('offering')->name('offerings.completion-policy');
    Route::get('/records', [CompletionController::class, 'index'])->name('records.index');
    Route::get('/completions/{grant}/transcript', [CompletionController::class, 'transcript'])->whereNumber('grant')->name('completions.transcript');
    Route::get('/completions/{grant}', [CompletionController::class, 'show'])->whereNumber('grant')->name('completions.show');
    Route::post('/completions/{grant}/certificate/reissue', [CompletionController::class, 'reissueCertificate'])->whereNumber('grant')->name('completions.certificate.reissue');
    Route::post('/completions/{grant}/certificate/withdraw', [CompletionController::class, 'withdrawCertificate'])->whereNumber('grant')->name('completions.certificate.withdraw');
    Route::post('/completions/{grant}/certificate', [CompletionController::class, 'certificate'])->whereNumber('grant')->name('completions.certificate');
    Route::get('/completions/{grant}/certificate/{credential}', [CompletionController::class, 'downloadCertificate'])->whereNumber(['grant', 'credential'])->name('completions.certificate.download');
    Route::post('/completions/{grant}', [CompletionController::class, 'record'])->whereNumber('grant')->name('completions.record');
    Route::post('/offerings/{offering}/facilitator', [OfferingController::class, 'facilitator'])->whereNumber('offering')->name('offerings.facilitator');
    Route::post('/offerings', [OfferingController::class, 'store'])->name('offerings.store');
    Route::post('/offerings/{offering}/open', [OfferingController::class, 'open'])->whereNumber('offering')->name('offerings.open');
    Route::post('/offerings/{offering}/close', [OfferingController::class, 'close'])->whereNumber('offering')->name('offerings.close');
    Route::post('/offerings/registrations/{registration}/decision', [OfferingController::class, 'decide'])->whereNumber('registration')->name('offerings.decide');
    Route::post('/offerings/grants/{grant}/change', [OfferingController::class, 'changeGrant'])->whereNumber('grant')->name('offerings.change');
    Route::get('/curriculum', [CurriculumController::class, 'curriculum'])->name('curriculum');
    Route::post('/media/prepare', [CurriculumController::class, 'prepareMedia'])->name('media.prepare');
    Route::post('/nodes', [CurriculumController::class, 'store'])->name('nodes.store');
    Route::put('/nodes/{node}/translation', [CurriculumController::class, 'save'])->whereNumber('node')->name('nodes.save');
    Route::post('/nodes/{node}/review', [CurriculumController::class, 'review'])->whereNumber('node')->name('nodes.review');
    Route::post('/releases/{root}', [CurriculumController::class, 'release'])->whereNumber('root')->name('release');
});
