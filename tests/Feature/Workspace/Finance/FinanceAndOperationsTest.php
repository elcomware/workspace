<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Finance\Actions\AllocatePayment;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\ReverseJournalEntry;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceLine;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\Payment;
use Modules\Finance\Services\LedgerReports;
use Modules\Operations\Actions\CreatePurchaseOrder;
use Modules\Sales\Actions\CreateAccount;

it('installs all 15 finance and operations tables', function () {
    $tables = [
        'purchase_orders', 'purchase_lines', 'fiscal_periods', 'ledger_accounts',
        'journal_entries', 'journal_lines', 'invoices', 'invoice_lines', 'payments',
        'allocations', 'vouchers', 'fixed_assets', 'depreciation_entries',
        'bank_accounts', 'bank_transactions',
    ];

    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Expected table [{$table}] to exist.");
    }
});

it('enforces double-entry balance, closed periods, reversals, payment allocation guards, and PO approvals', function () {
    $founder = User::factory()->create();
    $otherUser = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Finance Studio', 'finance-studio', 'XOF');
    app(BootstrapOrganization::class)->handle($otherUser, 'Other Fin', 'other-fin', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    $openPeriod = FiscalPeriod::create([
        'organization_id' => $org->id, 'starts' => '2026-01-01', 'ends' => '2026-12-31', 'status' => 'open',
    ]);
    $closedPeriod = FiscalPeriod::create([
        'organization_id' => $org->id, 'starts' => '2025-01-01', 'ends' => '2025-12-31', 'status' => 'closed', 'closed_by' => $actor->id,
    ]);

    $cash = LedgerAccount::create(['organization_id' => $org->id, 'code' => '1010', 'name' => 'Cash', 'category' => 'asset', 'normal_side' => 'debit', 'active' => true]);
    $revenue = LedgerAccount::create(['organization_id' => $org->id, 'code' => '4010', 'name' => 'Revenue', 'category' => 'income', 'normal_side' => 'credit', 'active' => true]);

    $post = app(PostJournalEntry::class);

    // Rejects < 2 lines
    expect(fn () => $post->handle($org, $actor, [
        'period_id' => $openPeriod->id, 'reference' => 'JE-1', 'transaction_date' => '2026-02-01',
        'description' => 'One line', 'currency' => 'XOF',
        'lines' => [['ledger_account_id' => $cash->id, 'debit' => 100, 'credit' => 0]],
    ]))->toThrow(ValidationException::class);

    // Rejects unbalanced entry
    expect(fn () => $post->handle($org, $actor, [
        'period_id' => $openPeriod->id, 'reference' => 'JE-2', 'transaction_date' => '2026-02-01',
        'description' => 'Unbalanced', 'currency' => 'XOF',
        'lines' => [
            ['ledger_account_id' => $cash->id, 'debit' => 100, 'credit' => 0],
            ['ledger_account_id' => $revenue->id, 'debit' => 0, 'credit' => 90],
        ],
    ]))->toThrow(ValidationException::class);

    // Rejects closed period
    expect(fn () => $post->handle($org, $actor, [
        'period_id' => $closedPeriod->id, 'reference' => 'JE-3', 'transaction_date' => '2025-06-01',
        'description' => 'Closed', 'currency' => 'XOF',
        'lines' => [
            ['ledger_account_id' => $cash->id, 'debit' => 100, 'credit' => 0],
            ['ledger_account_id' => $revenue->id, 'debit' => 0, 'credit' => 100],
        ],
    ]))->toThrow(ValidationException::class);

    // Valid balanced entry + reversal
    $entry = $post->handle($org, $actor, [
        'period_id' => $openPeriod->id, 'reference' => 'JE-001', 'transaction_date' => '2026-02-01',
        'description' => 'Client invoice receipt', 'currency' => 'XOF',
        'lines' => [
            ['ledger_account_id' => $cash->id, 'debit' => 50000, 'credit' => 0],
            ['ledger_account_id' => $revenue->id, 'debit' => 0, 'credit' => 50000],
        ],
    ]);
    $entityId = $entry->legal_entity_id;
    $trial = app(LedgerReports::class)->trialBalance($org->id, $entityId, '2026-12-31', '2026-01-01');
    expect($trial['totals']['move_debit'])->toBe('50000.0000')
        ->and($trial['totals']['move_credit'])->toBe('50000.0000')
        ->and($trial['balanced'])->toBeTrue();

    $reversal = app(ReverseJournalEntry::class)->handle($org, $actor, $entry, $openPeriod->id, '2026-02-02');
    expect($reversal->reversal_of_id)->toBe($entry->id);

    // Payment allocation guards
    $accountA = app(CreateAccount::class)->handle($org, $actor, [
        'name' => 'Client A', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
    ]);
    $accountB = app(CreateAccount::class)->handle($org, $actor, [
        'name' => 'Client B', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
    ]);
    $invoice = Invoice::create([
        'organization_id' => $org->id, 'account_id' => $accountA->id, 'project_id' => null,
        'reference' => 'INV-001', 'issued_on' => '2026-02-01', 'due_on' => '2026-03-01',
        'currency' => 'XOF', 'status' => 'issued',
    ]);
    InvoiceLine::create([
        'organization_id' => $org->id, 'invoice_id' => $invoice->id, 'description' => 'Consulting',
        'quantity' => '1', 'unit_price' => '10000', 'tax_rate' => '0',
    ]);
    $wrongAcctPay = Payment::create([
        'organization_id' => $org->id, 'account_id' => $accountB->id, 'reference' => 'PAY-WRONG',
        'paid_on' => '2026-02-10', 'method' => 'bank', 'currency' => 'XOF', 'amount' => '10000',
    ]);
    $alloc = app(AllocatePayment::class);
    expect(fn () => $alloc->handle($org, $actor, $wrongAcctPay, $invoice, 10000))->toThrow(ValidationException::class);

    $rightPay = Payment::create([
        'organization_id' => $org->id, 'account_id' => $accountA->id, 'reference' => 'PAY-OK',
        'paid_on' => '2026-02-10', 'method' => 'bank', 'currency' => 'XOF', 'amount' => '10000',
    ]);
    expect(fn () => $alloc->handle($org, $actor, $rightPay, $invoice, 15000))->toThrow(ValidationException::class);

    $alloc->handle($org, $actor, $rightPay, $invoice, 10000);
    expect($invoice->refresh()->status)->toBe('paid');

    // PO is saved as a draft; submission requires an explicit independent reviewer.
    $po = app(CreatePurchaseOrder::class)->handle($org, $actor, [
        'vendor_id' => $accountB->id, 'project_id' => null, 'reference' => 'PO-001',
        'currency' => 'XOF', 'ordered_on' => '2026-02-15',
        'lines' => [['description' => 'Servers', 'quantity' => 2, 'unit_price' => 250000]],
    ]);
    expect($po->approval_id)->toBeNull();

    // Dashboards & cross-org isolation
    $this->actingAs($founder)->get("/work/{$org->slug}/finance")->assertOk();
    $this->actingAs($founder)->get("/work/{$org->slug}/operations")->assertOk();
    $this->actingAs($otherUser)->get("/work/{$org->slug}/finance")->assertNotFound();
    $this->actingAs($otherUser)->get("/work/{$org->slug}/operations")->assertNotFound();
});
