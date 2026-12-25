<?php

namespace Modules\Portal\Services;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PreparedDigitalOffer;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Catalogue\PurchaseMode;
use App\Contracts\Commerce\VerifiedCommerceIntent;
use App\Contracts\Commerce\VerifiedCommerceIntents;
use App\Contracts\Commerce\VerifiedEmailFingerprint;
use App\Contracts\Sales\AcceptedDigitalOrders;
use App\Contracts\Sales\AcceptedDigitalOrderSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Portal\Models\CommerceVerifiedIntent;

/** Internal, already authenticated buyer consent only. No public route, registration, mail, order creation or payment. */
final class CommerceIntents implements VerifiedCommerceIntents
{
    private const int TTL_MINUTES = 15;

    public function __construct(private readonly PreparedDigitalOffers $offers, private readonly AcceptedDigitalOrders $orders, private readonly AuditTrail $audit) {}

    public function accept(Organization $organization, User $buyer, string $intentId, string $publicCode, string $currency, string $presentedDigest, mixed $accepted): VerifiedCommerceIntent
    {
        if (Auth::guard('web')->id() !== $buyer->id || $accepted !== true || ! self::validIntentId($intentId) || ! self::validDigest($presentedDigest) || strlen($publicCode) > 80 || $publicCode === '' || preg_match('/\A[A-Z]{3}\z/', $currency) !== 1 || $this->freshBuyer($organization, $buyer, false) === null) {
            throw self::unavailable();
        }
        // Potential private release metadata I/O before locking. This is a consent witness,
        // not a current order; Sales must resolve the exact prepared offer again before acceptance.
        $offer = $this->offers->find($organization->id, $publicCode, $currency, today()->toDateString());
        if (! $offer instanceof PreparedDigitalOffer || $offer->accessWindow === null || ! $offer->accessWindow->validFor($offer->purchase->fulfilment, $offer->durationDays) || $offer->purchase->organizationId !== $organization->id || $offer->purchase->mode !== PurchaseMode::Digital || $offer->purchase->currency !== $currency || str_replace('_', '-', $offer->purchase->offerCode) !== $publicCode || ! hash_equals($offer->intentFingerprint(), $presentedDigest)) {
            throw self::unavailable();
        }

        return DB::transaction(function () use ($organization, $buyer, $intentId, $publicCode, $currency, $presentedDigest, $offer): VerifiedCommerceIntent {
            if (! $this->lockSeller($organization)) {
                throw self::unavailable();
            }
            $current = $this->freshBuyer($organization, $buyer, true);
            $verifiedAt = $current?->email_verified_at;
            $fingerprint = $current === null ? null : VerifiedEmailFingerprint::for($current->email);
            if ($current === null || $verifiedAt === null || $fingerprint === null || $verifiedAt->gt(now())) {
                throw self::unavailable();
            }
            $existing = $this->row($organization, $intentId);
            if ($existing !== null) {
                if ($existing->accepted_at->gt(now()) || ! $this->matchesBuyer($existing, $current) || $existing->offer_code !== $publicCode || $existing->currency !== $currency || ! hash_equals($existing->snapshot_digest, $presentedDigest) || ($existing->consumed_order_id === null && $existing->expires_at->lte(now()))) {
                    throw self::unavailable();
                }

                return self::describe($existing, $current);
            }
            $purchase = $offer->purchase;
            $now = now();
            $row = CommerceVerifiedIntent::create([
                'organization_id' => $organization->id, 'intent_id' => $intentId, 'buyer_user_id' => $current->id,
                'email_fingerprint' => $fingerprint, 'email_verified_at' => $verifiedAt, 'offer_code' => $publicCode,
                'purchase_policy_id' => $purchase->id, 'publication_hash' => $purchase->publicationHash, 'seller_id' => $purchase->sellerId,
                'currency' => $purchase->currency, 'minor_units' => $purchase->minorUnits, 'total' => $purchase->total,
                'snapshot_digest' => $presentedDigest, 'accepted_at' => $now, 'expires_at' => $now->copy()->addMinutes(self::TTL_MINUTES),
            ]);
            $this->audit->record($organization, null, 'commerce.intent.accepted', 'commerce_verified_intent', $row->id, ['buyer_user_id' => $current->id, 'purchase_policy_id' => $purchase->id]);

            return self::describe($row, $current);
        });
    }

