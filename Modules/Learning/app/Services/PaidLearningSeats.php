<?php

namespace Modules\Learning\Services;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Commerce\VerifiedEmailFingerprint;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Finance\TrainingPaymentEvidence;
use App\Contracts\Finance\VerifiedOrderSettlementSnapshot;
use App\Contracts\Learning\TrainingPaymentAcceptance;
use App\Contracts\Learning\TrainingSeatReservations;
use App\Contracts\Learning\VerifiedTrainingCheckoutConsents;
use App\Contracts\Learning\VerifiedTrainingSeatHold;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Models\LearningRegistration;

final readonly class PaidLearningSeats implements TrainingPaymentAcceptance, TrainingSeatReservations
{
    public function __construct(private AcceptedOrders $orders, private BuyerOrderAccess $buyers, private OrderSettlementAuthority $settlements, private OrderAccessHolds $holds, private AuditTrail $audit, private CurriculumAuthority $authority, private VerifiedTrainingCheckoutConsents $consents, private TrainingPaymentEvidence $trainingPayments, private LearningRegistrationNotifier $notifications) {}

    /** @return array{reference:string,token:?string,expiresAt:?string,state:string}|null */
    public function reserve(User $buyer, string $offeringKey, int $orderId, #[\SensitiveParameter] string $participantEmail): ?array
    {
        $fingerprint = VerifiedEmailFingerprint::for($participantEmail);
        $found = LearningOffering::query()->where('public_key', $offeringKey)->first();
        if ($fingerprint === null || $found === null || $orderId < 1 || ! $buyer->hasVerifiedEmail()) {
            return null;
        }

        return DB::transaction(function () use ($buyer, $found, $orderId, $fingerprint): ?array {
            $org = Organization::query()->whereKey($found->organization_id)->lockForUpdate()->firstOrFail();
            $order = $this->orders->find($org->id, $orderId);
            $proof = $this->buyers->lockForCheckout($buyer, $org->id, $orderId);
            $offering = LearningOffering::query()->where('organization_id', $org->id)->whereKey($found->id)->lockForUpdate()->firstOrFail();
            $policy = DB::table('learning_paid_policies')->where('organization_id', $org->id)->where('offering_id', $offering->id)->first();
            if ($order === null || $proof === null || $proof->buyerUserId !== $buyer->id || $proof->organizationId !== $org->id || $proof->orderId !== $orderId || $proof->lineId !== $order->lineId || $proof->accountId !== $order->accountId || $policy === null || ! $this->matches($order, $policy) || $offering->state !== 'open' || ($offering->ends_at !== null && $offering->ends_at <= now())) {
                return null;
            }
            if ($order->origin === 'training' && (! $this->trainingMatches($org, $buyer, $order, $offering, $policy, $fingerprint)
                || ! DB::table('learning_paid_seats')->where('organization_id', $org->id)->where('order_id', $orderId)->exists())) {
                return null;
            }

            return $this->hold($org, $buyer, $order, $offering, $policy, $fingerprint, $order->origin === 'fixed_request');
        });
    }

    public function reserveAccepted(Organization $organization, User $buyer, int $orderId, bool $initial = false): ?VerifiedTrainingSeatHold
    {
        if (DB::transactionLevel() < 1 || Auth::guard('web')->id() !== $buyer->id) {
            return null;
        }
        $org = Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
        $proof = $this->consents->consumed($org, $buyer, $orderId);
        $order = $this->orders->find($org->id, $orderId);
        if ($proof === null || $order === null || $order->origin !== 'training' || $order->organizationId !== $org->id) {
            return null;
        }
        $offering = LearningOffering::query()->where('organization_id', $org->id)->whereKey($proof->offeringId)->lockForUpdate()->first();
        $policy = $offering === null ? null : DB::table('learning_paid_policies')->where('organization_id', $org->id)->where('offering_id', $offering->id)->first();
        if ($offering === null || $policy === null || (int) $policy->id !== $proof->paidPolicyId || ! $this->matches($order, $policy)) {
            return null;
        }
        $prior = DB::table('learning_paid_seats')->where('organization_id', $org->id)->where('order_id', $orderId)->exists();
        if (! $prior && (! $initial || $offering->state !== 'open' || ($offering->ends_at !== null && $offering->ends_at <= now())
            || (hash_equals($proof->buyerFingerprint, $proof->participantFingerprint) && LearningRegistration::query()->where('organization_id', $org->id)->where('offering_id', $offering->id)->where('user_id', $buyer->id)->exists()))) {
            return null;
        }
        $held = $this->hold($org, $buyer, $order, $offering, $policy, $proof->participantFingerprint, false);

        return $held === null ? null : new VerifiedTrainingSeatHold($held['reference'], $held['state'], $held['token'], $held['expiresAt']);
    }

    private function trainingMatches(Organization $org, User $buyer, AcceptedOrderSnapshot $order, LearningOffering $offering, \stdClass $policy, string $participant): bool
    {
        $proof = $this->consents->consumed($org, $buyer, $order->orderId);

        return $proof !== null && $proof->offeringId === $offering->id && $proof->paidPolicyId === (int) $policy->id && hash_equals($proof->participantFingerprint, $participant);
    }

    /** @return array{reference:string,token:?string,expiresAt:?string,state:string}|null */
    private function hold(Organization $org, User $buyer, AcceptedOrderSnapshot $order, LearningOffering $offering, \stdClass $policy, string $fingerprint, bool $allowWaitlist): ?array
    {
        $existing = DB::table('learning_paid_seats')->where('organization_id', $org->id)->where('order_id', $order->orderId)->lockForUpdate()->first();
        $token = bin2hex(random_bytes(32));
        $digest = hash('sha256', $token);
        if ($existing !== null) {
            if ($existing->offering_id !== $offering->id || $existing->buyer_user_id !== $buyer->id || ! hash_equals($existing->participant_fingerprint, $fingerprint)) {
                return null;
            }
            $state = $existing->state === 'held' && (Carbon::parse($existing->expires_at) <= now() || $offering->state !== 'open' || ($offering->ends_at !== null && $offering->ends_at <= now())) ? 'expired' : $existing->state;
            if (! in_array($state, ['held', 'paid'], true)) {
                return ['reference' => $existing->reference, 'token' => null, 'expiresAt' => null, 'state' => $state];
            }
            DB::table('learning_paid_seats')->where('id', $existing->id)->update(['claim_digest' => $digest, 'updated_at' => now()]);

            return ['reference' => $existing->reference, 'token' => $token, 'expiresAt' => $state === 'held' ? Carbon::parse($existing->expires_at)->toIso8601String() : null, 'state' => $state];
        }
        // Do not create a fresh hold for an order already fully settled; a
        // reviewed late purchase needs explicit allocation or refund.
        if ($this->settlements->lock($org->id, $order->orderId) !== null) {
            return null;
        }
        $available = $this->space($offering);
        if (! $allowWaitlist && (! $available || DB::table('learning_paid_seats')->where('organization_id', $org->id)->where('offering_id', $offering->id)->where('participant_fingerprint', $fingerprint)->where(fn ($q) => $q->whereIn('state', ['claimed', 'paid'])->orWhere(fn ($held) => $held->where('state', 'held')->where('expires_at', '>', now())))->exists())) {
            return null;
        }
        $expires = $available ? now()->addMinutes((int) $policy->hold_minutes) : now();
        if ($offering->ends_at !== null && $offering->ends_at < $expires) {
            $expires = $offering->ends_at;
        }
        $reference = (string) Str::ulid();
        $id = DB::table('learning_paid_seats')->insertGetId(['organization_id' => $org->id, 'offering_id' => $offering->id, 'policy_id' => $policy->id, 'order_id' => $order->orderId, 'line_id' => $order->lineId, 'account_id' => $order->accountId, 'buyer_user_id' => $buyer->id, 'participant_fingerprint' => $fingerprint, 'reference' => $reference, 'claim_digest' => $digest, 'state' => $available ? 'held' : 'waitlisted', 'expires_at' => $expires, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit->record($org, null, $available ? 'learning.paid_seat_held' : 'learning.paid_seat_waitlisted', 'learning_paid_seat', $id, ['offering_id' => $offering->id, 'order_id' => $order->orderId]);

        return ['reference' => $reference, 'token' => $available ? $token : null, 'expiresAt' => $available ? $expires->toIso8601String() : null, 'state' => $available ? 'held' : 'waitlisted'];

    }

    /** Convert a funded native hold without granting any learner merely for being the payer. */
    public function settle(int $organizationId, int $orderId): ?string
    {
        return DB::transaction(function () use ($organizationId, $orderId): ?string {
            $org = Organization::query()->whereKey($organizationId)->lockForUpdate()->first();
            $payment = $org === null ? null : $this->trainingPayments->lock($organizationId, $orderId);
            $order = $payment === null ? null : $this->orders->find($organizationId, $orderId);
            if ($org === null || $payment === null || $order === null || $order->origin !== 'training' || ! $this->settled($order, $payment->settlement)) {
                return null;
            }
            $seat = DB::table('learning_paid_seats')->where('organization_id', $org->id)->where('order_id', $orderId)->lockForUpdate()->first();
            if ($seat === null || (int) $seat->line_id !== $order->lineId || (int) $seat->account_id !== $order->accountId) {
                return null;
            }
            $settlement = $payment->settlement;
            if (in_array($seat->state, ['paid', 'claimed'], true)) {
                return $seat->settlement_digest === $settlement->evidenceDigest && (int) $seat->settlement_revision === $settlement->revision ? $seat->state : null;
            }
            if ($seat->state === 'review_required' && $seat->settlement_digest === $settlement->evidenceDigest) {
                return 'review_required';
            }
            $offering = LearningOffering::query()->where('organization_id', $org->id)->whereKey($seat->offering_id)->lockForUpdate()->first();
            $policy = $offering === null ? null : DB::table('learning_paid_policies')->where('organization_id', $org->id)->where('id', $seat->policy_id)->where('offering_id', $offering->id)->first();
            $buyer = User::query()->whereKey($seat->buyer_user_id)->first();
            $consumed = $buyer === null ? null : $this->consents->consumed($org, $buyer, $orderId);
            $verifiedAt = Carbon::parse($settlement->verifiedFullAt);
            $expires = Carbon::parse($seat->expires_at)->utc();
            if ($seat->state !== 'held' || $offering === null || $policy === null || ! $this->matches($order, $policy) || $consumed === null
                || $consumed->offeringId !== $offering->id || $consumed->paidPolicyId !== (int) $policy->id || ! hash_equals($consumed->participantFingerprint, $seat->participant_fingerprint)
                || ! hash_equals($payment->consentDigest, $consumed->digest)
                || ! hash_equals($payment->seatDigest, CurrentTrainingCheckoutSeat::digest($consumed, $order, $seat->reference, $expires->toIso8601String()))
                || $verifiedAt->lt(Carbon::parse($seat->created_at)) || $verifiedAt->gte($expires) || $verifiedAt->isFuture()
                || $offering->state !== 'open' || ($offering->ends_at !== null && $offering->ends_at <= now()) || ! $this->space($offering, (int) $seat->id)) {
                return $this->review($org, $seat->id, $settlement)['state'];
            }
            DB::table('learning_paid_seats')->where('organization_id', $org->id)->where('id', $seat->id)->update([
                'state' => 'paid', 'settlement_digest' => $settlement->evidenceDigest, 'settlement_revision' => $settlement->revision, 'updated_at' => now(),
            ]);
            $this->audit->record($org, null, 'learning.paid_seat_funded', 'learning_paid_seat', $seat->id, ['order_id' => $orderId]);
            // Only explicit self-purchase consent permits immediate access. For a different
            // participant, retain the funded seat until that verified identity claims it.
            if (hash_equals($consumed->buyerFingerprint, $consumed->participantFingerprint)) {
                return $this->grant($org, $buyer, (int) $seat->id, $offering, $policy, $order, $settlement, $verifiedAt)['state'];
            }

            return 'paid';
        });
    }

    /** @return array{state:string,grantId:?int}|null */
    public function claim(User $participant, string $reference, #[\SensitiveParameter] string $token): ?array
    {
        if (! Str::isUlid($reference) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1 || ! $participant->hasVerifiedEmail()) {
            return null;
        }
        $found = DB::table('learning_paid_seats')->where('reference', $reference)->first();
        if ($found === null) {
            return null;
        }

        return DB::transaction(function () use ($participant, $found, $token): ?array {
            $org = Organization::query()->whereKey($found->organization_id)->lockForUpdate()->firstOrFail();
            $current = User::query()->whereKey($participant->id)->whereNotNull('email_verified_at')->lockForUpdate()->first();
            $seat = DB::table('learning_paid_seats')->where('organization_id', $org->id)->where('id', $found->id)->lockForUpdate()->first();
            $fingerprint = $current === null ? null : VerifiedEmailFingerprint::for($current->email);
            if ($seat === null || $fingerprint === null || ! hash_equals($seat->participant_fingerprint, $fingerprint) || ! hash_equals($seat->claim_digest, hash('sha256', $token))) {
                return null;
            }
            if ($seat->state === 'claimed') {
                return $seat->participant_user_id === $participant->id ? ['state' => 'claimed', 'grantId' => (int) $seat->grant_id] : null;
            }
            if (in_array($seat->state, ['review_required', 'waitlisted', 'finance_review'], true)) {
                return ['state' => $seat->state, 'grantId' => null];
            }
            $offering = LearningOffering::query()->where('organization_id', $org->id)->whereKey($seat->offering_id)->lockForUpdate()->firstOrFail();
            $policy = DB::table('learning_paid_policies')->where('organization_id', $org->id)->where('id', $seat->policy_id)->where('offering_id', $offering->id)->first();
            $order = $this->orders->find($org->id, $seat->order_id);
            $buyer = User::query()->whereKey($seat->buyer_user_id)->first();
            $proof = $buyer === null ? null : $this->buyers->lockForCheckout($buyer, $org->id, $seat->order_id);
            if ($policy === null || $order === null || ! $this->matches($order, $policy) || $order->lineId !== $seat->line_id || $order->accountId !== $seat->account_id || $proof === null || $proof->organizationId !== $org->id || $proof->orderId !== $seat->order_id || $proof->buyerUserId !== $seat->buyer_user_id || $proof->lineId !== $seat->line_id || $proof->accountId !== $seat->account_id) {
                return null;
            }
            if ($order->origin === 'training' && ! $this->trainingMatches($org, $buyer, $order, $offering, $policy, $seat->participant_fingerprint)) {
                return null;
            }
            $settlement = $this->settlements->lock($org->id, $order->orderId);
            $restriction = $this->holds->lock($org->id, $order->orderId);
            $expired = $seat->state !== 'paid' && Carbon::parse($seat->expires_at) <= now();
            if ($settlement === null || $restriction === null || $restriction->lineId !== $order->lineId || $restriction->activeCount !== 0 || ! $this->settled($order, $settlement)) {
                return ['state' => $expired ? 'expired' : 'awaiting_payment', 'grantId' => null];
            }
            if ($order->origin === 'training' && ($seat->state !== 'paid' || $seat->settlement_digest !== $settlement->evidenceDigest || (int) $seat->settlement_revision !== $settlement->revision)) {
                return ['state' => 'awaiting_payment', 'grantId' => null];
            }
            $verifiedAt = Carbon::parse($settlement->verifiedFullAt);
            if ($expired || $verifiedAt < Carbon::parse($seat->created_at) || $verifiedAt > now() || $offering->state !== 'open' || ! $this->space($offering, (int) $seat->id)) {
                return $this->review($org, $seat->id, $settlement);
            }

            return $this->grant($org, $participant, (int) $seat->id, $offering, $policy, $order, $settlement, $verifiedAt);
        });
    }

    /** @return array{state:string,grantId:?int} */
    private function grant(Organization $org, User $participant, int $seatId, LearningOffering $offering, \stdClass $policy, AcceptedOrderSnapshot $order, VerifiedOrderSettlementSnapshot $settlement, Carbon $verifiedAt): array
    {
        if (LearningRegistration::query()->where('organization_id', $org->id)->where('offering_id', $offering->id)->where('user_id', $participant->id)->exists()) {
            return $this->review($org, $seatId, $settlement);
        }
        $starts = $offering->starts_at !== null && $offering->starts_at > $verifiedAt ? $offering->starts_at : $verifiedAt;
        $ends = $offering->ends_at;
        if ($policy->access_days !== null) {
            $durationEnd = $starts->copy()->addDays((int) $policy->access_days);
            $ends = $ends === null || $durationEnd < $ends ? $durationEnd : $ends;
        }
        if ($ends !== null && ($ends <= now() || $ends <= $starts)) {
            return $this->review($org, $seatId, $settlement);
        }
        $registration = LearningRegistration::query()->create(['organization_id' => $org->id, 'offering_id' => $offering->id, 'user_id' => $participant->id, 'state' => 'approved', 'decided_at' => now()]);
        $grant = LearningGrant::query()->create(['organization_id' => $org->id, 'offering_id' => $offering->id, 'release_id' => $offering->release_id, 'registration_id' => $registration->id, 'user_id' => $participant->id, 'state' => 'active', 'starts_at' => $starts, 'ends_at' => $ends]);
        DB::table('learning_paid_seats')->where('id', $seatId)->update(['state' => 'claimed', 'participant_user_id' => $participant->id, 'grant_id' => $grant->id, 'settlement_digest' => $settlement->evidenceDigest, 'settlement_revision' => $settlement->revision, 'updated_at' => now()]);
        $this->audit->record($org, null, 'learning.paid_seat_claimed', 'learning_paid_seat', $seatId, ['grant_id' => $grant->id, 'order_id' => $order->orderId]);

        $this->notifications->notify($registration);

        return ['state' => 'claimed', 'grantId' => $grant->id];
    }

    /** @return array{state:string,grantId:null} */
    private function review(Organization $org, int $seatId, VerifiedOrderSettlementSnapshot $settlement): array
    {
        DB::table('learning_paid_seats')->where('organization_id', $org->id)->where('id', $seatId)->update(['state' => 'review_required', 'settlement_digest' => $settlement->evidenceDigest, 'settlement_revision' => $settlement->revision, 'updated_at' => now()]);
        $this->audit->record($org, null, 'learning.paid_seat_review_required', 'learning_paid_seat', $seatId, []);

        return ['state' => 'review_required', 'grantId' => null];
    }

    public function decide(Organization $organization, Membership $actor, int $seatId, int $revision, string $decision, string $reason): void
    {
        DB::transaction(function () use ($organization, $actor, $seatId, $revision, $decision, $reason): void {
            $actor = $this->authority->lock($organization, $actor);
            $seat = DB::table('learning_paid_seats')->where('organization_id', $organization->id)->where('id', $seatId)->lockForUpdate()->first();
            $actorFingerprint = VerifiedEmailFingerprint::for($actor->user->email);
            if ($seat === null || $seat->buyer_user_id === $actor->user_id || ($actorFingerprint !== null && hash_equals($seat->participant_fingerprint, $actorFingerprint)) || ! in_array($decision, ['promote', 'waitlist', 'refer_finance'], true) || trim($reason) === '' || mb_strlen($reason) > 500) {
                $this->authority->invalid('seat', 'This seat decision is not available.');
            }
            $current = (int) DB::table('learning_paid_seat_reviews')->where('organization_id', $organization->id)->where('seat_id', $seatId)->max('revision');
            $from = $seat->state === 'held' && Carbon::parse($seat->expires_at) <= now() ? 'expired' : $seat->state;
            if ($revision !== $current || in_array($from, ['claimed', 'held', 'paid'], true)) {
                $this->authority->invalid('seat', 'Refresh the current seat review before deciding.');
            }
            $offering = LearningOffering::query()->where('organization_id', $organization->id)->whereKey($seat->offering_id)->lockForUpdate()->firstOrFail();
            $policy = DB::table('learning_paid_policies')->where('organization_id', $organization->id)->where('id', $seat->policy_id)->where('offering_id', $offering->id)->first();
            $order = $this->orders->find($organization->id, $seat->order_id);
            if ($policy === null || $order === null || ! $this->matches($order, $policy) || $order->lineId !== $seat->line_id) {
                $this->authority->invalid('seat', 'This seat decision is not available.');
            }
            $to = $decision === 'promote' ? 'held' : ($decision === 'waitlist' ? 'waitlisted' : 'finance_review');
            $changes = ['state' => $to, 'updated_at' => now()];
            if ($decision === 'promote') {
                $buyer = User::query()->whereKey($seat->buyer_user_id)->first();
                $proof = $buyer === null ? null : $this->buyers->lockForCheckout($buyer, $organization->id, $order->orderId);
                $settlement = $this->settlements->lock($organization->id, $order->orderId);
                $restriction = $this->holds->lock($organization->id, $order->orderId);
                if ($proof === null || $proof->buyerUserId !== $seat->buyer_user_id || $proof->lineId !== $order->lineId || $proof->accountId !== $order->accountId || $restriction === null || $restriction->lineId !== $order->lineId || $restriction->activeCount !== 0 || ($seat->settlement_digest !== null && ($settlement === null || ! $this->settled($order, $settlement))) || $offering->state !== 'open' || ($offering->ends_at !== null && $offering->ends_at <= now()) || ! $this->space($offering, $seatId)) {
                    $this->authority->invalid('seat', 'A seat cannot be allocated with the current capacity or payment evidence.');
                }
                $expires = now()->addMinutes((int) $policy->hold_minutes);
                if ($offering->ends_at !== null && $offering->ends_at < $expires) {
                    $expires = $offering->ends_at;
                }
                $changes['expires_at'] = $expires;
                if ($order->origin === 'training' && $settlement !== null) {
                    $payment = $this->trainingPayments->lock($organization->id, $order->orderId);
                    if ($payment === null || $payment->settlement->evidenceDigest !== $settlement->evidenceDigest) {
                        $this->authority->invalid('seat', 'A seat cannot be allocated with the current capacity or payment evidence.');
                    }
                    $to = 'paid';
                    $changes['state'] = 'paid';
                    $changes['settlement_digest'] = $settlement->evidenceDigest;
                    $changes['settlement_revision'] = $settlement->revision;
                }
            }
            DB::table('learning_paid_seat_reviews')->insert(['organization_id' => $organization->id, 'seat_id' => $seatId, 'actor_id' => $actor->id, 'revision' => $current + 1, 'decision' => $decision, 'from_state' => $from, 'to_state' => $to, 'reason' => trim($reason), 'created_at' => now()]);
            DB::table('learning_paid_seats')->where('organization_id', $organization->id)->where('id', $seatId)->update($changes);
            $this->audit->record($organization, $actor, 'learning.paid_seat_decided', 'learning_paid_seat', $seatId, ['decision' => $decision, 'revision' => $current + 1]);
        });
    }

    public function current(LearningGrant $grant): bool
    {
        $seat = DB::table('learning_paid_policies as p')->leftJoin('learning_paid_seats as s', function ($join) use ($grant) {
            $join->on('p.organization_id', 's.organization_id')->on('p.id', 's.policy_id')->where('s.grant_id', $grant->id)->where('s.participant_user_id', $grant->user_id)->where('s.state', 'claimed');
        })->where('p.organization_id', $grant->organization_id)->where('p.offering_id', $grant->offering_id)->first(['p.id', 's.order_id', 's.line_id']);
        if ($seat === null) {
            return true;
        }
        if ($seat->order_id === null) {
            return false;
        }
        $order = $this->orders->find($grant->organization_id, $seat->order_id);
        $settlement = $this->settlements->find($grant->organization_id, $seat->order_id);
        $hold = $this->holds->active($grant->organization_id, $seat->order_id);

        return $order !== null && $settlement !== null && $hold !== null && $hold->lineId === $seat->line_id && $hold->activeCount === 0 && $order->lineId === $seat->line_id && $this->settled($order, $settlement);
    }

    private function space(LearningOffering $offering, ?int $except = null): bool
    {
        $remaining = $this->remainingSeats($offering, $except);

        return $remaining === null || $remaining > 0;
    }

    /** Advisory read: allocation transactions still recheck capacity under their locks. */
    public function remainingSeats(LearningOffering $offering, ?int $except = null): ?int
    {
        if ($offering->capacity === null) {
            return null;
        }
        $confirmed = LearningRegistration::query()->where('organization_id', $offering->organization_id)->where('offering_id', $offering->id)->where('state', 'approved')->count();
        $holds = DB::table('learning_paid_seats')->where('organization_id', $offering->organization_id)->where('offering_id', $offering->id)->where(fn ($q) => $q->where('state', 'paid')->orWhere(fn ($held) => $held->where('state', 'held')->where('expires_at', '>', now())));
        if ($except !== null) {
            $holds->where('id', '!=', $except);
        }

        return max(0, $offering->capacity - $confirmed - $holds->count());
    }

    private function matches(AcceptedOrderSnapshot $order, \stdClass $policy): bool
    {
        return in_array($order->origin, ['fixed_request', 'training'], true) && $order->fulfilment === 'service' && $order->organizationId === (int) $policy->organization_id && $order->purchasePolicyId === (int) $policy->purchase_policy_id && $order->offerId === (int) $policy->offer_id && hash_equals($policy->publication_hash, $order->publicationHash) && $order->sellerId === (int) $policy->seller_id && $order->currency === $policy->currency && $order->minorUnits === (int) $policy->minor_units && $this->equalAmount($order->total, (string) $policy->total);
    }

    private function equalAmount(string $left, string $right): bool
    {
        return is_numeric($left) && is_numeric($right) && preg_match('/^\d+(?:\.\d{1,4})?$/D', $left) === 1 && preg_match('/^\d+(?:\.\d{1,4})?$/D', $right) === 1 && bccomp($left, $right, 4) === 0;
    }

    private function settled(AcceptedOrderSnapshot $order, VerifiedOrderSettlementSnapshot $settlement): bool
    {
        return $settlement->revision > 0 && preg_match('/^[a-f0-9]{64}$/D', $settlement->evidenceDigest) === 1 && $settlement->organizationId === $order->organizationId && $settlement->orderId === $order->orderId && $settlement->lineId === $order->lineId && $settlement->sellerId === $order->sellerId && $settlement->accountId === $order->accountId && $settlement->currency === $order->currency && $settlement->minorUnits === $order->minorUnits && $this->equalAmount($settlement->total, $order->total) && $this->equalAmount($settlement->verifiedAmount, $order->total);
    }
}
