<?php

use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\NullVerifiedProviderCaptures;
use App\Contracts\Commerce\VerifiedProviderCaptures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Actions\AddSubAccount;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\ProviderCaptureAccountingContext;
use Modules\Finance\Services\ProviderCaptureAccountingPolicy;
use Modules\Finance\Services\ProviderClearingPolicyVersions;
use Tests\Support\Commerce\OrderBillingFixture;
use Tests\TestCase;

final class ProviderCaptureAccountingContextTest extends TestCase
{
    use OrderBillingFixture, RefreshDatabase;

    public function test_unavailable_durable_provider_observation_does_not_authorize_any_accounting(): void
    {
        [$org] = $this->acceptedOrderFixture('synthetic-capture-null-proof');
        app()->instance(VerifiedProviderCaptures::class, new NullVerifiedProviderCaptures);
        config(['finance-provider-capture.enabled' => true]);
        expect(DB::transaction(fn () => app(ProviderCaptureAccountingContext::class)->lock($org->id, 1)))->toBeNull();
        expect(DB::table('payments')->count())->toBe(0)->and(DB::table('journal_entries')->count())->toBe(0);
    }

    public function test_actual_reviewed_clearing_policy_requires_unambiguous_accounting_date_and_entire_possible_capture_window(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact approved clearing timing requires PostgreSQL.');
        }
        [$org, $actor, $order, $reviewer] = $this->acceptedOrderFixture('synthetic-capture-policy-window');
        $this->travelTo(now()->setTime(12, 0));
        app(ApplyChartOfAccounts::class)->handle($org, $order->sellerId);
        $receivable = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('role', 'receivable')->sole();
        $clearing = app(AddSubAccount::class)->handle($org, $actor, $order->sellerId, $receivable->id, $receivable->code.'TEST', 'Synthetic provider clearing');
        $context = new CheckoutContext('synthetic-provider', 'synthetic-merchant', 'sandbox');
        $policies = app(ProviderClearingPolicyVersions::class);
        $policy = $policies->submit($org, $actor, $order->sellerId, $context, $clearing->id, $receivable->id, '2026-06-10', '2026-06-12', $reviewer->id, null);
        $policies->decide($org, $reviewer, $order->sellerId, $policy->id, $policy->binding, 'approved');
        $this->travelTo(now()->setDate(2026, 6, 12)->setTime(12, 0));
        $resolver = app(ProviderCaptureAccountingPolicy::class);
        $read = fn (string $from, string $observed, ?string $captured, string $basis) => DB::transaction(fn () => $resolver->lock($org->id, $order->sellerId, $order->currency, $context, $from, $observed, $captured, $basis));
        expect($read('2026-06-10T12:00:00+00:00', '2026-06-10T12:01:00+00:00', null, 'verified_observed'))->toBeNull(); // Gate off.
        config(['finance-provider-capture.enabled' => true]);
        $sameDay = $read('2026-06-10T12:00:00+00:00', '2026-06-10T12:01:00+00:00', null, 'verified_observed');
        $this->assertNotNull($sameDay);
        expect($sameDay->policy->id)->toBe($policy->id)->and($sameDay->postingDate)->toBe('2026-06-10')->and($sameDay->timingBasis)->toBe('verified_observed')->and($sameDay->providerCapturedAt)->toBeNull();
        expect($read('2026-06-10T11:59:59+00:00', '2026-06-10T12:01:00+00:00', null, 'verified_observed'))->toBeNull();
        expect($read('2026-06-10T23:59:59+00:00', '2026-06-11T00:00:01+00:00', null, 'verified_observed'))->toBeNull();
        expect($read('2026-06-10T23:59:59+00:00', '2026-06-11T00:00:01+00:00', '2026-06-11T00:00:00+00:00', 'provider_captured')?->postingDate)->toBe('2026-06-11');
        expect($read('2026-06-10T12:00:00+00:00', '2026-06-10T12:01:00+00:00', '2026-06-10T12:02:00+00:00', 'provider_captured'))->toBeNull();
        expect($read('2026-06-10T12:00:00+00:00', '2026-06-10T12:01:00+00:00', '2026-06-10T12:00:10+00:00', 'verified_observed'))->toBeNull();
        expect($read('2026-06-10T12:00:00+00:00', '2026-06-10T12:01:00+00:00', null, 'provider_captured'))->toBeNull();
        expect($read('2026-06-10T12:00:00+01:00', '2026-06-10T12:01:00+00:00', null, 'verified_observed'))->toBeNull();
        $policies->revoke($org, $actor, $order->sellerId, $policy->id);
        expect($read('2026-06-10T12:00:00+00:00', '2026-06-10T12:01:00+00:00', null, 'verified_observed'))->toBeNull();
        expect(DB::table('payments')->count())->toBe(0)->and(DB::table('journal_entries')->count())->toBe(0);
    }
}
