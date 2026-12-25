<?php

namespace Modules\Integrations\Services\Contracts;

use App\Contracts\Commerce\CheckoutConfirmation;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutRequest;
use App\Contracts\Commerce\CheckoutSession;
use App\Contracts\Commerce\CheckoutStatus;
use App\Contracts\Commerce\CheckoutUnavailable;
use App\Contracts\Commerce\HostedCheckout;
use App\Contracts\Commerce\HostedCheckoutBrowserDestination;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Modules\Integrations\Services\PayDunya\PayDunyaConfiguration;

/** PayDunya hosted payment transport. No routes, persistence, retries or accounting side effects. */
final class PayDunyaHostedCheckout implements HostedCheckout, HostedCheckoutBrowserDestination
{
    public function enabled(): bool
    {
        return $this->context() !== null;
    }

    public function context(): ?CheckoutContext
    {
        try {
            $config = PayDunyaConfiguration::load();

            return new CheckoutContext('paydunya', $config->merchant, $config->mode);
        } catch (CheckoutUnavailable) {
            return null;
        }
    }

    public function contextForCurrency(string $currency): ?CheckoutContext
    {
        return $currency === 'XOF' ? $this->context() : null;
    }

    public function supportsBrowserDestination(CheckoutContext $context): bool
    {
        return $context->mode === 'sandbox' && $this->context() == $context;
    }

    public function browserDestination(#[\SensitiveParameter] CheckoutIdentity $identity): ?string
    {
        if ($identity->provider !== 'paydunya' || $identity->mode !== 'sandbox' || ! self::validToken($identity->externalReference)) {
            return null;
        }
        try {
            $config = PayDunyaConfiguration::load();
        } catch (CheckoutUnavailable) {
            return null;
        }

        return $config->merchant === $identity->merchant && $config->mode === $identity->mode
            ? $config->hostedUrl($identity->externalReference) : null;
    }

    public function create(CheckoutRequest $request, CheckoutContext $context): CheckoutSession
    {
        // This merchant adapter accepts only zero-decimal XOF.
        if ($request->currency !== 'XOF') {
            throw new CheckoutUnavailable('Hosted checkout is not available.');
        }
        $config = PayDunyaConfiguration::load();
        if ($context->provider !== 'paydunya' || $context->merchant !== $config->merchant || $context->mode !== $config->mode) {
            throw new CheckoutUnavailable('Hosted checkout is not available.');
        }
        try {
            $response = $this->http($config)->post($config->api().'create', [
                'invoice' => ['total_amount' => $request->amountMinor],
                'store' => ['name' => $config->storeName],
                'custom_data' => ['order_reference' => $request->reference, 'currency' => $request->currency],
                'actions' => ['return_url' => $config->returnUrl, 'cancel_url' => $config->cancelUrl, 'callback_url' => $config->callbackUrl],
            ]);
        } catch (ConnectionException) {
            throw self::uncertain();
        }
        $data = self::response($response);
        $token = $data['token'] ?? null;
        if (! is_string($token) || ! self::validToken($token) || ($data['response_text'] ?? null) !== $config->hostedUrl($token)) {
            throw self::uncertain();
        }

        return new CheckoutSession(self::identity($config, $token), $config->hostedUrl($token));
    }

    public function confirm(CheckoutRequest $request, #[\SensitiveParameter] CheckoutIdentity $identity): CheckoutStatus
    {
        return $this->confirmEvidence($request, $identity)->status;
    }

    public function confirmEvidence(CheckoutRequest $request, #[\SensitiveParameter] CheckoutIdentity $identity): CheckoutConfirmation
    {
        if ($request->currency !== 'XOF') {
            throw self::uncertain();
        }
        $token = $identity->externalReference;
        if ($identity->provider !== 'paydunya' || ! self::validToken($token)) {
            throw self::uncertain();
        }
        try {
            $config = PayDunyaConfiguration::load($identity->mode);
        } catch (CheckoutUnavailable) {
            throw self::uncertain();
        }
        if ($config->merchant !== $identity->merchant) {
            throw self::uncertain();
        }
        try {
            $response = $this->http($config)->get($config->api().'confirm/'.$token);
        } catch (ConnectionException) {
            throw self::uncertain();
        }
        $data = self::response($response);
        $invoice = $data['invoice'] ?? null;
        $custom = $data['custom_data'] ?? null;
        if (! $config->acceptsHash($data['hash'] ?? null) || ($data['mode'] ?? null) !== $config->providerMode() || ! is_array($invoice) || ! is_array($custom)
            || ($invoice['token'] ?? null) !== $token || ($custom['order_reference'] ?? null) !== $request->reference || ($custom['currency'] ?? null) !== $request->currency
            || (array_key_exists('currency', $invoice) && $invoice['currency'] !== $request->currency) || (array_key_exists('currency', $data) && $data['currency'] !== $request->currency)
            || ! self::sameAmount($invoice['total_amount'] ?? null, $request->amountMinor)) {
            throw self::uncertain();
        }

        $status = match ($data['status'] ?? null) {
            'pending' => CheckoutStatus::Pending,
            'canceled', 'cancelled' => CheckoutStatus::Cancelled,
            'completed' => CheckoutStatus::Completed,
            'failed' => CheckoutStatus::Failed,
            default => throw self::uncertain(),
        };

        // The checked completed invoice denotes one full invoice payment. The documented response does not provide
        // an independent capture identifier or authoritative capture timestamp; never invent either.
        return new CheckoutConfirmation($status, $identity, $request->reference, $request->amountMinor, $request->currency,
            $status === CheckoutStatus::Completed ? 'session_full_capture' : null, null, null);
    }

    public function notificationIdentity(#[\SensitiveParameter] array $payload): ?CheckoutIdentity
    {
        $data = $payload['data'] ?? null;
        $mode = is_array($data) ? match ($data['mode'] ?? null) {
            'test' => 'sandbox',
            'live' => 'live',
            default => null,
        } : null;
        if ($mode === null) {
            return null;
        }
        try {
            $config = PayDunyaConfiguration::load($mode);
        } catch (CheckoutUnavailable) {
            return null;
        }
        if (! $config->acceptsHash($data['hash'] ?? null)) {
            return null;
        }
        $invoice = $data['invoice'] ?? null;
        $token = is_array($invoice) ? ($invoice['token'] ?? null) : null;

        return is_string($token) && self::validToken($token) ? self::identity($config, $token) : null;
    }

    private static function identity(PayDunyaConfiguration $config, string $token): CheckoutIdentity
    {
        return new CheckoutIdentity('paydunya', $config->merchant, $config->mode, $token);
    }

    private function http(#[\SensitiveParameter] PayDunyaConfiguration $config): PendingRequest
    {
        return Http::asJson()->acceptJson()->withHeaders($config->headers())->withoutRedirecting()->connectTimeout(3)->timeout(10);
    }

    /** @return array<string, mixed> */
    private static function response(Response $response): array
    {
        if (! $response->successful() || strlen($response->body()) > 262144) {
            throw self::uncertain();
        }
        $data = $response->json();
        if (! is_array($data) || ($data['response_code'] ?? null) !== '00') {
            throw self::uncertain();
        }

        return $data;
    }

    private static function validToken(string $token): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]{8,128}\z/', $token) === 1;
    }

    private static function sameAmount(mixed $value, int $amount): bool
    {
        return $value === $amount || (is_string($value) && $value === (string) $amount);
    }

    private static function uncertain(): CheckoutUnavailable
    {
        return new CheckoutUnavailable('Hosted checkout result could not be verified.');
    }
}
