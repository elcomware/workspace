<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Finance\OrderBilling;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Actions\CreateReviewedOrderInvoice;
use Modules\Finance\Actions\IssueInvoices;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Services\ReviewedInvoiceDraftTax;
use Tests\Support\Commerce\OrderBillingFixture;
use Tests\TestCase;

final class ExactOrderInvoiceIssuanceTest extends TestCase
{
    use OrderBillingFixture, RefreshDatabase;

    public function test_dedicated_order_issuance_disabled_by_default_and_requires_authorized_actor(): void
    {
        [$org, $actor, $order] = $this->acceptedOrderFixture('synthetic-order-issued-disabled');
        $worker = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Synthetic member', 'member', $actor);
        expect(fn () => app(CreateReviewedOrderInvoice::class)->handle($org, $worker, $order->orderId, 1, '2026-06-20'))->toThrow(AuthorizationException::class);
        expect(fn () => app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, 1, '2026-06-20'))->toThrow(ValidationException::class);
        expect(DB::table('invoices')->count())->toBe(0)->and(DB::table('order_invoice_bindings')->count())->toBe(0);
    }

    public function test_issues_exact_accepted_order_once_and_freezes_authority_without_generic_tax_flag(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact reviewed issuance requires PostgreSQL.');
        }
        [$org, $actor, $order, $reviewer] = $this->acceptedOrderFixture('synthetic-order-issued-exact');
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true]);
        $action = app(CreateReviewedOrderInvoice::class);
        $issued = $action->handle($org, $actor, $order->orderId, $activation, '2026-06-20', 'fr');
        expect($issued->status)->toBe('issued')->and($issued->reference)->not->toStartWith('DRAFT-')
            ->and($issued->project_id)->toBeNull()->and($issued->account_id)->toBe($order->accountId);
        $line = $issued->lines()->sole();
        expect($line->unit_price)->toBe('1001.0000')->and($line->tax_rate)->toBe('0.0000')->and($line->description)->toBe($order->titleFr);
        $frozen = DB::table('issued_invoice_tax_snapshots')->where('invoice_id', $issued->id)->sole();
        expect($frozen->net)->toBe('1001.0000')->and($frozen->tax)->toBe('125.0000')->and($frozen->gross)->toBe('1126.0000');
        expect(app(OrderBilling::class)->find($org->id, $order->orderId)?->total)->toBe('1126.0000');
        $counters = DB::table('numbering_counters')->where('organization_id', $org->id)->orderBy('id')->get()->toJson();
        expect($action->handle($org, $actor, $order->orderId, $activation, '2026-06-20')->id)->toBe($issued->id);
        expect(DB::table('numbering_counters')->where('organization_id', $org->id)->orderBy('id')->get()->toJson())->toBe($counters);
        expect(DB::table('invoices')->count())->toBe(1)->and(DB::table('draft_invoice_tax_applications')->count())->toBe(1)
            ->and(DB::table('issued_invoice_tax_snapshots')->count())->toBe(1)->and(DB::table('order_invoice_bindings')->count())->toBe(1)
            ->and(DB::table('payments')->count())->toBe(0)->and(DB::table('journal_entries')->count())->toBe(0);
        expect(config('finance-estimates.reviewed_draft_tax_application'))->toBeFalse();
    }

    public function test_incompatible_reviewed_policy_leaves_no_draft_number_application_or_frozen_snapshot(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact reviewed issuance requires PostgreSQL.');
        }
        [$org, $actor, $order, $reviewer] = $this->acceptedOrderFixture('synthetic-order-issued-incompatible');
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer, 2);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true]);
        $before = DB::table('numbering_counters')->where('organization_id', $org->id)->orderBy('id')->get()->toJson();
        expect(fn () => app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, '2026-06-20'))->toThrow(ValidationException::class);
        expect(DB::table('numbering_counters')->where('organization_id', $org->id)->orderBy('id')->get()->toJson())->toBe($before);
        foreach (['invoices', 'draft_invoice_tax_applications', 'issued_invoice_tax_snapshots', 'order_invoice_bindings'] as $table) {
            expect(DB::table($table)->count())->toBe(0);
        }
    }

    public function test_generic_issuance_cannot_issue_reviewed_draft_and_new_order_does_not_duplicate_it(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact reviewed issuance requires PostgreSQL.');
        }
        [$org, $actor, $order, $invoice, $reviewer] = $this->fixture('synthetic-order-existing-draft');
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_draft_tax_application' => true, 'finance-estimates.reviewed_order_invoice_issuance' => true]);
        $service = app(ReviewedInvoiceDraftTax::class);
        $revision = $service->state($org, $actor, $order->sellerId, $invoice->id)['draftRevision'];
        $service->apply($org, $actor, $order->sellerId, $invoice->id, $activation, 'taxable', '2026-06-10', $revision);
        expect(fn () => app(IssueInvoices::class)->handle($org, $actor, [$invoice->id]))->toThrow(ValidationException::class);
        expect(fn () => app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, '2026-06-20'))->toThrow(ValidationException::class);
        expect($invoice->refresh()->status)->toBe('draft')->and(DB::table('invoices')->count())->toBe(1)
            ->and(DB::table('issued_invoice_tax_snapshots')->count())->toBe(0)->and(DB::table('order_invoice_bindings')->count())->toBe(0);
    }

    public function test_failed_binding_rolls_back_number_and_frozen_snapshot_even_after_issue_path_runs(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact reviewed issuance requires PostgreSQL.');
        }
        [$org, $actor, $order, $reviewer] = $this->acceptedOrderFixture('synthetic-order-rollback-binding');
        $activation = $this->activateReviewedPolicyFixture($org, $actor, $order, $reviewer);
        config(['finance-estimates.reviewed_order_invoice_issuance' => true]);
        $issued = app(CreateReviewedOrderInvoice::class)->handle($org, $actor, $order->orderId, $activation, '2026-06-20');
        // Pre-existing synthetic competing draft (not a second order); direct exact issue must roll back at binding.
        $duplicate = Invoice::query()->create(['organization_id' => $org->id, 'legal_entity_id' => $order->sellerId,
            'account_id' => $order->accountId, 'reference' => 'DRAFT-SYNTHETIC-COMPETING', 'issued_on' => '2026-06-10',
            'due_on' => '2026-06-20', 'currency' => $order->currency, 'status' => 'draft']);
        $duplicate->lines()->create(['organization_id' => $org->id, 'description' => $order->titleEn, 'offer_id' => $order->offerId,
            'quantity' => '1.000000', 'unit_price' => $order->net, 'tax_rate' => '0.0000']);
        $tax = app(ReviewedInvoiceDraftTax::class);
        $revision = $tax->state($org, $actor, $order->sellerId, $duplicate->id)['draftRevision'];
        $application = DB::transaction(fn () => $tax->applyOrder($org, $actor, $order, $duplicate->id, $activation, 'taxable', '2026-06-10', $revision));
        $before = DB::table('numbering_counters')->where('organization_id', $org->id)->orderBy('id')->get()->toJson();
        expect(fn () => app(IssueInvoices::class)->handleReviewedOrder($org, $actor, $order->orderId, $duplicate->id, $application['application']['id']))->toThrow(ValidationException::class);
        expect($duplicate->refresh()->status)->toBe('draft')->and($duplicate->reference)->toBe('DRAFT-SYNTHETIC-COMPETING');
        expect(DB::table('numbering_counters')->where('organization_id', $org->id)->orderBy('id')->get()->toJson())->toBe($before);
        expect(DB::table('issued_invoice_tax_snapshots')->count())->toBe(1)->and(DB::table('order_invoice_bindings')->count())->toBe(1);
        expect(app(OrderBilling::class)->find($org->id, $order->orderId)?->invoiceId)->toBe($issued->id);
    }
}
