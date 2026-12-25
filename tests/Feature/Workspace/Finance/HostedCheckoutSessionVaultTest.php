<?php

use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutSession;
use App\Contracts\Commerce\HostedCheckout;
use App\Models\Organization;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Finance\Actions\LinkAcceptedOrderInvoice;
use Modules\Finance\Actions\ReserveHostedCheckout;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Finance\Models\HostedCheckoutSession;
use Modules\Finance\Services\CheckoutLookupKey;
use Modules\Finance\Services\HostedCheckoutSessionVault;
use Tests\Support\Commerce\HostedCheckoutResolverFixture;
use Tests\Support\Commerce\OrderBillingFixture;
use Tests\TestCase;

final class HostedCheckoutSessionVaultTest extends TestCase
{
    use HostedCheckoutResolverFixture, OrderBillingFixture, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Http::preventStrayRequests();
        config(['finance-hosted-checkout.lookup_key' => null]);
    }

    private function key(): string
    {
        return 'base64:'.base64_encode(random_bytes(32));
    }

    /** @return array{Organization,HostedCheckoutReservation} */
    private function reservation(string $slug, bool $dispatching = true, ?CheckoutContext $context = null): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact session persistence requires PostgreSQL.');
        }
        $context ??= new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture($slug);
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);
        $this->useHostedCheckout($this->mock(HostedCheckout::class, function ($mock) use ($context): void {
            $mock->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
            $mock->shouldNotReceive('create', 'confirm', 'notificationIdentity');
        }));
        $reservation = app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId);
        if ($dispatching) {
            // Synthetic test-only claim isolates storage tests from the actual guarded claim action.
            DB::table('hosted_checkout_dispatch_claims')->insert(['organization_id' => $org->id, 'reservation_id' => $reservation->id,
                'buyer_user_id' => null, 'buyer_origin' => 'fixed_request', 'proof_kind' => 'fixed_binding', 'proof_reference' => '1',
                'order_line_id' => $order->lineId, 'hold_revision' => 0, 'claimed_at' => now()]);
            DB::table('hosted_checkout_reservations')->where('id', $reservation->id)->update(['state' => 'dispatching']);
            $reservation->refresh();
        }

        return [$org, $reservation];
    }

    private function prepareKeyWitness(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact session persistence requires PostgreSQL.');
        }
        expect(DB::transaction(fn () => app(HostedCheckoutSessionVault::class)->prepareLookupWitness()))->toBeTrue();
    }

    private function syntheticSession(string $token = 'synthetic-external-token-one', ?string $url = null, string $merchant = 'synthetic-merchant', string $mode = 'sandbox'): CheckoutSession
    {
        return new CheckoutSession(new CheckoutIdentity('synthetic-provider', $merchant, $mode, $token), $url ?? 'https://checkout.example.test/session/'.$token);
    }

    public function test_lookup_key_validation_and_lookup_never_initialize_witness(): void
    {
        foreach ([null, '', 'not-base64', 'base64:'.base64_encode(random_bytes(31)), 'base64:'.base64_encode(str_repeat('a', 32)), 'base64:'.base64_encode(random_bytes(33))] as $invalid) {
            config(['finance-hosted-checkout.lookup_key' => $invalid]);
            expect(CheckoutLookupKey::configured())->toBeNull();
            expect(app(HostedCheckoutSessionVault::class)->locate($this->syntheticSession()->identity))->toBeNull();
        }
        config(['finance-hosted-checkout.lookup_key' => $this->key()]);
        $configured = CheckoutLookupKey::configured();
        expect($configured)->toBeInstanceOf(CheckoutLookupKey::class);
        expect(fn () => serialize($configured))->toThrow(LogicException::class);
        expect(app(HostedCheckoutSessionVault::class)->locate($this->syntheticSession()->identity))->toBeNull();
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        $this->assertDatabaseCount('hosted_checkout_sessions', 0);
        Http::assertNothingSent();
    }

    public function test_reserved_or_missing_key_never_creates_session_or_witness(): void
    {
        [$org, $reserved] = $this->reservation('vault-reserved', false);
        config(['finance-hosted-checkout.lookup_key' => $this->key()]);
        $vault = app(HostedCheckoutSessionVault::class);
        expect($vault->attach($org->id, $reserved->id, $this->syntheticSession()))->toBeNull();
        expect($vault->markUncertain($org->id, $reserved->id))->toBeFalse();
        expect($reserved->refresh()->state)->toBe('reserved');
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        config(['finance-hosted-checkout.lookup_key' => null]);
        [$secondOrg, $dispatching] = $this->reservation('vault-no-key');
        expect($vault->attach($secondOrg->id, $dispatching->id, $this->syntheticSession()))->toBeNull();
        expect($dispatching->refresh()->state)->toBe('uncertain');
        config(['finance-hosted-checkout.lookup_key' => $this->key()]);
        expect($vault->attach($secondOrg->id, $dispatching->id, $this->syntheticSession()))->toBeNull();
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        $this->assertDatabaseCount('hosted_checkout_sessions', 0);
        Http::assertNothingSent();
    }

    public function test_exact_session_is_encrypted_and_only_minimal_locator_is_replayed(): void
    {
        $key = $this->key();
        config(['finance-hosted-checkout.lookup_key' => $key]);
        $this->prepareKeyWitness();
        [$org, $reservation] = $this->reservation('vault-exact');
        $session = $this->syntheticSession();
        $vault = app(HostedCheckoutSessionVault::class);
        $first = $vault->attach($org->id, $reservation->id, $session);
        $this->assertNotNull($first);
        expect($first->organizationId)->toBe($org->id)->and($first->reservationId)->toBe($reservation->id);
        expect($vault->attach($org->id, $reservation->id, $session))->toEqual($first);
        expect($vault->locate($session->identity))->toEqual($first);
        expect($reservation->refresh()->state)->toBe('session_ready');
        expect($vault->locate($this->syntheticSession('other-synthetic-token')->identity))->toBeNull();
        expect($vault->locate($this->syntheticSession(merchant: 'wrong-merchant')->identity))->toBeNull();
        expect($vault->locate($this->syntheticSession(mode: 'live')->identity))->toBeNull();
        $raw = DB::table('hosted_checkout_sessions')->sole();
        expect($raw->external_reference)->not->toContain($session->identity->externalReference);
        expect($raw->hosted_url)->not->toContain($session->url);
        $model = HostedCheckoutSession::query()->sole();
        expect($model->external_reference)->toBe($session->identity->externalReference)->and($model->hosted_url)->toBe($session->url);
        expect($model->toArray())->not->toHaveKey('external_reference')->not->toHaveKey('hosted_url')->not->toHaveKey('lookup_hmac');
        expect(array_keys((array) $first))->toBe(['organizationId', 'reservationId', 'sessionId']);
        $audit = json_encode(DB::table('audit_events')->get(), JSON_THROW_ON_ERROR);
        expect($audit)->not->toContain($session->identity->externalReference)->not->toContain($session->url)->not->toContain($raw->lookup_hmac)->not->toContain($key);
        $this->assertDatabaseCount('hosted_checkout_sessions', 1);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 1);
        expect(DB::table('audit_events')->where('action', 'finance.checkout.session_recorded')->count())->toBe(1);
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_changed_lookup_key_fails_closed_for_existing_and_new_slots(): void
    {
        $originalKey = $this->key();
        config(['finance-hosted-checkout.lookup_key' => $originalKey]);
        $this->prepareKeyWitness();
        [$org, $reservation] = $this->reservation('vault-key-original');
        $vault = app(HostedCheckoutSessionVault::class);
        $session = $this->syntheticSession();
        $first = $vault->attach($org->id, $reservation->id, $session);
        $this->assertNotNull($first);
        $witness = DB::table('hosted_checkout_key_witness')->sole();
        config(['finance-hosted-checkout.lookup_key' => $this->key()]);
        expect($vault->locate($session->identity))->toBeNull();
        expect($vault->attach($org->id, $reservation->id, $session))->toBeNull();
        expect($reservation->refresh()->state)->toBe('session_ready');
        [$other, $newReservation] = $this->reservation('vault-key-changed');
        expect($vault->attach($other->id, $newReservation->id, $this->syntheticSession('new-synthetic-token')))->toBeNull();
        expect($newReservation->refresh()->state)->toBe('uncertain');
        expect(DB::table('hosted_checkout_key_witness')->sole())->toEqual($witness);
        $this->assertDatabaseCount('hosted_checkout_sessions', 1);
        config(['finance-hosted-checkout.lookup_key' => $originalKey]);
        expect($vault->locate($session->identity))->toEqual($first);
        expect($vault->attach($other->id, $newReservation->id, $this->syntheticSession('new-synthetic-token')))->toBeNull();
        Http::assertNothingSent();
    }

    public function test_same_scoped_identity_never_moves_to_another_tenant_but_distinct_merchant_is_distinct(): void
    {
        config(['finance-hosted-checkout.lookup_key' => $this->key()]);
        $this->prepareKeyWitness();
        $vault = app(HostedCheckoutSessionVault::class);
        [$org, $firstReservation] = $this->reservation('vault-token-original');
        $session = $this->syntheticSession();
        $first = $vault->attach($org->id, $firstReservation->id, $session);
        $this->assertNotNull($first);
        [$otherOrg, $secondReservation] = $this->reservation('vault-token-duplicate');
        expect($vault->attach($otherOrg->id, $secondReservation->id, $session))->toBeNull();
        expect($secondReservation->refresh()->state)->toBe('uncertain');
        expect($vault->attach($otherOrg->id, $firstReservation->id, $session))->toBeNull();
        expect($vault->locate($session->identity))->toEqual($first);
        $this->assertDatabaseCount('hosted_checkout_sessions', 1);
        [$thirdOrg, $thirdReservation] = $this->reservation('vault-token-other-merchant', true, new CheckoutContext('synthetic-provider', 'second-merchant', 'sandbox'));
        $differentScope = $this->syntheticSession(merchant: 'second-merchant');
        $third = $vault->attach($thirdOrg->id, $thirdReservation->id, $differentScope);
        $this->assertNotNull($third);
        expect($third->sessionId)->not->toBe($first->sessionId);
        expect($vault->locate($differentScope->identity))->toEqual($third);
        expect($vault->locate($session->identity))->toEqual($first);
        $this->assertDatabaseCount('hosted_checkout_sessions', 2);
        Http::assertNothingSent();
    }

    public function test_mismatches_and_ambiguous_result_hold_without_overwriting(): void
    {
        config(['finance-hosted-checkout.lookup_key' => $this->key()]);
        $this->prepareKeyWitness();
        $vault = app(HostedCheckoutSessionVault::class);
        [$org, $reservation] = $this->reservation('vault-mismatch');
        $session = $this->syntheticSession();
        $first = $vault->attach($org->id, $reservation->id, $session);
        $this->assertNotNull($first);
        $original = DB::table('hosted_checkout_sessions')->sole();
        expect($vault->attach($org->id, $reservation->id, $this->syntheticSession('different-synthetic-token')))->toBeNull();
        expect($reservation->refresh()->state)->toBe('uncertain');
        expect(DB::table('hosted_checkout_sessions')->sole())->toEqual($original);
        expect($vault->locate($session->identity))->toBeNull();
        expect($vault->attach($org->id, $reservation->id, $session))->toBeNull();
        [$other, $invalid] = $this->reservation('vault-invalid-url');
        expect($vault->attach($other->id, $invalid->id, $this->syntheticSession('synthetic-other-token', 'http://checkout.example.test/unsafe')))->toBeNull();
        expect($invalid->refresh()->state)->toBe('uncertain');
        [$third, $wrongContext] = $this->reservation('vault-invalid-context');
        expect($vault->attach($third->id, $wrongContext->id, $this->syntheticSession(merchant: 'other-merchant')))->toBeNull();
        expect($wrongContext->refresh()->state)->toBe('uncertain');
        [$fourth, $ambiguous] = $this->reservation('vault-ambiguous');
        expect($vault->markUncertain($fourth->id, $ambiguous->id))->toBeTrue();
        expect($vault->markUncertain($fourth->id, $ambiguous->id))->toBeTrue();
        expect($vault->attach($fourth->id, $ambiguous->id, $session))->toBeNull();
        expect($ambiguous->refresh()->state)->toBe('uncertain');
        [$fifth, $invalidToken] = $this->reservation('vault-invalid-token');
        expect($vault->attach($fifth->id, $invalidToken->id, $this->syntheticSession('token with spaces', 'https://checkout.example.test')))->toBeNull();
        expect($invalidToken->refresh()->state)->toBe('uncertain');
        [$sixth, $invalidCredentials] = $this->reservation('vault-invalid-url-auth');
        expect($vault->attach($sixth->id, $invalidCredentials->id, $this->syntheticSession('synthetic-credential-url', 'https://fixture:fixture@checkout.example.test/session')))->toBeNull();
        expect($invalidCredentials->refresh()->state)->toBe('uncertain');
        $this->assertDatabaseCount('hosted_checkout_sessions', 1);
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_corrupt_ciphertext_and_lost_witness_never_reconstruct_identity(): void
    {
        config(['finance-hosted-checkout.lookup_key' => $this->key()]);
        $this->prepareKeyWitness();
        $vault = app(HostedCheckoutSessionVault::class);
        [$org, $reservation] = $this->reservation('vault-corrupt-ciphertext');
        $session = $this->syntheticSession();
        $this->assertNotNull($vault->attach($org->id, $reservation->id, $session));
        DB::table('hosted_checkout_sessions')->update(['external_reference' => 'corrupt-synthetic-ciphertext']);
        expect($vault->locate($session->identity))->toBeNull();
        expect($reservation->refresh()->state)->toBe('session_ready'); // Lookup is read-only.
        expect($vault->attach($org->id, $reservation->id, $session))->toBeNull();
        expect($reservation->refresh()->state)->toBe('uncertain');
        expect(DB::table('hosted_checkout_sessions')->value('external_reference'))->toBe('corrupt-synthetic-ciphertext');
        // Synthetic-only corruption simulates a lost key witness, never a permissible rotation.
        DB::table('hosted_checkout_key_witness')->delete();
        [$other, $newReservation] = $this->reservation('vault-lost-witness');
        expect($vault->attach($other->id, $newReservation->id, $this->syntheticSession('different-token')))->toBeNull();
        expect($newReservation->refresh()->state)->toBe('uncertain');
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        $this->assertDatabaseCount('hosted_checkout_sessions', 1);
        Http::assertNothingSent();
    }

    public function test_dispatching_without_exact_durable_claim_is_held_without_session(): void
    {
        [$org, $reservation] = $this->reservation('vault-claim-missing', false);
        config(['finance-hosted-checkout.lookup_key' => $this->key()]);
        $this->prepareKeyWitness();
        DB::table('hosted_checkout_reservations')->where('id', $reservation->id)->update(['state' => 'dispatching']);
        expect(app(HostedCheckoutSessionVault::class)->attach($org->id, $reservation->id, $this->syntheticSession()))->toBeNull();
        expect($reservation->refresh()->state)->toBe('uncertain');
        $this->assertDatabaseCount('hosted_checkout_sessions', 0);
        Http::assertNothingSent();
    }

    public function test_database_rejects_invalid_session_scope_duplicate_digest_and_non_single_witness(): void
    {
        config(['finance-hosted-checkout.lookup_key' => $this->key()]);
        $this->prepareKeyWitness();
        $vault = app(HostedCheckoutSessionVault::class);
        [$org, $reservation] = $this->reservation('vault-storage-constraint');
        $this->assertNotNull($vault->attach($org->id, $reservation->id, $this->syntheticSession()));
        [$other, $otherReservation] = $this->reservation('vault-storage-other');
        $row = (array) DB::table('hosted_checkout_sessions')->sole();
        unset($row['id']);
        $row['organization_id'] = $other->id;
        $row['reservation_id'] = $otherReservation->id;
        expect(fn () => DB::transaction(fn () => DB::table('hosted_checkout_sessions')->insert($row)))->toThrow(QueryException::class);
        $row['lookup_hmac'] = str_repeat('f', 64);
        $row['reservation_id'] = $reservation->id;
        expect(fn () => DB::transaction(fn () => DB::table('hosted_checkout_sessions')->insert($row)))->toThrow(QueryException::class);
        $witness = (array) DB::table('hosted_checkout_key_witness')->sole();
        $witness['id'] = 2;
        expect(fn () => DB::transaction(fn () => DB::table('hosted_checkout_key_witness')->insert($witness)))->toThrow(QueryException::class);
        expect(fn () => DB::transaction(fn () => DB::table('hosted_checkout_reservations')->update(['state' => 'paid'])))->toThrow(QueryException::class);
        $this->assertDatabaseCount('hosted_checkout_sessions', 1);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 1);
        Http::assertNothingSent();
    }
}
