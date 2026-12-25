<?php

namespace Tests\Support\Commerce;

use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\HostedCheckout;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Actions\AddSubAccount;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\CreateReviewedOrderInvoice;
use Modules\Finance\Actions\PostReviewedOrderReceivable;
use Modules\Finance\Actions\ReserveHostedCheckout;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\ProviderClearingPolicyVersion;
use Modules\Finance\Services\OrderReceivablePolicies;
use Modules\Finance\Services\ProviderClearingPolicyVersions;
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

    /** @return array{JournalEntry,ProviderClearingPolicyVersion} */
    private function approvedFinanceFixture(Organization $org, Membership $actor, AcceptedOrderSnapshot $order, Membership $reviewer, int $activation, ?CheckoutContext $context = null): array
    {
        $context ??= new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        config(['finance-receivable.enabled' => true, 'finance-provider-capture.enabled' => true]);
        app(ApplyChartOfAccounts::class)->handle($org, $order->sellerId);
        $receivable = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('role', 'receivable')->sole();
        $tax = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('role', 'vat_collected')->sole();
        $income = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('class', 7)->where('category', 'income')
            ->where('section', 'IS_OPINC')->where('postable', true)->whereNull('role')->orderBy('id')->firstOrFail();
        $policies = app(OrderReceivablePolicies::class);
        $policy = $policies->submitForOrder($org, $actor, $order->orderId, $activation, $receivable->id, $income->id, $tax->id, $reviewer->id, null);
        $policies->decide($org, $reviewer, $order->sellerId, $policy->id, $policy->binding, 'approved');
        $entry = app(PostReviewedOrderReceivable::class)->handle($org, $actor, $order->orderId, $policy->id);
        $clearing = app(AddSubAccount::class)->handle($org, $actor, $order->sellerId, $receivable->id, $receivable->code.'99', 'Synthetic provider clearing');
        $versions = app(ProviderClearingPolicyVersions::class);
        $version = $versions->submit($org, $actor, $order->sellerId, $context, $clearing->id, $receivable->id, now()->toDateString(), null, $reviewer->id, null);
        $versions->decide($org, $reviewer, $order->sellerId, $version->id, $version->binding, 'approved');

        return [$entry, $version->refresh()];
    }

    /** @return array{Organization,Membership,AcceptedOrderSnapshot,Membership,User,HostedCheckoutReservation} */
    private function fixedFixture(string $slug, ?CheckoutContext $context = null, bool $financeReady = true): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact checkout claim requires PostgreSQL authority.');
        }
        [$org, $actor, $order, $reviewer] = $this->acceptedOrderFixture($slug);
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true]);
        app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, now()->addDays(10)->toDateString());
        if ($financeReady) {
            $this->approvedFinanceFixture($org, $actor, $order, $reviewer, $activation, $context);
        }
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
