<?php

use App\Contracts\Access\AuditTrail;
use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutSession;
use App\Contracts\Commerce\NullVerifiedProviderCaptures;
use App\Contracts\Commerce\VerifiedProviderCaptureProof;
use App\Contracts\Commerce\VerifiedProviderCaptures;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Finance\OrderSettlementAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Finance\Actions\ClaimHostedCheckout;
use Modules\Finance\Actions\PostVerifiedProviderCapture;
use Modules\Finance\Models\HostedCheckoutDispatchClaim;
use Modules\Finance\Models\HostedCheckoutDispatchPreflight;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\ProviderCapturePosting;
use Modules\Finance\Services\BillingBook;
use Modules\Finance\Services\HostedCheckoutSessionVault;
use Modules\Finance\Services\OrderDisputeCases;
use Tests\Support\Commerce\HostedCheckoutClaimFixture;
use Tests\TestCase;

final class VerifiedProviderCapturePostingTest extends TestCase
{
    use HostedCheckoutClaimFixture, RefreshDatabase;

    public function test_default_null_proof_never_posts_and_explicit_synthetic_proof_posts_once_to_clearing(): void
    {
        [$org, $actor, $order, $reviewer, $buyer, $reservation] = $this->fixedFixture('synthetic-provider-capture-writer');
        $this->configuredClaim();
        $permit = app(ClaimHostedCheckout::class)->handle($org, $buyer, $order->orderId);
        $this->assertNotNull($permit);
        $claim = HostedCheckoutDispatchClaim::query()->sole();
        $preflight = HostedCheckoutDispatchPreflight::query()->sole();
        $this->travelTo(now()->addSeconds(5));
        $session = app(HostedCheckoutSessionVault::class)->attach($org->id, $reservation->id, new CheckoutSession(new CheckoutIdentity('synthetic-provider', 'synthetic-merchant', 'sandbox', 'synthetic-capture-session'), 'https://checkout.example.test/synthetic'));
        $this->assertNotNull($session);
        $this->travelTo(now()->addSeconds(10));
        // Explicit synthetic provider testimony; never a production default or actual provider I/O.
        $id = DB::table('hosted_checkout_capture_observations')->insertGetId([
            'organization_id' => $org->id, 'reservation_id' => $reservation->id, 'claim_id' => $claim->id, 'preflight_id' => $preflight->id, 'session_id' => $session->sessionId,
            'order_id' => $order->orderId, 'order_line_id' => $order->lineId, 'invoice_id' => $reservation->invoice_id, 'seller_id' => $order->sellerId, 'account_id' => $order->accountId,
            'provider' => $permit->context->provider, 'merchant' => $permit->context->merchant, 'mode' => $permit->context->mode, 'currency' => $order->currency, 'minor_units' => $order->minorUnits,
            'amount_minor' => $reservation->amount_minor, 'capture_source_kind' => 'session_full_capture', 'capture_identity_digest' => hash('sha256', 'synthetic-capture-identity'),
            'possible_capture_from' => $claim->claimed_at, 'observed_at' => now(), 'provider_captured_at' => null, 'timing_basis' => 'verified_observed',
        ]);
        app()->instance(VerifiedProviderCaptures::class, new NullVerifiedProviderCaptures);
        expect(app(PostVerifiedProviderCapture::class)->handle($org->id, $id))->toBeNull();
        $this->assertDatabaseCount('payments', 0);
        $proof = new VerifiedProviderCaptureProof($org->id, $order->orderId, $order->lineId, $reservation->invoice_id, $order->sellerId, $order->accountId, $reservation->id, $claim->id, $preflight->id, $session->sessionId, $id, $permit->context, hash('sha256', 'synthetic-capture-identity'), $reservation->amount_minor, $order->minorUnits, $order->currency, $claim->claimed_at->copy()->utc()->format('Y-m-d\\TH:i:sP'), now()->utc()->format('Y-m-d\\TH:i:sP'), null, 'verified_observed');
        app()->instance(VerifiedProviderCaptures::class, new class($proof) implements VerifiedProviderCaptures
        {
            public function __construct(private readonly VerifiedProviderCaptureProof $proof) {}

            public function find(int $organizationId, int $observationId): ?VerifiedProviderCaptureProof
            {
                return $this->proof->organizationId === $organizationId && $this->proof->observationId === $observationId ? $this->proof : null;
            }

            public function lock(int $organizationId, int $observationId): ?VerifiedProviderCaptureProof
            {
                return $this->find($organizationId, $observationId);
            }
        });
        $writer = app(PostVerifiedProviderCapture::class);
        config(['finance-provider-capture.enabled' => false]);
        expect($writer->handle($org->id, $id))->toBeNull();
        config(['finance-provider-capture.enabled' => true]);
        expect($writer->handle($org->id + 99999, $id))->toBeNull()->and($writer->handle($org->id, $id + 99999))->toBeNull();
        $disputes = app(OrderDisputeCases::class);
        $case = $disputes->submit($org, $actor, $order->orderId, $reviewer->id, (string) Str::uuid(), 'dispute', 'source_discrepancy');
        expect($writer->handle($org->id, $id))->toBeNull();
        $disputes->review($org, $reviewer, $case->id);
        $disputes->decide($org, $reviewer, $case->id, $case->binding, 'dismiss');
        expect(DB::table('hosted_checkout_capture_observations')->count())->toBe(1);
        $normalAudit = app(AuditTrail::class);
        $audit = Mockery::mock(AuditTrail::class);
        $audit->shouldReceive('record')->withArgs(fn ($org, $actor, $action) => $actor === null && $action === 'finance.provider_capture.posted')->once()->andThrow(new RuntimeException('Synthetic audit write failure.'));
        app()->instance(AuditTrail::class, $audit);
        expect(fn () => app(PostVerifiedProviderCapture::class)->handle($org->id, $id))->toThrow(RuntimeException::class, 'Synthetic audit write failure.');
        $this->assertDatabaseCount('provider_capture_postings', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('allocations', 0);
        $this->assertDatabaseCount('journal_entries', 1);
        expect(Invoice::query()->findOrFail($reservation->invoice_id)->status)->toBe('issued');
        app()->instance(AuditTrail::class, $normalAudit);
        $payment = app(PostVerifiedProviderCapture::class)->handle($org->id, $id);
        $this->assertNotNull($payment);
        $posting = ProviderCapturePosting::query()->sole();
        $entry = JournalEntry::query()->where('provider_capture_posting_id', $posting->id)->sole();
        expect($payment->amount)->toBe('1126.0000')->and($payment->method)->toBe('provider_capture')->and($payment->recorded_by)->toBeNull()
            ->and($entry->posted_by)->toBeNull()->and($entry->status)->toBe('posted')->and($entry->reversal_of_id)->toBeNull();
        expect($entry->lines()->where('ledger_account_id', $posting->clearing_account_id)->sole()->debit)->toBe('1126.0000');
        expect($entry->lines()->where('ledger_account_id', $posting->receivable_account_id)->sole()->credit)->toBe('1126.0000');
        expect($writer->handle($org->id, $id)?->id)->toBe($payment->id);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('allocations', 1);
        $this->assertDatabaseCount('journal_entries', 2);
        expect(Invoice::query()->findOrFail($reservation->invoice_id)->status)->toBe('paid');
        expect(app(OrderBilling::class)->find($org->id, $order->orderId)?->state)->toBe('settled');
        $settlement = app(OrderSettlementAuthority::class)->find($org->id, $order->orderId);
        $this->assertNotNull($settlement);
        expect($settlement->verifiedAmount)->toBe('1126.0000');
        $this->travelTo(now()->addSeconds(30));
        expect(app(OrderSettlementAuthority::class)->find($org->id, $order->orderId)?->verifiedFullAt)->toBe($settlement->verifiedFullAt);
        expect(fn () => $posting->forceFill(['amount' => '1125.0000'])->save())->toThrow(LogicException::class);
        expect(fn () => $posting->delete())->toThrow(LogicException::class);
        $rollback = require base_path('Modules/Finance/database/migrations/2026_12_26_000244_create_provider_capture_postings.php');
        expect(fn () => $rollback->down())->toThrow(RuntimeException::class);
        $book = app(BillingBook::class);
        $rows = collect($book->postings($org->id, $order->sellerId, true, $book->invoices($org->id, $order->sellerId)));
        expect($rows->where('debit', 'provider_clearing')->count())->toBe(1)->and($rows->where('debit', 'cash')->count())->toBe(0);
        DB::table('journal_lines')->where('entry_id', $entry->id)->where('ledger_account_id', $posting->clearing_account_id)->update(['debit' => '1125.0000']);
        expect($writer->handle($org->id, $id))->toBeNull()->and(app(OrderSettlementAuthority::class)->find($org->id, $order->orderId))->toBeNull();
        $this->assertDatabaseCount('payments', 1);
    }
}
