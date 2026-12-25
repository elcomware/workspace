<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\CreateReviewedOrderInvoice;
use Modules\Finance\Actions\PostReviewedOrderReceivable;
use Modules\Finance\Actions\ReverseJournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\OrderInvoiceBinding;
use Modules\Finance\Services\BillingBook;
use Modules\Finance\Services\FiscalCalendar;
use Modules\Finance\Services\OrderReceivableEvidence;
use Modules\Finance\Services\OrderReceivablePolicies;
use Modules\Finance\Services\PostedCashPosition;
use Tests\Support\Commerce\OrderBillingFixture;
use Tests\TestCase;

final class OrderReceivablePostingTest extends TestCase
{
    use OrderBillingFixture, RefreshDatabase;

    public function test_receivable_posting_is_disabled_and_has_no_side_effects(): void
    {
        [$org, $actor, $order] = $this->acceptedOrderFixture('synthetic-receivable-disabled');
        expect(fn () => app(PostReviewedOrderReceivable::class)->handle($org, $actor, $order->orderId, 1))->toThrow(ValidationException::class);
        expect(DB::table('journal_entries')->count())->toBe(0);
        $worker = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic worker', 'member', $actor);
        expect(fn () => app(PostReviewedOrderReceivable::class)->handle($org, $worker, $order->orderId, 1))->toThrow(AuthorizationException::class);
    }

    public function test_independently_reviewed_exact_receivable_is_posted_once_with_no_cash_or_virtual_duplicate(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact reviewed receivable posting requires PostgreSQL.');
        }
        [$org, $actor, $order, $reviewer] = $this->acceptedOrderFixture('synthetic-receivable-posted');
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true, 'finance-receivable.enabled' => true]);
        $invoice = app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, '2026-06-20');
        app(ApplyChartOfAccounts::class)->handle($org, $order->sellerId);
        $accounts = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->whereIn('role', ['receivable', 'sales', 'vat_collected', 'cash'])->pluck('id', 'role');
        $policies = app(OrderReceivablePolicies::class);
        expect(fn () => $policies->submit($org, $actor, $order->sellerId, $activation, $accounts['cash'], $accounts['sales'], $accounts['vat_collected'], $reviewer->id, null))->toThrow(ValidationException::class);
        expect(fn () => $policies->submit($org, $actor, $order->sellerId, $activation, $accounts['receivable'], $accounts['sales'], $accounts['vat_collected'], $actor->id, null))->toThrow(ValidationException::class);
        $policy = $policies->submit($org, $actor, $order->sellerId, $activation, $accounts['receivable'], $accounts['sales'], $accounts['vat_collected'], $reviewer->id, null);
        expect(fn () => app(PostReviewedOrderReceivable::class)->handle($org, $actor, $order->orderId, $policy->id))->toThrow(ValidationException::class);
        $policies->decide($org, $reviewer, $order->sellerId, $policy->id, $policy->binding, 'approved');
        $post = app(PostReviewedOrderReceivable::class);
        $seller = app(LegalEntities::class)->primary($org->id);
        $this->assertNotNull($seller);
        $period = app(FiscalCalendar::class)->periodFor($org->id, $seller->id, '2026-06-10', $seller->fiscalYearStartMonth);
        $before = DB::table('numbering_counters')->where('organization_id', $org->id)->orderBy('id')->get()->toJson();
        $period->forceFill(['status' => 'closed', 'closed_by' => $actor->id, 'closed_at' => now()])->save();
        expect(fn () => $post->handle($org, $actor, $order->orderId, $policy->id))->toThrow(ValidationException::class);
        expect(DB::table('numbering_counters')->where('organization_id', $org->id)->orderBy('id')->get()->toJson())->toBe($before);
        expect(DB::table('journal_entries')->count())->toBe(0)->and($invoice->refresh()->entry_id)->toBeNull();
        $period->forceFill(['status' => 'open', 'closed_by' => null, 'closed_at' => null])->save();
        $book = app(BillingBook::class);
        $before = $book->postings($org->id, $order->sellerId, false, $book->invoices($org->id, $order->sellerId));
        expect(array_sum(array_column($before, 'amount')))->toBe(1126.0);
        $entry = $post->handle($org, $actor, $order->orderId, $policy->id);
        expect($entry->transaction_date->toDateString())->toBe('2026-06-10')->and($invoice->refresh()->entry_id)->toBe($entry->id);
        expect($entry->lines()->where('ledger_account_id', $accounts['receivable'])->sole()->debit)->toBe('1126.0000');
        expect($entry->lines()->where('ledger_account_id', $accounts['sales'])->sole()->credit)->toBe('1001.0000');
        expect($entry->lines()->where('ledger_account_id', $accounts['vat_collected'])->sole()->credit)->toBe('125.0000');
        expect($entry->lines()->where('ledger_account_id', $accounts['cash'])->exists())->toBeFalse();
        expect($post->handle($org, $actor, $order->orderId, $policy->id)->id)->toBe($entry->id);
        expect(DB::table('journal_entries')->count())->toBe(1)->and(DB::table('payments')->count())->toBe(0);
        $rows = $book->postings($org->id, $order->sellerId, true, $book->invoices($org->id, $order->sellerId));
        expect(array_sum(array_column($rows, 'amount')))->toBe(1126.0)->and(array_column($rows, 'credit'))->toBe(['sales', 'vat_collected']);
        expect(array_column($rows, 'entryId'))->toBe([$entry->id, $entry->id]);
        $position = app(PostedCashPosition::class)->forEntity($org->id, $order->sellerId, '2026-06-10');
        $this->assertSame('available', $position['state']);
        expect($position['positive'])->toBe('0.0000');
        expect(fn () => app(ReverseJournalEntry::class)->handle($org, $actor, $entry, null, '2026-06-10'))->toThrow(ValidationException::class);
        expect(DB::table('journal_entries')->count())->toBe(1);
        $link = OrderInvoiceBinding::query()->where('organization_id', $org->id)->where('order_id', $order->orderId)->sole();
        $policies->revoke($org, $actor, $order->sellerId, $policy->id);
        $evidence = app(OrderReceivableEvidence::class);
        expect($evidence->verified($order, $invoice->refresh(), $link)?->id)->toBe($entry->id);
        // Synthetic direct tamper is not an application workflow: a changed configuration cannot reauthorize history.
        $policy->refresh()->forceFill(['revenue_account_id' => $accounts['cash']])->save();
        expect($evidence->verified($order, $invoice->refresh(), $link))->toBeNull();
        $migration = require base_path('Modules/Finance/database/migrations/2026_12_26_000236_create_order_receivable_postings.php');
        expect(fn () => $migration->down())->toThrow(RuntimeException::class);
    }
}
