<?php

namespace Tests\Support\Commerce;

use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\HostedCheckout;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Actions\CreateReviewedOrderInvoice;
use Modules\Finance\Actions\ReserveHostedCheckout;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Portal\Services\CommerceBuyerClaims;
use Modules\Sales\Actions\CreateContact;

/** Synthetic actual fixed buyer, reviewed invoice and selected fake reservation for internal claim tests. */
trait HostedCheckoutClaimFixture
{
    use HostedCheckoutResolverFixture, OrderBillingFixture;

    private function configuredClaim(): void
    {
        config(['finance-hosted-checkout.dispatch_enabled' => true, 'finance-hosted-checkout.lookup_key' => 'base64:'.base64_encode(random_bytes(32))]);
    }

    private function fakeContext(?CheckoutContext $context = null): void
    {
        $context ??= new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        $fake = $this->mock(HostedCheckout::class, function ($mock) use ($context): void {
            $mock->shouldReceive('contextForCurrency')->with('XOF')->andReturn($context);
            $mock->shouldNotReceive('create', 'confirm', 'notificationIdentity');
        });
        $this->useHostedCheckout($fake);
    }

    /** @return array{Organization,Membership,AcceptedOrderSnapshot,Membership,User,HostedCheckoutReservation} */
    private function fixedFixture(string $slug, ?CheckoutContext $context = null): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact checkout claim requires PostgreSQL authority.');
        }
        [$org, $actor, $order, $reviewer] = $this->acceptedOrderFixture($slug);
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true]);
        app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, now()->addDays(10)->toDateString());
        $contact = app(CreateContact::class)->handle($org, $actor, ['account_id' => $order->accountId, 'name' => 'Synthetic verified buyer', 'email' => $slug.'@example.test', 'phone' => null, 'job_title' => null, 'consented' => false]);
        $claims = app(CommerceBuyerClaims::class);
        $proof = $claims->prepare($org, $actor, $order->orderId, $contact->id, true);
        $buyer = User::query()->where('email', $contact->email)->sole();
        $buyer->forceFill(['email_verified_at' => now()])->save();
        $claims->accept($org, $buyer, $order->orderId, $proof->id, hash('sha256', $proof->token()));
        $this->fakeContext($context);
        $reservation = app(ReserveHostedCheckout::class)->handle($org, $actor, $order->orderId);

        return [$org, $actor, $order, $reviewer, $buyer, $reservation];
    }
}
