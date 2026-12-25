<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Catalogue\EntitlementWindowAuthority;
use App\Contracts\Catalogue\NullEntitlementWindowAuthority;
use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutSession;
use App\Contracts\Commerce\CheckoutUnavailable;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Commerce\NullBuyerOrderAccess;
use App\Contracts\Commerce\NullHostedCheckout;
use App\Contracts\Commerce\NullVerifiedCommerceIntents;
use App\Contracts\Commerce\VerifiedCommerceIntents;
use App\Contracts\Finance\NullOrderAccessHolds;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderAccessHoldSnapshot;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Finance\ProviderClearingPolicies;
use App\Contracts\Finance\ProviderClearingPolicySnapshot;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Finance\Actions\ClaimHostedCheckout;
use Modules\Finance\Actions\CreateReviewedOrderInvoice;
use Modules\Finance\Actions\ReserveHostedCheckout;
use Modules\Finance\Models\HostedCheckoutDispatchClaim;
use Modules\Finance\Models\HostedCheckoutDispatchPreflight;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\ProviderClearingPolicyVersion;
use Modules\Finance\Services\HostedCheckoutInFlight;
use Modules\Finance\Services\HostedCheckoutSessionVault;
use Modules\Finance\Services\OrderDisputeCases;
use Modules\Finance\Services\OrderReceiptReviews;
use Modules\Finance\Services\ProviderClearingPolicyVersions;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Portal\Services\CommerceBuyerClaims;
use Modules\Portal\Services\CommerceIntents;
use Tests\Support\Commerce\DigitalOrderFixture;
use Tests\Support\Commerce\HostedCheckoutClaimFixture;
use Tests\TestCase;

