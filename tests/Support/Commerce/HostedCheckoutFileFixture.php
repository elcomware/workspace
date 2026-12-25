<?php

namespace Tests\Support\Commerce;

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Finance\Actions\CreateReviewedOrderInvoice;
use Modules\Finance\Actions\ReserveHostedCheckout;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Portal\Services\CommerceIntents;

/** Actual reviewed v2 digital accepted order, verified buyer, exact posted Finance and selected fake provider. */
trait HostedCheckoutFileFixture
{
    use HostedCheckoutClaimFixture;

    /** @return array{Organization,User,AcceptedOrderSnapshot,HostedCheckoutReservation,Membership} */
    private function fileFixture(string $slug): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Trusted file preparation requires independent committed PostgreSQL transactions.');
        }
        Http::fake();
        Http::preventStrayRequests();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10)->startOfDay());
        [$org, $actor, , $prepared, $buyer] = DigitalOrderFixture::create($slug, true, '12.5');
        $this->actingAs($buyer);
        $intent = (string) Str::uuid();
        app(CommerceIntents::class)->accept($org, $buyer, $intent, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
        $accepted = app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intent);
        $this->assertNotNull($accepted);
        $order = $accepted->order;
        $reviewer = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic independent reviewer', 'executive_director', $actor);
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true]);
        app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, now()->addDays(10)->toDateString());
        $this->approvedFinanceFixture($org, $actor, $order, $reviewer, $activation);
        $this->fakeContext();
        $reservation = app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId);
        $this->configuredClaim();
        $this->actingAs($buyer);

        return [$org, $buyer, $order, $reservation, $actor];
    }
}
