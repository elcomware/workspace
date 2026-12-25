<?php

use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Commerce\CheckoutBuyerWitness;
use App\Contracts\Commerce\CheckoutConfigurationIdentity;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Sales\TrainingOrderAcceptance;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Actions\AddSubAccount;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\ClaimHostedCheckout;
use Modules\Finance\Actions\CreateReviewedOrderInvoice;
use Modules\Finance\Models\AutomaticCheckoutExecution;
use Modules\Finance\Models\HostedCheckoutDispatchPreflight;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\AutomaticBuyerCheckoutPreparation;
use Modules\Finance\Services\AutomaticCheckoutExecutionEvidence;
use Modules\Finance\Services\AutomaticCheckoutPolicies;
use Modules\Finance\Services\CheckoutDispatchAuthority;
use Modules\Finance\Services\CheckoutPurposePreflight;
use Modules\Finance\Services\OrderReceivablePolicies;
use Modules\Finance\Services\ProviderClearingPolicyVersions;
use Modules\Learning\Actions\ConfigurePaidLearningOffering;
use Modules\Learning\Actions\CreateCurriculumNode;
use Modules\Learning\Actions\CreateLearningOffering;
use Modules\Learning\Actions\OpenLearningOffering;
use Modules\Learning\Actions\PublishCurriculumRelease;
use Modules\Learning\Actions\ReviewCurriculumTranslation;
use Modules\Learning\Actions\SaveCurriculumTranslation;
use Modules\Learning\Services\TrainingCheckoutConsents;
use Tests\Support\Commerce\HostedCheckoutClaimFixture;
use Tests\TestCase;

