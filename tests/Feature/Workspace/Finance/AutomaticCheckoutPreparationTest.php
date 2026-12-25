<?php

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Commerce\BuyerCheckout;
use App\Contracts\Commerce\CheckoutConfigurationIdentity;
use App\Contracts\Commerce\CheckoutConfirmation;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutSession;
use App\Contracts\Commerce\CheckoutStatus;
use App\Contracts\Commerce\HostedCheckout;
use App\Contracts\Commerce\HostedCheckoutBrowserDestination;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Actions\AddSubAccount;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\ClaimHostedCheckout;
use Modules\Finance\Actions\ProcessHostedCheckoutCapture;
use Modules\Finance\Models\AutomaticCheckoutExecution;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\AutomaticBuyerCheckoutPreparation;
use Modules\Finance\Services\AutomaticCheckoutExecutionAuthority;
use Modules\Finance\Services\AutomaticCheckoutExecutionPermit;
use Modules\Finance\Services\AutomaticCheckoutPolicies;
use Modules\Finance\Services\OrderReceivablePolicies;
use Modules\Finance\Services\ProviderCaptureCompletion;
use Modules\Finance\Services\ProviderClearingPolicyVersions;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Portal\Services\CommerceIntents;
use Tests\Support\Commerce\DigitalOrderFixture;
use Tests\Support\Commerce\HostedCheckoutClaimFixture;
use Tests\TestCase;

