<?php

use Illuminate\Support\Facades\Route;
use Modules\Portal\Http\Controllers\ClientAccountController;
use Modules\Portal\Http\Controllers\ClientAssessmentController;
use Modules\Portal\Http\Controllers\ClientDocumentController;
use Modules\Portal\Http\Controllers\ClientInvitationRegisterController;
use Modules\Portal\Http\Controllers\ClientLearningController;
use Modules\Portal\Http\Controllers\CommerceCheckoutController;
use Modules\Portal\Http\Controllers\CommerceDownloadsController;
use Modules\Portal\Http\Controllers\CommerceGenerationsController;
use Modules\Portal\Http\Controllers\CommerceGuestCheckoutController;
use Modules\Portal\Http\Controllers\CommercePaymentController;
use Modules\Portal\Http\Controllers\LearningRegistrationController;
use Modules\Portal\Http\Controllers\PortalController;
use Modules\Portal\Http\Controllers\PortalInvitationController;

Route::middleware(['auth', 'verified', 'org.member'])->get('/work/{organization:slug}/access/client-accounts', [ClientAccountController::class, 'index'])->name('access.client-accounts.index');

Route::middleware(['auth', 'verified', 'org.member'])->post('/work/{organization:slug}/access/client-accounts/{client}/password-reset', [ClientAccountController::class, 'passwordReset'])->whereNumber('client')->middleware('throttle:5,1')->name('access.client-accounts.password-reset');

Route::middleware(['auth', 'verified', 'org.member'])->post('/work/{organization:slug}/access/client-accounts/{client}/projects/{grant}/revoke', [ClientAccountController::class, 'revokeProject'])->whereNumber(['client', 'grant'])->middleware('throttle:10,1')->name('access.client-accounts.projects.revoke');

Route::middleware(['auth', 'verified', 'org.member'])->post('/work/{organization:slug}/access/client-accounts/{client}/learning/{grant}', [ClientAccountController::class, 'changeLearning'])->whereNumber(['client', 'grant'])->middleware('throttle:10,1')->name('access.client-accounts.learning.change');

Route::middleware(['auth', 'verified', 'org.member'])->post('/work/{organization:slug}/access/client-accounts/{client}/purchases/{grant}', [ClientAccountController::class, 'changePurchase'])->whereNumber(['client', 'grant'])->middleware('throttle:10,1')->name('access.client-accounts.purchases.change');

Route::middleware(['auth', 'verified', 'org.member'])->get('/work/{organization:slug}/access/client-invitations', [ClientInvitationRegisterController::class, 'index'])->name('access.client-invitations.index');
Route::middleware(['auth', 'verified', 'org.member'])->get('/work/{organization:slug}/access/client-invitations/choices', [ClientInvitationRegisterController::class, 'choices'])->middleware('throttle:60,1')->name('access.client-invitations.choices');
Route::middleware(['auth', 'verified', 'org.member'])->post('/work/{organization:slug}/access/client-invitations', [ClientInvitationRegisterController::class, 'store'])->middleware('throttle:10,1')->name('access.client-invitations.store');
Route::middleware(['auth', 'verified', 'org.member'])->post('/work/{organization:slug}/access/client-invitations/{invitation}/revoke', [ClientInvitationRegisterController::class, 'revoke'])->whereNumber('invitation')->middleware('throttle:10,1')->name('access.client-invitations.revoke');