final class IntegratedTrainingCheckoutPreparationTest extends TestCase
{
    use DatabaseTruncation, HostedCheckoutClaimFixture;

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->truncateDatabaseTables();
        }
        parent::tearDown();
    }

    public function test_native_training_preparation_uses_reviewed_scope_and_active_hold_without_provider_io(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Actual automatic Finance transactions require PostgreSQL.');
        }
        Http::fake();
        Http::preventStrayRequests();
        [$org, $actor, $exemplar, $reviewer] = $this->acceptedOrderFixture('training-auto-preparation', 'training');
        $parent = null;
        $root = null;
        foreach (['course', 'module', 'unit', 'lesson'] as $kind) {
            $node = app(CreateCurriculumNode::class)->handle($org, $actor, $parent, $kind, 'en');
            $root ??= $node->id;
            $translation = app(SaveCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', 0, $kind, 'Notes');
            app(ReviewCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', $translation->revision);
            $parent = $node->id;
        }
        if ($root === null) {
            throw new RuntimeException('No course.');
        }
        $release = app(PublishCurriculumRelease::class)->handle($org, $actor, $root, ['en'], 0);
        $offering = app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $release->root_node_id, 'en', 'self_paced', 2, null, null);
        app(ConfigurePaidLearningOffering::class)->handle($org, $actor, $offering->id, str_replace('_', '-', $exemplar->offerCode), $exemplar->currency, 60, 30);
        app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
        $buyer = User::factory()->create();
        $participant = User::factory()->create();
        $this->actingAs($buyer);
        $consents = app(TrainingCheckoutConsents::class);
        $quote = $consents->begin($buyer, $offering->public_key, $participant->email);
        if ($quote === null) {
            throw new RuntimeException('No quote.');
        }
        $consents->confirm($buyer, $quote->intentId, $quote->digest);
        $seat = app(TrainingOrderAcceptance::class)->accept($org, $buyer, $quote->intentId);
        if ($seat === null) {
            throw new RuntimeException('No seat.');
        }
        $order = $seat->order;
        $context = new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        $this->fakeContext($context);
        $this->configuredClaim();
        config(['finance-estimates.reviewed_order_invoice_issuance' => true, 'finance-receivable.enabled' => true,
            'finance-provider-capture.enabled' => true, 'finance-hosted-checkout.automatic_preparation_enabled' => true]);
        $preparation = app(AutomaticBuyerCheckoutPreparation::class);
        expect($preparation->eligible($org, $buyer, $order->orderId))->toBeFalse();
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        app(ApplyChartOfAccounts::class)->handle($org, $order->sellerId);
        $accounts = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->whereIn('role', ['receivable', 'sales', 'vat_collected'])->pluck('id', 'role');
        $income = app(OrderReceivablePolicies::class);
        $mapping = $income->submitForOrder($org, $actor, $order->orderId, $activation, $accounts['receivable'], $accounts['sales'], $accounts['vat_collected'], $reviewer->id, null);
        $income->decide($org, $reviewer, $order->sellerId, $mapping->id, $mapping->binding, 'approved');
        $receivable = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('role', 'receivable')->sole();
        $clearing = app(AddSubAccount::class)->handle($org, $actor, $order->sellerId, $receivable->id, $receivable->code.'99', 'Synthetic clearing');
        $versions = app(ProviderClearingPolicyVersions::class);
        $version = $versions->submit($org, $actor, $order->sellerId, $context, $clearing->id, $receivable->id, today()->toDateString(), null, $reviewer->id, null);
        $versions->decide($org, $reviewer, $order->sellerId, $version->id, $version->binding, 'approved');
        $this->mock(CheckoutConfigurationIdentity::class, fn ($mock) => $mock->shouldReceive('forCurrency')->with('XOF')->andReturn($context));
        $policies = app(AutomaticCheckoutPolicies::class);
        $policy = $policies->submit($org, $actor, $order->orderId, $mapping->id, $version->id, today()->toDateString(), today()->addDays(5)->toDateString(), 0, 'en', $reviewer->id, null);
        $policies->decide($org, $reviewer, $policy->id, $policy->binding, 'approved');
        expect(fn () => app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, today()->toDateString()))
            ->toThrow(ValidationException::class);
        expect(DB::table('invoices')->count())->toBe(0);
        $preparation = app(AutomaticBuyerCheckoutPreparation::class);
        expect($preparation->eligible($org, $participant, $order->orderId))->toBeFalse()
            ->and($preparation->eligible($org, $buyer, $order->orderId))->toBeTrue();
        $reserved = $preparation->prepare($org, $buyer, $order->orderId);
        expect($reserved)->not->toBeNull();
        if ($reserved === null) {
            throw new RuntimeException('No prepared training checkout.');
        }
        $execution = AutomaticCheckoutExecution::query()->where('organization_id', $org->id)->where('order_id', $order->orderId)->sole();
        expect($execution->purpose)->toBe('training')
            ->and($execution->snapshot_digest)->toBe($quote->digest)
            ->and($execution->training_seat_digest)->toMatch('/^[a-f0-9]{64}$/')
            ->and($reserved->automatic_execution_id)->toBe($execution->id)
            ->and(app(OrderBilling::class)->find($org->id, $order->orderId)?->remaining)->toBe($order->total);
        expect($preparation->prepare($org, $buyer, $order->orderId)?->id)->toBe($reserved->id);
        expect(json_encode($execution))->not->toContain($execution->training_seat_digest)->not->toContain($execution->snapshot_digest);
        $before = now();
        $this->travel(61)->minutes();
        expect($preparation->prepare($org, $buyer, $order->orderId))->toBeNull()
            ->and(app(AutomaticCheckoutExecutionEvidence::class)->find($order, $execution->id)?->id)->toBe($execution->id)
            ->and(app(OrderBilling::class)->find($org->id, $order->orderId)?->remaining)->toBe($order->total);
        expect(DB::table('order_invoice_bindings')->count())->toBe(1)
            ->and(DB::table('hosted_checkout_reservations')->count())->toBe(1)
            ->and(DB::table('hosted_checkout_dispatch_claims')->count())->toBe(0)
            ->and(DB::table('learning_grants')->count())->toBe(0);
        $claims = app(ClaimHostedCheckout::class);
        expect($claims->handle($org, $buyer, $order->orderId))->toBeNull();
        $this->travelTo($before);
        $witness = DB::transaction(fn () => app(BuyerOrderAccess::class)->lockForCheckout($buyer, $org->id, $order->orderId));
        if ($witness === null) {
            throw new RuntimeException('Missing buyer proof.');
        }
        $wrong = new CheckoutBuyerWitness($org->id, $order->orderId, $order->lineId, $order->accountId, $buyer->id, 'training', 'training_intent', (string) Str::uuid());
        expect(DB::transaction(fn () => app(CheckoutPurposePreflight::class)->resolve($order, $wrong, $reserved)))->toBeNull();
        expect($claims->handle($org, $participant, $order->orderId))->toBeNull();
        $permit = $claims->handle($org, $buyer, $order->orderId);
        expect($permit)->not->toBeNull();
        if ($permit === null) {
            throw new RuntimeException('No native training dispatch permit.');
        }
        $proof = HostedCheckoutDispatchPreflight::query()->where('organization_id', $org->id)->whereKey($permit->preflightId)->sole();
        expect($proof->training_seat_digest)->toBe($execution->training_seat_digest)
            ->and($proof->digital_snapshot_digest)->toBeNull()
            ->and($proof->digital_window_digest)->toBeNull()
            ->and($proof->release_readiness_id)->toBeNull();
        $authority = app(CheckoutDispatchAuthority::class);
        expect($authority->provider($org, $buyer, $permit))->not->toBeNull()
            ->and($claims->handle($org, $buyer, $order->orderId))->toBeNull();
        $this->travel(61)->minutes();
        expect($authority->provider($org, $buyer, $permit))->toBeNull()
            ->and(DB::table('hosted_checkout_dispatch_claims')->count())->toBe(1)
            ->and(DB::table('hosted_checkout_sessions')->count())->toBe(0)
            ->and(DB::table('learning_grants')->count())->toBe(0);
    }
}
