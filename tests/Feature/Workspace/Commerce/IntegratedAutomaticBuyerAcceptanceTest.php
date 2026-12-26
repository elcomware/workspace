<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Commerce\CheckoutConfigurationIdentity;
use App\Contracts\Commerce\CheckoutConfirmation;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutRequest;
use App\Contracts\Commerce\CheckoutSession;
use App\Contracts\Commerce\CheckoutStatus;
use App\Contracts\Commerce\HostedCheckout;
use App\Contracts\Commerce\HostedCheckoutBrowserDestination;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Contracts\Support\ClientSupport;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Delivery\Actions\CreateProject;
use Modules\Documents\Services\Commerce\LetterheadRenderer;
use Modules\Documents\Services\Commerce\SignatureRenderer;
use Modules\Finance\Actions\AddSubAccount;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\AutomaticCheckoutPolicies;
use Modules\Finance\Services\OrderDisputeCases;
use Modules\Finance\Services\OrderReceivablePolicies;
use Modules\Finance\Services\ProviderClearingPolicyVersions;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Learning\Actions\CreateCurriculumNode;
use Modules\Learning\Actions\CreateLearningOffering;
use Modules\Learning\Actions\DecideLearningRegistration;
use Modules\Learning\Actions\OpenLearningOffering;
use Modules\Learning\Actions\PublishCurriculumRelease;
use Modules\Learning\Actions\RequestLearningRegistration;
use Modules\Learning\Actions\ReviewCurriculumTranslation;
use Modules\Learning\Actions\SaveCurriculumTranslation;
use Modules\Learning\Actions\ScheduleLearningSession;
use Modules\Portal\Actions\GrantPortalAccess;
use Modules\Portal\Queries\ClientDigitalPurchaseAccessRegister;
use Modules\Portal\Services\CommerceIntents;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\SalesOrder;
use Tests\Support\Commerce\DigitalOrderFixture;
use Tests\Support\Commerce\HostedCheckoutClaimFixture;
use Tests\TestCase;