// Staff portal access management
Route::middleware(['auth', 'verified', 'org.member'])
    ->prefix('/work/{organization:slug}/portal')
    ->name('portal.staff.')
    ->group(function (): void {
        Route::get('/', [PortalController::class, 'index'])->name('index');
        Route::get('/branding/{project}', [PortalController::class, 'brandingSettings'])->whereNumber('project')->name('branding.settings');
        Route::put('/branding/{project}', [PortalController::class, 'updateBranding'])->whereNumber('project')->name('branding.update');
        Route::get('/preview/{project}/branding/{slot}', [PortalController::class, 'previewBrandImage'])->whereNumber('project')->whereIn('slot', ['logo', 'cover'])->name('branding.preview-image');
        Route::get('/preview/{project}', [PortalController::class, 'preview'])->whereNumber('project')->name('preview');
        Route::get('/grants/{portalAccess}/avatar/{version}', [PortalController::class, 'avatar'])->whereNumber('portalAccess')->name('avatar');
        Route::post('/grants/{portalAccess}', [PortalController::class, 'manage'])->name('manage');
        Route::post('/grants', [PortalInvitationController::class, 'disabledDirectGrant'])->name('grants.store');
        Route::post('/invitations', [PortalInvitationController::class, 'store'])->middleware('throttle:10,1')->name('invitations.store');
        Route::post('/invitations/{invitation}/revoke', [PortalInvitationController::class, 'revoke'])->whereNumber('invitation')->name('invitations.revoke');
        Route::post('/grants/{portalAccess}/revoke', [PortalController::class, 'revokeGrant'])->whereNumber('portalAccess')->name('grants.revoke');
    });

// Emailed tokens are captured without processing; the verified user sees a clean URL.
Route::get('/portal/invitations/{token}', [PortalInvitationController::class, 'link'])
    ->where('token', '[a-f0-9]{64}')->middleware('throttle:20,1')->name('portal.invitation.link');
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/portal/invitation', [PortalInvitationController::class, 'show'])->name('portal.invitation.show');
    Route::post('/portal/invitation', [PortalInvitationController::class, 'accept'])
        ->middleware('throttle:20,1')->name('portal.invitation.accept');
});

// Guest purchase identity is opt-in, not generic registration or purchase acceptance.
Route::prefix('/portal/commerce/guest/{offer}')->where(['offer' => '[a-zA-Z0-9-]{1,48}'])->name('portal.commerce.guest.')->group(function (): void {
    Route::get('/', [CommerceGuestCheckoutController::class, 'show'])->middleware('throttle:30,1,commerce-guest-show:')->block(10, 10)->name('show');
    Route::post('/request', [CommerceGuestCheckoutController::class, 'requestProof'])->middleware('throttle:10,1,commerce-guest-request:')->block(10, 10)->name('request');
    Route::post('/verify', [CommerceGuestCheckoutController::class, 'verify'])->middleware('throttle:20,1,commerce-guest-verify:')->block(10, 10)->name('verify');
    Route::post('/register', [CommerceGuestCheckoutController::class, 'register'])->middleware('throttle:10,1,commerce-guest-register:')->block(10, 10)->name('register');
});

// Discard provider browser-return query values before authentication can preserve an intended URL.
Route::get('/portal/commerce/return', [CommercePaymentController::class, 'returning'])->middleware('throttle:30,1,commerce-payment-return:')->name('portal.commerce.return');

// Verified signed-in commerce buyers are distinct from project grants and staff.
Route::middleware(['auth', 'verified'])->prefix('/portal/commerce')->name('portal.commerce.')->group(function (): void {
    Route::get('/review/{offer}', [CommerceCheckoutController::class, 'show'])->where('offer', '[a-zA-Z0-9-]{1,48}')->name('review');
    Route::post('/review', [CommerceCheckoutController::class, 'accept'])->middleware('throttle:10,1,commerce-review-accept:')->block(10, 10)->name('accept');
    Route::get('/orders', [CommerceCheckoutController::class, 'orders'])->name('orders');
    Route::get('/orders/{reference}/payment', [CommercePaymentController::class, 'show'])->where('reference', '[A-Za-z0-9_-]{1,80}')->middleware('throttle:30,1,commerce-payment-show:')->name('payment.show');
    Route::get('/orders/{reference}/payment/receipt', [CommercePaymentController::class, 'receipt'])->where('reference', '[A-Za-z0-9_-]{1,80}')->middleware('throttle:15,1,commerce-payment-receipt:')->name('payment.receipt');
    Route::post('/orders/{reference}/payment/start', [CommercePaymentController::class, 'start'])->where('reference', '[A-Za-z0-9_-]{1,80}')->middleware('throttle:5,1,commerce-payment-start:')->block(10, 10)->name('payment.start');
    Route::post('/orders/{reference}/payment/continue', [CommercePaymentController::class, 'continue'])->where('reference', '[A-Za-z0-9_-]{1,80}')->middleware('throttle:10,1,commerce-payment-continue:')->block(10, 10)->name('payment.continue');
    Route::post('/orders/{reference}/payment/refresh', [CommercePaymentController::class, 'refresh'])->where('reference', '[A-Za-z0-9_-]{1,80}')->middleware('throttle:5,1,commerce-payment-refresh:')->block(10, 10)->name('payment.refresh');
    Route::get('/downloads', [CommerceDownloadsController::class, 'index'])->name('downloads');
    Route::post('/downloads/{grantId}', [CommerceDownloadsController::class, 'download'])->whereNumber('grantId')
        ->middleware('throttle:4,1,commerce-download:')->name('downloads.download');
    Route::get('/generations', [CommerceGenerationsController::class, 'index'])->name('generations');
    Route::post('/generations/{grantId}', [CommerceGenerationsController::class, 'submit'])->whereNumber('grantId')
        ->middleware('throttle:5,1,commerce-generation:')->block(10, 10)->name('generations.submit');
    Route::post('/generations/{grantId}/result', [CommerceGenerationsController::class, 'result'])->whereNumber('grantId')
        ->middleware('throttle:4,1,commerce-generation-result:')->name('generations.result');
});

