<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\OrderReceivablePolicies;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Portal\Services\CommerceIntents;
use Tests\Support\Commerce\DigitalOrderFixture;
use Tests\Support\Commerce\OrderBillingFixture;
use Tests\TestCase;

final class OrderIncomeConfigurationUiTest extends TestCase
{
    use OrderBillingFixture, RefreshDatabase;

    public function test_register_and_bounded_accepted_order_selector_are_tenant_and_seller_scoped(): void
    {
        $this->withoutVite();
        [$org, $actor, $order] = $this->acceptedOrderFixture('synthetic-income-register');
        $base = '/work/'.$org->slug.'/finance/order-income-policies';
        $this->actingAs($actor->user);
        $this->getJson($base.'?entity='.$order->sellerId)->assertOk()->assertJsonPath('rows', []);
        $this->getJson($base.'/orders?entity='.$order->sellerId)->assertOk()->assertJsonPath('orders.0.id', $order->orderId);
        $this->getJson($base.'/orders?entity='.$order->sellerId.'&search=definitely-absent')->assertOk()->assertJsonPath('orders', []);
        $other = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Other income organisation', 'other-income-organisation');
        $otherEntity = app(LegalEntities::class)->primary($other->id);
        $this->assertNotNull($otherEntity);
        $this->getJson($base.'?entity='.$otherEntity->id)->assertNotFound();
        $this->getJson($base.'/orders?entity='.$otherEntity->id)->assertNotFound();
        $this->getJson($base.'/orders/'.$order->orderId.'/options?entity='.$otherEntity->id)->assertNotFound();
        $this->getJson($base.'/orders/'.$order->orderId.'/options?entity='.$order->sellerId)->assertOk()->assertJsonPath('order.id', $order->orderId)->assertJsonPath('activations', []);
        $worker = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic worker', 'member', $actor);
        $this->actingAs($worker->user)->getJson($base.'?entity='.$order->sellerId)->assertForbidden();
    }

