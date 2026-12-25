<?php

namespace Tests\Support\Commerce;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\SetBankTransactionMatch;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceTaxPolicyVersion;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\ReviewedInvoiceDraftTax;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Sales\Actions\RequestOrder;
use Modules\Sales\Actions\ReviewOrder;
use Modules\Sales\Models\Account;

/** Real accepted order and protected reviewed tax fixture, not a production issuance path. */
trait OrderBillingFixture
{
    /** @return array{Organization,Membership,AcceptedOrderSnapshot,Membership} */
    private function acceptedOrderFixture(string $slug, ?string $productCategory = null): array
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10)->startOfDay());
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic accepted order', $slug, 'XOF');
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        $directory = app(OrganizationProvisioning::class);
        $reviewer = $directory->addMember($org, User::factory()->create(), 'Synthetic independent reviewer', 'executive_director', $actor);
        $account = Account::query()->create(['organization_id' => $org->id, 'name' => 'Synthetic client', 'kind' => 'client', 'status' => 'active']);
        $offer = app(SaveOfferEntry::class)->handle($org, $actor, null, ['service' => 'technology', 'product_category' => $productCategory, 'price' => 999, 'en' => ['title' => 'Synthetic package'], 'fr' => ['title' => 'Forfait test']], 'publish');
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

        return [$org, $actor, $accepted, $reviewer];
    }

    /** @return array{Organization,Membership,AcceptedOrderSnapshot,Invoice,Membership} */
    private function fixture(string $slug): array
    {
        [$org, $actor, $accepted, $reviewer] = $this->acceptedOrderFixture($slug);
        $invoice = Invoice::query()->create(['organization_id' => $org->id, 'legal_entity_id' => $accepted->sellerId,
            'account_id' => $accepted->accountId, 'reference' => 'DRAFT-SYNTHETIC-ORDER', 'issued_on' => now()->toDateString(),
            'due_on' => now()->addDays(10)->toDateString(), 'currency' => 'XOF', 'status' => 'draft']);
        $invoice->lines()->create(['organization_id' => $org->id, 'description' => $accepted->titleEn,
            'offer_id' => $accepted->offerId, 'quantity' => '1', 'unit_price' => $accepted->net, 'tax_rate' => '0']);

        return [$org, $actor, $accepted, $invoice, $reviewer];
    }

    private function activateReviewedPolicyFixture(Organization $org, Membership $actor, AcceptedOrderSnapshot $order, Membership $reviewer, int $roundingScale = 0): int
    {
        $author = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic tax author', 'executive_director', $actor);
        $version = InvoiceTaxPolicyVersion::query()->create([
            'organization_id' => $org->id, 'legal_entity_id' => $order->sellerId, 'recorded_by' => $author->id,
            'treatment' => 'taxable', 'rate' => $order->taxRate, 'provenance' => 'unverified',
            'source_reference' => $order->taxPolicy, 'effective_from' => '2026-06-01', 'effective_to' => '2026-06-30', 'recorded_at' => now(),
        ]);
        $review = "/work/{$org->slug}/finance/tax-estimate-policies/{$version->id}/review";
        $internal = "/work/{$org->slug}/finance/tax-estimate-policies/{$version->id}/internal-use";
        $fingerprint = $this->actingAs($actor->user)->postJson($review, [
            'entity' => $order->sellerId, 'reviewer_id' => $reviewer->id, 'assessment_date' => '2026-06-10',
            'source_revision' => 'Synthetic review revision', 'basis' => 'exclusive_net', 'rounding_mode' => 'half_up', 'rounding_scale' => $roundingScale,
        ])->assertCreated()->json('review.fingerprint');
        $this->actingAs($reviewer->user)->postJson($review.'/decision', ['entity' => $order->sellerId, 'fingerprint' => $fingerprint, 'decision' => 'approved'])->assertOk();
        $activation = $this->postJson($internal.'/activate', ['entity' => $order->sellerId, 'starts_on' => '2026-06-10', 'ends_on' => '2026-06-30'])->assertCreated()->json('activation.id');
        $this->assertIsInt($activation);

        return $activation;
    }

    private function freezeReviewedFixture(Organization $org, Membership $actor, AcceptedOrderSnapshot $order, Invoice $invoice, Membership $reviewer, int $roundingScale = 0): void
    {
        config(['finance-estimates.reviewed_draft_tax_application' => true]);
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer, $roundingScale);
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

    /** @return array{BankAccount,BankTransaction} */
    private function matchedReceiptFixture(Organization $org, Membership $actor, AcceptedOrderSnapshot $order, string $amount, string $reference): array
    {
        app(ApplyChartOfAccounts::class)->handle($org, $order->sellerId);
        $cash = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('role', 'cash')->sole();
        $receivable = LedgerAccount::query()->ofEntity($org->id, $order->sellerId)->where('role', 'receivable')->sole();
        $bank = BankAccount::query()->ofEntity($org->id, $order->sellerId)->where('ledger_account_id', $cash->id)->first();
        $bank ??= BankAccount::query()->create(['organization_id' => $org->id, 'legal_entity_id' => $order->sellerId,
            'ledger_account_id' => $cash->id, 'name' => 'Synthetic bank', 'currency' => $order->currency, 'masked_number' => '•• 0101']);
        $entry = app(PostJournalEntry::class)->handle($org, $actor, [
            'legal_entity_id' => $order->sellerId, 'transaction_date' => '2026-06-10', 'journal' => 'BQ', 'description' => 'Synthetic matched deposit',
            'currency' => $order->currency, 'lines' => [
                ['ledger_account_id' => $cash->id, 'debit' => $amount, 'credit' => '0'],
                ['ledger_account_id' => $receivable->id, 'debit' => '0', 'credit' => $amount],
            ],
        ]);
        $transaction = BankTransaction::query()->create(['organization_id' => $org->id, 'bank_id' => $bank->id, 'booked_on' => '2026-06-10',
            'reference' => $reference, 'amount' => $amount]);
        $line = $entry->lines()->where('ledger_account_id', $cash->id)->sole();
        app(SetBankTransactionMatch::class)->match($org, $actor->user, $order->sellerId, $bank->id, $transaction->id, $line->id);

        return [$bank, $transaction];
    }
}