// Learning registration uses the same verified external account.
Route::middleware(['auth', 'verified'])->prefix('/portal/learning/register')->name('portal.learning.registration.')->group(function (): void {
    Route::get('/{key}', [LearningRegistrationController::class, 'show'])->where('key', '[0-9A-HJKMNP-TV-Z]{26}')->middleware('throttle:30,1')->name('show');
    Route::post('/{key}/quote', [LearningRegistrationController::class, 'quote'])->whereUlid('key')->middleware('throttle:10,1,learning-training-quote:')->block(10, 10)->name('quote');
    Route::post('/{key}/purchase', [LearningRegistrationController::class, 'purchase'])->whereUlid('key')->middleware('throttle:5,1,learning-training-purchase:')->block(10, 10)->name('purchase');
    Route::post('/{key}/reserve', [LearningRegistrationController::class, 'reserve'])->whereUlid('key')->middleware('throttle:5,1')->name('reserve');
    Route::post('/{key}/claim', [LearningRegistrationController::class, 'claim'])->whereUlid('key')->middleware('throttle:10,1')->name('claim');
    Route::post('/{key}', [LearningRegistrationController::class, 'store'])->where('key', '[0-9A-HJKMNP-TV-Z]{26}')->middleware('throttle:10,1')->name('store');
});

Route::get('/portal/documents', [ClientDocumentController::class, 'index'])->middleware(['auth', 'verified'])->name('portal.documents');

