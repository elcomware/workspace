<?php

use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Commerce\CheckoutBuyerWitness;
use App\Contracts\Commerce\CheckoutConfigurationIdentity;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Learning\ClientLearningAccessRecords;
use App\Contracts\Learning\TrainingCheckoutSeatAuthority;
use App\Contracts\Learning\VerifiedTrainingCheckoutConsents;
use App\Contracts\Sales\TrainingOrderAcceptance;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Finance\Actions\AddSubAccount;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\CreateReviewedOrderInvoice;
use Modules\Finance\Actions\PostReviewedOrderReceivable;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\AutomaticCheckoutPolicies;
use Modules\Finance\Services\AutomaticCheckoutPolicyRegister;
use Modules\Finance\Services\CheckoutTrainingEvidence;
use Modules\Finance\Services\OrderDisputeCases;
use Modules\Finance\Services\OrderIncomeScope;
use Modules\Finance\Services\OrderReceiptReviews;
use Modules\Finance\Services\OrderReceivablePolicies;
use Modules\Finance\Services\ProviderClearingPolicyVersions;
use Modules\Learning\Actions\ConfigurePaidLearningOffering;
use Modules\Learning\Actions\CreateCurriculumNode;
use Modules\Learning\Actions\CreateLearningOffering;
use Modules\Learning\Actions\OpenLearningOffering;
use Modules\Learning\Actions\PublishCurriculumRelease;
use Modules\Learning\Actions\RequestLearningRegistration;
use Modules\Learning\Actions\ReviewCurriculumTranslation;
use Modules\Learning\Actions\SaveCurriculumTranslation;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Services\LearnerAccess;
use Modules\Learning\Services\PaidLearningSeats;
use Modules\Learning\Services\TrainingCheckoutConsents;
use Modules\Portal\Services\CommerceBuyerClaims;
use Modules\Sales\Actions\CreateContact;
use Modules\Sales\Actions\RequestOrder;
use Modules\Sales\Actions\ReviewOrder;
use Tests\Support\Commerce\OrderBillingFixture;
use Tests\TestCase;

final class PaidLearningSeatTest extends TestCase
{
    use OrderBillingFixture, RefreshDatabase;

    public function test_distinct_verified_participant_claim_requires_exact_actual_settlement(): void
    {
        $this->paidJourney(false);
    }

    public function test_late_verified_payment_cannot_claim_an_expired_seat(): void
    {
        $this->paidJourney(true);
    }

    public function test_self_paced_consent_is_exact_private_buyer_bound_and_not_a_seat_or_payment(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact commerce authority requires PostgreSQL.');
        }
        [$org, $actor, $order] = $this->acceptedOrderFixture('synthetic-training-consent', 'training');
        $offering = $this->offering($org, $actor);
        app(ConfigurePaidLearningOffering::class)->handle($org, $actor, $offering->id, str_replace('_', '-', $order->offerCode), $order->currency, 60, 30);
        app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
        $buyer = User::factory()->create();
        $participant = User::factory()->create();
        $service = app(TrainingCheckoutConsents::class);
        $this->actingAs($actor->user);
        expect($service->begin($actor->user, $offering->public_key, $participant->email))->toBeNull();
        $this->actingAs($buyer);
        expect($service->begin($buyer, $offering->public_key, 'not-an-email'))->toBeNull();
        $preview = $service->begin($buyer, $offering->public_key, $participant->email);
        expect($preview)->not->toBeNull()->and($preview->acceptedAt)->toBeNull()->and($preview->purchase->total)->toBe($order->total)->and($preview->releaseId)->toBe($offering->release_id)->and(json_encode($preview))->toBe('[]');
        expect($service->begin($buyer, $offering->public_key, $participant->email)?->intentId)->toBe($preview->intentId);
        expect($service->confirm($buyer, $preview->intentId, str_repeat('0', 64)))->toBeNull();
        $this->actingAs($participant);
        expect($service->confirm($participant, $preview->intentId, $preview->digest))->toBeNull();
        $this->actingAs($buyer);
        $accepted = $service->confirm($buyer, $preview->intentId, $preview->digest);
        expect($accepted)->not->toBeNull()->and($accepted->acceptedAt)->not->toBeNull();
        expect($service->confirm($buyer, $preview->intentId, $preview->digest)?->acceptedAt)->toBe($accepted->acceptedAt);
        $proof = DB::transaction(fn () => app(VerifiedTrainingCheckoutConsents::class)->lock($org, $buyer, $preview->intentId));
        expect($proof?->digest)->toBe($preview->digest);
        expect(DB::table('learning_paid_seats')->count())->toBe(0)
            ->and(DB::table('learning_grants')->count())->toBe(0)
            ->and(DB::table('sales_orders')->count())->toBe(1);
        $stored = DB::table('learning_checkout_intents')->where('id', $preview->intentId)->sole();
        expect($stored->participant_fingerprint)->not->toBe($participant->email);
        expect(fn () => serialize($preview))->toThrow(LogicException::class);
        $originalEmail = $buyer->email;
        $buyer->forceFill(['email' => 'changed-training-buyer@example.test', 'email_verified_at' => now()])->save();
        expect(DB::transaction(fn () => app(VerifiedTrainingCheckoutConsents::class)->lock($org, $buyer, $preview->intentId)))->toBeNull();
        $buyer->forceFill(['email' => $originalEmail, 'email_verified_at' => now()])->save();

