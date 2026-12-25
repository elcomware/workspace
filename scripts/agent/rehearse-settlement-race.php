<?php

declare(strict_types=1);

// Repeatable concurrency verification on an empty, isolated PostgreSQL test database only.
// Run prepare once, then two simultaneous "verified" workers and two "legacy" workers;
// finally verify. Never run against an existing Workspace database.
require __DIR__.'/../../vendor/autoload.php';

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\RevokeRoleAssignment;
use Modules\Access\Models\RoleAssignment;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\RecordInvoicePayment;
use Modules\Finance\Actions\SetBankTransactionMatch;
use Modules\Finance\Actions\VerifyBankReceipt;
use Modules\Finance\Models\Allocation;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\InvoiceLine;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\VerifiedReceipt;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Sales\Actions\CreateAccount;
use Symfony\Component\HttpKernel\Exception\HttpException;

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || config('database.default') !== 'pgsql'
    || ! preg_match('/^c2_settlement_race_[a-z0-9_]+$/D', (string) config('database.connections.pgsql.database'))) {
    throw new RuntimeException('Use a dedicated C2 PostgreSQL test database and APP_ENV=testing.');
}
$database = DB::selectOne('SELECT current_database() AS name');
if ($database?->name !== config('database.connections.pgsql.database')) {
    throw new RuntimeException('Unexpected database. Aborting.');
}

