<?php

namespace Modules\Integrations\Tests\Feature;

use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutRequest;
use App\Contracts\Commerce\CheckoutStatus;
use App\Contracts\Commerce\CheckoutUnavailable;
use App\Contracts\Commerce\HostedCheckoutBrowserDestination;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Commerce\NullHostedCheckoutResolver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PayDunyaHostedCheckoutTest extends TestCase
{
    private const TOKEN = 'test_opaqueInvoice';

    private const REFERENCE = 'order_opaqueReference123';

    private const MASTER = 'synthetic-master';

    private const API = 'https://app.paydunya.com/sandbox-api/v1/checkout-invoice/';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_disabled_by_default_and_invalid_configuration_never_sends_http(): void
    {
        Http::fake();
        $adapter = app(HostedCheckoutResolver::class)->forProvider('paydunya');
        self::assertFalse($adapter->enabled());
        self::assertNull($adapter->notificationIdentity($this->notification()));
        foreach ([['enabled' => false], ['mode' => 'other'], ['sandbox.master_key' => null], ['currency' => 'EUR'], ['callback_url' => 'https://outside.example/callback'], ['return_url' => 'http://shop.example/return']] as $bad) {
            $this->configure();
            foreach ($bad as $key => $value) {
                config(['integrations-paydunya.'.$key => $value]);
            }
            self::assertFalse($adapter->enabled());
            try {
                $adapter->create($this->request(), $this->context());
                self::fail('Invalid configuration accepted');
            } catch (CheckoutUnavailable $exception) {
                self::assertSame('Hosted checkout is not available.', $exception->getMessage());
            }
        }
        Http::assertNothingSent();
    }

    public function test_browser_destination_is_exact_sandbox_identity_without_transport(): void
    {
        Http::fake();
        $this->configure();
        $adapter = app(HostedCheckoutResolver::class)->forProvider('paydunya');
        self::assertInstanceOf(HostedCheckoutBrowserDestination::class, $adapter);
        self::assertTrue($adapter->supportsBrowserDestination($this->context()));
        self::assertSame('https://app.paydunya.com/sandbox-checkout/invoice/'.self::TOKEN, $adapter->browserDestination($this->identity()));
        self::assertNull($adapter->browserDestination(new CheckoutIdentity('paydunya', 'wrong-merchant', 'sandbox', self::TOKEN)));
        self::assertNull($adapter->browserDestination(new CheckoutIdentity('paydunya', $this->identity()->merchant, 'live', self::TOKEN)));
        self::assertNull($adapter->browserDestination(new CheckoutIdentity('paydunya', $this->identity()->merchant, 'sandbox', 'malformed/url')));
        Http::assertNothingSent();
    }

    public function test_create_uses_hosted_redirect_with_only_opaque_reference_exact_xof_and_fixed_trusted_urls(): void
    {
        $this->configure();
        $url = 'https://app.paydunya.com/sandbox-checkout/invoice/'.self::TOKEN;
        Http::fake([self::API.'create' => Http::response(['response_code' => '00', 'response_text' => $url, 'token' => self::TOKEN])]);
        $session = app(HostedCheckoutResolver::class)->selected()->create($this->request(), $this->context());
        self::assertSame(self::TOKEN, $session->identity->externalReference);
        self::assertSame('sandbox', $session->identity->mode);
        self::assertSame($url, $session->url);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request->url() === self::API.'create'
            && $request->hasHeader('PAYDUNYA-MASTER-KEY', self::MASTER)
            && $request->hasHeader('PAYDUNYA-PRIVATE-KEY', 'synthetic-private')
            && $request->hasHeader('PAYDUNYA-TOKEN', 'synthetic-token')
            && $request->data() === ['invoice' => ['total_amount' => 15000], 'store' => ['name' => 'Elcomware'], 'custom_data' => ['order_reference' => self::REFERENCE, 'currency' => 'XOF'], 'actions' => ['return_url' => 'https://shop.example/return', 'cancel_url' => 'https://shop.example/cancel', 'callback_url' => 'https://shop.example/callback']]);
        Http::assertSentCount(1);
    }

    public function test_notification_proves_only_trigger_and_confirm_checks_authoritative_identity_amount_and_status(): void
    {
        $this->configure();
        Http::fake([self::API.'confirm/'.self::TOKEN => Http::sequence()->push($this->confirmed('pending'))->push($this->confirmed('completed'))->push($this->confirmed('canceled'))->push($this->confirmed('failed'))]);
        $adapter = app(HostedCheckoutResolver::class)->forProvider('paydunya');
        self::assertEquals($this->identity(), $adapter->notificationIdentity($this->notification()));
        self::assertNull($adapter->notificationIdentity(['data' => ['hash' => 'wrong', 'invoice' => ['token' => self::TOKEN]]]));
        Http::assertNothingSent();
        foreach ([CheckoutStatus::Pending, CheckoutStatus::Completed, CheckoutStatus::Cancelled, CheckoutStatus::Failed] as $status) {
            self::assertSame($status, $adapter->confirm($this->request(), $this->identity()));
        }
        Http::assertSentCount(4);
    }

    public function test_confirm_evidence_is_exact_and_never_invents_provider_capture_time(): void
    {
        $this->configure();
        Http::fake([self::API.'confirm/'.self::TOKEN => Http::response($this->confirmed('completed'))]);
        $evidence = app(HostedCheckoutResolver::class)->forProvider('paydunya')->confirmEvidence($this->request(), $this->identity());
        self::assertSame(CheckoutStatus::Completed, $evidence->status);
        self::assertEquals($this->identity(), $evidence->identity);
        self::assertSame(self::REFERENCE, $evidence->reference);
        self::assertSame(15000, $evidence->amountMinor);
        self::assertSame('XOF', $evidence->currency);
        self::assertSame('session_full_capture', $evidence->captureSourceKind);
        self::assertNull($evidence->captureReference);
        self::assertNull($evidence->providerCapturedAt);
        self::assertSame('[]', json_encode($evidence));
        Http::assertSentCount(1);
    }

    public function test_selection_is_replaceable_and_unknown_provider_is_disabled(): void
    {
        $this->configure();
        Http::fake();
        $resolver = app(HostedCheckoutResolver::class);
        self::assertTrue($resolver->selected()->enabled());
        config(['commerce-checkout.provider' => 'another']);
        self::assertFalse($resolver->selected()->enabled());
        self::assertTrue($resolver->forProvider('paydunya')->enabled());
        Http::assertNothingSent();
    }

    public function test_currency_capability_is_required_and_fails_closed_without_network_transport(): void
    {
        Http::fake();
        $unconfigured = app(HostedCheckoutResolver::class)->forProvider('paydunya');
        self::assertNull($unconfigured->contextForCurrency('XOF'));
        $null = new NullHostedCheckoutResolver;
        foreach (['XOF', 'EUR'] as $currency) {
            self::assertNull($null->selected()->contextForCurrency($currency));
            self::assertNull($null->forProvider('another')->contextForCurrency($currency));
        }

        $this->configure();
        $adapter = app(HostedCheckoutResolver::class)->selected();
        self::assertSame(true, $adapter->enabled());
        self::assertEquals($this->context(), $adapter->contextForCurrency('XOF'));
        foreach (['EUR', 'USD', 'JPY', 'KWD', 'xof', 'XOF ', '', 'XXX'] as $currency) {
            self::assertNull($adapter->contextForCurrency($currency));
        }
        config(['commerce-checkout.provider' => 'another']);
        self::assertNull(app(HostedCheckoutResolver::class)->selected()->contextForCurrency('XOF'));
        config(['integrations-paydunya.currency' => 'EUR']);
        self::assertNull($adapter->contextForCurrency('XOF'));
        self::assertNull($adapter->contextForCurrency('EUR'));
        Http::assertNothingSent();
    }

    public function test_confirm_rejects_mismatched_merchant_provider_mode_and_malformed_token_without_http(): void
    {
        $this->configure();
        Http::fake();
        $adapter = app(HostedCheckoutResolver::class)->forProvider('paydunya');
        foreach ([new CheckoutIdentity('another', 'synthetic-sandbox-merchant', 'sandbox', self::TOKEN), new CheckoutIdentity('paydunya', 'other-merchant', 'sandbox', self::TOKEN), new CheckoutIdentity('paydunya', 'synthetic-sandbox-merchant', 'live', self::TOKEN), new CheckoutIdentity('paydunya', 'synthetic-sandbox-merchant', 'sandbox', '../untrusted')] as $identity) {
            try {
                $adapter->confirm($this->request(), $identity);
                self::fail('Wrong identity accepted');
            } catch (CheckoutUnavailable $exception) {
                self::assertSame('Hosted checkout result could not be verified.', $exception->getMessage());
            }
        }
        Http::assertNothingSent();
    }

    public function test_unverified_response_never_returns_completed(): void
    {
        $this->configure();
        $good = $this->confirmed('completed');
        $bad = [
            array_replace($good, ['hash' => 'wrong']),
            array_replace($good, ['mode' => 'live']),
            array_replace($good, ['status' => 'unknown']),
            array_replace($good, ['response_code' => '01']),
            array_replace($good, ['currency' => 'USD']),
            array_replace($good, ['invoice' => ['token' => 'wrongToken', 'total_amount' => '15000']]),
            array_replace($good, ['invoice' => ['token' => self::TOKEN, 'total_amount' => '14999']]),
            array_replace($good, ['invoice' => ['token' => self::TOKEN, 'total_amount' => 15000.01]]),
            array_replace($good, ['invoice' => ['token' => self::TOKEN, 'total_amount' => '15000', 'currency' => 'EUR']]),
            array_replace($good, ['custom_data' => ['order_reference' => 'wrongReference', 'currency' => 'XOF']]),
            array_replace($good, ['custom_data' => ['order_reference' => self::REFERENCE]]),
        ];
        $sequence = Http::sequence();
        foreach ($bad as $response) {
            $sequence->push($response);
        }
        Http::fake([self::API.'confirm/'.self::TOKEN => $sequence]);
        $adapter = app(HostedCheckoutResolver::class)->selected();
        foreach ($bad as $_) {
            try {
                $adapter->confirm($this->request(), $this->identity());
                self::fail('Unverified result accepted');
            } catch (CheckoutUnavailable $exception) {
                self::assertSame('Hosted checkout result could not be verified.', $exception->getMessage());
            }
        }
        Http::assertSentCount(count($bad));
    }

    public function test_create_does_not_follow_untrusted_url_or_retry_an_uncertain_response(): void
    {
        $this->configure();
        Http::fake([self::API.'create' => Http::response(['response_code' => '00', 'response_text' => 'https://outside.example/private', 'token' => self::TOKEN])]);
        try {
            app(HostedCheckoutResolver::class)->selected()->create($this->request(), $this->context());
            self::fail('Untrusted redirect accepted');
        } catch (CheckoutUnavailable $exception) {
            self::assertSame('Hosted checkout result could not be verified.', $exception->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_neutral_checkout_preserves_exact_minor_units_and_currency_without_provider_restrictions(): void
    {
        foreach (['XOF', 'EUR', 'USD', 'JPY', 'KWD'] as $currency) {
            $request = new CheckoutRequest(self::REFERENCE, 15001, $currency);
            self::assertSame(self::REFERENCE, $request->reference);
            self::assertSame(15001, $request->amountMinor);
            self::assertSame($currency, $request->currency);
        }
        self::assertSame(9_007_199_254_740_991, (new CheckoutRequest(self::REFERENCE, 9_007_199_254_740_991, 'EUR'))->amountMinor);
    }

    public function test_opaque_reference_minor_units_and_currency_are_validated_without_scalar_coercion(): void
    {
        foreach ([
            ['not/email', 15000, 'XOF'], [self::REFERENCE, 0, 'XOF'], [self::REFERENCE, -1, 'EUR'],
            [self::REFERENCE, 15000.0, 'XOF'], [self::REFERENCE, '15000', 'XOF'],
            [self::REFERENCE, 9_007_199_254_740_992, 'USD'], [self::REFERENCE, true, 'USD'],
            [self::REFERENCE, 15000, 'eur'], [self::REFERENCE, 15000, ' EUR'], [self::REFERENCE, 15000, 'EUR '],
            [self::REFERENCE, 15000, 'EU'], [self::REFERENCE, 15000, 'EURR'], [self::REFERENCE, 15000, '12A'],
            [self::REFERENCE, 15000, 978], [self::REFERENCE, 15000, null],
        ] as $facts) {
            try {
                new CheckoutRequest(...$facts);
                self::fail('Invalid checkout facts accepted');
            } catch (\InvalidArgumentException $exception) {
                self::assertSame('Invalid hosted checkout facts.', $exception->getMessage());
            }
        }
    }

    public function test_paydunya_rejects_every_non_xof_request_before_create_or_confirm_transport(): void
    {
        $this->configure();
        // Even a successful-looking, explicitly foreign-currency response cannot
        // justify a provider call for a currency this adapter does not support.
        Http::fake([
            self::API.'create' => Http::response(['response_code' => '00', 'response_text' => 'https://app.paydunya.com/sandbox-checkout/invoice/'.self::TOKEN, 'token' => self::TOKEN]),
            self::API.'confirm/'.self::TOKEN => Http::response(array_replace($this->confirmed('completed'), [
                'invoice' => ['token' => self::TOKEN, 'total_amount' => '15000', 'currency' => 'EUR'],
                'custom_data' => ['order_reference' => self::REFERENCE, 'currency' => 'EUR'],
            ])),
        ]);
        $adapter = app(HostedCheckoutResolver::class)->forProvider('paydunya');
        foreach (['EUR', 'USD', 'JPY', 'KWD'] as $currency) {
            $request = new CheckoutRequest(self::REFERENCE, 15000, $currency);
            try {
                $adapter->create($request, $this->context());
                self::fail('Unsupported create currency accepted');
            } catch (CheckoutUnavailable $exception) {
                self::assertSame('Hosted checkout is not available.', $exception->getMessage());
            }
            try {
                $adapter->confirm($request, $this->identity());
                self::fail('Unsupported confirm currency accepted');
            } catch (CheckoutUnavailable $exception) {
                self::assertSame('Hosted checkout result could not be verified.', $exception->getMessage());
            }
        }
        Http::assertNothingSent();
    }

    public function test_create_requires_the_already_claimed_context_and_old_modes_are_not_reinterpreted(): void
    {
        $this->configure();
        $adapter = app(HostedCheckoutResolver::class)->selected();
        self::assertEquals($this->context(), $adapter->context());
        Http::fake([self::API.'confirm/'.self::TOKEN => Http::response($this->confirmed('completed'))]);
        config(['integrations-paydunya.mode' => 'live']);
        try {
            $adapter->create($this->request(), $this->context());
            self::fail('Stale checkout context accepted');
        } catch (CheckoutUnavailable) {
            Http::assertNothingSent();
        }
        self::assertSame(CheckoutStatus::Completed, $adapter->confirm($this->request(), $this->identity()));
        Http::assertSentCount(1);
    }

    public function test_live_mode_uses_only_live_credentials_and_old_sandbox_attempts_stay_separate(): void
    {
        $this->configure();
        config([
            'integrations-paydunya.mode' => 'live',
            'integrations-paydunya.live' => ['merchant_id' => 'synthetic-live-merchant', 'master_key' => 'synthetic-live-master', 'private_key' => 'synthetic-live-private', 'token' => 'synthetic-live-token'],
        ]);
        $liveToken = 'opaqueLiveInvoice';
        $url = 'https://app.paydunya.com/checkout/invoice/'.$liveToken;
        $liveApi = 'https://app.paydunya.com/api/v1/checkout-invoice/';
        $confirmed = array_replace($this->confirmed('completed'), ['hash' => hash('sha512', 'synthetic-live-master'), 'mode' => 'live', 'invoice' => ['token' => $liveToken, 'total_amount' => 15000]]);
        Http::fake([
            $liveApi.'create' => Http::response(['response_code' => '00', 'response_text' => $url, 'token' => $liveToken]),
            $liveApi.'confirm/'.$liveToken => Http::response($confirmed),
            self::API.'confirm/'.self::TOKEN => Http::response($this->confirmed('completed')),
        ]);
        $adapter = app(HostedCheckoutResolver::class)->selected();
        $context = new CheckoutContext('paydunya', 'synthetic-live-merchant', 'live');
        self::assertEquals($context, $adapter->context());
        $session = $adapter->create($this->request(), $context);
        self::assertEquals(new CheckoutIdentity('paydunya', 'synthetic-live-merchant', 'live', $liveToken), $session->identity);
        self::assertSame($url, $session->url);
        self::assertSame(CheckoutStatus::Completed, $adapter->confirm($this->request(), $session->identity));
        self::assertSame(CheckoutStatus::Completed, $adapter->confirm($this->request(), $this->identity()));
        Http::assertSent(fn (Request $request) => $request->url() === $liveApi.'create' && $request->hasHeader('PAYDUNYA-MASTER-KEY', 'synthetic-live-master') && $request->hasHeader('PAYDUNYA-PRIVATE-KEY', 'synthetic-live-private') && $request->hasHeader('PAYDUNYA-TOKEN', 'synthetic-live-token'));
        Http::assertSent(fn (Request $request) => $request->url() === self::API.'confirm/'.self::TOKEN && $request->hasHeader('PAYDUNYA-MASTER-KEY', self::MASTER));
        Http::assertSentCount(3);
    }

    public function test_http_failure_is_redacted_and_never_implicitly_retried(): void
    {
        $this->configure();
        Http::fake([self::API.'create' => Http::sequence()->push(['response_text' => 'private-customer-data'], 503)->push('not-json')->push(str_repeat('x', 262145))]);
        $adapter = app(HostedCheckoutResolver::class)->selected();
        for ($n = 1; $n <= 3; $n++) {
            try {
                $adapter->create($this->request(), $this->context());
                self::fail('Uncertain response accepted');
            } catch (CheckoutUnavailable $exception) {
                self::assertSame('Hosted checkout result could not be verified.', $exception->getMessage());
                self::assertNull($exception->getPrevious());
            }
            Http::assertSentCount($n);
        }
    }

    private function context(): CheckoutContext
    {
        return new CheckoutContext('paydunya', 'synthetic-sandbox-merchant', 'sandbox');
    }

    private function identity(): CheckoutIdentity
    {
        return new CheckoutIdentity('paydunya', 'synthetic-sandbox-merchant', 'sandbox', self::TOKEN);
    }

    private function configure(): void
    {
        config(['commerce-checkout.provider' => 'paydunya', 'app.url' => 'https://shop.example', 'integrations-paydunya' => ['enabled' => true, 'mode' => 'sandbox', 'currency' => 'XOF', 'store_name' => 'Elcomware', 'return_url' => 'https://shop.example/return', 'cancel_url' => 'https://shop.example/cancel', 'callback_url' => 'https://shop.example/callback', 'sandbox' => ['merchant_id' => 'synthetic-sandbox-merchant', 'master_key' => self::MASTER, 'private_key' => 'synthetic-private', 'token' => 'synthetic-token']]]);
    }

    private function request(): CheckoutRequest
    {
        return new CheckoutRequest(self::REFERENCE, 15000, 'XOF');
    }

    /** @return array<string, mixed> */
    private function notification(): array
    {
        return ['data' => ['hash' => hash('sha512', self::MASTER), 'invoice' => ['token' => self::TOKEN, 'total_amount' => '1'], 'status' => 'completed', 'mode' => 'test']];
    }

    /** @return array<string, mixed> */
    private function confirmed(string $status): array
    {
        return ['response_code' => '00', 'hash' => hash('sha512', self::MASTER), 'mode' => 'test', 'status' => $status, 'invoice' => ['token' => self::TOKEN, 'total_amount' => '15000'], 'custom_data' => ['order_reference' => self::REFERENCE, 'currency' => 'XOF']];
    }
}
