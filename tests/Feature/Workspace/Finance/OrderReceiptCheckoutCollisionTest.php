<?php

use App\Contracts\Finance\OrderBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Actions\ClaimHostedCheckout;
use Modules\Finance\Actions\VerifyBankReceipt;
use Modules\Finance\Services\OrderReceiptReviews;
use Tests\Support\Commerce\HostedCheckoutClaimFixture;
use Tests\TestCase;

final class OrderReceiptCheckoutCollisionTest extends TestCase
{
    use HostedCheckoutClaimFixture, RefreshDatabase;

    public function test_durable_host_claim_preserves_manual_bank_review_but_refuses_approval_and_allocation(): void
    {
        [$org, $actor, $order, $reviewer, $buyer, $slot] = $this->fixedFixture('manual-hold-after-checkout-claim');
        Http::fake();
        Http::preventStrayRequests();
        $this->configuredClaim();
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->not->toBeNull();
        $journalCount = DB::table('journal_entries')->where('organization_id', $org->id)->count();
        [$bank, $transaction] = $this->matchedReceiptFixture($org, $actor, $order, '600.0000', 'SYNTHETIC-LATE-MANUAL-FUNDS');
        $service = app(OrderReceiptReviews::class);
        $hold = $service->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-SOURCE-REFERENCE');
        $review = $service->review($org, $reviewer, $hold->id);
        expect($review['sourceStillMatches'])->toBeTrue();
        expect(fn () => $service->decide($org, $reviewer, $hold->id, $review['binding'], 'approved'))->toThrow(ValidationException::class);
        expect($hold->refresh()->status)->toBe('pending')->and($slot->refresh()->state)->toBe('dispatching');
        expect(app(OrderBilling::class)->find($org->id, $order->orderId))->toBeNull();
        expect(DB::table('payments')->count())->toBe(0)->and(DB::table('allocations')->count())->toBe(0)->and(DB::table('verified_receipts')->count())->toBe(0);
        expect(DB::table('bank_transactions')->where('id', $transaction->id)->exists())->toBeTrue();
        expect(DB::table('bank_transaction_matches')->where('bank_transaction_id', $transaction->id)->count())->toBe(1);
        expect(DB::table('journal_entries')->where('organization_id', $org->id)->count())->toBe($journalCount + 1);
        expect($review['allocationBlocked'])->toBeTrue();
        // Rejecting incorrect claimed attribution does not erase the real statement or posted ledger evidence.
        $service->decide($org, $reviewer, $hold->id, $review['binding'], 'rejected');
        expect($hold->refresh()->status)->toBe('rejected')->and($slot->refresh()->state)->toBe('dispatching');
        expect(DB::table('bank_transactions')->where('id', $transaction->id)->exists())->toBeTrue();
        expect(DB::table('payments')->count())->toBe(0);
        Http::assertNothingSent();
    }

    public function test_existing_pending_manual_evidence_denies_concurrent_claim_and_valid_approval_remains_available(): void
    {
        [$org, $actor, $order, $reviewer, $buyer, $slot] = $this->fixedFixture('manual-review-before-checkout-claim');
        $this->configuredClaim();
        [$bank, $transaction] = $this->matchedReceiptFixture($org, $actor, $order, '600.0000', 'SYNTHETIC-MANUAL-FIRST');
        $service = app(OrderReceiptReviews::class);
        $review = $service->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-SOURCE-REFERENCE');
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull();
        $details = $service->review($org, $reviewer, $review->id);
        expect($details['allocationBlocked'])->toBeFalse();
        $service->decide($org, $reviewer, $review->id, $details['binding'], 'approved');
        expect(app(OrderBilling::class)->find($org->id, $order->orderId)?->verifiedReceived)->toBe('600.0000');
        expect($slot->refresh()->state)->toBe('reserved');
        expect(app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId))->toBeNull(); // Stale full-amount slot.
        expect(DB::table('hosted_checkout_dispatch_claims')->count())->toBe(0);
        expect(DB::table('payments')->count())->toBe(1)->and(DB::table('allocations')->count())->toBe(1);
        $expected = ['entity_id' => $order->sellerId, 'account_id' => $order->accountId, 'currency' => $order->currency, 'amount' => '600.0000', 'minor_units' => 0];
        expect(app(VerifyBankReceipt::class)->handle($org, $reviewer->user, $slot->invoice_id, $bank->id, $transaction->id, $expected, $review->id)->id)->toBe((int) DB::table('payments')->sole()->id);
        expect(DB::table('payments')->count())->toBe(1);
    }
}
