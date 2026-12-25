<?php

use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderBilling;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Services\OrderDisputeCases;
use Modules\Finance\Services\OrderRefundHoldRestrictions;
use Modules\Finance\Services\OrderRefundReservations;
use Tests\Support\Commerce\ManualRefundFixture;
use Tests\TestCase;

final class ManualRefundReservationsTest extends TestCase
{
    use ManualRefundFixture, RefreshDatabase;

    public function test_pending_and_approved_exact_source_reservations_consume_only_review_capacity_without_money(): void
    {
        [$org, $actor, $reviewer, $order, $invoice, $case, $receipt] = $this->refundFixture('refund-review-capacity');
        $service = app(OrderRefundReservations::class);
        $request = (string) Str::uuid();
        $quote = $service->quote($org, $actor, $case->id, $receipt->id);
        expect($quote['sourceAmount'])->toBe('600.0000')->and($quote['unreservedAmount'])->toBe('600.0000');
        expect(fn () => $service->submit($org, $actor, $case->id, $receipt->id, '600.01', '600', $reviewer->id, (string) Str::uuid()))->toThrow(ValidationException::class);
        expect(fn () => $service->submit($org, $actor, $case->id, $receipt->id, '1', '600', $actor->id, (string) Str::uuid()))->toThrow(ValidationException::class);
        $reservation = $service->submit($org, $actor, $case->id, $receipt->id, '400', '600', $reviewer->id, $request);
        expect($service->submit($org, $actor, $case->id, $receipt->id, '400', '600', $reviewer->id, $request)->id)->toBe($reservation->id);
        expect(fn () => $service->submit($org, $actor, $case->id, $receipt->id, '401', '600', $reviewer->id, $request))->toThrow(ValidationException::class);
        expect(fn () => $reservation->forceFill(['amount' => '401'])->save())->toThrow(LogicException::class);
        expect(fn () => $service->submit($org, $actor, $case->id, $receipt->id + 100000, '1', '600', $reviewer->id, (string) Str::uuid()))->toThrow(ValidationException::class);
        expect($service->quote($org, $actor, $case->id, $receipt->id)['unreservedAmount'])->toBe('200.0000');
        // A second case for the same order cannot reserve the same source a second time.
        $otherCase = app(OrderDisputeCases::class)->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'possible_duplicate');
        app(OrderDisputeCases::class)->decide($org, $reviewer, $otherCase->id, $otherCase->binding, 'continue_hold');
        expect($service->quote($org, $actor, $otherCase->id, $receipt->id)['unreservedAmount'])->toBe('200.0000');
        expect(fn () => $service->submit($org, $actor, $otherCase->id, $receipt->id, '201', '200', $reviewer->id, (string) Str::uuid()))->toThrow(ValidationException::class);
        expect(fn () => $service->submit($org, $actor, $case->id, $receipt->id, '201', '200', $reviewer->id, (string) Str::uuid()))->toThrow(ValidationException::class);
        expect(fn () => $service->submit($org, $actor, $case->id, $receipt->id, '100', '600', $reviewer->id, (string) Str::uuid()))->toThrow(ValidationException::class);
        $restrictions = app(OrderRefundHoldRestrictions::class);
        expect(DB::transaction(fn () => $restrictions->canRelease($org->id, $case->id)))->toBeFalse();
        $review = $service->review($org, $reviewer, $reservation->id);
        expect($review['sourceStillMatches'])->toBeTrue();
        $reviewer->forceFill(['status' => 'suspended'])->save();
        expect(fn () => $service->decide($org, $reviewer, $reservation->id, $review['binding'], 'declined'))->toThrow(AuthorizationException::class);
        $reviewer->forceFill(['status' => 'active'])->save();
        $declined = $service->decide($org, $reviewer, $reservation->id, $review['binding'], 'declined');
        expect(fn () => $declined->delete())->toThrow(LogicException::class);
        expect($service->decide($org, $reviewer, $reservation->id, $review['binding'], 'declined')->id)->toBe($declined->id);
        expect($service->quote($org, $actor, $case->id, $receipt->id)['unreservedAmount'])->toBe('600.0000');
        expect(DB::transaction(fn () => $restrictions->canRelease($org->id, $case->id)))->toBeTrue();
        $approved = $service->submit($org, $actor, $case->id, $receipt->id, '500', '600', $reviewer->id, (string) Str::uuid());
        $view = $service->review($org, $reviewer, $approved->id);
        $decision = $service->decide($org, $reviewer, $approved->id, $view['binding'], 'approved');
        expect($decision->outcome)->toBe('approved');
        expect($service->quote($org, $actor, $case->id, $receipt->id)['unreservedAmount'])->toBe('100.0000');
        expect(DB::transaction(fn () => $restrictions->canRelease($org->id, $case->id)))->toBeFalse();
        $cases = app(OrderDisputeCases::class);
        $release = $cases->requestRelease($org, $actor, $case->id, $reviewer->id, (string) Str::uuid(), 'evidence_reconciled');
        expect(fn () => $cases->decideRelease($org, $reviewer, $release->id, $release->binding, 'approved'))->toThrow(ValidationException::class);
        expect(app(OrderBilling::class)->find($org->id, $order->orderId)?->verifiedReceived)->toBe('600.0000');
        expect(DB::table('payments')->count())->toBe(1)->and(DB::table('allocations')->count())->toBe(1)->and(DB::table('journal_entries')->count())->toBe(2)->and($invoice->refresh()->status)->toBe('partially_paid');
        $migration = require base_path('Modules/Finance/database/migrations/2026_12_26_000243_create_manual_refund_reservations.php');
        expect(fn () => $migration->down())->toThrow(RuntimeException::class);
    }

    public function test_pending_case_and_changed_actual_receipt_do_not_allow_new_refund_review_or_approval(): void
    {
        [$org, $actor, $reviewer, , , $case, $receipt] = $this->refundFixture('refund-review-stale', false);
        $service = app(OrderRefundReservations::class);
        expect(fn () => $service->submit($org, $actor, $case->id, $receipt->id, '400', '600', $reviewer->id, (string) Str::uuid()))->toThrow(ValidationException::class);
        app(OrderDisputeCases::class)->decide($org, $reviewer, $case->id, $case->binding, 'continue_hold');
        $reservation = $service->submit($org, $actor, $case->id, $receipt->id, '400', '600', $reviewer->id, (string) Str::uuid());
        $view = $service->review($org, $reviewer, $reservation->id);
        DB::table('journal_lines')->where('id', $receipt->journal_line_id)->update(['debit' => '599.0000']);
        expect(fn () => $service->decide($org, $reviewer, $reservation->id, $view['binding'], 'approved'))->toThrow(ValidationException::class);
        expect(DB::transaction(fn () => app(OrderRefundHoldRestrictions::class)->canRelease($org->id, $case->id)))->toBeFalse();
        expect($service->review($org, $reviewer, $reservation->id)['sourceStillMatches'])->toBeFalse();
        $service->decide($org, $reviewer, $reservation->id, $view['binding'], 'declined');
        expect(DB::transaction(fn () => app(OrderRefundHoldRestrictions::class)->canRelease($org->id, $case->id)))->toBeTrue();
        expect(DB::table('payments')->count())->toBe(1)->and(DB::table('journal_entries')->count())->toBe(2);
    }

    public function test_pending_refund_blocks_actual_case_release_until_independently_declined(): void
    {
        [$org, $actor, $reviewer, $order, , $case, $receipt] = $this->refundFixture('refund-blocks-case-release');
        $service = app(OrderRefundReservations::class);
        $reservation = $service->submit($org, $actor, $case->id, $receipt->id, '100', '600', $reviewer->id, (string) Str::uuid());
        $cases = app(OrderDisputeCases::class);
        $release = $cases->requestRelease($org, $actor, $case->id, $reviewer->id, (string) Str::uuid(), 'evidence_reconciled');
        expect(fn () => $cases->decideRelease($org, $reviewer, $release->id, $release->binding, 'approved'))->toThrow(ValidationException::class);
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1);
        $review = $service->review($org, $reviewer, $reservation->id);
        $service->decide($org, $reviewer, $reservation->id, $review['binding'], 'declined');
        // Decline clears only reservation capacity, not the continued case hold.
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1);
        $resolved = $cases->decideRelease($org, $reviewer, $release->id, $release->binding, 'approved');
        expect($resolved->outcome)->toBe('approved')->and(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(0);
        expect(fn () => $service->submit($org, $actor, $case->id, $receipt->id, '100', '600', $reviewer->id, (string) Str::uuid()))->toThrow(ValidationException::class);
        expect(DB::table('payments')->count())->toBe(1)->and(DB::table('journal_entries')->count())->toBe(2);
    }
}
