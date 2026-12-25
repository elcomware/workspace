<?php

use Modules\Portal\Services\Commerce\Lifecycle\EntitlementRestrictions;
use Modules\Portal\Services\Commerce\Lifecycle\EntitlementWindow;
use Modules\Portal\Services\Commerce\Lifecycle\GenerationAttemptPhase;
use Modules\Portal\Services\Commerce\Lifecycle\LocalEntitlementState;
use Modules\Portal\Services\Commerce\Lifecycle\OneUseGenerationRules;
use Modules\Portal\Services\Commerce\Lifecycle\OneUseRequestDisposition;

it('uses the original approved UTC anchor and an exclusive expiry, including across local daylight changes', function () {
    $anchor = new DateTimeImmutable('2026-10-24T12:00:00', new DateTimeZone('Europe/Paris'));
    $window = EntitlementWindow::fromApprovedDays($anchor, 2);
    $none = new EntitlementRestrictions;
    expect($window->startsAt->format(DATE_ATOM))->toBe('2026-10-24T10:00:00+00:00')
        ->and($window->expiresAt?->format(DATE_ATOM))->toBe('2026-10-26T10:00:00+00:00')
        ->and($window->localStateAt($anchor->modify('-1 second'), $none))->toBe(LocalEntitlementState::NotStarted)
        ->and($window->localStateAt($anchor, $none))->toBe(LocalEntitlementState::WindowOpen)
        ->and($window->localStateAt(new DateTimeImmutable('2026-10-26T09:59:59.999999Z'), $none))->toBe(LocalEntitlementState::WindowOpen)
        ->and($window->localStateAt(new DateTimeImmutable('2026-10-26T10:00:00Z'), $none))->toBe(LocalEntitlementState::Expired);
    foreach ([0, -1, '2', 2.0, true, null] as $invalid) {
        expect(fn () => EntitlementWindow::fromApprovedDays($anchor, $invalid))->toThrow(InvalidArgumentException::class);
    }
    $unbounded = new EntitlementWindow($anchor, null);
    expect($unbounded->localStateAt($anchor->modify('+20 years'), $none))->toBe(LocalEntitlementState::WindowOpen);
    expect(fn () => new EntitlementWindow($anchor, $anchor))->toThrow(InvalidArgumentException::class);
    expect(fn () => new EntitlementWindow($anchor, $anchor->modify('-1 day')))->toThrow(InvalidArgumentException::class);
});

it('resolves only the identified hold, preserves the original expiry and keeps revocation terminal', function () {
    $at = new DateTimeImmutable('2026-12-25T12:00:00Z');
    $window = EntitlementWindow::fromApprovedDays($at, 1);
    $none = new EntitlementRestrictions;
    expect(fn () => $none->withHold(' '))->toThrow(InvalidArgumentException::class);
    $one = $none->withHold('case-alpha');
    $both = $one->withHold('case-beta')->withHold('case-alpha');
    expect($both->activeHoldCount())->toBe(2)
        ->and($none->activeHoldCount())->toBe(0)
        ->and($window->localStateAt($at, $both))->toBe(LocalEntitlementState::Held);
    $remaining = $both->withoutHold('case-alpha')->withoutHold('case-absent');
    expect($remaining->activeHoldCount())->toBe(1)
        ->and($window->localStateAt($at, $remaining))->toBe(LocalEntitlementState::Held)
        ->and($window->localStateAt($at, $remaining->withoutHold('case-beta')))->toBe(LocalEntitlementState::WindowOpen)
        ->and($window->localStateAt($at->modify('+1 day'), $both))->toBe(LocalEntitlementState::Expired);
    $revoked = $both->revoke()->withoutHold('case-alpha')->withoutHold('case-beta');
    expect($window->localStateAt($at, $revoked))->toBe(LocalEntitlementState::Revoked)
        ->and($window->localStateAt($at->modify('+1 day'), $revoked))->toBe(LocalEntitlementState::Revoked);
});

it('treats reservation decisions as candidates, exact retries or review, never another unit', function () {
    expect(OneUseGenerationRules::decideRequest(null, false, false))->toBe(OneUseRequestDisposition::ReservationCandidate);
    foreach ([GenerationAttemptPhase::Reserved, GenerationAttemptPhase::Running, GenerationAttemptPhase::Completed] as $phase) {
        expect(OneUseGenerationRules::decideRequest($phase, true, true))->toBe(OneUseRequestDisposition::ReturnExisting)
            ->and(OneUseGenerationRules::decideRequest($phase, false, true))->toBe(OneUseRequestDisposition::Conflict)
            ->and(OneUseGenerationRules::decideRequest($phase, true, false))->toBe(OneUseRequestDisposition::Conflict);
    }
    expect(OneUseGenerationRules::decideRequest(GenerationAttemptPhase::Uncertain, true, true))->toBe(OneUseRequestDisposition::ReviewRequired)
        ->and(OneUseGenerationRules::decideRequest(GenerationAttemptPhase::ConfirmedNoOutput, true, true))->toBe(OneUseRequestDisposition::RetrySameCandidate)
        ->and(OneUseGenerationRules::decideRequest(GenerationAttemptPhase::ConfirmedNoOutput, false, true))->toBe(OneUseRequestDisposition::Conflict);
});

it('never permits an ordinary worker to revive uncertain, completed or no-output attempts', function () {
    expect(OneUseGenerationRules::workerTransitionAllowed(GenerationAttemptPhase::Reserved, GenerationAttemptPhase::Running))->toBeTrue()
        ->and(OneUseGenerationRules::workerTransitionAllowed(GenerationAttemptPhase::Running, GenerationAttemptPhase::Completed))->toBeTrue()
        ->and(OneUseGenerationRules::workerTransitionAllowed(GenerationAttemptPhase::Running, GenerationAttemptPhase::Uncertain))->toBeTrue()
        ->and(OneUseGenerationRules::workerTransitionAllowed(GenerationAttemptPhase::Running, GenerationAttemptPhase::ConfirmedNoOutput))->toBeTrue()
        ->and(OneUseGenerationRules::workerTransitionAllowed(GenerationAttemptPhase::Reserved, GenerationAttemptPhase::Completed))->toBeFalse();
    foreach ([GenerationAttemptPhase::Uncertain, GenerationAttemptPhase::Completed, GenerationAttemptPhase::ConfirmedNoOutput] as $terminal) {
        foreach (GenerationAttemptPhase::cases() as $next) {
            expect(OneUseGenerationRules::workerTransitionAllowed($terminal, $next))->toBeFalse();
        }
    }
});