    public function lock(Organization $organization, User $buyer, string $intentId): ?VerifiedCommerceIntent
    {
        $resolved = $this->locked($organization, $buyer, $intentId);

        return $resolved === null ? null : self::describe(...$resolved);
    }

    public function markConsumed(Organization $organization, User $buyer, string $intentId, int $orderId, string $snapshotDigest): bool
    {
        $resolved = $this->locked($organization, $buyer, $intentId);
        if ($resolved === null || $orderId < 1 || ! self::validDigest($snapshotDigest)) {
            return false;
        }
        [$row, $current] = $resolved;
        if (! hash_equals($row->snapshot_digest, $snapshotDigest) || ($row->consumed_order_id !== null && $row->consumed_order_id !== $orderId)) {
            return false;
        }
        $accepted = $this->orders->find($organization->id, $orderId);
        if ($accepted === null || ! self::matchesOrder($row, $current, $accepted, $orderId)) {
            return false;
        }
        if ($row->consumed_order_id !== null) {
            return true;
        }
        $now = now();
        if ($row->expires_at->lte($now)) {
            return false;
        }
        $row->forceFill(['consumed_order_id' => $orderId, 'consumed_at' => $now])->save();
        $this->audit->record($organization, null, 'commerce.intent.consumed', 'commerce_verified_intent', $row->id, ['order_id' => $orderId]);

        return true;
    }