    public function test_exact_mapping_form_independent_review_stale_rejection_and_revocation_do_not_post_or_activate(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact reviewed income mapping requires PostgreSQL.');
        }
        [$org, $actor, $order, $reviewer] = $this->acceptedOrderFixture('synthetic-income-workbench');
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        app(ApplyChartOfAccounts::class)->handle($org, $order->sellerId);
        $accounts = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->whereIn('role', ['receivable', 'sales', 'vat_collected', 'cash'])->pluck('id', 'role');
        $income = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('class', 7)->where('category', 'income')->where('section', 'IS_OPINC')->where('postable', true)->whereNull('role')->orderBy('id')->firstOrFail();
        $legacy = app(OrderReceivablePolicies::class)->submit($org, $actor, $order->sellerId, $activation, $accounts['receivable'], $accounts['sales'], $accounts['vat_collected'], $reviewer->id, null);
        app(OrderReceivablePolicies::class)->decide($org, $reviewer, $order->sellerId, $legacy->id, $legacy->binding, 'approved');
        config(['finance-receivable.enabled' => false]);
        $base = '/work/'.$org->slug.'/finance/order-income-policies';
        $query = '?entity='.$order->sellerId;
        $this->actingAs($actor->user);
        $this->getJson($base.$query)->assertOk()->assertJsonPath('rows.0.legacy', true)->assertJsonPath('rows.0.canRevoke', false);
        $this->postJson($base.'/'.$legacy->id.'/revoke', ['entity' => $order->sellerId])->assertNotFound();
        $this->getJson($base.'/orders/'.$order->orderId.'/options'.$query)->assertOk()->assertJsonPath('order.id', $order->orderId)->assertJsonPath('activations.0.id', $activation);
        $url = $base.'/orders/'.$order->orderId.'/options'.$query.'&activation='.$activation;
        $options = $this->getJson($url)->assertOk()->assertJsonPath('selectedActivation.id', $activation)->assertJsonPath('latest', null)->json();
        $this->assertContains($income->id, array_column($options['revenueAccounts'], 'id'));
        $this->assertNotContains($accounts['cash'], array_column($options['revenueAccounts'], 'id'));
        $this->assertContains($accounts['receivable'], array_column($options['receivableAccounts'], 'id'));
        $this->assertContains($accounts['vat_collected'], array_column($options['taxAccounts'], 'id'));
        $input = ['entity' => $order->sellerId, 'order_id' => $order->orderId, 'activation_id' => $activation, 'receivable_account_id' => $accounts['receivable'],
            'revenue_account_id' => $income->id, 'tax_account_id' => $accounts['vat_collected'], 'reviewer_id' => $reviewer->id, 'expected_latest' => null, 'context_fingerprint' => $options['fingerprint']];
        $this->postJson($base, array_replace($input, ['context_fingerprint' => str_repeat('0', 64)]))->assertUnprocessable();
        $this->postJson($base, array_replace($input, ['revenue_account_id' => $accounts['cash']]))->assertUnprocessable();
        $this->postJson($base, array_replace($input, ['reviewer_id' => $actor->id]))->assertUnprocessable();
        $id = $this->postJson($base, $input + ['commercial_offer_id' => 999999, 'scope_key' => 'legacy_service', 'currency' => 'USD'])->assertCreated()->json('id');
        $this->assertDatabaseHas('order_receivable_policies', ['id' => $id, 'scope_source_order_id' => $order->orderId, 'commercial_offer_id' => $order->offerId, 'commercial_publication_hash' => $order->publicationHash, 'status' => 'pending']);
        $this->postJson($base, $input)->assertUnprocessable();
        $this->getJson($base.'/'.$id.'/review'.$query)->assertNotFound();
        $this->actingAs($reviewer->user);
        $review = $this->getJson($base.'/'.$id.'/review'.$query)->assertOk()->assertJsonPath('canApprove', true)->json();
        $income->forceFill(['section' => 'IS_NONOPINC'])->save();
        $stale = $this->getJson($base.'/'.$id.'/review'.$query)->assertOk()->assertJsonPath('canApprove', false)->json();
        $this->assertSame($review['binding'], $stale['binding']);
        $this->postJson($base.'/'.$id.'/decide', ['entity' => $order->sellerId, 'binding' => $review['binding'], 'decision' => 'approved'])->assertUnprocessable();
        $this->postJson($base.'/'.$id.'/decide', ['entity' => $order->sellerId, 'binding' => $review['binding'], 'decision' => 'rejected'])->assertOk()->assertJsonPath('status', 'rejected');
        $income->forceFill(['section' => 'IS_OPINC'])->save();
        $this->actingAs($actor->user);
        $successor = $this->getJson($url)->assertOk()->assertJsonPath('latest', $id)->json();
        $next = $this->postJson($base, array_replace($input, ['expected_latest' => $id, 'context_fingerprint' => $successor['fingerprint']]))->assertCreated()->json('id');
        $this->actingAs($reviewer->user);
        $approval = $this->getJson($base.'/'.$next.'/review'.$query)->assertOk()->assertJsonPath('canApprove', true)->json();
        $this->postJson($base.'/'.$next.'/decide', ['entity' => $order->sellerId, 'binding' => $approval['binding'], 'decision' => 'approved'])->assertOk()->assertJsonPath('status', 'approved');
        $this->actingAs($actor->user)->postJson($base.'/'.$next.'/revoke', ['entity' => $order->sellerId])->assertOk()->assertJsonPath('status', 'revoked');
        $this->assertSame(0, DB::table('journal_entries')->count());
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, DB::table('invoices')->count());
        $this->assertFalse(config('finance-receivable.enabled'));
        $this->assertNull($income->refresh()->role);
    }

    public function test_genuine_digital_template_uses_its_exact_commercial_scope_in_the_configuration_workflow(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact reviewed digital income mapping requires PostgreSQL.');
        }
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10)->startOfDay());
        [$org, $actor, , $prepared, $buyer] = DigitalOrderFixture::create('synthetic-digital-income-workbench', true, '12.5');
        $reviewer = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic independent reviewer', 'executive_director', $actor);
        $this->actingAs($buyer);
        $intentId = (string) Str::uuid();
        app(CommerceIntents::class)->accept($org, $buyer, $intentId, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
        $accepted = app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intentId);
        $this->assertNotNull($accepted);
        $order = $accepted->order;
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        app(ApplyChartOfAccounts::class)->handle($org, $order->sellerId);
        $accounts = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->whereIn('role', ['receivable', 'vat_collected'])->pluck('id', 'role');
        $income = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('class', 7)->where('category', 'income')->where('section', 'IS_OPINC')->where('postable', true)->whereNull('role')->firstOrFail();
        $base = '/work/'.$org->slug.'/finance/order-income-policies';
        $query = '?entity='.$order->sellerId;
        config(['finance-receivable.enabled' => false]);
        $this->actingAs($actor->user);
        $this->getJson($base.'/orders'.$query)->assertOk()->assertJsonPath('orders.0.id', $order->orderId);
        $options = $this->getJson($base.'/orders/'.$order->orderId.'/options'.$query.'&activation='.$activation)->assertOk()->assertJsonPath('order.origin', 'digital')->assertJsonPath('order.fulfilment', 'template')->assertJsonPath('order.policyId', $order->purchasePolicyId)->json();
        $id = $this->postJson($base, ['entity' => $order->sellerId, 'order_id' => $order->orderId, 'activation_id' => $activation,
            'receivable_account_id' => $accounts['receivable'], 'revenue_account_id' => $income->id, 'tax_account_id' => $accounts['vat_collected'],
            'reviewer_id' => $reviewer->id, 'expected_latest' => null, 'context_fingerprint' => $options['fingerprint']])->assertCreated()->json('id');
        $this->assertDatabaseHas('order_receivable_policies', ['id' => $id, 'commercial_origin' => 'digital', 'commercial_fulfilment' => 'template', 'commercial_publication_hash' => $order->publicationHash]);
        $review = $this->actingAs($reviewer->user)->getJson($base.'/'.$id.'/review'.$query)->assertOk()->assertJsonPath('source.titleEn', $order->titleEn)->assertJsonPath('canApprove', true)->json();
        $this->postJson($base.'/'.$id.'/decide', ['entity' => $order->sellerId, 'binding' => $review['binding'], 'decision' => 'approved'])->assertOk()->assertJsonPath('status', 'approved');
        $this->assertSame(0, DB::table('journal_entries')->count());
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, DB::table('invoices')->count());
        $this->assertFalse(config('finance-receivable.enabled'));
    }
}
