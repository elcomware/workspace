<?php

use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Finance\Actions\IssueInvoices;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\RecordInvoicePayment;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceLine;
use Modules\Finance\Models\LedgerAccount;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Operations\Actions\CreatePurchaseOrder;
use Modules\Sales\Actions\CreateAccount;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->seed(JurisdictionPackSeeder::class);
});

/** @return array{0: Organization, 1: Membership} */
function adoptionOrg(string $slug = 'adopt-one'): array
{
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Adopt '.$slug, $slug, 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $founder->id)->firstOrFail();

    return [$org, $actor];
}

function adoptionClient(Organization $org, Membership $actor, string $name)
{
    return app(CreateAccount::class)->handle($org, $actor, [
        'name' => $name, 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
    ]);
}

function adoptionDraft(Organization $org, $account, string $reference): Invoice
{
    $invoice = Invoice::create([
        'organization_id' => $org->id, 'account_id' => $account->id, 'project_id' => null,
        'reference' => $reference, 'issued_on' => '2026-02-01', 'due_on' => '2026-03-01',
        'currency' => 'XOF', 'status' => 'draft',
    ]);
    InvoiceLine::create([
        'organization_id' => $org->id, 'invoice_id' => $invoice->id, 'description' => 'Consulting',
        'quantity' => '1', 'unit_price' => '10000', 'tax_rate' => '0',
    ]);

    return $invoice;
}

it('gives every new client a number and a short code that no other client has', function () {
    [$org, $actor] = adoptionOrg();

    $first = adoptionClient($org, $actor, 'Lomé Academy');
    $second = adoptionClient($org, $actor, 'Lome Arts');
    $third = adoptionClient($org, $actor, 'Ab');

    expect($first->client_number)->toBe('CL-0001')
        ->and($second->client_number)->toBe('CL-0002')
        ->and($first->short_code)->toBe('LOM')
        ->and($second->short_code)->toBe('LOME')
        ->and($third->short_code)->toBe('ABX');
});

it('numbers an invoice only when it is issued, in order, and never on a failed issue', function () {
    [$org, $actor] = adoptionOrg();
    $account = adoptionClient($org, $actor, 'Client A');
    $a = adoptionDraft($org, $account, 'DRAFT-AAAA');
    $b = adoptionDraft($org, $account, 'DRAFT-BBBB');

    expect(fn () => app(IssueInvoices::class)->handle($org, $actor, [$a->id, 999999]))->toThrow(ValidationException::class);
    expect($a->refresh()->reference)->toBe('DRAFT-AAAA');

    app(IssueInvoices::class)->handle($org, $actor, [$a->id]);
    app(IssueInvoices::class)->handle($org, $actor, [$b->id]);

    $year = now()->format('Y');
    expect($a->refresh()->reference)->toBe("INV-{$year}-00001")
        ->and($b->refresh()->reference)->toBe("INV-{$year}-00002")
        ->and($a->status)->toBe('issued');
});

it('keeps an old draft reference when the invoice is issued', function () {
    [$org, $actor] = adoptionOrg();
    $account = adoptionClient($org, $actor, 'Client A');
    $old = adoptionDraft($org, $account, 'INV-2026-007');

    app(IssueInvoices::class)->handle($org, $actor, [$old->id]);

    expect($old->refresh()->reference)->toBe('INV-2026-007');
});

it('numbers receipts itself and keeps what the payer wrote as the external reference', function () {
    [$org, $actor] = adoptionOrg();
    $account = adoptionClient($org, $actor, 'Client A');
    $invoice = adoptionDraft($org, $account, 'INV-2026-001');
    $invoice->forceFill(['status' => 'issued'])->save();

    $payment = app(RecordInvoicePayment::class)->handle($org, $actor, $invoice, ['amount' => 4000, 'date' => '2026-02-10', 'reference' => 'MOMO-8841']);

    expect($payment->reference)->toBe('RCT-2026-00001')
        ->and($payment->external_reference)->toBe('MOMO-8841');

    expect(fn () => app(RecordInvoicePayment::class)->handle($org, $actor, $invoice->refresh(), ['amount' => 1000, 'date' => '2026-02-11', 'reference' => 'momo-8841']))
        ->toThrow(ValidationException::class);
});

it('numbers a journal entry with its journal code when no reference is given', function () {
    [$org, $actor] = adoptionOrg();
    $period = FiscalPeriod::create(['organization_id' => $org->id, 'starts' => '2026-01-01', 'ends' => '2026-12-31', 'status' => 'open']);
    $cash = LedgerAccount::create(['organization_id' => $org->id, 'code' => '1010', 'name' => 'Cash', 'category' => 'asset', 'normal_side' => 'debit', 'active' => true]);
    $sales = LedgerAccount::create(['organization_id' => $org->id, 'code' => '4010', 'name' => 'Revenue', 'category' => 'income', 'normal_side' => 'credit', 'active' => true]);

    $data = [
        'period_id' => $period->id, 'transaction_date' => '2026-02-01', 'description' => 'Sale', 'currency' => 'XOF', 'journal' => 'VT',
        'lines' => [
            ['ledger_account_id' => $cash->id, 'debit' => 100, 'credit' => 0],
            ['ledger_account_id' => $sales->id, 'debit' => 0, 'credit' => 100],
        ],
    ];

    $one = app(PostJournalEntry::class)->handle($org, $actor, $data);
    $two = app(PostJournalEntry::class)->handle($org, $actor, $data);
    $other = app(PostJournalEntry::class)->handle($org, $actor, ['journal' => null] + $data);

    expect($one->reference)->toBe('VT-2026-00001')
        ->and($two->reference)->toBe('VT-2026-00002')
        ->and($other->reference)->toBe('OD-2026-00001');
});