Route::middleware(['auth', 'verified'])->prefix('/portal/learning')->name('portal.learning.')->group(function (): void {
    Route::get('/', [ClientLearningController::class, 'index'])->name('index');
    Route::get('/calendar', [ClientLearningController::class, 'calendar'])->name('calendar');
    Route::get('/results', [ClientLearningController::class, 'results'])->name('results');
    Route::get('/{grant}/sessions/{session}', [ClientLearningController::class, 'session'])->whereNumber(['grant', 'session'])->name('session');
    Route::get('/{grant}/sessions/{session}/ics', [ClientLearningController::class, 'ics'])->whereNumber(['grant', 'session'])->middleware('throttle:20,1')->name('session.ics');
    Route::get('/records/{record}/certificate/{credential}', [ClientLearningController::class, 'certificate'])->whereNumber(['record', 'credential'])->name('record.certificate');
    Route::get('/records/{record}', [ClientLearningController::class, 'record'])->whereNumber('record')->name('record');
    Route::get('/{grant}/transcript', [ClientLearningController::class, 'transcript'])->whereNumber('grant')->name('transcript');
    Route::get('/{grant}/cover', [ClientLearningController::class, 'cover'])->whereNumber('grant')->name('cover');
    Route::get('/{grant}', [ClientLearningController::class, 'show'])->whereNumber('grant')->name('course');
    Route::get('/{grant}/assessments/{version}', [ClientAssessmentController::class, 'show'])->whereNumber(['grant', 'version'])->name('assessment');
    Route::post('/{grant}/assessments/{version}/start', [ClientAssessmentController::class, 'start'])->whereNumber(['grant', 'version'])->middleware('throttle:10,1')->name('assessment.start');
    Route::put('/{grant}/assessments/{version}/attempts/{attempt}/draft', [ClientAssessmentController::class, 'draft'])->whereNumber(['grant', 'version', 'attempt'])->middleware('throttle:30,1')->name('assessment.draft');
    Route::post('/{grant}/assessments/{version}/attempts/{attempt}/evidence', [ClientAssessmentController::class, 'evidence'])->whereNumber(['grant', 'version', 'attempt'])->middleware('throttle:15,1')->name('assessment.evidence');
    Route::get('/{grant}/assessments/{version}/attempts/{attempt}/evidence/{key}', [ClientAssessmentController::class, 'downloadEvidence'])->whereNumber(['grant', 'version', 'attempt'])->whereUlid('key')->name('assessment.evidence.download');
    Route::post('/{grant}/assessments/{version}/attempts/{attempt}/submit', [ClientAssessmentController::class, 'submit'])->whereNumber(['grant', 'version', 'attempt'])->middleware('throttle:15,1')->name('assessment.submit');

    Route::post('/{grant}/lessons/{node}/complete', [ClientLearningController::class, 'complete'])->whereNumber(['grant', 'node'])->middleware('throttle:30,1')->name('complete');
    Route::patch('/{grant}/lessons/{node}/note', [ClientLearningController::class, 'saveNote'])->whereNumber(['grant', 'node'])->middleware('throttle:60,1')->name('note.save');
    Route::get('/{grant}/lessons/{node}/resources/{resource}/captions/{track}', [ClientLearningController::class, 'captions'])->whereNumber(['grant', 'node', 'resource', 'track'])->middleware('throttle:120,1')->name('resource.captions');
    Route::get('/{grant}/lessons/{node}/resources/{resource}/play', [ClientLearningController::class, 'playback'])->whereNumber(['grant', 'node', 'resource'])->middleware('throttle:120,1')->name('resource.play');
    Route::get('/{grant}/lessons/{node}/resources/{resource}', [ClientLearningController::class, 'download'])->whereNumber(['grant', 'node', 'resource'])->middleware('throttle:30,1')->name('resource');
});

// External client portal (requires active PortalAccess grant, NOT org membership)
Route::middleware(['auth', 'verified'])
    ->prefix('/portal/{organization:slug}/projects/{project}')
    ->whereNumber('project')
    ->name('portal.client.')
    ->group(function (): void {
        Route::get('/', [PortalController::class, 'showProject'])->name('show');
        Route::get('/branding/{slot}', [PortalController::class, 'clientBrandImage'])->whereIn('slot', ['logo', 'cover'])->name('branding.image');
        Route::post('/updates/{kind}/{id}', [PortalController::class, 'decideUpdate'])->whereIn('kind', ['gate', 'change'])->whereNumber('id')->name('updates');
        Route::get('/versions/{id}/asset', [PortalController::class, 'asset'])->whereNumber('id')->name('asset');
        Route::post('/versions/{deliverableVersion}/decide', [PortalController::class, 'decide'])->whereNumber('deliverableVersion')->name('decide');
        Route::post('/versions/{deliverableVersion}/comments', [PortalController::class, 'storeComment'])->whereNumber('deliverableVersion')->name('comments.store');
        Route::get('/tickets/{ticket}/reply-history', [PortalController::class, 'ticketReplyHistory'])->whereNumber('ticket')->name('tickets.replies.history');
        Route::get('/tickets/{ticket}/assets/{asset}', [PortalController::class, 'ticketAsset'])->whereNumber(['ticket', 'asset'])->name('tickets.assets');
        Route::post('/tickets', [PortalController::class, 'storeClientTicket'])->name('tickets.store');
        Route::post('/tickets/{ticket}/replies', [PortalController::class, 'storeTicketReply'])->whereNumber('ticket')->name('tickets.replies.store');
        Route::post('/messages', [PortalController::class, 'storeClientMessage'])->name('messages.store');
    });