    /** @return array{CommerceVerifiedIntent,User}|null */
    private function locked(Organization $organization, User $buyer, string $intentId): ?array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Verified commerce intent requires an open caller transaction.');
        }
        if (! self::validIntentId($intentId)) {
            return null;
        }
        if (! $this->lockSeller($organization)) {
            return null;
        }
        $current = $this->freshBuyer($organization, $buyer, true);
        $row = $current === null ? null : $this->row($organization, $intentId);
        if ($current === null || $row === null || ! $this->matchesBuyer($row, $current) || $row->accepted_at->gt(now()) || ($row->consumed_order_id === null && $row->expires_at->lte(now()))) {
            return null;
        }

        return [$row, $current];
    }

    /**
     * @param  list<FulfilmentKind>  $grantKinds
     * @return array{intents:list<VerifiedCommerceIntent>,hasMore:bool}
     */
    public function consumedForBuyer(Organization $organization, User $buyer, int $page, array $grantKinds = []): array
    {
        $current = Auth::guard('web')->id() === $buyer->id ? $this->freshBuyer($organization, $buyer, false) : null;
        $fingerprint = $current === null ? null : VerifiedEmailFingerprint::for($current->email);
        if ($current === null || $fingerprint === null || $current->email_verified_at === null || $page < 1 || $page > 1000) {
            return ['intents' => [], 'hasMore' => false];
        }
        $query = CommerceVerifiedIntent::query()->where('organization_id', $organization->id)->where('buyer_user_id', $current->id)
            ->where('email_fingerprint', $fingerprint)->where('email_verified_at', $current->email_verified_at)
            ->whereNotNull('consumed_order_id')->whereNotNull('consumed_at')->whereColumn('consumed_at', '>=', 'accepted_at')
            ->whereColumn('consumed_at', '<', 'expires_at')->where('consumed_at', '<=', now());
        if ($grantKinds !== []) {
            $kinds = array_map(static fn (FulfilmentKind $kind): string => $kind->value, $grantKinds);
            $query->whereExists(function ($grants) use ($kinds): void {
                $grants->selectRaw('1')->from('commerce_entitlement_grants as selected_grants')
                    ->whereColumn('selected_grants.organization_id', 'commerce_verified_intents.organization_id')
                    ->whereColumn('selected_grants.buyer_user_id', 'commerce_verified_intents.buyer_user_id')
                    ->whereColumn('selected_grants.order_id', 'commerce_verified_intents.consumed_order_id')
                    ->whereColumn('selected_grants.intent_id', 'commerce_verified_intents.intent_id')
                    ->whereColumn('selected_grants.snapshot_digest', 'commerce_verified_intents.snapshot_digest')
                    ->where('selected_grants.generation', 1)->whereIn('selected_grants.fulfilment', $kinds);
            });
        }
        $rows = $query->orderByDesc('consumed_order_id')->offset(($page - 1) * 25)->limit(26)->get();
        $intents = [];
        foreach ($rows->take(25) as $row) {
            if ($this->matchesBuyer($row, $current)) {
                $intents[] = self::describe($row, $current);
            }
        }

        return ['intents' => $intents, 'hasMore' => $rows->count() > 25 && $page < 1000];
    }

    /** @param list<int> $orderIds
     * @return list<VerifiedCommerceIntent>
     */
    public function consumedForOrders(Organization $organization, User $buyer, array $orderIds): array
    {
        $current = Auth::guard('web')->id() === $buyer->id ? $this->freshBuyer($organization, $buyer, false) : null;
        $fingerprint = $current === null ? null : VerifiedEmailFingerprint::for($current->email);
        if ($current === null || $fingerprint === null || $current->email_verified_at === null || $orderIds === [] || count($orderIds) > 25) {
            return [];
        }
        $rows = CommerceVerifiedIntent::query()->where('organization_id', $organization->id)->where('buyer_user_id', $current->id)
            ->where('email_fingerprint', $fingerprint)->where('email_verified_at', $current->email_verified_at)
            ->whereIn('consumed_order_id', $orderIds)->whereNotNull('consumed_at')->whereColumn('consumed_at', '>=', 'accepted_at')
            ->whereColumn('consumed_at', '<', 'expires_at')->where('consumed_at', '<=', now())->orderByDesc('consumed_order_id')->limit(25)->get();
        $intents = [];
        foreach ($rows as $row) {
            if ($this->matchesBuyer($row, $current)) {
                $intents[] = self::describe($row, $current);
            }
        }

        return $intents;
    }

    private function lockSeller(Organization $organization): bool
    {
        return Organization::query()->whereKey($organization->id)->lockForUpdate()->first() !== null;
    }

    private function freshBuyer(Organization $organization, User $buyer, bool $lock): ?User
    {
        $query = User::query()->whereKey($buyer->id);
        $current = ($lock ? $query->lockForUpdate() : $query)->first();
        if ($current === null || ! $current->hasVerifiedEmail() || $current->email_verified_at === null || $current->email_verified_at->gt(now()) || Membership::query()->where('organization_id', $organization->id)->where('user_id', $current->id)->exists()) {
            return null;
        }

        return $current;
    }

    private function row(Organization $organization, string $intentId): ?CommerceVerifiedIntent
    {
        return CommerceVerifiedIntent::query()->where('organization_id', $organization->id)->where('intent_id', $intentId)->lockForUpdate()->first();
    }

    private function matchesBuyer(CommerceVerifiedIntent $row, User $buyer): bool
    {
        $fingerprint = VerifiedEmailFingerprint::for($buyer->email);

        return $fingerprint !== null && $row->buyer_user_id === $buyer->id && $buyer->email_verified_at !== null && $buyer->email_verified_at->equalTo($row->email_verified_at) && hash_equals($row->email_fingerprint, $fingerprint);
    }

    private static function matchesOrder(CommerceVerifiedIntent $row, User $buyer, AcceptedDigitalOrderSnapshot $accepted, int $orderId): bool
    {
        $order = $accepted->order;

        return $order->organizationId === $row->organization_id && $order->orderId === $orderId && $order->origin === 'digital' && $order->lineId > 0
            && $accepted->buyerUserId === $buyer->id && $accepted->intentId === $row->intent_id && hash_equals($accepted->snapshotDigest, $row->snapshot_digest)
            && $order->purchasePolicyId === $row->purchase_policy_id && str_replace('_', '-', $order->offerCode) === $row->offer_code && $order->publicationHash === $row->publication_hash
            && $order->sellerId === $row->seller_id && $order->currency === $row->currency && $order->minorUnits === $row->minor_units && $order->total === $row->total;
    }

    private static function describe(CommerceVerifiedIntent $row, User $buyer): VerifiedCommerceIntent
    {
        return new VerifiedCommerceIntent($row->intent_id, $row->organization_id, $buyer->id, $row->email_fingerprint, $row->offer_code, $row->purchase_policy_id, $row->publication_hash, $row->seller_id, $row->currency, $row->minor_units, $row->total, $row->snapshot_digest, $row->accepted_at->toISOString(), $row->expires_at->toISOString(), $row->consumed_order_id);
    }

    private static function validIntentId(string $id): bool
    {
        return preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $id) === 1;
    }

    private static function validDigest(string $digest): bool
    {
        return preg_match('/\A[0-9a-f]{64}\z/', $digest) === 1;
    }

    private static function unavailable(): ValidationException
    {
        return ValidationException::withMessages(['intent' => __('commerce-intent.unavailable')]);
    }
}
