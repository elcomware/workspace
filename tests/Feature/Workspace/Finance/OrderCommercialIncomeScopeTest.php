<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\CreateReviewedOrderInvoice;
use Modules\Finance\Actions\PostReviewedOrderReceivable;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\OrderInvoiceBinding;
use Modules\Finance\Services\BillingBook;
use Modules\Finance\Services\OrderReceivableEvidence;
use Modules\Finance\Services\OrderReceivablePolicies;
use Modules\Finance\Services\PostedCashPosition;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Portal\Services\CommerceIntents;
use Tests\Support\Commerce\DigitalOrderFixture;
use Tests\Support\Commerce\OrderBillingFixture;
use Tests\TestCase;

final class OrderCommercialIncomeScopeTest extends TestCase
{
    use OrderBillingFixture, RefreshDatabase;

    public function test_only_exact_approved_commercial_scope_can_use_nonservice_operating_income(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact reviewed commercial scope requires PostgreSQL.');
        }
        [$org, $actor, $order, $reviewer] = $this->acceptedOrderFixture('synthetic-commercial-income-scope');
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true, 'finance-receivable.enabled' => true]);
        $invoice = app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, '2026-06-20');
        app(ApplyChartOfAccounts::class)->handle($org, $order->sellerId);
        $accounts = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->whereIn('role', ['receivable', 'sales', 'vat_collected', 'cash'])->pluck('id', 'role');
        $income = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('class', 7)->where('category', 'income')->where('section', 'IS_OPINC')->where('postable', true)->whereNull('role')->orderBy('id')->firstOrFail();
        $policies = app(OrderReceivablePolicies::class);
        expect(fn () => $policies->submitForOrder($org, $actor, $order->orderId, $activation, $accounts['receivable'], $accounts['cash'], $accounts['vat_collected'], $reviewer->id, null))->toThrow(ValidationException::class);
        $legacy = $policies->submit($org, $actor, $order->sellerId, $activation, $accounts['receivable'], $accounts['sales'], $accounts['vat_collected'], $reviewer->id, null);
        $policies->decide($org, $reviewer, $order->sellerId, $legacy->id, $legacy->binding, 'approved');
        $scoped = $policies->submitForOrder($org, $actor, $order->orderId, $activation, $accounts['receivable'], $income->id, $accounts['vat_collected'], $reviewer->id, null);
        expect($scoped->scope_key)->not->toBe('legacy_service')->and($scoped->commercial_publication_hash)->toBe($order->publicationHash);
        $policies->decide($org, $reviewer, $order->sellerId, $scoped->id, $scoped->binding, 'approved');
        $post = app(PostReviewedOrderReceivable::class);
        expect(fn () => $post->handle($org, $actor, $order->orderId, $legacy->id))->toThrow(ValidationException::class);
        // Synthetic storage tamper: changed classification no longer matches the reviewed scope/account.
        $income->forceFill(['section' => 'IS_NONOPINC'])->save();
        expect(fn () => $post->handle($org, $actor, $order->orderId, $scoped->id))->toThrow(ValidationException::class);
        expect(DB::table('journal_entries')->count())->toBe(0)->and($invoice->refresh()->entry_id)->toBeNull();
        $income->forceFill(['section' => 'IS_OPINC'])->save();
        $entry = $post->handle($org, $actor, $order->orderId, $scoped->id);
        expect($entry->lines()->where('ledger_account_id', $income->id)->sole()->credit)->toBe('1001.0000');
        expect($entry->lines()->where('ledger_account_id', $accounts['sales'])->exists())->toBeFalse();
        $migration = require base_path('Modules/Finance/database/migrations/2026_12_26_000237_scope_order_receivable_policies_to_commerce.php');
        expect(fn () => $migration->down())->toThrow(RuntimeException::class);
    }

    public function test_verified_digital_order_refuses_generic_service_and_uses_its_own_reviewed_income_mapping(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact reviewed digital income posting requires PostgreSQL.');
        }
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10)->startOfDay());
        [$org, $actor, , $prepared, $buyer] = DigitalOrderFixture::create('synthetic-digital-income', true, '12.5');
        $reviewer = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic independent reviewer', 'executive_director', $actor);
        $this->actingAs($buyer);
        $intentId = (string) Str::uuid();
        app(CommerceIntents::class)->accept($org, $buyer, $intentId, $prepared->purchase->offerCode, 'XOF', $prepared->intentFingerprint(), true);
        $accepted = app(DigitalOrderAcceptance::class)->accept($org, $buyer, $intentId);
        $this->assertNotNull($accepted);
        $order = $accepted->order;
        expect($order->origin)->toBe('digital')->and($order->total)->toBe('1350.0000');
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true, 'finance-receivable.enabled' => true]);
        $invoice = app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, '2026-06-20');
        app(ApplyChartOfAccounts::class)->handle($org, $order->sellerId);
        $accounts = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->whereIn('role', ['receivable', 'sales', 'vat_collected'])->pluck('id', 'role');
        $income = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('class', 7)->where('category', 'income')->where('section', 'IS_OPINC')->where('postable', true)->whereNull('role')->orderBy('id')->firstOrFail();
        $policies = app(OrderReceivablePolicies::class);
        $generic = $policies->submit($org, $actor, $order->sellerId, $activation, $accounts['receivable'], $accounts['sales'], $accounts['vat_collected'], $reviewer->id, null);
        $policies->decide($org, $reviewer, $order->sellerId, $generic->id, $generic->binding, 'approved');
        $post = app(PostReviewedOrderReceivable::class);
        expect(fn () => $post->handle($org, $actor, $order->orderId, $generic->id))->toThrow(ValidationException::class);
        $scoped = $policies->submitForOrder($org, $actor, $order->orderId, $activation, $accounts['receivable'], $income->id, $accounts['vat_collected'], $reviewer->id, null);
        expect($scoped->commercial_origin)->toBe('digital')->and($scoped->commercial_fulfilment)->toBe('template');
        $policies->decide($org, $reviewer, $order->sellerId, $scoped->id, $scoped->binding, 'approved');
        // A different publication hash cannot be substituted under the already approved mapping.
        $scoped->refresh()->forceFill(['commercial_publication_hash' => str_repeat('0', 64)])->save();
        expect(fn () => $post->handle($org, $actor, $order->orderId, $scoped->id))->toThrow(ValidationException::class);
        expect($invoice->refresh()->entry_id)->toBeNull()->and(DB::table('journal_entries')->count())->toBe(0);
        $scoped->forceFill(['commercial_publication_hash' => $order->publicationHash])->save();
        $entry = $post->handle($org, $actor, $order->orderId, $scoped->id);
        expect($entry->lines()->where('ledger_account_id', $accounts['receivable'])->sole()->debit)->toBe('1350.0000');
        expect($entry->lines()->where('ledger_account_id', $income->id)->sole()->credit)->toBe('1200.0000');
        expect($entry->lines()->where('ledger_account_id', $accounts['vat_collected'])->sole()->credit)->toBe('150.0000');
        expect($entry->lines()->where('ledger_account_id', $accounts['sales'])->exists())->toBeFalse();
        $book = app(BillingBook::class);
        $rows = $book->postings($org->id, $order->sellerId, false, $book->invoices($org->id, $order->sellerId));
        expect(array_sum(array_column($rows, 'amount')))->toBe(1350.0)->and(array_column($rows, 'entryId'))->toBe([$entry->id, $entry->id]);
        $position = app(PostedCashPosition::class)->forEntity($org->id, $order->sellerId, '2026-06-10');
        $this->assertSame('available', $position['state']);
        expect($position['positive'])->toBe('0.0000')->and(DB::table('payments')->count())->toBe(0);
    }

    public function test_populated_v1_service_policy_and_posting_survive_scope_migration_bit_for_bit(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Populated exact order accounting upgrade requires PostgreSQL.');
        }
        [$org, $actor, $order, $reviewer] = $this->acceptedOrderFixture('synthetic-v1-service-upgrade');
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true, 'finance-receivable.enabled' => true]);
        $invoice = app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, '2026-06-20');
        app(ApplyChartOfAccounts::class)->handle($org, $order->sellerId);
        $accounts = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->whereIn('role', ['receivable', 'sales', 'vat_collected'])->pluck('id', 'role');
        $policies = app(OrderReceivablePolicies::class);
        $policy = $policies->submit($org, $actor, $order->sellerId, $activation, $accounts['receivable'], $accounts['sales'], $accounts['vat_collected'], $reviewer->id, null);
        $policies->decide($org, $reviewer, $order->sellerId, $policy->id, $policy->binding, 'approved');
        $entry = app(PostReviewedOrderReceivable::class)->handle($org, $actor, $order->orderId, $policy->id);
        $link = OrderInvoiceBinding::query()->where('organization_id', $org->id)->where('order_id', $order->orderId)->sole();
        $history = DB::table('order_receivable_postings')->where('organization_id', $org->id)->get()->toJson();
        $journal = DB::table('journal_lines')->where('organization_id', $org->id)->get()->toJson();
        $binding = $policy->binding;
        $migration = require base_path('Modules/Finance/database/migrations/2026_12_26_000237_scope_order_receivable_policies_to_commerce.php');
        $migration->down(); // Recreate the populated pre-scope schema and exact already-protected digest.
        expect(DB::table('order_receivable_policies')->where('id', $policy->id)->value('binding'))->toBe($binding);
        $migration->up();
        expect(DB::table('order_receivable_policies')->where('id', $policy->id)->value('binding'))->toBe($binding);
        expect(DB::table('order_receivable_postings')->where('organization_id', $org->id)->get()->toJson())->toBe($history);
        expect(DB::table('journal_lines')->where('organization_id', $org->id)->get()->toJson())->toBe($journal);
        expect(app(OrderReceivableEvidence::class)->verified($order, $invoice->refresh(), $link)?->id)->toBe($entry->id);
        expect(app(PostReviewedOrderReceivable::class)->handle($org, $actor, $order->orderId, $policy->id)->id)->toBe($entry->id);
    }
}