$mode = $argv[1] ?? '';
if (in_array($mode, ['prepare', 'permission-prepare'], true)) {
    if (Organization::query()->exists() || Payment::query()->exists() || JournalEntry::query()->exists()) {
        throw new RuntimeException('The scratch database must have no business records.');
    }
    app(JurisdictionPackSeeder::class)->run();
    $owner = User::factory()->create();
    $organization = app(OrganizationProvisioning::class)->bootstrap($owner, 'Settlement race fixture', 'settlement-race-fixture');
    $actor = Membership::query()->where('organization_id', $organization->id)->where('user_id', $owner->id)->sole();
    $entity = app(LegalEntities::class)->primary($organization->id) ?? throw new RuntimeException('No entity');
    app(ApplyChartOfAccounts::class)->handle($organization, $entity->id);
    $account = app(CreateAccount::class)->handle($organization, $actor, ['name' => 'Synthetic customer', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id]);
    foreach (['SYNTH-RACE-VERIFIED', 'SYNTH-RACE-LEGACY'] as $reference) {
        $invoice = Invoice::create(['organization_id' => $organization->id, 'legal_entity_id' => $entity->id, 'account_id' => $account->id, 'reference' => $reference, 'issued_on' => '2026-02-01', 'due_on' => '2026-03-01', 'currency' => 'XOF', 'status' => 'issued']);
        InvoiceLine::create(['organization_id' => $organization->id, 'invoice_id' => $invoice->id, 'description' => 'Synthetic service', 'quantity' => '1', 'unit_price' => '100.0000', 'tax_rate' => '0']);
    }
    $cash = LedgerAccount::query()->ofEntity($organization->id, $entity->id)->where('role', 'cash')->sole();
    $receivable = LedgerAccount::query()->ofEntity($organization->id, $entity->id)->where('role', 'receivable')->sole();
    $bank = BankAccount::create(['organization_id' => $organization->id, 'legal_entity_id' => $entity->id, 'ledger_account_id' => $cash->id, 'name' => 'Synthetic bank', 'currency' => 'XOF', 'masked_number' => '0101']);
    $entry = app(PostJournalEntry::class)->handle($organization, $actor, ['legal_entity_id' => $entity->id, 'transaction_date' => '2026-02-10', 'journal' => 'BQ', 'description' => 'Synthetic receipt', 'currency' => 'XOF', 'lines' => [
        ['ledger_account_id' => $cash->id, 'debit' => '40', 'credit' => '0'],
        ['ledger_account_id' => $receivable->id, 'debit' => '0', 'credit' => '40'],
    ]]);
    $transaction = BankTransaction::create(['organization_id' => $organization->id, 'bank_id' => $bank->id, 'booked_on' => '2026-02-10', 'reference' => 'SYNTH-RACE-BANK', 'amount' => '40']);
    $line = $entry->lines()->where('ledger_account_id', $cash->id)->sole();
    app(SetBankTransactionMatch::class)->match($organization, $owner, $entity->id, $bank->id, $transaction->id, $line->id);
    if ($mode === 'permission-prepare') {
        $finance = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($organization, $finance, 'Synthetic Finance worker', 'finance_officer', $actor);
    }
    echo json_encode(['prepared' => true, 'organization_id' => $organization->id], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}
$organization = Organization::query()->where('slug', 'settlement-race-fixture')->sole();
$actor = Membership::query()->where('organization_id', $organization->id)->orderBy('id')->firstOrFail();
$owner = User::query()->findOrFail($actor->user_id);
$bank = BankAccount::query()->where('organization_id', $organization->id)->sole();
$transaction = BankTransaction::query()->where('organization_id', $organization->id)->sole();
$invoice = Invoice::query()->where('organization_id', $organization->id)->where('reference', 'SYNTH-RACE-VERIFIED')->sole();
$legacy = Invoice::query()->where('organization_id', $organization->id)->where('reference', 'SYNTH-RACE-LEGACY')->sole();

if (str_starts_with($mode, 'permission-')) {
    $member = Membership::query()->where('organization_id', $organization->id)->where('id', '<>', $actor->id)->sole();
    $worker = User::query()->findOrFail($member->user_id);
    if ($mode === 'permission-worker') {
        DB::statement("SET application_name = 'settlement_permission_worker'");
        try {
            $p = app(VerifyBankReceipt::class)->handle($organization, $worker, $invoice->id, $bank->id, $transaction->id, ['entity_id' => $invoice->legal_entity_id, 'account_id' => $invoice->account_id, 'currency' => 'XOF', 'amount' => '40.0000', 'minor_units' => 0]);
            echo json_encode(['verified_payment' => $p->id], JSON_THROW_ON_ERROR).PHP_EOL;
        } catch (AuthorizationException|HttpException $exception) {
            echo json_encode(['permission_refused' => true], JSON_THROW_ON_ERROR).PHP_EOL;
        }
    } elseif ($mode === 'permission-revoke') {
        DB::statement("SET application_name = 'settlement_permission_revoke'");
        $assignment = RoleAssignment::query()->where('organization_id', $organization->id)->where('member_id', $member->id)->whereNull('unit_id')->sole();
        app(RevokeRoleAssignment::class)->handle($organization, $actor, $assignment);
        echo json_encode(['role_revoked' => true], JSON_THROW_ON_ERROR).PHP_EOL;
    } elseif ($mode === 'permission-verify') {
        $receipt = VerifiedReceipt::query()->where('organization_id', $organization->id)->sole();
        if ($receipt->verified_by !== $member->id || Payment::query()->count() !== 1 || Allocation::query()->count() !== 1 || JournalEntry::query()->count() !== 1
            || app(AccessControl::class)->hasPermission($worker, $organization, 'finance.manage')) {
            throw new RuntimeException('Permission witness invariants failed.');
        }
        echo json_encode(['receipt_count' => 1, 'allocation_count' => 1, 'journal_count' => 1, 'permission_after' => false], JSON_THROW_ON_ERROR).PHP_EOL;
    } else {
        throw new RuntimeException('Choose permission-worker, permission-revoke or permission-verify.');
    }
    exit(0);
}

if ($mode === 'verified') {
    $p = app(VerifyBankReceipt::class)->handle($organization, $owner, $invoice->id, $bank->id, $transaction->id, ['entity_id' => $invoice->legal_entity_id, 'account_id' => $invoice->account_id, 'currency' => 'XOF', 'amount' => '40.0000', 'minor_units' => 0]);
    echo json_encode(['verified_payment' => $p->id, 'reference' => $p->reference], JSON_THROW_ON_ERROR).PHP_EOL;
} elseif ($mode === 'legacy') {
    $p = app(RecordInvoicePayment::class)->handle($organization, $actor, $legacy, ['amount' => '20.0000', 'date' => '2026-02-10', 'reference' => 'SYNTH-RACE-LEGACY-RECEIPT']);
    echo json_encode(['legacy_payment' => $p->id, 'reference' => $p->reference], JSON_THROW_ON_ERROR).PHP_EOL;
} elseif ($mode === 'verify') {
    $authority = VerifiedReceipt::query()->where('organization_id', $organization->id)->sole();
    $posted = Payment::query()->where('organization_id', $organization->id)->whereKey($authority->payment_id)->sole();
    $counts = ['payments' => Payment::query()->count(), 'allocations' => Allocation::query()->count(), 'journal_entries' => JournalEntry::query()->count(), 'verified_receipts' => VerifiedReceipt::query()->count()];
    if ($counts !== ['payments' => 2, 'allocations' => 2, 'journal_entries' => 1, 'verified_receipts' => 1]
        || $posted->amount !== '40.0000' || $posted->entry_id !== $authority->journal_entry_id
        || $invoice->refresh()->status !== 'partially_paid' || $legacy->refresh()->status !== 'partially_paid') {
        throw new RuntimeException('Concurrency invariants failed.');
    }
    echo json_encode(['counts' => $counts, 'verified_receipt' => $authority->id, 'verified_paid' => $posted->amount, 'verified_invoice' => $invoice->status, 'legacy_invoice' => $legacy->status], JSON_THROW_ON_ERROR).PHP_EOL;
} else {
    throw new RuntimeException('Choose prepare, verified, legacy or verify.');
}