it('numbers purchase orders and skips a number that already exists', function () {
    [$org, $actor] = adoptionOrg();
    $vendor = adoptionClient($org, $actor, 'Vendor');
    $order = fn () => app(CreatePurchaseOrder::class)->handle($org, $actor, [
        'vendor_id' => $vendor->id, 'project_id' => null, 'currency' => 'XOF', 'ordered_on' => '2026-02-15',
        'lines' => [['description' => 'Servers', 'quantity' => 1, 'unit_price' => 100]],
    ]);

    expect($order()->reference)->toBe('PO-2026-0001');

    // A person imported an order with the next number by hand: the service must step over it.
    DB::table('purchase_orders')->where('organization_id', $org->id)->update(['reference' => 'PO-2026-0002']);
    DB::table('numbering_counters')->where('organization_id', $org->id)->update(['last_value' => 1]);

    expect($order()->reference)->toBe('PO-2026-0003');
});

it('continues after existing references when the counters are synced, and twice is harmless', function () {
    [$org, $actor] = adoptionOrg();
    $account = adoptionClient($org, $actor, 'Client A');
    adoptionDraft($org, $account, 'INV-2026-00041');
    adoptionDraft($org, $account, 'INV-2026-00007');
    adoptionDraft($org, $account, 'INV-2025-00120');
    adoptionDraft($org, $account, 'JE-1');
    DB::table('numbering_counters')->where('organization_id', $org->id)->delete();

    Artisan::call('numbering:sync-counters', ['--dry-run' => true]);
    expect(DB::table('numbering_counters')->where('organization_id', $org->id)->count())->toBe(0);

    Artisan::call('numbering:sync-counters');
    Artisan::call('numbering:sync-counters');

    $take = fn (string $date): string => DB::transaction(fn (): string => app(ReferenceNumbers::class)->next($org->id, 'invoice', $date));

    expect($take('2026-05-01'))->toBe('INV-2026-00042')
        ->and($take('2025-05-01'))->toBe('INV-2025-00121')
        ->and($take('2027-05-01'))->toBe('INV-2027-00001');
});

it('gives old clients a number and short code when the counters are synced', function () {
    [$org, $actor] = adoptionOrg();
    $a = adoptionClient($org, $actor, 'Old Client');
    $b = adoptionClient($org, $actor, 'Older Client');
    DB::table('accounts')->where('organization_id', $org->id)->update(['client_number' => null, 'short_code' => null]);
    DB::table('numbering_counters')->where('organization_id', $org->id)->delete();

    Artisan::call('numbering:sync-counters');
    Artisan::call('numbering:sync-counters');

    expect($a->refresh()->client_number)->toBe('CL-0001')
        ->and($b->refresh()->client_number)->toBe('CL-0002')
        ->and($a->short_code)->toBe('OLD')
        ->and($b->short_code)->toBe('OLDE')
        ->and(adoptionClient($org, $actor, 'Newest')->client_number)->toBe('CL-0003');
});

it('never shares references between organisations when issuing', function () {
    [$one, $actorOne] = adoptionOrg('adopt-a');
    [$two, $actorTwo] = adoptionOrg('adopt-b');
    $draftOne = adoptionDraft($one, adoptionClient($one, $actorOne, 'A'), 'DRAFT-1');
    $draftTwo = adoptionDraft($two, adoptionClient($two, $actorTwo, 'B'), 'DRAFT-1');

    app(IssueInvoices::class)->handle($one, $actorOne, [$draftOne->id]);
    app(IssueInvoices::class)->handle($two, $actorTwo, [$draftTwo->id]);

    expect($draftOne->refresh()->reference)->toBe($draftTwo->refresh()->reference);
});

it('never lets a typed reference reach the database from the journal, payment and purchase order forms', function () {
    [$org, $actor] = adoptionOrg('adopt-http');
    $user = $actor->user;
    $account = adoptionClient($org, $actor, 'Client A');

    $this->actingAs($user)
        ->post("/work/{$org->slug}/finance/journal", [
            'kind' => 'Operating expense', 'date' => '2026-02-01', 'amount' => 5000, 'reference' => 'TYPED-JE-1', 'memo' => 'Rent',
        ])
        ->assertSessionHasNoErrors();
    $entry = DB::table('journal_entries')->where('organization_id', $org->id)->first();
    expect($entry->reference)->not->toBe('TYPED-JE-1')->and($entry->reference)->toMatch('/^BQ-2026-00001$/');

    $invoice = adoptionDraft($org, $account, 'INV-2026-001');
    $invoice->forceFill(['status' => 'issued'])->save();
    $this->actingAs($user)
        ->post("/work/{$org->slug}/finance/invoices/{$invoice->id}/payments", ['amount' => 1000, 'date' => '2026-02-10', 'reference' => 'MOMO-1'])
        ->assertSessionHasNoErrors();
    $payment = DB::table('payments')->where('organization_id', $org->id)->first();
    expect($payment->reference)->toBe('RCT-2026-00001')->and($payment->external_reference)->toBe('MOMO-1');

    $this->actingAs($user)
        ->post("/work/{$org->slug}/operations/orders", [
            'vendor_id' => $account->id, 'reference' => 'TYPED-PO-1', 'currency' => 'XOF', 'ordered_on' => '2026-02-15',
            'description' => 'Servers', 'quantity' => 1, 'unit_price' => 100,
        ])
        ->assertSessionHasNoErrors();
    expect(DB::table('purchase_orders')->where('organization_id', $org->id)->value('reference'))->toBe('PO-2026-0001');
});
