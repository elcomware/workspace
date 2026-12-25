<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Commerce\VerifiedBuyerOrder;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Contracts\Sales\ClientContact;
use App\Contracts\Sales\ClientContacts;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Str;
use Modules\Portal\Models\CommerceBuyerBinding;
use Modules\Portal\Models\CommerceBuyerClaim;

final class BuyerIdentityWitness
{
    public function __construct(private readonly AcceptedOrders $orders, private readonly ClientContacts $contacts) {}

    /** @return array{order:AcceptedOrderSnapshot,contact:ClientContact,email:string}|null */
    public function contact(int $organizationId, int $orderId, int $contactId, bool $lock): ?array
    {
        $order = $this->orders->find($organizationId, $orderId);
        $contact = $lock ? $this->contacts->lock($organizationId, $contactId) : $this->contacts->find($organizationId, $contactId);
        if ($order === null || $order->organizationId !== $organizationId || $order->orderId !== $orderId || $order->origin !== 'fixed_request' || $contact === null || $contact->id !== $contactId || $contact->accountId !== $order->accountId || $contact->email === null) {
            return null;
        }
        $email = self::normalize($contact->email);
        if ($email === '' || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return ['order' => $order, 'contact' => $contact, 'email' => $email];
    }

    public function external(User $recipient, int $organizationId): bool
    {
        return ! Membership::query()->where('organization_id', $organizationId)->where('user_id', $recipient->id)->exists();
    }

    public function matches(User $recipient, CommerceBuyerClaim $claim, bool $lock): ?AcceptedOrderSnapshot
    {
        if (! $recipient->hasVerifiedEmail() || $claim->target_user_id !== $recipient->id || ! $this->external($recipient, $claim->organization_id)
            || ! hash_equals($claim->email_fingerprint, self::emailFingerprint($recipient->email))) {
            return null;
        }
        $source = $this->contact($claim->organization_id, $claim->order_id, $claim->contact_id, $lock);

        return $source !== null && $source['order']->accountId === $claim->account_id && hash_equals($claim->email_fingerprint, self::emailFingerprint($source['email'])) ? $source['order'] : null;
    }

    public static function describe(CommerceBuyerBinding $binding, AcceptedOrderSnapshot $order, User $recipient): VerifiedBuyerOrder
    {
        return new VerifiedBuyerOrder($binding->organization_id, $binding->order_id, $order->lineId, $order->accountId, $binding->id, $recipient->id);
    }

    public static function emailFingerprint(string $email): string
    {
        return hash('sha256', self::normalize($email));
    }

    public static function normalize(string $email): string
    {
        return Str::lower(trim($email));
    }
}