/** Actual reviewed policy→buyer HTTP review/start→durable workers→Finance→entitlement. Synthetic transport only. */
final class IntegratedAutomaticBuyerAcceptanceTest extends TestCase
{
    use DatabaseTruncation, HostedCheckoutClaimFixture;

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->truncateDatabaseTables();
        }
        parent::tearDown();
    }

    public function test_reviewed_file_purchase_uses_normal_buyer_start_and_delivery(): void
    {
        $this->purchase('file');
    }

    public function test_reviewed_signature_purchase_uses_normal_buyer_start_and_generation(): void
    {
        $this->purchase('signature');
    }

    public function test_reviewed_letterhead_purchase_uses_normal_buyer_start_and_generation(): void
    {
        $this->purchase('letterhead');
    }

    private function purchase(string $kind): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Actual automatic Finance policy and checkout transactions require PostgreSQL.');
        }
        Http::fake();
        Http::preventStrayRequests();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10)->startOfDay());
        [$org, $actor, $offer, $prepared, $exemplar] = DigitalOrderFixture::create('auto-integrated-'.$kind, true, '12.5');
        if ($kind !== 'file') {
            $renderer = $kind === 'letterhead' ? LetterheadRenderer::class : SignatureRenderer::class;
            config([($kind === 'letterhead' ? 'documents-commerce.reviewed_letterheads' : 'documents-commerce.reviewed_signatures') => [
                $org->id => ['version' => $renderer::VERSION, 'template_fingerprint' => $renderer::TEMPLATE_FINGERPRINT, 'review_reference' => 'synthetic-reviewed', 'retention_minutes' => 30],
            ]]);
            $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, [
                'mode' => 'digital', 'fulfilment' => 'generation', 'access_window' => 'finite', 'access_days' => 30,
                'seller_id' => $prepared->purchase->sellerId, 'currency' => 'XOF', 'minor_units' => 0, 'net' => '1200', 'tax_rate' => '12.5',
                'tax_policy' => 'Synthetic only', 'terms_version' => $kind.'-automatic', 'scope_en' => 'One reviewed document', 'scope_fr' => 'Un document validé',
                'terms_en' => 'Terms', 'terms_fr' => 'Conditions', 'effective_from' => today()->subDay()->toDateString(), 'effective_to' => today()->addDay()->toDateString(),
                'feature_key' => $renderer::KEY, 'capability_version' => $renderer::VERSION, 'output_format' => 'html',
            ], $prepared->purchase->id);
            app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);
            $prepared = app(PreparedDigitalOffers::class)->find($org->id, str_replace('_', '-', $offer->code), 'XOF', today()->toDateString());
            $this->assertNotNull($prepared);
        }

        // An actual independently reviewed exemplar defines the approved scope, not a staff impersonation of the target buyer.
        $this->actingAs($exemplar);
        $intent = (string) Str::uuid();
        app(CommerceIntents::class)->accept($org, $exemplar, $intent, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
        $source = app(DigitalOrderAcceptance::class)->accept($org, $exemplar, $intent)->order;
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
        $clearing = app(AddSubAccount::class)->handle($org, $actor, $source->sellerId, $receivable->id, $receivable->code.'99', 'Synthetic clearing');
        $versions = app(ProviderClearingPolicyVersions::class);
        $version = $versions->submit($org, $actor, $source->sellerId, $context, $clearing->id, $receivable->id, now()->toDateString(), null, $reviewer->id, null);
        $versions->decide($org, $reviewer, $source->sellerId, $version->id, $version->binding, 'approved');
        $this->mock(CheckoutConfigurationIdentity::class, fn ($mock) => $mock->shouldReceive('forCurrency')->with('XOF')->andReturn($context));
        $policy = app(AutomaticCheckoutPolicies::class)->submit($org, $actor, $source->orderId, $incomePolicy->id, $version->id, now()->toDateString(), now()->addDays(5)->toDateString(), 0, 'en', $reviewer->id, null);
        app(AutomaticCheckoutPolicies::class)->decide($org, $reviewer, $policy->id, $policy->binding, 'approved');

        $fake = Mockery::mock(HostedCheckout::class, HostedCheckoutBrowserDestination::class);
        $fake->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
        $fake->shouldReceive('supportsBrowserDestination')->with($context)->andReturn(true);
        $fake->shouldReceive('browserDestination')->andReturnUsing(fn (CheckoutIdentity $identity) => $identity->externalReference === 'synthetic-'.$kind ? 'https://checkout.example.test/'.$kind : null);
        $fake->shouldReceive('create')->once()->andReturnUsing(function (CheckoutRequest $request, CheckoutContext $pinned) use ($kind, $context): CheckoutSession {
            expect(DB::transactionLevel())->toBe(0);
            expect($pinned)->toEqual($context)->and($request->amountMinor)->toBe(1350);

            return new CheckoutSession(new CheckoutIdentity($pinned->provider, $pinned->merchant, $pinned->mode, 'synthetic-'.$kind), 'https://checkout.example.test/'.$kind);
        });
        $fake->shouldReceive('confirmEvidence')->once()->andReturnUsing(function (CheckoutRequest $request, CheckoutIdentity $identity): CheckoutConfirmation {
            expect(DB::transactionLevel())->toBe(0);

            return new CheckoutConfirmation(CheckoutStatus::Completed, $identity, $request->reference, $request->amountMinor, $request->currency, 'session_full_capture', null, null);
        });
        $fake->shouldNotReceive('confirm', 'notificationIdentity');
        $this->app->instance(HostedCheckoutResolver::class, new class($fake) implements HostedCheckoutResolver
        {
            public function __construct(private HostedCheckout $provider) {}

            public function selected(): HostedCheckout
            {
                return $this->provider;
            }

            public function forProvider(string $provider): HostedCheckout
            {
                return $this->provider;
            }
        });
        $this->configuredClaim();
        config(['app.public_site_organization' => $org->slug, 'workspace.commerce_order_review' => true,
            'finance-hosted-checkout.automatic_preparation_enabled' => true, 'finance-hosted-checkout.buyer_enabled' => true,
            'finance-hosted-checkout.buyer_release_seconds' => 120, 'finance-hosted-checkout.confirmation_enabled' => true,
            'finance-provider-capture.automatic_finalize' => true, 'queue.default' => 'database',
            'commerce-delivery.enabled' => true, 'workspace.commerce_generation_dispatch' => true, 'commerce-generation-results.enabled' => true]);

        // This is the actual normal buyer. The public review, consent, order and all subsequent writes are HTTP actions.
        $buyer = User::factory()->create();
        $review = '/portal/commerce/review/'.str_replace('_', '-', $offer->code);
        $this->withoutVite()->actingAs($buyer)->get($review)->assertOk()->assertInertia(fn (Assert $page) => $page->where('product.total', '1350.0000'));
        $witness = session()->get('commerce.current_review')['handle'];
        $this->postJson('/portal/commerce/review', ['review' => $witness, 'accepted' => false])->assertUnprocessable();
        $this->assertDatabaseCount('sales_orders', 1);
        $next = $this->postJson('/portal/commerce/review', ['review' => $witness, 'accepted' => true])->assertOk()->json('next');
        $this->postJson('/portal/commerce/review', ['review' => $witness, 'accepted' => true])->assertOk()->assertJsonPath('next', $next);
        $this->assertDatabaseCount('sales_orders', 2);
        $order = SalesOrder::query()->where('organization_id', $org->id)->where('id', '!=', $source->orderId)->sole();
        $path = '/portal/commerce/orders/'.$order->reference.'/payment';
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('hosted_checkout_reservations', 0);
        $clientAccessPath = '/work/'.$org->slug.'/access/client-accounts?client='.$buyer->id.'&detail=purchases';
        $this->actingAs(User::query()->findOrFail($actor->user_id))->get($clientAccessPath)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canViewPurchases', true)->has('purchaseAccess.rows', 1)
                ->where('purchaseAccess.rows.0.reference', $order->reference)->where('purchaseAccess.rows.0.state', 'not_issued')->where('purchaseAccess.rows.0.grantId', null));
        $this->actingAs($buyer)->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->where('payment.startUrl', $path.'/start')->where('payment.redirectUrl', null));
        $this->post($path.'/start')->assertRedirect($path);
        $this->post($path.'/start')->assertRedirect($path);
        $this->assertDatabaseCount('automatic_buyer_checkout_requests', 1);
        $this->assertDatabaseCount('automatic_checkout_executions', 0);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('hosted_checkout_reservations', 0);
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('payments', 0);
        auth()->guard('web')->logout();
        expect(auth()->guard('web')->id())->toBeNull();
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'commerce_checkout_database', '--queue' => 'commerce-checkout', '--once' => true]));
        $this->assertDatabaseCount('automatic_checkout_executions', 1);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('hosted_checkout_reservations', 1);
        $this->assertDatabaseCount('hosted_checkout_buyer_requests', 1);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 0);
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'commerce_checkout_database', '--queue' => 'commerce-checkout', '--once' => true]));
        $this->actingAs($buyer);
        $this->assertDatabaseCount('hosted_checkout_dispatch_claims', 1);
        $this->assertDatabaseCount('hosted_checkout_sessions', 1);
        $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->where('payment.state', 'ready')->where('payment.redirectUrl', $path.'/continue'));
        $this->post($path.'/continue')->assertRedirect('https://checkout.example.test/'.$kind);
        $this->get('/portal/commerce/return?status=paid')->assertRedirect($path);
        $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->where('payment.state', 'confirmation_pending'));
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('commerce_entitlement_grants', 0);
        $this->post($path.'/refresh')->assertRedirect($path);
        auth()->guard('web')->logout();
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'commerce_checkout_database', '--queue' => 'commerce-checkout', '--once' => true]));
        $this->assertDatabaseCount('hosted_checkout_capture_observations', 1);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'default', '--once' => true]));
        $this->actingAs($buyer)->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->where('payment.state', 'verified_paid')->where('payment.refreshUrl', null));
        expect(app(OrderSettlementAuthority::class)->find($org->id, $order->id)?->verifiedAmount)->toBe('1350.0000');
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('provider_capture_postings', 1);
        $this->assertDatabaseCount('commerce_entitlement_grants', 1);
        $this->post($path.'/start')->assertNotFound();
        $this->post($path.'/refresh')->assertNotFound();
        $grant = (int) DB::table('commerce_entitlement_grants')->value('id');
        $this->actingAs(User::query()->findOrFail($actor->user_id))->get($clientAccessPath)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('purchaseAccess.rows.0.state', 'window_open')->where('purchaseAccess.rows.0.grantId', $grant)
                ->where('purchaseAccess.rows.0.reference', $order->reference)->missing('purchaseAccess.rows.0.downloadUrl')->missing('purchaseAccess.rows.0.payment')->missing('purchaseAccess.rows.0.evidence_digest'));
        $changePath = '/work/'.$org->slug.'/access/client-accounts/'.$buyer->id.'/purchases/'.$grant;
        $holdData = ['decision' => 'hold', 'expected_revision' => 0, 'reason' => 'Synthetic administrative hold'];
        $this->postJson('/work/'.$org->slug.'/access/client-accounts/'.$exemplar->id.'/purchases/'.$grant, $holdData)->assertNotFound();
        if ($kind === 'file') {
            $role = Role::create(['organization_id' => $org->id, 'code' => 'digital_hold_operator', 'title' => 'Digital hold operator']);
            $permissionIds = Permission::query()->where('organization_id', $org->id)->whereIn('code', ['access.client_accounts.view', 'access.client_purchases.view', 'access.client_purchases.hold'])->pluck('id');
            foreach ($permissionIds as $permissionId) {
                $role->permissions()->attach([$permissionId => ['organization_id' => $org->id]]);
            }
            $holder = User::factory()->create();
            app(OrganizationProvisioning::class)->addMember($org, $holder, $holder->name, 'digital_hold_operator', $actor);
            $this->actingAs($holder)->get($clientAccessPath)->assertOk()->assertInertia(fn (Assert $page) => $page->where('purchaseOperations.hold', true)->where('purchaseOperations.release', false)->where('purchaseOperations.revoke', false));
        }
        $this->postJson($changePath, $holdData)->assertRedirect();
        $this->postJson($changePath, $holdData)->assertUnprocessable();
        $holdId = (int) DB::table('commerce_entitlement_events')->where('grant_id', $grant)->where('kind', 'hold')->value('id');
        $this->get($clientAccessPath)->assertOk()->assertInertia(fn (Assert $page) => $page->where('purchaseAccess.rows.0.state', 'held')->where('purchaseAccess.rows.0.revision', 1));
        if ($kind === 'file') {
            $this->postJson($changePath, ['decision' => 'release', 'expected_revision' => 1, 'hold_id' => $holdId, 'reason' => 'Not delegated'])->assertForbidden();
            $this->postJson($changePath, ['decision' => 'revoke', 'expected_revision' => 1, 'reason' => 'Not delegated'])->assertForbidden();
            $this->get($clientAccessPath)->assertOk()->assertInertia(fn (Assert $page) => $page->where('purchaseAccess.rows.0.holdCount', 1)->where('purchaseAccess.rows.0.holdIds', []));
            $this->actingAs($buyer)->post('/portal/commerce/downloads/'.$grant)->assertNotFound();
            $this->actingAs(User::query()->findOrFail($actor->user_id));
        }
        $this->postJson($changePath, ['decision' => 'release', 'expected_revision' => 1, 'hold_id' => $holdId + 1000, 'reason' => 'Wrong hold'])->assertUnprocessable();
        $this->postJson($changePath, ['decision' => 'release', 'expected_revision' => 1, 'hold_id' => $holdId, 'reason' => 'Synthetic restore'])->assertRedirect();
        $this->get($clientAccessPath)->assertOk()->assertInertia(fn (Assert $page) => $page->where('purchaseAccess.rows.0.state', 'window_open')->where('purchaseAccess.rows.0.revision', 2));
        DB::enableQueryLog();
        $register = app(ClientDigitalPurchaseAccessRegister::class)->read($org, $buyer->id, 1);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($register['rows'][0]['revision'])->toBe(2)->and($queries)->toBeLessThanOrEqual(8);
        $this->actingAs($buyer);

        if ($kind === 'file') {
            $url = '/portal/commerce/downloads/'.$grant;
            $response = $this->actingAs($buyer)->post($url)->assertOk();
            expect($response->streamedContent())->toBe('Synthetic purchased file');
            $this->get('/portal')->assertOk()->assertInertia(fn (Assert $page) => $page->where('highlights.latestOrder.reference', $order->reference)->where('highlights.latestOrder.downloadAvailable', true));
            $contact = Contact::query()->where('organization_id', $org->id)->where('account_id', $order->account_id)->where('email', $buyer->email)->firstOrFail();
            $project = app(CreateProject::class)->handle($org, $actor, ['account_id' => $order->account_id, 'contract_id' => null, 'code' => 'SYN-MIXED-01', 'name' => 'Website review', 'manager_id' => $actor->id, 'status' => 'active', 'starts' => now()->toDateString(), 'ends' => now()->addDays(7)->toDateString(), 'currency' => 'XOF']);
            $portalGrant = app(GrantPortalAccess::class)->handle($org, $actor, ['project_id' => $project->id, 'contact_id' => $contact->id, 'user_id' => $buyer->id, 'can_approve' => true, 'expires_at' => null]);
            $project->forceFill(['client_access' => true])->save();
            app(ClientSupport::class)->openRequest($org->id, $project->id, $order->account_id, $portalGrant->id, 'Template assistance', 'Synthetic help request.');
            $parent = null;
            foreach (['course', 'module', 'unit', 'lesson'] as $kindOfNode) {
                $node = app(CreateCurriculumNode::class)->handle($org, $actor, $parent, $kindOfNode, 'en');
                foreach (['en', 'fr'] as $language) {
                    $translation = app(SaveCurriculumTranslation::class)->handle($org, $actor, $node->id, $language, 0, $kindOfNode === 'course' ? 'Digital learning' : $kindOfNode, 'Synthetic practice.');
                    app(ReviewCurriculumTranslation::class)->handle($org, $actor, $node->id, $language, $translation->revision);
                }
                $parent = $node->id;
                if ($kindOfNode === 'course') {
                    $root = $node->id;
                }
            }
            $release = app(PublishCurriculumRelease::class)->handle($org, $actor, $root, ['en', 'fr'], 0);
            $offering = app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $root, 'en', 'cohort', 10, now()->subDay(), now()->addDays(14));
            app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
            $registration = app(RequestLearningRegistration::class)->handle($buyer, $offering->public_key);
            app(DecideLearningRegistration::class)->handle($org, $actor, $registration->id, 'approve', null);
            app(ScheduleLearningSession::class)->save($org, $actor, $offering->id, null, 0, ['en' => 'Practice session', 'fr' => 'Séance pratique'], now()->addDay()->toDateString(), '09:00', '10:00', 'Africa/Lome', 'online', null, 'https://example.test/synthetic-session');
            $this->get('/portal')->assertOk()->assertInertia(fn (Assert $page) => $page->where('highlights.project.summary.name', 'Website review')->where('highlights.latestOrder.reference', $order->reference)->where('highlights.latestOrder.downloadAvailable', true)->where('highlights.learning.title', 'Digital learning')->where('highlights.nextSession.title', 'Practice session')->missing('highlights.nextSession.joinUrl')->where('highlights.support.title', 'Template assistance'));
            // Revoking one project must not end the same identity's separately owned purchase or course.
            $this->actingAs(User::query()->findOrFail($actor->user_id))
                ->post('/work/'.$org->slug.'/access/client-accounts/'.$buyer->id.'/projects/'.$portalGrant->id.'/revoke', ['reason' => 'Synthetic completed project'])
                ->assertRedirect();
            $this->actingAs($buyer)->get('/portal/'.$org->slug.'/projects/'.$project->id)->assertForbidden();
            $this->get('/portal')->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('highlights.project', null)->where('highlights.latestOrder.reference', $order->reference)
                ->where('highlights.latestOrder.downloadAvailable', true)->where('highlights.learning.title', 'Digital learning'));
            $this->actingAs(User::factory()->create())->get('/portal')->assertOk()->assertInertia(fn (Assert $page) => $page->where('highlights.project', null)->where('highlights.latestOrder', null)->where('highlights.learning', null)->where('highlights.nextSession', null)->where('highlights.support', null));
            $this->actingAs($buyer);

        } else {
            $url = '/portal/commerce/generations/'.$grant;
            $this->get('/portal/commerce/generations?grant='.$grant)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.formKind', $kind));
            $review = session()->get('commerce.generation.review')['handle'];
            $fields = $kind === 'letterhead' ? ['organization' => 'Synthetic Studio', 'tagline' => 'Purposeful work', 'address' => 'Test office'] : ['name' => 'Synthetic Buyer', 'email' => 'person@example.test'];
            $this->postJson($url, ['review' => $review, 'fields' => $fields])->assertOk();
            $this->assertDatabaseCount('commerce_generation_reservations', 1);
            $this->assertDatabaseCount('jobs', 1);
            auth()->guard('web')->logout();
            $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'default', '--once' => true]));
            $this->assertDatabaseCount('commerce_generation_attempts', 1);
            $this->assertDatabaseCount('commerce_generation_outputs', 1);
            $url .= '/result';
            $response = $this->actingAs($buyer)->post($url)->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="'.$kind.'.html"');
            expect($response->getContent())->toContain($kind === 'letterhead' ? 'Synthetic Studio' : 'Synthetic Buyer');
            expect(hash('sha256', $response->getContent()))->toBe(DB::table('commerce_generation_outputs')->value('sha256'));
            $this->getJson('/portal/documents?kind=generated')->assertOk()->assertJsonCount(1, 'rows')
                ->assertJsonPath('rows.0.id', $grant)->assertJsonPath('generationResultUrl', $url);

        }
        $this->actingAs(User::factory()->create())->post($url)->assertNotFound();
        $this->get($path)->assertNotFound();
        app(OrderDisputeCases::class)->submit($org, $actor, $order->id, $reviewer->id, (string) Str::uuid(), 'dispute', 'contested_payment');
        $this->actingAs($buyer)->post($url)->assertNotFound();
        $this->assertDatabaseCount('commerce_entitlement_grants', 1);
        $this->assertDatabaseCount('payments', 1);
        // Removing a local administrative hold cannot release an independent financial dispute.
        $this->actingAs(User::query()->findOrFail($actor->user_id))->postJson($changePath, ['decision' => 'hold', 'expected_revision' => 2, 'reason' => 'Synthetic separate hold'])->assertRedirect();
        $secondHold = (int) DB::table('commerce_entitlement_events')->where('grant_id', $grant)->where('kind', 'hold')->where('revision', 3)->value('id');
        $this->postJson($changePath, ['decision' => 'release', 'expected_revision' => 3, 'hold_id' => $secondHold, 'reason' => 'Synthetic local release'])->assertRedirect();
        $this->actingAs($buyer)->post($url)->assertNotFound();
        $this->actingAs(User::query()->findOrFail($actor->user_id))->postJson($changePath, ['decision' => 'revoke', 'expected_revision' => 4, 'reason' => 'Synthetic withdrawal'])->assertRedirect();
        $this->get($clientAccessPath)->assertOk()->assertInertia(fn (Assert $page) => $page->where('purchaseAccess.rows.0.state', 'revoked')->where('purchaseAccess.rows.0.revision', 5));
        // Wait for the normal private-download rate limit in the synthetic clock.
        $this->travel(61)->seconds();
        $this->actingAs($buyer)->post($url)->assertNotFound();
        if ($kind === 'file') {
            $this->get('/portal')->assertOk()->assertInertia(fn (Assert $page) => $page->where('highlights.learning.title', 'Digital learning'));
        }
        $this->actingAs(User::query()->findOrFail($actor->user_id))->get('/work/'.$org->slug.'/access/client-accounts?client='.$buyer->id)
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('portal/client-accounts')
            ->where('register.stats.clients', 2)->where('register.stats.purchases', 2)
            ->where('register.selected.id', $buyer->id)->where('register.selected.purchases', 1)
            ->where('register.selected.projects', $kind === 'file' ? 1 : 0)
            ->where('register.selected.learning', $kind === 'file' ? 1 : 0)
            ->missing('register.selected.payment')->missing('register.selected.results')->missing('register.selected.downloadUrl'));
        Http::assertNothingSent();
    }
}