final class HostedCheckoutDispatchClaimTest extends TestCase
{
    use HostedCheckoutClaimFixture, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Http::preventStrayRequests();
        config(['finance-hosted-checkout.dispatch_enabled' => false, 'finance-hosted-checkout.lookup_key' => null]);
    }

    public function test_no_authority_or_non_postgresql_never_claims_or_exposes_checkout(): void
    {
        expect((new NullBuyerOrderAccess)->lockForCheckout(User::factory()->create(), 1, 1))->toBeNull();
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic unknown claim', 'claim-unknown', 'XOF');
        $this->configuredClaim();
        expect(app(ClaimHostedCheckout::class)->handle($org, $owner, 999999))->toBeNull();
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        Http::assertNothingSent();
    }

    public function test_unposted_invoice_without_reviewed_clearing_cannot_claim_operational_dispatch(): void
    {
        [$org, , $order, , $buyer, $reservation] = $this->fixedFixture('claim-no-finance-preflight', financeReady: false);
        $this->configuredClaim();
        config(['finance-receivable.enabled' => true, 'finance-provider-capture.enabled' => true]);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        expect($reservation->refresh()->state)->toBe('reserved');
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        $this->assertDatabaseCount('hosted_checkout_dispatch_preflights', 0);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_fixed_verified_buyer_claims_once_with_exact_amount_and_key_witness(): void
    {
        [$org, , $order, , $buyer, $reservation] = $this->fixedFixture('claim-fixed');
        $this->configuredClaim();
        $buyerProof = DB::transaction(fn () => app(BuyerOrderAccess::class)->lockForCheckout($buyer, $org->id, $order->orderId));
        $this->assertNotNull($buyerProof);
        expect($buyerProof->origin)->toBe('fixed_request')->and($buyerProof->proofKind)->toBe('fixed_binding')
            ->and($buyerProof->buyerUserId)->toBe($buyer->id)->and($buyerProof->lineId)->toBe($order->lineId);
        expect(json_encode($buyerProof, JSON_THROW_ON_ERROR))->toBe('[]');
        expect(fn () => serialize($buyerProof))->toThrow(LogicException::class);
        expect(DB::transaction(fn () => app(HostedCheckoutInFlight::class)->blocksManualAllocation($org->id, 999999999)))->toBeTrue();
        expect(DB::transaction(fn () => app(HostedCheckoutInFlight::class)->blocksManualAllocation($org->id, $order->orderId)))->toBeFalse();
        $permit = app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId);
        $this->assertNotNull($permit);
        expect($permit->organizationId)->toBe($org->id)->and($permit->reservationId)->toBe($reservation->id)
            ->and($permit->request->reference)->toBe($reservation->reference)->and($permit->request->amountMinor)->toBe(1126)
            ->and($permit->request->currency)->toBe('XOF')->and($permit->context->provider)->toBe('synthetic-provider')
            ->and($reservation->refresh()->state)->toBe('dispatching');
        $claim = DB::table('hosted_checkout_dispatch_claims')->sole();
        $preflight = HostedCheckoutDispatchPreflight::query()->sole();
        expect($permit->preflightId)->toBe($preflight->id)->and($preflight->claim_id)->toBe($claim->id)
            ->and($preflight->receivable_entry_id)->toBe(DB::table('order_receivable_postings')->value('journal_entry_id'))
            ->and($preflight->clearing_policy_id)->toBe(ProviderClearingPolicyVersion::query()->sole()->id);
        expect($preflight->clearing_policy_version)->toBe(1)->and($preflight->clearing_approval_id)->toBe(ProviderClearingPolicyVersion::query()->sole()->approval_id);
        expect(fn () => $preflight->forceFill(['clearing_policy_version' => 2])->save())->toThrow(LogicException::class);
        expect(fn () => $preflight->delete())->toThrow(LogicException::class);
        expect($preflight->digital_snapshot_digest)->toBeNull()->and($preflight->digital_window_digest)->toBeNull();
        $preflightRow = $preflight->getAttributes();
        unset($preflightRow['id']);
        expect(fn () => DB::transaction(fn () => DB::table('hosted_checkout_dispatch_preflights')->insert($preflightRow)))->toThrow(QueryException::class);
        $rollback = require base_path('Modules/Finance/database/migrations/2026_12_26_000238_create_hosted_checkout_dispatch_preflights.php');
        expect(fn () => $rollback->down())->toThrow(RuntimeException::class);
        expect($claim->buyer_user_id)->toBe($buyer->id)->and($claim->buyer_origin)->toBe('fixed_request')->and($claim->proof_kind)->toBe('fixed_binding')
            ->and($claim->proof_reference)->toBe($buyerProof->proofReference)->and($claim->hold_revision)->toBe(0);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        expect(DB::transaction(fn () => app(HostedCheckoutInFlight::class)->blocksManualAllocation($org->id, $order->orderId)))->toBeTrue();
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 1);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 1);
        expect(DB::table('audit_events')->where('action', 'finance.checkout.dispatch_claimed')->count())->toBe(1);
        expect(fn () => serialize($permit))->toThrow(LogicException::class);
        $claimModel = HostedCheckoutDispatchClaim::query()->sole();
        expect($claimModel->toArray())->not->toHaveKey('buyer_user_id')->not->toHaveKey('proof_reference');
        expect(fn () => $claimModel->forceFill(['hold_revision' => 99])->save())->toThrow(LogicException::class);
        expect(fn () => $claimModel->delete())->toThrow(LogicException::class);
        $duplicate = (array) $claim;
        unset($duplicate['id']);
        expect(fn () => DB::transaction(fn () => DB::table('hosted_checkout_dispatch_claims')->insert($duplicate)))->toThrow(QueryException::class);
        $otherOrg = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other branch', 'claim-constraint-foreign', 'XOF');
        $duplicate['organization_id'] = $otherOrg->id;
        $preflightRow['organization_id'] = $otherOrg->id;
        expect(fn () => DB::transaction(fn () => DB::table('hosted_checkout_dispatch_preflights')->insert($preflightRow)))->toThrow(QueryException::class);
        expect(fn () => DB::transaction(fn () => DB::table('hosted_checkout_dispatch_claims')->insert($duplicate)))->toThrow(QueryException::class);
        // Fake protected result storage only; no call to a provider.
        $session = new CheckoutSession(new CheckoutIdentity('synthetic-provider', 'synthetic-merchant', 'sandbox', 'synthetic-claimed-token'), 'https://checkout.example.test/claimed');
        expect(app(HostedCheckoutSessionVault::class)->attach($org->id, $reservation->id, $session))->not->toBeNull();
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        // Synthetic corrupted state cannot override durable claim history or reopen manual allocation.
        DB::table('hosted_checkout_reservations')->where('id', $reservation->id)->update(['state' => 'reserved']);
        expect(DB::transaction(fn () => app(HostedCheckoutInFlight::class)->blocksManualAllocation($org->id, $order->orderId)))->toBeTrue();
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        $buyer->delete();
        expect($claimModel->refresh()->buyer_user_id)->toBeNull()->and($claimModel->proof_reference)->toBe($buyerProof->proofReference);
        expect($preflight->refresh()->claim_id)->toBe($claimModel->id);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('allocations', 0);
        Http::assertNothingSent();
    }

    public function test_finance_gates_and_revoked_clearing_policy_block_fresh_claim(): void
    {
        [$org, $actor, $order, , $buyer, $reservation] = $this->fixedFixture('claim-finance-gates');
        $this->configuredClaim();
        config(['finance-receivable.enabled' => false]);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        config(['finance-receivable.enabled' => true, 'finance-provider-capture.enabled' => false]);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        config(['finance-provider-capture.enabled' => true]);
        $version = ProviderClearingPolicyVersion::query()->sole();
        app(ProviderClearingPolicyVersions::class)->revoke($org, $actor, $order->sellerId, $version->id);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        expect($reservation->refresh()->state)->toBe('reserved');
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        $this->assertDatabaseCount('hosted_checkout_dispatch_preflights', 0);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_invalid_posting_scope_or_changed_journal_line_blocks_new_claim(): void
    {
        [$org, , $order, , $buyer, $reservation] = $this->fixedFixture('claim-corrupt-receivable');
        $this->configuredClaim();
        $posting = DB::table('order_receivable_postings')->sole();
        // Synthetic storage integrity fault: a reviewed commercial publication cannot be swapped.
        DB::table('order_receivable_policies')->where('id', $posting->policy_id)->update(['commercial_publication_hash' => str_repeat('0', 64)]);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        DB::table('order_receivable_policies')->where('id', $posting->policy_id)->update(['commercial_publication_hash' => $order->publicationHash]);
        $line = DB::table('journal_lines')->where('entry_id', $posting->journal_entry_id)->where('debit', '>', 0)->sole();
        DB::table('journal_lines')->where('id', $line->id)->update(['debit' => '1127.0000']);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        expect($reservation->refresh()->state)->toBe('reserved');
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        $this->assertDatabaseCount('hosted_checkout_dispatch_preflights', 0);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        Http::assertNothingSent();
    }

    public function test_preflight_independently_compares_clearing_mapping_to_the_posted_receivable(): void
    {
        [$org, , $order, , $buyer, $reservation] = $this->fixedFixture('claim-clearing-mismatch');
        $this->configuredClaim();
        $context = new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        $at = now()->utc()->format('Y-m-d\TH:i:sP');
        $reader = app(ProviderClearingPolicies::class);
        $approved = $reader->find($org->id, $order->sellerId, 'XOF', $context, $at);
        $this->assertNotNull($approved);
        $cash = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('role', 'cash')->sole();
        // Defensive neutral-contract test. Actual reviewed policy above remains unchanged; simulate a faulty adapter response.
        $mismatched = new ProviderClearingPolicySnapshot($approved->id, $approved->organizationId, $approved->sellerId, $approved->context,
            $approved->currency, $approved->version, $approved->clearingAccountId, $cash->id, $approved->approvalId, $approved->effectiveFrom, $approved->effectiveTo);
        $this->mock(ProviderClearingPolicies::class, function ($mock) use ($org, $order, $context, $at, $mismatched): void {
            $mock->shouldReceive('lock')->once()->with($org->id, $order->sellerId, 'XOF', Mockery::on(fn ($value): bool => $value == $context), $at)->andReturn($mismatched);
        });
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        expect($reservation->refresh()->state)->toBe('reserved');
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        $this->assertDatabaseCount('hosted_checkout_dispatch_preflights', 0);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        app()->instance(ProviderClearingPolicies::class, $reader);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->not->toBeNull();
        Http::assertNothingSent();
    }

    public function test_actual_consumed_digital_intent_and_reviewed_window_are_not_file_byte_readiness(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact digital checkout claim requires PostgreSQL authority.');
        }
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10)->startOfDay());
        [$org, $actor, , $prepared, $buyer] = DigitalOrderFixture::create('claim-digital-canonical', true, '12.5');
        $this->actingAs($buyer);
        $intentId = (string) Str::uuid();
        app(CommerceIntents::class)->accept($org, $buyer, $intentId, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
        $accepted = app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intentId);
        $this->assertNotNull($accepted);
        $order = $accepted->order;
        $reviewer = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic independent tax reviewer', 'executive_director', $actor);
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true]);
        app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, now()->addDays(10)->toDateString());
        $this->approvedFinanceFixture($org, $actor, $order, $reviewer, $activation);
        $this->fakeContext();
        $reservation = app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId);
        $this->configuredClaim();
        $this->actingAs($buyer);
        $this->travel(16)->minutes(); // Consumed accepted intent outlives its original pre-order TTL.
        expect(app(BuyerOrderAccess::class)->find($buyer, $org->id, $order->orderId))->toBeNull(); // Fixed proof is never reused.
        expect(app(ClaimHostedCheckout::class)->handle($org, User::factory()->create(), $order->orderId))->toBeNull();
        $intents = app(VerifiedCommerceIntents::class);
        app()->instance(VerifiedCommerceIntents::class, new NullVerifiedCommerceIntents);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        app()->instance(VerifiedCommerceIntents::class, $intents);
        $witness = DB::transaction(fn () => app(BuyerOrderAccess::class)->lockForCheckout($buyer, $org->id, $order->orderId));
        $this->assertNotNull($witness);
        expect($witness->origin)->toBe('digital')->and($witness->proofKind)->toBe('digital_intent')->and($witness->proofReference)->toBe($intentId)
            ->and($witness->buyerUserId)->toBe($buyer->id)->and($witness->accountId)->toBe($order->accountId)->and($witness->lineId)->toBe($order->lineId);
        $windows = app(EntitlementWindowAuthority::class);
        $window = $windows->find($org->id, $order->orderId, $order->lineId);
        $this->assertNotNull($window);
        expect($window->snapshotDigest)->toBe($accepted->snapshotDigest)->and($window->nonExpiring)->toBeTrue();
        expect($reservation->amount_minor)->toBe(1350);
        app()->instance(EntitlementWindowAuthority::class, new NullEntitlementWindowAuthority);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        app()->instance(EntitlementWindowAuthority::class, $windows);
        // Even an actual v2 window, verified buyer and approved posted Finance mapping are not full stored-byte readiness.
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        expect(DB::table('commerce_buyer_bindings')->count())->toBe(0)->and($reservation->refresh()->state)->toBe('reserved');
        $buyer->forceFill(['email' => 'changed-digital-buyer@example.test', 'email_verified_at' => now()])->save();
        expect(DB::transaction(fn () => app(BuyerOrderAccess::class)->lockForCheckout($buyer, $org->id, $order->orderId)))->toBeNull();
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        $buyer->delete();
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        $this->assertDatabaseCount('hosted_checkout_dispatch_preflights', 0);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        $this->assertDatabaseCount('payments', 0);
        Http::assertNothingSent();
    }

    public function test_disabled_key_changed_provider_and_live_mode_never_claim(): void
    {
        [$org, , $order, , $buyer, $reservation] = $this->fixedFixture('claim-operational-gate');
        $service = app(ClaimHostedCheckout::class);
        expect($service->handle($org, $buyer, $order->orderId))->toBeNull();
        $this->configuredClaim();
        $this->useHostedCheckout(new NullHostedCheckout);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        $this->fakeContext(new CheckoutContext('other-provider', 'other-merchant', 'sandbox'));
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        $this->fakeContext(new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'live'));
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        $this->fakeContext();
        config(['finance-hosted-checkout.lookup_key' => null]);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        expect($reservation->refresh()->state)->toBe('reserved');
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        [$liveOrg, , $liveOrder, , $liveBuyer, $liveReservation] = $this->fixedFixture('claim-live-pinned', new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'live'));
        $this->configuredClaim();
        expect(app(ClaimHostedCheckout::class)->handle($liveOrg, $liveBuyer, $liveOrder->orderId))->toBeNull();
        expect($liveReservation->refresh()->state)->toBe('reserved');
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        Http::assertNothingSent();
    }

    public function test_wrong_revoked_or_missing_buyer_and_unknown_hold_fail_closed(): void
    {
        [$org, $actor, $order, , $buyer, $reservation] = $this->fixedFixture('claim-buyer-gate');
        $this->configuredClaim();
        expect(app(ClaimHostedCheckout::class)->handle($org, User::factory()->create(), $order->orderId))->toBeNull();
        $other = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other seller', 'claim-foreign-seller', 'XOF');
        expect(app(ClaimHostedCheckout::class)->handle($other, $buyer, $order->orderId))->toBeNull();
        $holdAuthority = app(OrderAccessHolds::class);
        app()->instance(OrderAccessHolds::class, new NullOrderAccessHolds);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        $this->mock(OrderAccessHolds::class, fn ($mock) => $mock->shouldReceive('lock')->with($org->id, $order->orderId)->andReturn(new OrderAccessHoldSnapshot($org->id, $order->orderId, $order->lineId + 1, 0, 0)));
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        app()->instance(OrderAccessHolds::class, $holdAuthority);
        $binding = app(BuyerOrderAccess::class)->find($buyer, $org->id, $order->orderId);
        $this->assertNotNull($binding);
        app(CommerceBuyerClaims::class)->revokeBinding($org, $actor, $order->orderId, $binding->bindingId);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        expect($reservation->refresh()->state)->toBe('reserved');
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        Http::assertNothingSent();
    }

    public function test_actual_dispute_hold_then_dismissal_preserves_revision_and_allows_only_known_zero(): void
    {
        [$org, $actor, $order, $reviewer, $buyer] = $this->fixedFixture('claim-case-hold');
        $this->configuredClaim();
        $service = app(OrderDisputeCases::class);
        $case = $service->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'source_discrepancy');
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        $review = $service->review($org, $reviewer, $case->id);
        $service->decide($org, $reviewer, $case->id, $review->binding, 'dismiss');
        $holds = app(OrderAccessHolds::class)->active($org->id, $order->orderId);
        expect($holds?->activeCount)->toBe(0)->and($holds?->revision)->toBe(2);
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->not->toBeNull();
        expect(DB::table('hosted_checkout_dispatch_claims')->value('hold_revision'))->toBe(2);
        Http::assertNothingSent();
    }

    public function test_actual_default_resolver_is_unavailable_not_a_fallback_provider(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact checkout reservation requires PostgreSQL authority.');
        }
        [$org, $actor, $order, $reviewer] = $this->acceptedOrderFixture('claim-default-provider');
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true, 'commerce-checkout.provider' => null]);
        app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, now()->addDays(10)->toDateString());
        expect(app(HostedCheckoutResolver::class)->selected())->toBeInstanceOf(NullHostedCheckout::class);
        expect(fn () => app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId))->toThrow(CheckoutUnavailable::class);
        $this->assertDatabaseCount('hosted_checkout_reservations', 0);
        Http::assertNothingSent();
    }

    public function test_existing_lookup_witness_wrong_key_blocks_new_claim_without_mutating_slot(): void
    {
        [$org, , $order, , $buyer] = $this->fixedFixture('claim-key-a');
        $this->configuredClaim();
        $correct = config('finance-hosted-checkout.lookup_key');
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->not->toBeNull();
        [$other, , $otherOrder, , $otherBuyer, $otherReservation] = $this->fixedFixture('claim-key-b');
        $this->configuredClaim(); // Different synthetic CSPRNG key; must never replace the global witness.
        expect(app(ClaimHostedCheckout::class)->handle($other, $otherBuyer, $otherOrder->orderId))->toBeNull();
        expect($otherReservation->refresh()->state)->toBe('reserved');
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 1);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 1);
        config(['finance-hosted-checkout.lookup_key' => $correct]);
        expect(app(ClaimHostedCheckout::class)->handle($other, $otherBuyer, $otherOrder->orderId))->not->toBeNull();
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 2);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 1);
        Http::assertNothingSent();
    }

    public function test_lost_lookup_witness_with_committed_claim_and_no_session_never_rekeys(): void
    {
        [$org, , $order, , $buyer] = $this->fixedFixture('claim-lost-witness-a');
        $this->configuredClaim();
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->not->toBeNull();
        $this->assertDatabaseCount('hosted_checkout_sessions', 0);
        // Simulate corruption of the infrastructure witness while an external outcome could be unknown.
        DB::table('hosted_checkout_key_witness')->delete();
        [$other, , $otherOrder, , $otherBuyer, $otherReservation] = $this->fixedFixture('claim-lost-witness-b');
        $this->configuredClaim();
        expect(app(ClaimHostedCheckout::class)->handle($other, $otherBuyer, $otherOrder->orderId))->toBeNull();
        expect($otherReservation->refresh()->state)->toBe('reserved');
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 1);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        Http::assertNothingSent();
    }

    public function test_pending_manual_receipt_and_changed_partial_balance_prevent_claim(): void
    {
        [$org, $actor, $order, $reviewer, $buyer, $reservation] = $this->fixedFixture('claim-manual-evidence');
        $this->configuredClaim();
        [$bank, $transaction] = $this->matchedReceiptFixture($org, $actor, $order, '600.0000', 'SYNTHETIC-BEFORE-HOST-CLAIM');
        $receipts = app(OrderReceiptReviews::class);
        $review = $receipts->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-REVIEW');
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        $proof = $receipts->review($org, $reviewer, $review->id);
        $receipts->decide($org, $reviewer, $review->id, $proof['binding'], 'approved');
        expect(app(OrderBilling::class)->find($org->id, $order->orderId)?->remaining)->toBe('526.0000');
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        expect($reservation->refresh()->state)->toBe('reserved');
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        $this->assertDatabaseCount('hosted_checkout_key_witness', 0);
        Http::assertNothingSent();
    }
}
