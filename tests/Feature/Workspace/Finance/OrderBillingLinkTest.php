<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Finance\OrderBilling;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Finance\Actions\LinkAcceptedOrderInvoice;
use Modules\Finance\Actions\RecordInvoicePayment;
use Modules\Finance\Actions\VerifyBankReceipt;
use Modules\Finance\Services\OrderReceiptReviews;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Commerce\OrderBillingFixture;
use Tests\TestCase;

final class OrderBillingLinkTest extends TestCase
{
    use OrderBillingFixture, RefreshDatabase;

    public function test_never_exposes_legacy_invoice_or_inexact_storage(): void
    {
        [$org, $actor, $order, $invoice] = $this->fixture('synthetic-order-unverified');
        $invoice->forceFill(['status' => 'issued'])->save();
        expect(app(OrderBilling::class)->find($org->id, $order->orderId))->toBeNull();
        expect(fn () => app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id))->toThrow(ValidationException::class);
        expect(DB::table('order_invoice_bindings')->count())->toBe(0);
    }

    public function test_links_reviewed_accepted_terms_once_and_refuses_unverified_allocations(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact collectible amounts require PostgreSQL.');
        }
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('synthetic-order-review');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        $link = app(LinkAcceptedOrderInvoice::class);
        $worker = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic member', 'member', $actor);
        expect(fn () => $link->handle($org, $worker, $order->orderId, $invoice->id))->toThrow(AuthorizationException::class);
        $bound = $link->handle($org, $actor, $order->orderId, $invoice->id);
        expect($link->handle($org, $actor, $order->orderId, $invoice->id)->id)->toBe($bound->id);
        $read = app(OrderBilling::class);
        $result = $read->find($org->id, $order->orderId);
        expect($result->total)->toBe('1126.0000')->and($result->verifiedReceived)->toBe('0.0000')->and($result->remaining)->toBe('1126.0000')->and($result->state)->toBe('collectible');
        expect(DB::transaction(fn () => $read->lock($org->id, $order->orderId)))->toEqual($result);
        $other = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other tenant', 'foreign-order-tenant', 'XOF');
        expect($read->find($other->id, $order->orderId))->toBeNull();
        expect(DB::table('invoices')->where('organization_id', $org->id)->count())->toBe(1);
        expect(DB::table('journal_entries')->count())->toBe(0);
        $payment = DB::table('payments')->insertGetId([
            'organization_id' => $org->id, 'legal_entity_id' => $order->sellerId, 'account_id' => $order->accountId, 'reference' => 'SYNTHETIC-LEGACY',
            'currency' => $order->currency, 'paid_on' => now()->toDateString(), 'method' => 'bank', 'amount' => '1.0000',
        ]);
        DB::table('allocations')->insert(['organization_id' => $org->id, 'payment_id' => $payment, 'invoice_id' => $invoice->id, 'amount' => '1.0000']);
        $invoice->update(['status' => 'partially_paid']);
        expect($read->find($org->id, $order->orderId))->toBeNull();
    }

    public function test_refuses_different_reviewed_precision(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact collectible amounts require PostgreSQL.');
        }
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('synthetic-order-incompatible');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer, 2);
        expect(fn () => app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id))->toThrow(ValidationException::class);
        expect(DB::table('order_invoice_bindings')->count())->toBe(0);
        expect(app(OrderBilling::class)->find($org->id, $order->orderId))->toBeNull();
    }

    public function test_order_receipt_requires_independently_reviewed_payer_association_before_allocation(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact collectible amounts require PostgreSQL.');
        }
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('synthetic-order-receipt');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);
        [$bank, $transaction] = $this->matchedReceiptFixture($org, $actor, $order, '600.0000', 'SYNTHETIC-RECEIPT-REVIEW');
        $expected = ['entity_id' => $order->sellerId, 'account_id' => $order->accountId, 'currency' => $order->currency, 'amount' => '600.0000', 'minor_units' => 0];
        expect(fn () => app(VerifyBankReceipt::class)->handle($org, $actor->user, $invoice->id, $bank->id, $transaction->id, $expected))->toThrow(ValidationException::class);
        expect(fn () => app(RecordInvoicePayment::class)->handle($org, $actor, $invoice, ['amount' => '600', 'date' => '2026-06-10']))->toThrow(ValidationException::class);
        $service = app(OrderReceiptReviews::class);
        $claim = $service->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-INDEPENDENT-REFERENCE');
        expect(DB::table('payments')->count())->toBe(0);
        expect(app(OrderBilling::class)->find($org->id, $order->orderId))->toBeNull(); // Pending review holds collection.
        expect(fn () => $service->review($org, $actor, $claim->id))->toThrow(HttpException::class);
        $review = $service->review($org, $reviewer, $claim->id);
        expect($review['payer'])->toBe('Synthetic payer')->and($review['evidence'])->toBe('SYNTHETIC-INDEPENDENT-REFERENCE');
        $service->decide($org, $reviewer, $claim->id, $review['binding'], 'approved');
        $current = app(OrderBilling::class)->find($org->id, $order->orderId);
        expect($current->verifiedReceived)->toBe('600.0000')->and($current->remaining)->toBe('526.0000')->and($current->state)->toBe('collectible');
        expect(DB::table('payments')->count())->toBe(1)->and(DB::table('journal_entries')->count())->toBe(1);
        expect(DB::table('order_receipt_reviews')->where('id', $claim->id)->value('payer'))->not->toBe('Synthetic payer');
        expect(json_encode(DB::table('audit_events')->get(), JSON_THROW_ON_ERROR))->not->toContain('SYNTHETIC-INDEPENDENT-REFERENCE');
        [$bank, $second] = $this->matchedReceiptFixture($org, $actor, $order, '526.0000', 'SYNTHETIC-RECEIPT-BALANCE');
        $remaining = $service->submit($org, $actor, $order->orderId, $bank->id, $second->id, $reviewer->id, 'Synthetic payer', 'SYNTHETIC-BALANCE-DOCUMENT');
        $details = $service->review($org, $reviewer, $remaining->id);
        expect(fn () => $service->decide($org, $reviewer, $remaining->id, str_repeat('0', 64), 'approved'))->toThrow(ValidationException::class);
        $service->decide($org, $reviewer, $remaining->id, $details['binding'], 'approved');
        $settled = app(OrderBilling::class)->find($org->id, $order->orderId);
        expect($settled->verifiedReceived)->toBe('1126.0000')->and($settled->remaining)->toBe('0.0000')->and($settled->state)->toBe('settled');
        expect($invoice->refresh()->status)->toBe('paid');
        expect(DB::table('payments')->count())->toBe(2)->and(DB::table('journal_entries')->count())->toBe(2);
        expect(fn () => $service->decide($org, $reviewer, $remaining->id, $details['binding'], 'approved'))->toThrow(ValidationException::class);

    }

    public function test_stale_source_cannot_be_approved_or_released_and_explicit_rejection_records_no_payment(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact collectible amounts require PostgreSQL.');
        }
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('synthetic-order-rejected');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);
        [$bank, $transaction] = $this->matchedReceiptFixture($org, $actor, $order, '50.0000', 'SYNTHETIC-UNCONFIRMED');
        $service = app(OrderReceiptReviews::class);
        expect(fn () => $service->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $actor->id, 'Synthetic payer', 'TEST-SELF'))->toThrow(ValidationException::class);
        $claim = $service->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payer', 'TEST-REVIEW');
        $review = $service->review($org, $reviewer, $claim->id);
        $transaction->update(['reference' => 'SYNTHETIC-CHANGED-SOURCE']);
        expect(fn () => $service->decide($org, $reviewer, $claim->id, $review['binding'], 'approved'))->toThrow(ValidationException::class);
        expect($claim->refresh()->status)->toBe('pending')->and(app(OrderBilling::class)->find($org->id, $order->orderId))->toBeNull();
        $service->decide($org, $reviewer, $claim->id, $review['binding'], 'rejected');
        expect($claim->refresh()->status)->toBe('rejected')->and(DB::table('payments')->count())->toBe(0);
        expect(app(OrderBilling::class)->find($org->id, $order->orderId)->verifiedReceived)->toBe('0.0000');
        expect(fn () => $service->submit($org, $actor, $order->orderId, $bank->id, $transaction->id, $reviewer->id, 'Synthetic payer', 'TEST-NEW'))->toThrow(ValidationException::class);
    }
}
