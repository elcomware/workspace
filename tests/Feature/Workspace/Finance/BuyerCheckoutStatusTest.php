<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Commerce\BuyerCheckout;
use App\Contracts\Commerce\NullBuyerCheckout;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Finance\Actions\CreateReviewedOrderInvoice;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Portal\Services\CommerceIntents;
use Tests\Support\Commerce\DigitalOrderFixture;
use Tests\Support\Commerce\HostedCheckoutClaimFixture;
use Tests\TestCase;

final class BuyerCheckoutStatusTest extends TestCase
{
    use HostedCheckoutClaimFixture, RefreshDatabase;

    public function test_default_contract_and_actual_digital_billing_status_do_not_claim_paid_or_enable_checkout(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact order billing requires PostgreSQL authority.');
        }
        Http::fake();
        Http::preventStrayRequests();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10)->startOfDay());
        [$org, $actor, , $prepared, $buyer] = DigitalOrderFixture::create('buyer-payment-status', true, '12.5');
        $this->actingAs($buyer);
        $intent = (string) Str::uuid();
        app(CommerceIntents::class)->accept($org, $buyer, $intent, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
        $accepted = app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intent);
        $this->assertNotNull($accepted);
        $order = $accepted->order;
        expect((new NullBuyerCheckout)->read($org, $buyer, $order->orderId))->toBeNull();

        $status = app(BuyerCheckout::class)->read($org, $buyer, $order->orderId);
        expect($status)->not->toBeNull()->and($status->state)->toBe('unavailable')->and($status->canStart)->toBeFalse()->and($status->canRedirect)->toBeFalse();

        $reviewer = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic independent tax reviewer', 'executive_director', $actor);
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true]);
        app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, now()->addDays(10)->toDateString());
        $this->actingAs($buyer);
        $status = app(BuyerCheckout::class)->read($org, $buyer, $order->orderId);
        expect($status)->not->toBeNull()->and($status->state)->toBe('awaiting_payment')->and($status->remaining)->toBe($order->total)
            ->and($status->verifiedReceived)->toBe('0.0000')->and($status->canStart)->toBeFalse()->and($status->canRedirect)->toBeFalse();

        $other = User::factory()->create();
        $this->actingAs($other);
        expect(app(BuyerCheckout::class)->read($org, $other, $order->orderId))->toBeNull();
        expect(DB::table('payments')->where('organization_id', $org->id)->count())->toBe(0);
        Http::assertNothingSent();
    }
}
