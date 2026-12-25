<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Finance\Actions\LinkAcceptedOrderInvoice;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceTaxPolicyVersion;
use Modules\Finance\Services\ReviewedInvoiceDraftTax;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Sales\Actions\RequestOrder;
use Modules\Sales\Actions\ReviewOrder;
use Modules\Sales\Models\Account;
use Tests\TestCase;

final class OrderBillingLinkTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{Organization,Membership,AcceptedOrderSnapshot,Invoice,Membership} */
    private function fixture(string $slug): array
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10)->startOfDay());
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic accepted order', $slug, 'XOF');
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        $directory = app(OrganizationProvisioning::class);
        $reviewer = $directory->addMember($org, User::factory()->create(), 'Synthetic independent reviewer', 'executive_director', $actor);
        $account = Account::query()->create(['organization_id' => $org->id, 'name' => 'Synthetic client', 'kind' => 'client', 'status' => 'active']);
        $offer = app(SaveOfferEntry::class)->handle($org, $actor, null, ['service' => 'technology', 'price' => 999, 'en' => ['title' => 'Synthetic package'], 'fr' => ['title' => 'Forfait test']], 'publish');
        $seller = app(LegalEntities::class)->primary($org->id);
        expect($seller)->not->toBeNull();
        $draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, [
            'mode' => 'fixed_request', 'fulfilment' => 'service', 'seller_id' => $seller->id, 'currency' => 'XOF', 'minor_units' => 0,
            'net' => '1001', 'tax_rate' => '12.5', 'tax_policy' => 'Synthetic reviewed source', 'terms_version' => 'test-1',
            'scope_en' => 'Synthetic scope', 'scope_fr' => 'Périmètre test', 'terms_en' => 'Synthetic terms', 'terms_fr' => 'Conditions test',
            'effective_from' => now()->subDay()->toDateString(), 'effective_to' => now()->addDay()->toDateString(),
        ], null);
        $policy = app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);
        $order = app(RequestOrder::class)->handle($org, $actor, $account->id, str_replace('_', '-', $offer->code), 'XOF', $policy->id, (string) Str::uuid());
        $confirmed = app(ReviewOrder::class)->confirm($org, $actor, $order, 1);
        app(ReviewOrder::class)->accept($org, $actor, $confirmed, 2, now()->toDateString(), 'TEST-ORDER-ACCEPTANCE');
        $accepted = app(AcceptedOrders::class)->find($org->id, $order->id);
        expect($accepted)->toBeInstanceOf(AcceptedOrderSnapshot::class);
        $invoice = Invoice::query()->create(['organization_id' => $org->id, 'legal_entity_id' => $seller->id,
            'account_id' => $account->id, 'reference' => 'DRAFT-SYNTHETIC-ORDER', 'issued_on' => now()->toDateString(),
            'due_on' => now()->addDays(10)->toDateString(), 'currency' => 'XOF', 'status' => 'draft']);
        $invoice->lines()->create(['organization_id' => $org->id, 'description' => $accepted->titleEn,
            'offer_id' => $offer->id, 'quantity' => '1', 'unit_price' => $accepted->net, 'tax_rate' => '0']);

        return [$org, $actor, $accepted, $invoice, $reviewer];
    }

    private function freezeReviewedFixture(Organization $org, Membership $actor, AcceptedOrderSnapshot $order, Invoice $invoice, Membership $reviewer, int $roundingScale = 0): void
    {
        $author = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic tax author', 'executive_director', $actor);
        $version = InvoiceTaxPolicyVersion::query()->create([
            'organization_id' => $org->id, 'legal_entity_id' => $order->sellerId, 'recorded_by' => $author->id,
            'treatment' => 'taxable', 'rate' => $order->taxRate, 'provenance' => 'unverified',
            'source_reference' => $order->taxPolicy, 'effective_from' => '2026-06-01', 'effective_to' => '2026-06-30', 'recorded_at' => now(),
        ]);
        $review = "/work/{$org->slug}/finance/tax-estimate-policies/{$version->id}/review";
        $internal = "/work/{$org->slug}/finance/tax-estimate-policies/{$version->id}/internal-use";
        config(['finance-estimates.reviewed_draft_tax_application' => true]);
        $fingerprint = $this->actingAs($actor->user)->postJson($review, [
            'entity' => $order->sellerId, 'reviewer_id' => $reviewer->id, 'assessment_date' => '2026-06-10',
            'source_revision' => 'Synthetic review revision', 'basis' => 'exclusive_net', 'rounding_mode' => 'half_up', 'rounding_scale' => $roundingScale,
        ])->assertCreated()->json('review.fingerprint');
        $this->actingAs($reviewer->user)->postJson($review.'/decision', ['entity' => $order->sellerId, 'fingerprint' => $fingerprint, 'decision' => 'approved'])->assertOk();
        $activation = $this->postJson($internal.'/activate', ['entity' => $order->sellerId, 'starts_on' => '2026-06-10', 'ends_on' => '2026-06-30'])->assertCreated()->json('activation.id');
        $service = app(ReviewedInvoiceDraftTax::class);
        $revision = $service->state($org, $actor, $order->sellerId, $invoice->id)['draftRevision'];
        $service->apply($org, $actor, $order->sellerId, $invoice->id, $activation, 'taxable', '2026-06-10', $revision);
        $application = DB::table('draft_invoice_tax_applications')->where('invoice_id', $invoice->id)->sole();
        // Synthetic existing issued snapshot only: C3b does not implement issuance.
        $invoice->forceFill(['status' => 'issued', 'reference' => 'SYNTHETIC-ISSUED-ORDER'])->save();
        DB::table('issued_invoice_tax_snapshots')->insert([
            'organization_id' => $org->id, 'legal_entity_id' => $order->sellerId, 'invoice_id' => $invoice->id,
            'application_id' => $application->id, 'issued_reference' => $invoice->reference, 'issue_date' => '2026-06-10',
            'currency' => $order->currency, 'net' => $application->net, 'tax' => $application->tax, 'gross' => $application->gross, 'frozen_at' => now(),
        ]);
    }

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
}
