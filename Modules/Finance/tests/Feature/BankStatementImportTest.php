<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Models\AuditEvent;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->seed(JurisdictionPackSeeder::class);
});

it('previews the exact file without posting, preserves linked duplicates, and commits only new movements with counts-only audit', function () {
    [$owner, $org, $actor, $entity, $bank] = bankImportFixture();
    $bankLedger = $bank->ledger_account_id;
    $equity = LedgerAccount::query()->ofEntity($org->id, $entity)->where('code', '101')->value('id');
    $entry = app(PostJournalEntry::class)->handle($org, $actor, [
        'legal_entity_id' => $entity, 'transaction_date' => '2026-02-05', 'journal' => 'BQ', 'description' => 'Synthetic already-linked transaction', 'currency' => 'XOF',
        'lines' => [['ledger_account_id' => $bankLedger, 'debit' => '120.1234', 'credit' => '0'], ['ledger_account_id' => $equity, 'debit' => '0', 'credit' => '120.1234']],
    ]);
    $linked = BankTransaction::create([
        'organization_id' => $org->id, 'bank_id' => $bank->id, 'booked_on' => '2026-02-05', 'reference' => 'BANK-01',
        'amount' => '120.1234', 'entry_id' => $entry->id,
    ]);
    $base = "/work/{$org->slug}/finance/bank-statements";
    $csv = "\xEF\xBB\xBFbooked_on,reference,amount,currency\r\n2026-02-05,BANK-01,120.1234,XOF\r\n2026-02-06,\"BANK, 02\",-20.1000,XOF\r\n2026-02-06,\"BANK, 02\",-20.1,XOF\r\n";
    $this->actingAs($owner);
    $preview = $this->post($base.'/preview', bankImportInput($entity, $bank->id, $csv), ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('bank.id', $bank->id)->assertJsonPath('bank.currency', 'XOF')
        ->assertJsonPath('counts', ['total' => 3, 'new' => 1, 'duplicates' => 2, 'conflicts' => 0])
        ->assertJsonPath('rows.0.status', 'duplicate')->assertJsonPath('rows.1.status', 'new')
        ->assertJsonPath('rows.1.reference', 'BANK, 02')->assertJsonPath('rows.1.amount', '-20.1000')
        ->assertJsonPath('rows.2.status', 'duplicate');
    $receipt = $preview->json('receipt');
    expect($receipt)->toBeString()->not->toBeEmpty()
        ->and(BankTransaction::count())->toBe(1)
        ->and(AuditEvent::where('action', 'finance.bank_statement.imported')->count())->toBe(0);

    $this->post($base.'/commit', bankImportInput($entity, $bank->id, $csv) + ['receipt' => $receipt], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('confirmed');
    $this->post($base.'/commit', bankImportInput($entity, $bank->id, $csv."\r\n") + ['receipt' => $receipt, 'confirmed' => '1'], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('receipt');
    $this->post($base.'/commit', bankImportInput($entity, $bank->id, $csv) + ['receipt' => $receipt, 'confirmed' => '1'], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('counts', ['total' => 3, 'inserted' => 1, 'duplicates' => 2, 'conflicts' => 0]);
    expect($linked->refresh()->entry_id)->toBe($entry->id)
        ->and(JournalEntry::count())->toBe(1)
        ->and(BankTransaction::where('reference', 'BANK, 02')->sole()->entry_id)->toBeNull()
        ->and(AuditEvent::where('action', 'finance.bank_statement.imported')->sole()->changes)->toBe(['inserted' => 1, 'duplicates' => 2]);
    $this->post($base.'/commit', bankImportInput($entity, $bank->id, $csv) + ['receipt' => $receipt, 'confirmed' => '1'], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('receipt');
    $this->post($base.'/preview', bankImportInput($entity, $bank->id, $csv), ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('counts', ['total' => 3, 'new' => 0, 'duplicates' => 3, 'conflicts' => 0]);
    $this->get("/work/{$org->slug}/finance?section=banking&entity={$entity}")->assertInertia(
        fn ($page) => $page->where('data.transactions.0.bankId', $bank->id)->where('data.transactions.0.currency', 'XOF'),
    );
});

it('blocks an entire file on repeated conflicting references or a conflict appearing after preview', function () {
    [$owner, $org, , $entity, $bank] = bankImportFixture();
    $base = "/work/{$org->slug}/finance/bank-statements";
    $csv = "booked_on,reference,amount,currency\n2026-02-05,BANK-01,100,XOF\n2026-02-05,BANK-02,200,XOF\n";
    $conflict = $csv."2026-02-05,BANK-02,-200,XOF\n";
    $this->actingAs($owner)->post($base.'/preview', bankImportInput($entity, $bank->id, $conflict), ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('counts.conflicts', 2)->assertJsonPath('receipt', null);
    $receipt = $this->post($base.'/preview', bankImportInput($entity, $bank->id, $csv), ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('counts.new', 2)->json('receipt');

    $existing = BankTransaction::create([
        'organization_id' => $org->id, 'bank_id' => $bank->id, 'booked_on' => '2026-02-05', 'reference' => 'BANK-02', 'amount' => '300',
    ]);
    $this->post($base.'/commit', bankImportInput($entity, $bank->id, $csv) + ['receipt' => $receipt, 'confirmed' => '1'], ['Accept' => 'application/json'])
        ->assertConflict()->assertJsonPath('requiresPreview', true);
    expect(BankTransaction::count())->toBe(1)->and($existing->refresh()->amount)->toBe('300.0000')
        ->and(AuditEvent::where('action', 'finance.bank_statement.imported')->count())->toBe(0);
});

it('rejects stakeholder, wrong entity or bank, malformed files, expired receipts, and hides import choices from readers', function () {
    [$owner, $org, $actor, $entity, $bank] = bankImportFixture();
    $reader = User::factory()->create();
    app(OrganizationProvisioning::class)->addMember($org, $reader, $reader->name, 'member', $actor);
    $second = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Separate entity', 'legal_form' => 'SARL', 'country' => 'BJ']);
    $base = "/work/{$org->slug}/finance";
    $header = "booked_on,reference,amount,currency\n";
    $csv = $header."2026-02-05,bank-ref,+100.010,XOF\n";

    $this->actingAs($reader)->post($base.'/bank-statements/preview', bankImportInput($entity, $bank->id, $csv), ['Accept' => 'application/json'])
        ->assertForbidden();
    $this->get($base.'?section=banking&entity='.$entity)->assertInertia(fn ($page) => $page->where('data.importAccounts', []));
    $this->actingAs($owner)->get($base.'?section=banking&entity='.$entity)->assertInertia(fn ($page) => $page->where('data.importAccounts.0.id', $bank->id));
    $this->post($base.'/bank-statements/preview', bankImportInput($second->id, $bank->id, $csv), ['Accept' => 'application/json'])->assertNotFound();
    $forbiddenRows = [
        "2026-02-30,not-for-display,1,XOF\n",
        now()->addDay()->toDateString().",not-for-display,1,XOF\n",
        "2026-02-12,not-for-display,1e3,XOF\n",
        "2026-02-12,not-for-display,1.00001,XOF\n",
        "2026-02-12,not-for-display,1,EUR\n",
        "2026-02-12,\"not-for-display,1,XOF\n",
        "2026-02-12,not-for-display,12345678901234567,XOF\n",
        str_repeat("2026-02-12,not-for-display,1,XOF\n", 1001),
        str_repeat('a', 1048577),
    ];
    foreach ($forbiddenRows as $bad) {
        $this->post($base.'/bank-statements/preview', bankImportInput($entity, $bank->id, $header.$bad), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file')->assertDontSee('not-for-display');
    }

    $preview = $this->post($base.'/bank-statements/preview', bankImportInput($entity, $bank->id, $csv), ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('rows.0.amount', '100.0100');
    $this->travel(16)->minutes();
    $this->post($base.'/bank-statements/commit', bankImportInput($entity, $bank->id, $csv) + ['receipt' => $preview->json('receipt'), 'confirmed' => '1'], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('receipt');
    expect(BankTransaction::count())->toBe(0)->and(JournalEntry::count())->toBe(0);
});

it('binds a receipt to the bank and actor and reclassifies matching concurrent rows under the lock', function () {
    [$owner, $org, $actor, $entity, $bank] = bankImportFixture();
    $officer = User::factory()->create();
    app(OrganizationProvisioning::class)->addMember($org, $officer, $officer->name, 'finance_officer', $actor);
    $alternate = $bank->replicate();
    $alternate->name = 'Another synthetic bank';
    $alternate->save();
    $unsupported = $bank->replicate();
    $unsupported->currency = 'EUR';
    $unsupported->save();
    $base = "/work/{$org->slug}/finance/bank-statements";
    $amount = DB::getDriverName() === 'pgsql' ? '1234567890123456.1234' : '100.1234';
    $csv = "booked_on,reference,amount,currency\n2026-02-05,BANK-01,{$amount},XOF\n";
    $this->actingAs($owner)->post($base.'/preview', bankImportInput($entity, $unsupported->id, $csv), ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('bank_id');
    $receipt = $this->post($base.'/preview', bankImportInput($entity, $bank->id, $csv), ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('rows.0.amount', $amount)->json('receipt');
    $confirm = ['receipt' => $receipt, 'confirmed' => '1'];

    $this->post($base.'/commit', bankImportInput($entity, $alternate->id, $csv) + $confirm, ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('receipt');
    $this->actingAs($officer)->post($base.'/commit', bankImportInput($entity, $bank->id, $csv) + $confirm, ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('receipt');

    BankTransaction::create([
        'organization_id' => $org->id, 'bank_id' => $bank->id, 'booked_on' => '2026-02-05', 'reference' => 'BANK-01',
        'amount' => $amount,
    ]);
    // Simulates an equal movement inserted by another import after preview.
    $this->actingAs($owner)->post($base.'/commit', bankImportInput($entity, $bank->id, $csv) + $confirm, ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('counts.inserted', 0)->assertJsonPath('counts.duplicates', 1);
    expect(BankTransaction::count())->toBe(1)->and(BankTransaction::sole()->amount)->toBe($amount);
});

function bankImportFixture(): array
{
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Bank import test', 'bank-import-test');
    $actor = Membership::where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
    $entity = (int) DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->value('id');
    app(ApplyChartOfAccounts::class)->handle($org, $entity);
    $ledger = LedgerAccount::query()->ofEntity($org->id, $entity)->where('code', '521')->firstOrFail();
    $bank = BankAccount::create([
        'organization_id' => $org->id, 'legal_entity_id' => $entity, 'ledger_account_id' => $ledger->id,
        'name' => 'Synthetic bank', 'currency' => 'XOF', 'masked_number' => '•• 0101',
    ]);

    return [$owner, $org, $actor, $entity, $bank];
}

function bankImportInput(int $entity, int $bank, string $csv): array
{
    return ['entity' => $entity, 'bank_id' => $bank, 'file' => UploadedFile::fake()->createWithContent('statement.csv', $csv)];
}