        $this->travel(61)->minutes();
        expect(DB::transaction(fn () => app(VerifiedTrainingCheckoutConsents::class)->lock($org, $buyer, $preview->intentId)))->toBeNull();
        $this->travelBack();
        DB::table('learning_paid_policies')->where('organization_id', $org->id)->where('offering_id', $offering->id)->update(['publication_hash' => str_repeat('0', 64)]);
        expect($service->confirm($buyer, $preview->intentId, $preview->digest))->toBeNull();
    }

    public function test_verified_training_order_and_capacity_hold_commit_together_without_payment(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact commerce authority requires PostgreSQL.');
        }
        [$org, $actor, $fixtureOrder] = $this->acceptedOrderFixture('synthetic-training-order', 'training');
        $offering = $this->offering($org, $actor);
        app(ConfigurePaidLearningOffering::class)->handle($org, $actor, $offering->id, str_replace('_', '-', $fixtureOrder->offerCode), $fixtureOrder->currency, 60, 30);
        app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
        $buyer = User::factory()->create();
        $participant = User::factory()->create();
        $other = User::factory()->create();
        $consents = app(TrainingCheckoutConsents::class);
        $acceptance = app(TrainingOrderAcceptance::class);
        $this->actingAs($buyer);
        expect(app(PaidLearningSeats::class)->remainingSeats($offering))->toBe($offering->capacity);
        $preview = $consents->begin($buyer, $offering->public_key, $participant->email);
        expect($preview)->not->toBeNull();
        if ($preview === null) {
            throw new RuntimeException('No consent preview.');
        }
        expect($acceptance->accept($org, $buyer, $preview->intentId))->toBeNull();
        $consents->confirm($buyer, $preview->intentId, $preview->digest);
        $reservation = $acceptance->accept($org, $buyer, $preview->intentId);
        expect($reservation)->not->toBeNull();
        if ($reservation === null) {
            throw new RuntimeException('No accepted training reservation.');
        }
        expect($reservation->order->origin)->toBe('training')
            ->and($reservation->order->total)->toBe($fixtureOrder->total)
            ->and($reservation->state)->toBe('held')
            ->and(DB::table('learning_paid_seats')->where('order_id', $reservation->order->orderId)->count())->toBe(1)
            ->and(DB::table('learning_grants')->count())->toBe(0);
        expect(app(PaidLearningSeats::class)->remainingSeats($offering))->toBe($offering->capacity - 1);
        $proof = DB::transaction(fn () => app(BuyerOrderAccess::class)->lockForCheckout($buyer, $org->id, $reservation->order->orderId));
        expect($proof?->origin)->toBe('training')->and($proof?->proofKind)->toBe('training_intent');
        expect(DB::transaction(fn () => app(BuyerOrderAccess::class)->lockForCheckout($other, $org->id, $reservation->order->orderId)))->toBeNull();
        $repeat = $acceptance->accept($org, $buyer, $preview->intentId);
        expect($repeat?->order->orderId)->toBe($reservation->order->orderId);
        if ($repeat === null || $repeat->claimToken === null) {
            throw new RuntimeException('No recoverable claim token.');
        }
        expect(app(PaidLearningSeats::class)->reserve($buyer, $offering->public_key, $reservation->order->orderId, $other->email))->toBeNull();
        expect(app(PaidLearningSeats::class)->claim($participant, $repeat->seatReference, $repeat->claimToken)['state'])->toBe('awaiting_payment');
        $this->actingAs($other);
        $second = $consents->begin($other, $offering->public_key, $other->email);
        if ($second === null) {
            throw new RuntimeException('No second consent preview.');
        }
        $consents->confirm($other, $second->intentId, $second->digest);
        expect(fn () => $acceptance->accept($org, $other, $second->intentId))->toThrow(ValidationException::class);
        expect(DB::table('sales_orders')->count())->toBe(2)->and(DB::table('learning_paid_seats')->count())->toBe(1)->and(DB::table('learning_grants')->count())->toBe(0);
        // Simulate a missing synthetic hold after acceptance; never rebuild it on replay.
        DB::table('learning_paid_seats')->where('organization_id', $org->id)->where('order_id', $reservation->order->orderId)->delete();
        $this->actingAs($buyer);
        expect($acceptance->accept($org, $buyer, $preview->intentId))->toBeNull();
        expect(app(PaidLearningSeats::class)->reserve($buyer, $offering->public_key, $reservation->order->orderId, $participant->email))->toBeNull();
        expect(DB::table('learning_paid_seats')->count())->toBe(0);
    }

    public function test_training_checkout_evidence_requires_exact_current_unexpired_seat(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact commerce authority requires PostgreSQL.');
        }
        [$org, $actor, $fixtureOrder] = $this->acceptedOrderFixture('synthetic-training-checkout-evidence', 'training');
        $offering = $this->offering($org, $actor);
        app(ConfigurePaidLearningOffering::class)->handle($org, $actor, $offering->id, str_replace('_', '-', $fixtureOrder->offerCode), $fixtureOrder->currency, 60, 30);
        app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
        $buyer = User::factory()->create();
        $participant = User::factory()->create();
        $other = User::factory()->create();
        $consents = app(TrainingCheckoutConsents::class);
        $this->actingAs($buyer);
        $preview = $consents->begin($buyer, $offering->public_key, $participant->email);
        if ($preview === null) {
            throw new RuntimeException('No consent preview.');
        }
        $consents->confirm($buyer, $preview->intentId, $preview->digest);
        $reservation = app(TrainingOrderAcceptance::class)->accept($org, $buyer, $preview->intentId);
        if ($reservation === null) {
            throw new RuntimeException('No accepted training seat.');
        }
        $order = $reservation->order;
        $authority = app(TrainingCheckoutSeatAuthority::class);
        $read = fn (User $candidate) => DB::transaction(fn () => $authority->lock($org, $candidate, $order));
        $current = $read($buyer);
        expect($current)->not->toBeNull()
            ->and($current?->orderId)->toBe($order->orderId)
            ->and($current?->lineId)->toBe($order->lineId)
            ->and($current?->offeringId)->toBe($offering->id)
            ->and($current?->releaseId)->toBe($offering->release_id)
            ->and($current?->digest)->toMatch('/^[a-f0-9]{64}$/');
        $buyerProof = DB::transaction(fn () => app(BuyerOrderAccess::class)->lockForCheckout($buyer, $org->id, $order->orderId));
        if ($buyerProof === null) {
            throw new RuntimeException('No verified buyer proof.');
        }
        $finance = app(CheckoutTrainingEvidence::class);
        expect(DB::transaction(fn () => $finance->resolve($order, $buyerProof))?->digest)->toBe($current?->digest);
        $wrong = new CheckoutBuyerWitness($org->id, $order->orderId, $order->lineId, $order->accountId, $other->id, 'training', 'training_intent', $buyerProof->proofReference);
        expect(DB::transaction(fn () => $finance->resolve($order, $wrong)))->toBeNull();
        expect($read($buyer)?->digest)->toBe($current?->digest)
            ->and($read($other))->toBeNull()
            ->and($read($participant))->toBeNull();
        $seat = DB::table('learning_paid_seats')->where('order_id', $order->orderId)->first();
        expect($seat)->not->toBeNull();
        expect(json_encode($current))->toBe('[]');
        expect(fn () => serialize($current))->toThrow(LogicException::class);
        // Scratch fixture only: advance beyond the actual capacity reservation.
        $before = now();
        $this->travel(61)->minutes();
        expect($read($buyer))->toBeNull();
        $this->travelTo($before);
        expect($read($buyer)?->digest)->toBe($current?->digest);
        DB::table('learning_offerings')->where('id', $offering->id)->update(['capacity' => 2]);
        expect($read($buyer))->toBeNull();
        expect(DB::table('learning_grants')->count())->toBe(0);
    }

    public function test_training_income_mapping_is_independently_reviewed_and_not_a_fixed_request_mapping(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact commerce authority requires PostgreSQL.');
        }
        [$org, $actor, $fixtureOrder, $reviewer] = $this->acceptedOrderFixture('synthetic-training-income-scope', 'training');
        $offering = $this->offering($org, $actor);
        app(ConfigurePaidLearningOffering::class)->handle($org, $actor, $offering->id, str_replace('_', '-', $fixtureOrder->offerCode), $fixtureOrder->currency, 60, 30);
        app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
        $buyer = User::factory()->create();
        $this->actingAs($buyer);
        $consent = app(TrainingCheckoutConsents::class);
        $preview = $consent->begin($buyer, $offering->public_key, $buyer->email);
        if ($preview === null) {
            throw new RuntimeException('No consent preview.');
        }
        $consent->confirm($buyer, $preview->intentId, $preview->digest);
        $hold = app(TrainingOrderAcceptance::class)->accept($org, $buyer, $preview->intentId);
        if ($hold === null) {
            throw new RuntimeException('No training seat.');
        }
        $order = $hold->order;
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        app(ApplyChartOfAccounts::class)->handle($org, $order->sellerId);
        $accounts = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->whereIn('role', ['receivable', 'sales', 'vat_collected'])->pluck('id', 'role');
        $policies = app(OrderReceivablePolicies::class);
        $fixed = $policies->submitForOrder($org, $actor, $fixtureOrder->orderId, $activation, $accounts['receivable'], $accounts['sales'], $accounts['vat_collected'], $reviewer->id, null);
        $fixed = $policies->decide($org, $reviewer, $order->sellerId, $fixed->id, $fixed->binding, 'approved');
        $training = $policies->submitForOrder($org, $actor, $order->orderId, $activation, $accounts['receivable'], $accounts['sales'], $accounts['vat_collected'], $reviewer->id, null);
        expect($training->commercial_origin)->toBe('training')
            ->and($training->scope_key)->not->toBe($fixed->scope_key)
            ->and($training->status)->toBe('pending');
        $training = $policies->decide($org, $reviewer, $order->sellerId, $training->id, $training->binding, 'approved');
        expect($training->status)->toBe('approved')
            ->and(OrderIncomeScope::matches($training, $order))->toBeTrue()
            ->and(OrderIncomeScope::matches($fixed, $order))->toBeFalse()
            ->and(OrderIncomeScope::matches($training, $fixtureOrder))->toBeFalse();
        $context = new CheckoutContext('synthetic-training-provider', 'synthetic-merchant', 'sandbox');
        $receivable = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('role', 'receivable')->sole();
        $clearing = app(AddSubAccount::class)->handle($org, $actor, $order->sellerId, $receivable->id, $receivable->code.'99', 'Synthetic training clearing');
        $versions = app(ProviderClearingPolicyVersions::class);
        $version = $versions->submit($org, $actor, $order->sellerId, $context, $clearing->id, $receivable->id, today()->toDateString(), null, $reviewer->id, null);
        $versions->decide($org, $reviewer, $order->sellerId, $version->id, $version->binding, 'approved');
        $this->mock(CheckoutConfigurationIdentity::class, fn ($mock) => $mock->shouldReceive('forCurrency')->with('XOF')->andReturn($context));
        config(['finance-hosted-checkout.automatic_preparation_enabled' => true, 'finance-provider-capture.enabled' => true]);
        $automatic = app(AutomaticCheckoutPolicies::class);
        $register = app(AutomaticCheckoutPolicyRegister::class);
        expect($register->options($org, $actor, $order->sellerId, $training->id)['source']['id'])->toBe($order->orderId);
        $policy = $automatic->submit($org, $actor, $order->orderId, $training->id, $version->id, today()->toDateString(), today()->addDays(5)->toDateString(), 0, 'en', $reviewer->id, null);
        expect(DB::transaction(fn () => $automatic->lockForOrder($org, $order)))->toBeNull();
        $automatic->decide($org, $reviewer, $policy->id, $policy->binding, 'approved');
        expect(DB::transaction(fn () => $automatic->lockForOrder($org, $order))?->id)->toBe($policy->id)
            ->and(DB::transaction(fn () => $automatic->lockForOrder($org, $fixtureOrder)))->toBeNull();
        $automatic->revoke($org, $actor, $policy->id);
        expect(DB::transaction(fn () => $automatic->lockForOrder($org, $order)))->toBeNull();
        expect(DB::table('order_invoice_bindings')->count())->toBe(0)
            ->and(DB::table('hosted_checkout_reservations')->count())->toBe(0)
            ->and(DB::table('learning_grants')->count())->toBe(0);
    }

    public function test_reverified_buyer_epoch_cannot_replay_old_training_consent_or_checkout(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact commerce authority requires PostgreSQL.');
        }
        [$org, $actor, $fixture] = $this->acceptedOrderFixture('synthetic-training-buyer-epoch', 'training');
        $offering = $this->offering($org, $actor);
        app(ConfigurePaidLearningOffering::class)->handle($org, $actor, $offering->id, str_replace('_', '-', $fixture->offerCode), $fixture->currency, 60, 30);
        app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
        $buyer = User::factory()->create();
        $this->actingAs($buyer);
        $consents = app(TrainingCheckoutConsents::class);
        $preview = $consents->begin($buyer, $offering->public_key, $buyer->email);
        if ($preview === null) {
            throw new RuntimeException('No consent.');
        }
        $consents->confirm($buyer, $preview->intentId, $preview->digest);
        $reservation = app(TrainingOrderAcceptance::class)->accept($org, $buyer, $preview->intentId);
        if ($reservation === null) {
            throw new RuntimeException('No held reservation.');
        }
        $id = $reservation->order->orderId;
        expect(DB::transaction(fn () => app(BuyerOrderAccess::class)->lockForCheckout($buyer, $org->id, $id)))->not->toBeNull();
        $this->travel(1)->minutes();
        $buyer->forceFill(['email_verified_at' => now()])->save();
        expect(DB::transaction(fn () => app(BuyerOrderAccess::class)->lockForCheckout($buyer, $org->id, $id)))->toBeNull()
            ->and($consents->confirm($buyer, $preview->intentId, $preview->digest))->toBeNull()
            ->and($consents->consumedForOrders($org, $buyer, [$id]))->toBe([])
            ->and(app(TrainingOrderAcceptance::class)->accept($org, $buyer, $preview->intentId))->toBeNull();
        $fresh = $consents->begin($buyer, $offering->public_key, $buyer->email);
        expect($fresh)->not->toBeNull()->and($fresh?->intentId)->not->toBe($preview->intentId);
        expect(DB::table('sales_orders')->count())->toBe(2)
            ->and(DB::table('learning_grants')->count())->toBe(0);
    }

    private function paidJourney(bool $late): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact commerce authority requires PostgreSQL.');
        }
        [$org, $actor, $order, $reviewer] = $this->acceptedOrderFixture($late ? 'synthetic-late-learning' : 'synthetic-paid-learning', 'training');
        $offering = $this->offering($org, $actor);
        app(ConfigurePaidLearningOffering::class)->handle($org, $actor, $offering->id, str_replace('_', '-', $order->offerCode), $order->currency, 60, 30);
        app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
        $participant = User::factory()->create();
        expect(fn () => app(RequestLearningRegistration::class)->handle($participant, $offering->public_key))->toThrow(ValidationException::class);
        $contact = app(CreateContact::class)->handle($org, $actor, ['account_id' => $order->accountId, 'name' => 'Synthetic payer', 'email' => 'training-buyer@example.test', 'phone' => null, 'job_title' => null, 'consented' => false]);
        $claims = app(CommerceBuyerClaims::class);
        $proof = $claims->prepare($org, $actor, $order->orderId, $contact->id, true);
        $buyer = User::query()->where('email', $contact->email)->sole();
        $buyer->forceFill(['email_verified_at' => now()])->save();
        $claims->accept($org, $buyer, $order->orderId, $proof->id, hash('sha256', $proof->token()));
        $seats = app(PaidLearningSeats::class);
        expect($seats->reserve($participant, $offering->public_key, $order->orderId, $participant->email))->toBeNull();
        $hold = $seats->reserve($buyer, $offering->public_key, $order->orderId, $participant->email);
        expect($hold)->not->toBeNull();
        $path = '/portal/learning/register/'.$offering->public_key;
        $this->withoutVite()->actingAs($buyer)->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('offering.paid.total', $order->total));
        $response = $this->postJson($path.'/reserve', ['orderReference' => $order->reference, 'participantEmail' => $participant->email])->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
        $hold = $response->json();
        expect($seats->reserve($buyer, $offering->public_key, $order->orderId, 'other-participant@example.test'))->toBeNull();
        $secondOrder = app(RequestOrder::class)->handle($org, $actor, $order->accountId, str_replace('_', '-', $order->offerCode), $order->currency, $order->purchasePolicyId, (string) Str::uuid());
        $confirmed = app(ReviewOrder::class)->confirm($org, $actor, $secondOrder, 1);
        app(ReviewOrder::class)->accept($org, $actor, $confirmed, 2, now()->toDateString(), 'SYNTHETIC-SECOND-SEAT');
        $secondProof = $claims->prepare($org, $actor, $secondOrder->id, $contact->id, true);
        $claims->accept($org, $buyer, $secondOrder->id, $secondProof->id, hash('sha256', $secondProof->token()));
        $wait = $seats->reserve($buyer, $offering->public_key, $secondOrder->id, 'other-participant@example.test');
        expect($wait['state'])->toBe('waitlisted')->and($wait['token'])->toBeNull();
        $waitId = DB::table('learning_paid_seats')->where('reference', $wait['reference'])->value('id');
        $queuePath = "/work/{$org->slug}/learning/offerings/{$offering->id}/paid-seats";
        $this->actingAs($actor->user)->getJson($queuePath.'?seat='.$waitId)->assertOk()->assertJsonPath('selected.state', 'waitlisted')->assertJsonPath('selected.paymentVerified', false)->assertJsonMissingPath('selected.claim_digest')->assertJsonMissingPath('selected.participant_fingerprint');
        $this->actingAs($participant)->getJson($queuePath)->assertNotFound();
        expect(fn () => $seats->decide($org, $actor, (int) $waitId, 0, 'promote', 'Seat allocation'))->toThrow(ValidationException::class);
        expect($seats->claim($buyer, $hold['reference'], $hold['token']))->toBeNull();
        expect($seats->claim($participant, $hold['reference'], $hold['token'])['state'])->toBe('awaiting_payment');
        expect(DB::table('learning_grants')->count())->toBe(0);
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true, 'finance-receivable.enabled' => true]);
        app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, '2026-06-20');
        app(ApplyChartOfAccounts::class)->handle($org, $order->sellerId);
        $accounts = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->whereIn('role', ['receivable', 'sales', 'vat_collected'])->pluck('id', 'role');
        $policies = app(OrderReceivablePolicies::class);
        $policy = $policies->submitForOrder($org, $actor, $order->orderId, $activation, $accounts['receivable'], $accounts['sales'], $accounts['vat_collected'], $reviewer->id, null);
        $policies->decide($org, $reviewer, $order->sellerId, $policy->id, $policy->binding, 'approved');
        app(PostReviewedOrderReceivable::class)->handle($org, $actor, $order->orderId, $policy->id);
        [$bank, $tx] = $this->matchedReceiptFixture($org, $actor, $order, $order->total, 'SYNTHETIC-TRAINING-RECEIPT');
        $reviews = app(OrderReceiptReviews::class);
        $receipt = $reviews->submit($org, $actor, $order->orderId, $bank->id, $tx->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-TRAINING-RECEIPT');
        expect(app(OrderSettlementAuthority::class)->find($org->id, $order->orderId))->toBeNull();
        if ($late) {
            $this->travel(61)->minutes();
            $seats->decide($org, $actor, (int) $waitId, 0, 'promote', 'Original hold expired.');
            $newHold = $seats->reserve($buyer, $offering->public_key, $secondOrder->id, 'other-participant@example.test');
            expect($newHold['state'])->toBe('held')->and($newHold['token'])->not->toBeNull();
        }
        $reviews->decide($org, $reviewer, $receipt->id, $receipt->binding, 'approved');
        expect(app(OrderSettlementAuthority::class)->find($org->id, $order->orderId))->not->toBeNull();
        $claimed = $this->actingAs($participant)->postJson($path.'/claim', ['reference' => $hold['reference'], 'token' => $hold['token']])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
        if ($late) {
            expect($claimed['state'])->toBe('review_required')->and(DB::table('learning_grants')->count())->toBe(0);
            expect($seats->reserve($buyer, $offering->public_key, $order->orderId, $participant->email)['state'])->toBe('review_required');
            expect(DB::table('learning_paid_seats')->where('state', 'review_required')->count())->toBe(1);

            return;
        }
        expect($claimed['state'])->toBe('claimed')->and($claimed['grantId'])->toBeInt();
        expect($seats->claim($participant, $hold['reference'], $hold['token'])['grantId'])->toBe($claimed['grantId']);
        expect(app(LearnerAccess::class)->active($participant, $claimed['grantId']))->not->toBeNull();
        $accessRecords = app(ClientLearningAccessRecords::class)->read($org, $participant->id, true, 1);
        expect($accessRecords['rows'][0]['state'])->toBe('payment_check')->and($accessRecords['rows'][0]['grantId'])->toBe($claimed['grantId']);
        expect(app(LearnerAccess::class)->active($buyer, $claimed['grantId']))->toBeNull();
        $disputes = app(OrderDisputeCases::class);
        $dispute = $disputes->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'source_discrepancy');
        expect(app(LearnerAccess::class)->active($participant, $claimed['grantId']))->toBeNull();
        $changePath = '/work/'.$org->slug.'/access/client-accounts/'.$participant->id.'/learning/'.$claimed['grantId'];
        $this->actingAs($actor->user)->postJson($changePath, ['decision' => 'suspend', 'expected_state' => 'active', 'expected_revision' => 0, 'reason' => 'Synthetic administrative pause'])->assertRedirect();
        $this->postJson($changePath, ['decision' => 'resume', 'expected_state' => 'suspended', 'expected_revision' => 1, 'reason' => 'Synthetic administrative resume'])->assertRedirect();
        expect(app(LearnerAccess::class)->active($participant, $claimed['grantId']))->toBeNull();
        $disputes->decide($org, $reviewer, $dispute->id, $dispute->binding, 'dismiss');
        expect(app(LearnerAccess::class)->active($participant, $claimed['grantId']))->not->toBeNull();
        expect(DB::table('learning_grants')->count())->toBe(1);
        expect(DB::table('memberships')->where('user_id', $participant->id)->exists())->toBeFalse();
    }

    private function offering(Organization $org, Membership $actor): LearningOffering
    {
        $parent = null;
        foreach (['course', 'module', 'unit', 'lesson'] as $kind) {
            $node = app(CreateCurriculumNode::class)->handle($org, $actor, $parent, $kind, 'en');
            $translation = app(SaveCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', 0, $kind, 'Notes');
            app(ReviewCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', $translation->revision);
            $parent = $node->id;
            if ($kind === 'course') {
                $root = $node->id;
            }
        }
        $release = app(PublishCurriculumRelease::class)->handle($org, $actor, $root, ['en'], 0);

        return app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $release->root_node_id, 'en', 'self_paced', 1, null, null);
    }
}
