<?php

namespace Modules\Learning\Services;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PurchaseMode;
use App\Contracts\Catalogue\PurchaseSnapshot;
use App\Contracts\Catalogue\TrainingPurchasePolicies;
use App\Contracts\Commerce\CheckoutMinorUnits;
use App\Contracts\Commerce\VerifiedEmailFingerprint;
use App\Contracts\Learning\ConsumedTrainingCheckoutConsent;
use App\Contracts\Learning\VerifiedTrainingCheckoutConsent;
use App\Contracts\Learning\VerifiedTrainingCheckoutConsents;
use App\Contracts\Sales\AcceptedTrainingOrders;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Learning\Models\LearningOffering;

/** Verified training buyer consent only; no order, capacity reservation, checkout or grant. */
final readonly class TrainingCheckoutConsents implements VerifiedTrainingCheckoutConsents
{
    public function __construct(private TrainingPurchasePolicies $policies, private AuditTrail $audit, private AcceptedTrainingOrders $orders) {}

    public function begin(User $buyer, string $offeringKey, #[\SensitiveParameter] string $participantEmail): ?VerifiedTrainingCheckoutConsent
    {
        $participant = VerifiedEmailFingerprint::for($participantEmail);
        if ($participant === null || ! Str::isUlid($offeringKey) || Auth::guard('web')->id() !== $buyer->id) {
            return null;
        }
        $found = LearningOffering::query()->where('public_key', $offeringKey)->first(['id', 'organization_id']);
        if ($found === null) {
            return null;
        }

        return DB::transaction(function () use ($buyer, $found, $participant): ?VerifiedTrainingCheckoutConsent {
            Organization::query()->whereKey($found->organization_id)->lockForUpdate()->firstOrFail(['id']);
            $identity = $this->buyerIdentity($found->organization_id, $buyer);
            $quote = $this->quote($found->organization_id, $found->id);
            if ($identity === null || $quote === null) {
                return null;
            }
            $fingerprint = $identity['fingerprint'];
            $digest = $quote->digest($fingerprint, $participant);
            $base = DB::table('learning_checkout_intents')->where('organization_id', $found->organization_id)->where('buyer_user_id', $buyer->id)->where('expires_at', '>', now());
            $prior = (clone $base)->where('buyer_verified_at', $identity['verifiedAt'])->where('offering_id', $found->id)->where('digest', $digest)->lockForUpdate()->first();
            if ($prior !== null) {
                return $quote->consent($prior);
            }
            // Bounded preview creation; a later order/seat flow has its own
            // independent capacity/expiry. No seat is promised by this intent.
            if ($base->count() >= 20) {
                return null;
            }
            $id = (string) Str::uuid();
            $now = now();
            $expires = $now->copy()->addMinutes((int) $quote->policy->hold_minutes);
            if ($quote->offering->ends_at !== null && $quote->offering->ends_at < $expires) {
                $expires = $quote->offering->ends_at;
            }
            if ($expires <= $now) {
                return null;
            }
            DB::table('learning_checkout_intents')->insert([
                'id' => $id, 'organization_id' => $found->organization_id, 'offering_id' => $found->id, 'paid_policy_id' => $quote->policy->id,
                'buyer_user_id' => $buyer->id, 'buyer_fingerprint' => $fingerprint, 'buyer_verified_at' => $identity['verifiedAt'], 'participant_fingerprint' => $participant, 'digest' => $digest,
                'created_at' => $now, 'expires_at' => $expires, 'accepted_at' => null,
            ]);
            $row = DB::table('learning_checkout_intents')->where('organization_id', $found->organization_id)->where('id', $id)->sole();

            return $quote->consent($row);
        });
    }

    public function confirm(User $buyer, string $intentId, string $digest): ?VerifiedTrainingCheckoutConsent
    {
        if (! self::validId($intentId) || preg_match('/\A[a-f0-9]{64}\z/', $digest) !== 1 || Auth::guard('web')->id() !== $buyer->id) {
            return null;
        }
        $found = DB::table('learning_checkout_intents')->where('id', $intentId)->where('buyer_user_id', $buyer->id)->first(['organization_id']);
        if ($found === null) {
            return null;
        }

        return DB::transaction(function () use ($buyer, $intentId, $digest, $found): ?VerifiedTrainingCheckoutConsent {
            $org = Organization::query()->whereKey($found->organization_id)->lockForUpdate()->firstOrFail(['id']);
            $current = $this->current($org, $buyer, $intentId);
            if ($current === null || ! hash_equals($current['row']->digest, $digest)) {
                return null;
            }
            $row = $current['row'];
            if ($row->accepted_at === null) {
                $now = now();
                if (Carbon::parse($row->expires_at) <= $now) {
                    return null;
                }
                $updated = DB::table('learning_checkout_intents')->where('organization_id', $org->id)->where('id', $row->id)->whereNull('accepted_at')->update(['accepted_at' => $now]);
                if ($updated !== 1) {
                    return null;
                }
                $row->accepted_at = $now;
                $this->audit->record($org, null, 'learning.checkout_consent_accepted', 'learning_offering', (int) $row->offering_id, ['policy_id' => (int) $row->paid_policy_id, 'buyer_user_id' => $buyer->id]);
            }

            return $current['quote']->consent($row);
        });
    }

    public function lock(Organization $organization, User $buyer, string $intentId): ?VerifiedTrainingCheckoutConsent
    {
        if (DB::transactionLevel() < 1 || ! self::validId($intentId) || Auth::guard('web')->id() !== $buyer->id) {
            return null;
        }
        Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail(['id']);
        $current = $this->current($organization, $buyer, $intentId);
        if ($current === null || $current['row']->accepted_at === null || $current['row']->consumed_order_id !== null || Carbon::parse($current['row']->accepted_at)->isFuture()) {
            return null;
        }

        return $current['quote']->consent($current['row']);
    }

    public function markConsumed(Organization $organization, User $buyer, string $intentId, int $orderId, string $digest): bool
    {
        $consent = $this->lock($organization, $buyer, $intentId);
        $accepted = $this->orders->find($organization->id, $orderId);
        if ($consent === null || $accepted === null || $accepted->buyerUserId !== $buyer->id || $accepted->intentId !== $intentId
            || ! hash_equals($consent->digest, $digest) || ! hash_equals($accepted->digest, $digest) || ! hash_equals($consent->buyerFingerprint, $accepted->buyerFingerprint)
            || $consent->acceptedAt === null || ! Carbon::parse($consent->acceptedAt)->eq(Carbon::parse($accepted->order->acceptedAt))) {
            return false;
        }
        $p = $consent->purchase;
        $o = $accepted->order;
        if ($o->organizationId !== $organization->id || $o->orderId !== $orderId || $o->origin !== 'training' || $o->fulfilment !== 'service'
            || $o->purchasePolicyId !== $p->id || $o->offerId !== $p->offerId || $o->offerCode !== $p->offerCode || $o->publicationHash !== $p->publicationHash
            || $o->sellerId !== $p->sellerId || $o->currency !== $p->currency || $o->minorUnits !== $p->minorUnits
            || $o->net !== $p->net || $o->taxRate !== $p->taxRate || $o->tax !== $p->tax || $o->total !== $p->total || $o->taxPolicy !== $p->taxPolicy
            || $o->titleEn !== $p->titleEn || $o->titleFr !== $p->titleFr || $o->scopeEn !== $p->scopeEn || $o->scopeFr !== $p->scopeFr
            || $o->termsVersion !== $p->termsVersion || $o->termsEn !== $p->termsEn || $o->termsFr !== $p->termsFr) {
            return false;
        }
        $now = now();
        if (Carbon::parse($consent->expiresAt) <= $now) {
            return false;
        }

        return DB::table('learning_checkout_intents')->where('organization_id', $organization->id)->where('id', $intentId)->whereNull('consumed_order_id')->update([
            'consumed_order_id' => $orderId, 'consumed_at' => $now, 'release_id' => $consent->releaseId, 'course_node_id' => $consent->courseNodeId,
        ]) === 1;
    }

    public function consumed(Organization $organization, User $buyer, int $orderId): ?ConsumedTrainingCheckoutConsent
    {
        if (DB::transactionLevel() < 1 || $orderId < 1) {
            return null;
        }
        Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail(['id']);
        $identity = $this->buyerIdentity($organization->id, $buyer);
        $row = DB::table('learning_checkout_intents')->where('organization_id', $organization->id)->where('buyer_user_id', $buyer->id)->where('consumed_order_id', $orderId)->lockForUpdate()->first();
        $accepted = $row === null ? null : $this->orders->find($organization->id, $orderId);
        if ($identity === null || $row === null || $accepted === null || $row->buyer_verified_at === null || ! Carbon::parse($row->buyer_verified_at)->eq($identity['verifiedAt']) || $row->accepted_at === null || $row->consumed_at === null
            || $row->release_id === null || $row->course_node_id === null || ! hash_equals($row->buyer_fingerprint, $identity['fingerprint'])
            || $accepted->buyerUserId !== $buyer->id || $accepted->intentId !== $row->id || ! hash_equals($accepted->digest, $row->digest) || ! hash_equals($accepted->buyerFingerprint, $identity['fingerprint'])
            || Carbon::parse($row->consumed_at)->lt(Carbon::parse($row->accepted_at)) || Carbon::parse($row->consumed_at)->gte(Carbon::parse($row->expires_at)) || Carbon::parse($row->consumed_at)->isFuture()) {
            return null;
        }
        $offering = LearningOffering::query()->where('organization_id', $organization->id)->whereKey($row->offering_id)->first(['id', 'release_id', 'course_node_id']);
        if ($offering === null || $offering->release_id !== (int) $row->release_id || $offering->course_node_id !== (int) $row->course_node_id) {
            return null;
        }

        return new ConsumedTrainingCheckoutConsent($row->id, $organization->id, $buyer->id, $offering->id, $offering->release_id, $offering->course_node_id, (int) $row->paid_policy_id, $orderId, $row->digest, $identity['fingerprint'], $row->participant_fingerprint);
    }

    public function consumedForOrders(Organization $organization, User $buyer, array $orderIds): array
    {
        if (DB::getDriverName() !== 'pgsql' || Auth::guard('web')->id() !== $buyer->id || $orderIds === [] || count($orderIds) > 25) {
            return [];
        }

        return DB::transaction(function () use ($organization, $buyer, $orderIds): array {
            if (Organization::query()->whereKey($organization->id)->lockForUpdate()->first() === null) {
                return [];
            }
            $identity = $this->buyerIdentity($organization->id, $buyer);
            if ($identity === null) {
                return [];
            }
            $rows = DB::table('learning_checkout_intents as i')->join('learning_offerings as o', function ($join): void {
                $join->on('i.organization_id', 'o.organization_id')->on('i.offering_id', 'o.id')->on('i.release_id', 'o.release_id')->on('i.course_node_id', 'o.course_node_id');
            })->where('i.organization_id', $organization->id)->where('i.buyer_user_id', $buyer->id)->where('i.buyer_fingerprint', $identity['fingerprint'])->where('i.buyer_verified_at', $identity['verifiedAt'])
                ->whereIn('i.consumed_order_id', $orderIds)->whereNotNull('i.accepted_at')->whereNotNull('i.consumed_at')
                ->whereColumn('i.consumed_at', '>=', 'i.accepted_at')->whereColumn('i.consumed_at', '<', 'i.expires_at')->where('i.consumed_at', '<=', now())
                ->orderByDesc('i.consumed_order_id')->limit(25)->get(['i.*']);
            $witnesses = [];
            foreach ($rows as $row) {
                $witnesses[] = new ConsumedTrainingCheckoutConsent($row->id, $organization->id, $buyer->id, (int) $row->offering_id, (int) $row->release_id,
                    (int) $row->course_node_id, (int) $row->paid_policy_id, (int) $row->consumed_order_id, $row->digest, $identity['fingerprint'], $row->participant_fingerprint);
            }

            return $witnesses;
        });
    }

    /** New charges require the original reviewed offer and native policy to remain current. */
    public function forPayment(Organization $organization, User $buyer, int $orderId): ?ConsumedTrainingCheckoutConsent
    {
        $consumed = $this->consumed($organization, $buyer, $orderId);
        $quote = $consumed === null ? null : $this->quote($organization->id, $consumed->offeringId);
        if ($consumed === null || $quote === null || (int) $quote->policy->id !== $consumed->paidPolicyId
            || ! hash_equals($consumed->digest, $quote->digest($consumed->buyerFingerprint, $consumed->participantFingerprint))) {
            return null;
        }

        return $consumed;
    }

    /** @return array{row:\stdClass,quote:TrainingCheckoutQuote}|null */
    private function current(Organization $organization, User $buyer, string $intentId): ?array
    {
        $identity = $this->buyerIdentity($organization->id, $buyer);
        $row = DB::table('learning_checkout_intents')->where('organization_id', $organization->id)->where('id', $intentId)->where('buyer_user_id', $buyer->id)->lockForUpdate()->first();
        if ($identity === null || $row === null || $row->buyer_verified_at === null || ! Carbon::parse($row->buyer_verified_at)->eq($identity['verifiedAt']) || ! hash_equals($row->buyer_fingerprint, $identity['fingerprint']) || Carbon::parse($row->expires_at) <= now()) {
            return null;
        }
        if ($row->accepted_at !== null && (Carbon::parse($row->accepted_at)->lt(Carbon::parse($row->created_at)) || Carbon::parse($row->accepted_at)->gte(Carbon::parse($row->expires_at)) || Carbon::parse($row->accepted_at)->isFuture())) {
            return null;
        }
        $quote = $this->quote($organization->id, (int) $row->offering_id);
        if ($quote === null || (int) $quote->policy->id !== (int) $row->paid_policy_id || ! hash_equals($row->digest, $quote->digest($identity['fingerprint'], $row->participant_fingerprint))) {
            return null;
        }

        return ['row' => $row, 'quote' => $quote];
    }

    /** @return array{fingerprint:string,verifiedAt:Carbon}|null */
    private function buyerIdentity(int $organizationId, User $buyer): ?array
    {
        $current = User::query()->whereKey($buyer->id)->whereNotNull('email_verified_at')->lockForUpdate()->first();
        if ($current === null || $current->email_verified_at === null || $current->email_verified_at->isFuture() || Membership::query()->where('organization_id', $organizationId)->where('user_id', $buyer->id)->exists()) {
            return null;
        }

        $fingerprint = VerifiedEmailFingerprint::for($current->email);

        return $fingerprint === null ? null : ['fingerprint' => $fingerprint, 'verifiedAt' => $current->email_verified_at];
    }

    /** Current reviewed native offer without making or consuming a consent. Caller owns the transaction. */
    public function currentPurchase(Organization $organization, User $buyer, string $key): ?PurchaseSnapshot
    {
        if (DB::transactionLevel() < 1 || Auth::guard('web')->id() !== $buyer->id || ! Str::isUlid($key)
            || Organization::query()->whereKey($organization->id)->lockForUpdate()->first() === null
            || $this->buyerIdentity($organization->id, $buyer) === null) {
            return null;
        }
        $id = LearningOffering::query()->where('organization_id', $organization->id)->where('public_key', $key)->value('id');

        return $id === null ? null : $this->quote($organization->id, (int) $id)?->purchase;
    }

    private function quote(int $organizationId, int $offeringId): ?TrainingCheckoutQuote
    {
        $offering = LearningOffering::query()->where('organization_id', $organizationId)->whereKey($offeringId)->where('mode', 'self_paced')->where('state', 'open')->lockForUpdate()->first();
        if ($offering === null || ($offering->ends_at !== null && $offering->ends_at <= now()) || ($offering->starts_at !== null && $offering->starts_at > now())) {
            return null;
        }
        $policy = DB::table('learning_paid_policies')->where('organization_id', $organizationId)->where('offering_id', $offeringId)->lockForUpdate()->first();
        if ($policy === null || $policy->access_days === null || (int) $policy->access_days < 1) {
            return null;
        }
        $purchase = $this->policies->lock($organizationId, str_replace('_', '-', $policy->offer_code), $policy->currency, today()->toDateString());
        if ($purchase === null || $purchase->mode !== PurchaseMode::FixedRequest || $purchase->fulfilment !== FulfilmentKind::Service
            || $purchase->organizationId !== $organizationId || $purchase->id !== (int) $policy->purchase_policy_id || $purchase->offerId !== (int) $policy->offer_id || $purchase->offerCode !== $policy->offer_code
            || $purchase->publicationHash !== $policy->publication_hash || $purchase->sellerId !== (int) $policy->seller_id || $purchase->currency !== $policy->currency
            || $purchase->minorUnits !== (int) $policy->minor_units) {
            return null;
        }

        try {
            if (CheckoutMinorUnits::fromAcceptedDecimal($purchase->total, $purchase->minorUnits) !== CheckoutMinorUnits::fromAcceptedDecimal($policy->total, (int) $policy->minor_units)) {
                return null;
            }
        } catch (InvalidArgumentException) {
            return null;
        }

        return new TrainingCheckoutQuote($offering, $policy, $purchase);
    }

    private static function validId(string $id): bool
    {
        return preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $id) === 1;
    }
}
