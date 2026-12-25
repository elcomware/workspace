<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Finance\OrderAccessHolds;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Finance\Actions\LinkAcceptedOrderInvoice;
use Tests\Support\Commerce\OrderBillingFixture;
use Tests\TestCase;

final class OrderDisputeReviewScreenTest extends TestCase
{
    use OrderBillingFixture, RefreshDatabase;

    public function test_empty_register_is_metadata_only_and_requires_finance_permission(): void
    {
        [$org, $actor] = $this->fixture('dispute-ui-empty');
        $this->withoutVite();
        $url = "/work/{$org->slug}/finance/order-disputes";
        $this->actingAs($actor->user)->get($url)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('finance/order-disputes')->has('table.rows', 0)->where('selected', null));
        $ordinary = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic ordinary worker', 'member', $actor);
        $this->actingAs($ordinary->user)->get($url)->assertForbidden();
    }

    public function test_real_independent_dispute_cases_dismiss_only_one_hold_and_keep_another_active(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact dispute and linked billing require PostgreSQL.');
        }
        $this->withoutVite();
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('dispute-ui-workflow');
        $this->freezeReviewedFixture($org, $actor, $order, $invoice, $reviewer);
        app(LinkAcceptedOrderInvoice::class)->handle($org, $actor, $order->orderId, $invoice->id);
        $base = "/work/{$org->slug}/finance/order-disputes";

        $this->actingAs($actor->user)->getJson($base.'/orders?search='.urlencode($invoice->reference))->assertOk()
            ->assertJsonPath('orders.0.id', $order->orderId)->assertJsonPath('orders.0.invoice', $invoice->reference);
        $this->getJson($base."/orders/{$order->orderId}/options")->assertOk()
            ->assertJsonPath('activeHolds', 0)->assertJsonPath('reviewers.0.id', $reviewer->id);
        $request = ['order_id' => $order->orderId, 'reviewer_id' => $reviewer->id, 'request_id' => (string) Str::uuid(), 'reason' => 'source_discrepancy'];
        $this->postJson($base, [...$request, 'amount' => '1'])->assertUnprocessable();
        expect(DB::table('order_dispute_cases')->count())->toBe(0);
        $one = $this->postJson($base, $request)->assertCreated()->json('id');
        $this->postJson($base, $request)->assertCreated()->assertJsonPath('id', $one);
        $two = $this->postJson($base, [...$request, 'request_id' => (string) Str::uuid(), 'reason' => 'possible_duplicate'])->assertCreated()->json('id');
        expect($one)->not->toBe($two);
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(2);
        expect(DB::table('payments')->count())->toBe(0);

        $this->get($base.'?open='.$one)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page->component('finance/order-disputes')->has('table.rows', 2)
                ->where('selected.status', 'pending')->where('selected.activeHolds', 2)->where('selected.canReview', false)
                ->missing('selected.reason')->missing('selected.binding')->missing('selected.source_binding')
                ->missing('table.rows.0.reason')->missing('table.rows.0.binding'));
        $this->getJson($base."/{$one}/review")->assertNotFound();

        $this->actingAs($reviewer->user)->get($base.'?open='.$one)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('selected.canReview', true)->missing('selected.reason'));
        $details = $this->getJson($base."/{$one}/review")->assertOk()
            ->assertJsonPath('reason', 'source_discrepancy')->assertJsonPath('activeHolds', 2)->assertJsonMissingPath('binding')->assertJsonMissingPath('source_binding');
        $this->postJson($base."/{$one}/decision", ['review' => $details->json('reviewHandle'), 'outcome' => 'dismiss'])->assertOk()->assertJsonPath('outcome', 'dismiss');
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1);

        $second = $this->getJson($base."/{$two}/review")->assertOk()->assertJsonPath('reason', 'possible_duplicate')->assertJsonPath('activeHolds', 1);
        $this->postJson($base."/{$two}/decision", ['review' => $second->json('reviewHandle'), 'outcome' => 'continue_hold'])->assertOk()->assertJsonPath('outcome', 'continue_hold');
        expect(app(OrderAccessHolds::class)->active($org->id, $order->orderId)?->activeCount)->toBe(1);
        $this->get($base.'?open='.$two)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selected.status', 'continued')->where('selected.activeHolds', 1)->where('selected.canReview', false)
            ->where('counts.dismissed', 1)->where('counts.continued', 1));
        expect(DB::table('payments')->count())->toBe(0)
            ->and(DB::table('journal_entries')->count())->toBe(0);
    }
}