final class AutomaticCheckoutPreparationTest extends TestCase
{
    use DatabaseTruncation, HostedCheckoutClaimFixture;

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->truncateDatabaseTables();
        }
        parent::tearDown();
    }

    public function test_approved_scope_prepares_new_buyer_invoice_receivable_and_reservation_once_without_staff_impersonation(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('System-origin preparation requires actual PostgreSQL authority.');
        }
        Http::fake();
        Http::preventStrayRequests();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10)->startOfDay());
        [$org, $actor, , $prepared, $exemplar] = DigitalOrderFixture::create('automatic-prepare', true, '12.5');
        $accept = function (User $buyer) use ($org, $prepared) {
            $intent = (string) Str::uuid();
            $this->actingAs($buyer);
            app(CommerceIntents::class)->accept($org, $buyer, $intent, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);

            return app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intent)->order;
        };
        $source = $accept($exemplar);
        $reviewer = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic independent reviewer', 'executive_director', $actor);
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $source, $reviewer);
        config(['finance-receivable.enabled' => true, 'finance-provider-capture.enabled' => true, 'finance-estimates.reviewed_order_invoice_issuance' => true]);
        app(ApplyChartOfAccounts::class)->handle($org, $source->sellerId);
        $receivable = LedgerAccount::query()->ofEntity($org->id, $source->sellerId)->where('role', 'receivable')->sole();
        $tax = LedgerAccount::query()->ofEntity($org->id, $source->sellerId)->where('role', 'vat_collected')->sole();
        $income = LedgerAccount::query()->ofEntity($org->id, $source->sellerId)->where('class', 7)->where('category', 'income')
            ->where('section', 'IS_OPINC')->where('postable', true)->whereNull('role')->orderBy('id')->firstOrFail();
        $policies = app(OrderReceivablePolicies::class);
        $incomePolicy = $policies->submitForOrder($org, $actor, $source->orderId, $activation, $receivable->id, $income->id, $tax->id, $reviewer->id, null);
        $policies->decide($org, $reviewer, $source->sellerId, $incomePolicy->id, $incomePolicy->binding, 'approved');
        $context = new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        $clearing = app(AddSubAccount::class)->handle($org, $actor, $source->sellerId, $receivable->id, $receivable->code.'99', 'Synthetic provider clearing');
        $versions = app(ProviderClearingPolicyVersions::class);
        $version = $versions->submit($org, $actor, $source->sellerId, $context, $clearing->id, $receivable->id, now()->toDateString(), null, $reviewer->id, null);
        $versions->decide($org, $reviewer, $source->sellerId, $version->id, $version->binding, 'approved');
        $this->mock(CheckoutConfigurationIdentity::class, fn ($mock) => $mock->shouldReceive('forCurrency')->with('XOF')->andReturn($context));
        $automatic = app(AutomaticCheckoutPolicies::class);
        $policy = $automatic->submit($org, $actor, $source->orderId, $incomePolicy->id, $version->id, now()->toDateString(), now()->addDays(5)->toDateString(), 0, 'fr', $reviewer->id, null);
        $policy = $automatic->decide($org, $reviewer, $policy->id, $policy->binding, 'approved');
        $buyer = User::factory()->create();
        $order = $accept($buyer);
        $this->fakeContext($context);
        $this->configuredClaim();
        $service = app(AutomaticBuyerCheckoutPreparation::class);
        expect($service->eligible($org, $buyer, $order->orderId))->toBeFalse();
        expect($service->prepare($org, $buyer, $order->orderId))->toBeNull();
        config(['finance-hosted-checkout.automatic_preparation_enabled' => true]);
        expect($service->eligible($org, $exemplar, $order->orderId))->toBeFalse();
        expect($service->prepare($org, $exemplar, $order->orderId))->toBeNull();
        expect($service->eligible($org, $buyer, $order->orderId))->toBeTrue();
        // A late reservation audit failure rolls back financial documents, journal and reservation together.
        $normalAudit = app(AuditTrail::class);
        $failedAudit = Mockery::mock(AuditTrail::class);
        $failedAudit->shouldReceive('record')->andReturnUsing(function (...$args) use ($normalAudit): void {
            if ($args[2] === 'finance.checkout.reserved') {
                throw ValidationException::withMessages(['synthetic' => 'Synthetic reservation audit failure']);
            }
            $normalAudit->record(...$args);
        });
        app()->instance(AuditTrail::class, $failedAudit);
        expect(app(AutomaticBuyerCheckoutPreparation::class)->prepare($org, $buyer, $order->orderId))->toBeNull();
        foreach (['automatic_checkout_executions', 'draft_invoice_tax_applications', 'order_invoice_bindings', 'order_receivable_postings', 'journal_entries', 'invoices', 'hosted_checkout_reservations'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        app()->instance(AuditTrail::class, $normalAudit);
        $preparationQueries = 0;
        DB::listen(function () use (&$preparationQueries): void {
            $preparationQueries++;
        });
        $preparedStart = microtime(true);
        $reservation = $service->prepare($org, $buyer, $order->orderId);
        fwrite(STDERR, 'SYNTHETIC_AUTO_PREPARATION_QUERIES='.$preparationQueries.' DURATION_MS='.(int) ((microtime(true) - $preparedStart) * 1000).PHP_EOL);
        expect($preparationQueries)->toBeLessThan(450);
        $this->assertNotNull($reservation);
        expect($reservation->order_id)->toBe($order->orderId)->and($reservation->amount_minor)->toBe(1350)->and($reservation->reserved_by)->toBeNull();
        $this->assertNotNull($reservation->automatic_execution_id);
        expect($service->prepare($org, $buyer, $order->orderId)?->id)->toBe($reservation->id);
        $execution = DB::table('automatic_checkout_executions')->sole();
        expect($execution->policy_id)->toBe($policy->id)->and($execution->order_id)->toBe($order->orderId);
        $actualExecution = AutomaticCheckoutExecution::query()->sole();
        $authority = app(AutomaticCheckoutExecutionAuthority::class);
        $permit = DB::transaction(function () use ($authority, $org, $actualExecution, $order) {
            $permit = AutomaticCheckoutExecutionPermit::authorize($authority, $org, $actualExecution);
            $permit->assertFor($org, $order->orderId);
            expect(fn () => $permit->assertFor($org, $order->orderId + 9999))->toThrow(ValidationException::class);
            expect(fn () => serialize($permit))->toThrow(LogicException::class);
            expect(fn () => DB::transaction(fn () => AutomaticCheckoutExecutionPermit::authorize($authority, $org, $actualExecution)))->toThrow(ValidationException::class);
            // In-transaction policy drift cannot reuse the permit; savepoint rollback restores the review.
            expect(fn () => DB::transaction(function () use ($permit, $org, $order, $actualExecution): void {
                DB::table('automatic_checkout_policies')->where('id', $actualExecution->policy_id)->update(['status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => DB::table('automatic_checkout_policies')->where('id', $actualExecution->policy_id)->value('author_id')]);
                $permit->assertFor($org, $order->orderId);
            }))->toThrow(ValidationException::class);
            $permit->assertFor($org, $order->orderId);

            return $permit;
        });
        expect(fn () => $permit->assertFor($org, $order->orderId))->toThrow(ValidationException::class);
        expect(fn () => DB::transaction(fn () => $permit->assertFor($org, $order->orderId)))->toThrow(ValidationException::class);
        foreach (['draft_invoice_tax_applications' => 'applied_by', 'order_invoice_bindings' => 'bound_by', 'order_receivable_postings' => 'posted_by', 'journal_entries' => 'posted_by'] as $table => $actorColumn) {
            $this->assertDatabaseHas($table, ['automatic_execution_id' => $execution->id, $actorColumn => null]);
            $this->assertDatabaseCount($table, 1);
        }
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('hosted_checkout_reservations', 1);
        $this->assertDatabaseCount('payments', 0);
        expect(fn () => DB::transaction(fn () => DB::table('order_receivable_postings')->where('automatic_execution_id', $execution->id)->update(['posted_by' => $actor->id])))->toThrow(QueryException::class);
        expect(fn () => DB::transaction(fn () => DB::table('journal_entries')->where('automatic_execution_id', $execution->id)->update(['automatic_execution_id' => null])))->toThrow(QueryException::class);

        // Another verified buyer with the same reviewed publication is prepared without a new review.
        $otherBuyer = User::factory()->create();
        $otherOrder = $accept($otherBuyer);
        config(['app.public_site_organization' => $org->slug, 'workspace.commerce_order_review' => true,
            'finance-hosted-checkout.buyer_enabled' => true, 'finance-hosted-checkout.buyer_release_seconds' => 120]);
        $identity = new CheckoutIdentity($context->provider, $context->merchant, $context->mode, 'synthetic-auto-checkout-token');
        $creator = Mockery::mock(HostedCheckout::class, HostedCheckoutBrowserDestination::class);
        $creator->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
        $creator->shouldReceive('supportsBrowserDestination')->with($context)->andReturn(true);
        $creator->shouldReceive('browserDestination')->with(Mockery::on(fn (CheckoutIdentity $actual): bool => $actual == $identity))->andReturn('https://checkout.example.test/automatic');
        $creator->shouldReceive('create')->once()->andReturnUsing(function () use ($identity): CheckoutSession {
            expect(DB::transactionLevel())->toBe(0);

            return new CheckoutSession($identity, 'https://checkout.example.test/automatic');
        });
        $creator->shouldNotReceive('confirm', 'confirmEvidence', 'notificationIdentity');
        $this->useHostedCheckout($creator);
        $boundary = app(BuyerCheckout::class);
        $this->actingAs($exemplar);
        expect($boundary->start($org, $exemplar, $otherOrder->orderId))->toBeNull();
        $this->actingAs($otherBuyer);
        expect($boundary->read($org, $otherBuyer, $otherOrder->orderId)?->canStart)->toBeTrue();
        $path = '/portal/commerce/orders/'.$otherOrder->reference.'/payment';
        $this->withoutVite()->post($path.'/start')->assertRedirect($path);
        expect($boundary->start($org, $otherBuyer, $otherOrder->orderId)?->state)->toBe('preparing');
        expect($boundary->read($org, $otherBuyer, $otherOrder->orderId)?->state)->toBe('preparing');
        $this->assertDatabaseCount('automatic_buyer_checkout_requests', 1);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'commerce_checkout_database', '--queue' => 'commerce-checkout', '--once' => true]));
        $otherReservation = HostedCheckoutReservation::query()->where('organization_id', $org->id)->where('order_id', $otherOrder->orderId)->sole();
        $this->assertDatabaseCount('invoices', 2);
        $this->assertDatabaseCount('hosted_checkout_buyer_requests', 1);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'commerce_checkout_database', '--queue' => 'commerce-checkout', '--once' => true]));
        expect($boundary->read($org, $otherBuyer, $otherOrder->orderId)?->state)->toBe('ready');
        $this->post($path.'/continue')->assertRedirect('https://checkout.example.test/automatic');
        $this->post($path.'/continue')->assertNotFound();
        // Each action keeps its own limit: five starts cannot consume the separate return/confirmation budget.
        for ($i = 0; $i < 4; $i++) {
            $this->post($path.'/start')->assertNotFound();
        }
        $this->post($path.'/start')->assertTooManyRequests();
        $this->get('/portal/commerce/return?status=paid')->assertRedirect($path);
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 1);
        $reader = $this->mock(HostedCheckout::class, function ($mock) use ($identity, $otherReservation): void {
            $mock->shouldReceive('confirmEvidence')->once()->andReturn(new CheckoutConfirmation(CheckoutStatus::Completed, $identity, $otherReservation->reference, $otherReservation->amount_minor, 'XOF', 'session_full_capture', null, null));
            $mock->shouldNotReceive('create', 'confirm', 'notificationIdentity');
        });
        $this->mock(HostedCheckoutResolver::class, function ($mock) use ($reader, $creator): void {
            $mock->shouldReceive('forProvider')->with('synthetic-provider')->once()->andReturn($reader);
            $mock->shouldReceive('selected')->andReturn($creator);
        });
        // Revocation stops fresh dispatch, but does not erase funds received for an already recorded session.
        $automatic->revoke($org, $actor, $policy->id);
        $this->actingAs($buyer);
        expect($boundary->read($org, $buyer, $order->orderId)?->canStart)->toBeFalse();
        expect($boundary->start($org, $buyer, $order->orderId))->toBeNull();
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 1);
        config(['finance-hosted-checkout.confirmation_enabled' => true, 'finance-provider-capture.automatic_finalize' => true]);
        expect(app(ProcessHostedCheckoutCapture::class)->handle($org->id, $otherReservation->id))->toBe(ProviderCaptureCompletion::Fulfilled);
        expect(app(ProcessHostedCheckoutCapture::class)->handle($org->id, $otherReservation->id))->toBe(ProviderCaptureCompletion::Fulfilled);
        expect(app(OrderSettlementAuthority::class)->find($org->id, $otherOrder->orderId)?->verifiedAmount)->toBe('1350.0000');
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('provider_capture_postings', 1);
        $this->assertDatabaseCount('commerce_entitlement_grants', 1);
        Http::assertNothingSent();
    }
}
