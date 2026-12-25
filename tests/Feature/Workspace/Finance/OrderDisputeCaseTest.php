<?php

namespace Tests\Feature\Workspace\Finance;

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Finance\NullOrderAccessHolds;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderBilling;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Finance\Actions\LinkAcceptedOrderInvoice;
use Modules\Finance\Services\OrderDisputeCases;
use Modules\Finance\Services\OrderReceiptReviews;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Commerce\OrderBillingFixture;
use Tests\TestCase;

final class OrderDisputeCaseTest extends TestCase
{
    use OrderBillingFixture, RefreshDatabase;

    public function test_unlinked_billing_does_not_create_case_and_disabled_hold_source_is_unknown(): void
    {
        [$org, $actor, $order, , $reviewer] = $this->fixture('dispute-unlinked');
        $service = app(OrderDisputeCases::class);
        expect(fn () => $service->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'source_discrepancy'))->toThrow(ValidationException::class);
        expect(DB::table('order_dispute_cases')->count())->toBe(0)
            ->and((new NullOrderAccessHolds)->active($org->id, $order->orderId))->toBeNull();
        if (DB::getDriverName() !== 'pgsql') {
            expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId))->toBeNull();
        }
    }

    public function test_disputes_require_independent_review_and_release_only_their_own_hold(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact linked billing requires PostgreSQL.');
        }
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('dispute-independent');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);
        $service = app(OrderDisputeCases::class);
        $holds = app(OrderAccessHolds::class);
        $empty = $holds->active($org->id, $order->orderId);
        expect($empty)->not->toBeNull()->and($empty->activeCount)->toBe(0)->and($empty->revision)->toBe(0);
        expect(fn () => $service->submit($org, $actor, $order->orderId, $actor->id, (string) Str::uuid(), 'dispute', 'source_discrepancy'))->toThrow(ValidationException::class);
        $request = (string) Str::uuid();
        $one = $service->submit($org, $actor, $order->orderId, $reviewer->id, $request, 'dispute', 'source_discrepancy');
        expect($service->submit($org, $actor, $order->orderId, $reviewer->id, $request, 'dispute', 'source_discrepancy')->id)->toBe($one->id)
            ->and($one->observed_billing_state)->toBe('collectible')
            ->and($one->observed_verified_received)->toBe('0.0000');
        expect(fn () => $service->submit($org, $actor, $order->orderId, $reviewer->id, $request, 'dispute', 'possible_duplicate'))->toThrow(ValidationException::class);
        $two = $service->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'possible_duplicate');
        $active = $holds->active($org->id, $order->orderId);
        expect($active?->activeCount)->toBe(2)->and($active?->revision)->toBe(2);
        $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other seller', 'dispute-foreign', 'XOF');
        expect($holds->active($foreign->id, $order->orderId))->toBeNull();
        $outsider = Membership::query()->where('organization_id', $foreign->id)->sole();
        $ordinary = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic worker', 'member', $actor);
        expect(fn () => $service->submit($org, $outsider, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'source_discrepancy'))->toThrow(AuthorizationException::class);
        expect(fn () => $service->submit($org, $ordinary, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'source_discrepancy'))->toThrow(AuthorizationException::class);
        $reviewer->forceFill(['status' => 'suspended'])->save();
        expect(fn () => $service->decide($org, $reviewer, $one->id, $one->binding, 'dismiss'))->toThrow(AuthorizationException::class);
        $reviewer->forceFill(['status' => 'active'])->save();
        expect(fn () => $service->review($org, $actor, $one->id))->toThrow(HttpException::class);
        expect(fn () => $service->decide($org, $reviewer, $one->id, str_repeat('0', 64), 'dismiss'))->toThrow(ValidationException::class);
        $reviewed = $service->review($org, $reviewer, $one->id);
        $first = $service->decide($org, $reviewer, $one->id, $reviewed->binding, 'dismiss');
        expect($service->decide($org, $reviewer, $one->id, $reviewed->binding, 'dismiss')->id)->toBe($first->id)
            ->and($holds->active($org->id, $order->orderId)?->activeCount)->toBe(1)
            ->and($holds->active($org->id, $order->orderId)?->revision)->toBe(3);
        expect(fn () => $service->decide($org, $reviewer, $one->id, $reviewed->binding, 'continue_hold'))->toThrow(ValidationException::class);
        $reviewed = $service->review($org, $reviewer, $two->id);
        $service->decide($org, $reviewer, $two->id, $reviewed->binding, 'continue_hold');
        expect($holds->active($org->id, $order->orderId)?->activeCount)->toBe(1)
            ->and($holds->active($org->id, $order->orderId)?->revision)->toBe(4)
            ->and(DB::transaction(fn () => $holds->lock($org->id, $order->orderId)))->toEqual($holds->active($org->id, $order->orderId))
            ->and(DB::table('payments')->count())->toBe(0)
            ->and(DB::table('journal_entries')->count())->toBe(0)
            ->and($invoice->refresh()->status)->toBe('issued');
        expect(fn () => $one->forceFill(['reason_code' => 'other'])->save())->toThrow(LogicException::class);
        $migration = require base_path('Modules/Finance/database/migrations/2026_12_26_000240_create_order_dispute_review_cases.php');
        expect(fn () => $migration->down())->toThrow(RuntimeException::class);
    }

    public function test_pending_real_receipt_can_be_disputed_without_inventing_money_and_stale_scope_cannot_release(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact linked billing requires PostgreSQL.');
        }
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('dispute-pending');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);
        [$bank, $transaction] = $this->matchedReceiptFixture($org, $actor, $order, '50.0000', 'SYNTHETIC-PENDING-DISPUTE');
        app(OrderReceiptReviews::class)->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-REVIEW-EVIDENCE');
        expect(app(OrderBilling::class)->find($org->id, $order->orderId))->toBeNull();
        $service = app(OrderDisputeCases::class);
        $case = $service->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'contested_payment');
        expect($case->observed_billing_state)->toBe('unavailable')->and($case->observed_verified_received)->toBeNull();
        expect(fn () => $service->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'refund', 'contested_payment', '50.0000'))->toThrow(ValidationException::class);
        expect(fn () => $service->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'contested_payment', '1.0000'))->toThrow(ValidationException::class);
        $view = $service->review($org, $reviewer, $case->id);
        $invoice->forceFill(['reference' => 'SYNTHETIC-STALE-BINDING'])->save();
        expect(fn () => $service->decide($org, $reviewer, $case->id, $view->binding, 'dismiss'))->toThrow(ValidationException::class);
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1)
            ->and(DB::table('order_dispute_decisions')->count())->toBe(0)
            ->and(DB::table('payments')->count())->toBe(0)
            ->and(DB::table('journal_entries')->count())->toBe(1);
    }

    public function test_refund_amount_is_never_authorized_even_for_an_actually_verified_settled_order(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact linked billing requires PostgreSQL.');
        }
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('dispute-settled');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);
        [$bank, $transaction] = $this->matchedReceiptFixture($org, $actor, $order, $order->total, 'SYNTHETIC-SETTLED-DISPUTE');
        $receipts = app(OrderReceiptReviews::class);
        $claim = $receipts->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-SETTLEMENT');
        $details = $receipts->review($org, $reviewer, $claim->id);
        $receipts->decide($org, $reviewer, $claim->id, $details['binding'], 'approved');
        expect(app(OrderBilling::class)->find($org->id, $order->orderId)?->state)->toBe('settled');
        $service = app(OrderDisputeCases::class);
        expect(fn () => $service->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'refund', 'contested_payment', $order->total))->toThrow(ValidationException::class);
        $case = $service->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'contested_payment');
        expect($case->observed_verified_received)->toBe($order->total)->and($case->observed_billing_state)->toBe('settled');
        $view = $service->review($org, $reviewer, $case->id);
        $service->decide($org, $reviewer, $case->id, $view->binding, 'dismiss');
        expect($invoice->refresh()->status)->toBe('paid')
            ->and(DB::table('payments')->count())->toBe(1)
            ->and(DB::table('verified_receipts')->count())->toBe(1)
            ->and(DB::table('journal_entries')->count())->toBe(1)
            ->and(app(OrderBilling::class)->find($org->id, $order->orderId)?->verifiedReceived)->toBe($order->total);
    }

    public function test_continued_hold_releases_only_its_case_after_separate_independent_approval(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact linked billing requires PostgreSQL.');
        }
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('dispute-release');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);
        $service = app(OrderDisputeCases::class);
        $holds = app(OrderAccessHolds::class);
        $one = $service->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'source_discrepancy');
        $two = $service->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'possible_duplicate');
        $service->decide($org, $reviewer, $one->id, $one->binding, 'continue_hold');
        $service->decide($org, $reviewer, $two->id, $two->binding, 'continue_hold');
        expect($holds->active($org->id, $order->orderId)?->activeCount)->toBe(2)->and($holds->active($org->id, $order->orderId)?->revision)->toBe(4);
        expect(fn () => $service->requestRelease($org, $actor, $one->id, $actor->id, (string) Str::uuid(), 'evidence_reconciled'))->toThrow(ValidationException::class);
        $uuid = (string) Str::uuid();
        $request = $service->requestRelease($org, $actor, $one->id, $reviewer->id, $uuid, 'evidence_reconciled');
        expect($service->requestRelease($org, $actor, $one->id, $reviewer->id, $uuid, 'evidence_reconciled')->id)->toBe($request->id);
        expect(fn () => $service->requestRelease($org, $actor, $one->id, $reviewer->id, (string) Str::uuid(), 'evidence_reconciled'))->toThrow(ValidationException::class);
        expect(fn () => $service->decideRelease($org, $actor, $request->id, $request->binding, 'approved'))->toThrow(HttpException::class);
        expect(fn () => $service->decideRelease($org, $reviewer, $request->id, str_repeat('0', 64), 'approved'))->toThrow(ValidationException::class);
        $review = $service->reviewRelease($org, $reviewer, $request->id);
        $rejected = $service->decideRelease($org, $reviewer, $request->id, $review->binding, 'rejected');
        expect($rejected->outcome)->toBe('rejected')->and($holds->active($org->id, $order->orderId)?->activeCount)->toBe(2)->and($holds->active($org->id, $order->orderId)?->revision)->toBe(6);
        $next = $service->requestRelease($org, $actor, $one->id, $reviewer->id, (string) Str::uuid(), 'evidence_reconciled');
        $decision = $service->decideRelease($org, $reviewer, $next->id, $next->binding, 'approved');
        expect($service->decideRelease($org, $reviewer, $next->id, $next->binding, 'approved')->id)->toBe($decision->id)
            ->and($holds->active($org->id, $order->orderId)?->activeCount)->toBe(1)->and($holds->active($org->id, $order->orderId)?->revision)->toBe(8)
            ->and(DB::table('order_dispute_decisions')->where('outcome', 'continue_hold')->count())->toBe(2)
            ->and(DB::table('payments')->count())->toBe(0)->and(DB::table('journal_entries')->count())->toBe(0)->and($invoice->refresh()->status)->toBe('issued');
        expect(fn () => $service->requestRelease($org, $actor, $one->id, $reviewer->id, (string) Str::uuid(), 'evidence_reconciled'))->toThrow(ValidationException::class);
        $migration = require base_path('Modules/Finance/database/migrations/2026_12_26_000242_create_order_dispute_release_reviews.php');
        expect(fn () => $migration->down())->toThrow(RuntimeException::class);
    }

    public function test_expired_or_stale_release_requests_never_release_the_original_hold(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact linked billing requires PostgreSQL.');
        }
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('dispute-release-stale');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);
        $service = app(OrderDisputeCases::class);
        $case = $service->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'source_discrepancy');
        $service->decide($org, $reviewer, $case->id, $case->binding, 'continue_hold');
        $first = $service->requestRelease($org, $actor, $case->id, $reviewer->id, (string) Str::uuid(), 'evidence_reconciled');
        $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other seller', 'release-foreign', 'XOF');
        $outsider = Membership::query()->where('organization_id', $foreign->id)->sole();
        expect(fn () => $service->decideRelease($foreign, $outsider, $first->id, $first->binding, 'approved'))->toThrow(ModelNotFoundException::class);
        $this->travel(7)->days();
        expect(fn () => $service->decideRelease($org, $reviewer, $first->id, $first->binding, 'approved'))->toThrow(ValidationException::class);
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1);
        $next = $service->requestRelease($org, $actor, $case->id, $reviewer->id, (string) Str::uuid(), 'evidence_reconciled');
        $invoice->forceFill(['reference' => 'SYNTHETIC-STALE-RELEASE'])->save();
        expect(fn () => $service->decideRelease($org, $reviewer, $next->id, $next->binding, 'approved'))->toThrow(ValidationException::class);
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1)->and(DB::table('order_dispute_release_decisions')->count())->toBe(0);
    }

    public function test_unknown_current_billing_and_revoked_reviewer_cannot_release_a_continued_hold(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact linked billing requires PostgreSQL.');
        }
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('dispute-release-unavailable');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);
        $service = app(OrderDisputeCases::class);
        $case = $service->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'source_discrepancy');
        expect(fn () => $service->requestRelease($org, $actor, $case->id, $reviewer->id, (string) Str::uuid(), 'evidence_reconciled'))->toThrow(ValidationException::class);
        $service->decide($org, $reviewer, $case->id, $case->binding, 'continue_hold');
        $release = $service->requestRelease($org, $actor, $case->id, $reviewer->id, (string) Str::uuid(), 'evidence_reconciled');
        $reviewer->forceFill(['status' => 'suspended'])->save();
        expect(fn () => $service->decideRelease($org, $reviewer, $release->id, $release->binding, 'approved'))->toThrow(AuthorizationException::class);
        $reviewer->forceFill(['status' => 'active'])->save();
        [$bank, $transaction] = $this->matchedReceiptFixture($org, $actor, $order, '50.0000', 'SYNTHETIC-RELEASE-PENDING');
        app(OrderReceiptReviews::class)->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-UNVERIFIED');
        expect(app(OrderBilling::class)->find($org->id, $order->orderId))->toBeNull();
        expect(fn () => $service->decideRelease($org, $reviewer, $release->id, $release->binding, 'approved'))->toThrow(ValidationException::class);
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1)
            ->and(DB::table('order_dispute_release_decisions')->count())->toBe(0)
            ->and(DB::table('payments')->count())->toBe(0);
    }
}
