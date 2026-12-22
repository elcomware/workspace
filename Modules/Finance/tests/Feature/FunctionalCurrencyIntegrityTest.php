<?php

namespace Modules\Finance\Tests\Feature;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Actions\UpdateLegalEntity;
use Modules\Access\Models\AuditEvent;
use Modules\Access\Models\LegalEntity;
use Modules\Delivery\Actions\CreateProject;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\IssueInvoices;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\SaveInvoiceDraft;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\FiscalCalendar;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Sales\Actions\CreateAccount;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class FunctionalCurrencyIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
    }

    public function test_empty_entity_currency_can_change_with_chart_and_periods(): void
    {
        [$org, $actor, $entity] = $this->currencyIntegrityFixture();
        app(FiscalCalendar::class)->ensureYear($org->id, $entity->id, '2026-02-01', 1);
        $this->currencyIntegrityPost($org, $actor, $entity, 'XOF');
        $other = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Empty secondary entity', 'legal_form' => 'SARL', 'country' => 'BJ']);
        app(ApplyChartOfAccounts::class)->handle($org, $other->id);
        app(FiscalCalendar::class)->ensureYear($org->id, $other->id, '2026-02-01', 1);

        $updated = app(UpdateLegalEntity::class)->handle($org, $actor, $other, ['currency' => 'XAF']);
        expect($updated->currency)->toBe('XAF')
            ->and($entity->refresh()->currency)->toBe('XOF');
        $audit = AuditEvent::where('action', 'legal_entity.updated')->where('record_id', $other->id)->sole();
        expect($audit->changes['previous_currency'])->toBe('XOF')->and($audit->changes['currency'])->toBe('XAF');
        expect(fn () => $this->currencyIntegrityPost($org, $actor, $updated, 'XOF'))->toThrow(ValidationException::class);
        $posted = $this->currencyIntegrityPost($org, $actor, $updated, 'XAF');
        expect($posted->currency)->toBe('XAF')->and($posted->legal_entity_id)->toBe($other->id);
    }

    #[DataProvider('evidenceCases')]
    public function test_rejects_direct_and_country_derived_changes_when_monetary_evidence_exists(string $evidence): void
    {
        [$org, $actor, $entity] = $this->currencyIntegrityFixture();
        if ($evidence === 'bank') {
            BankAccount::create([
                'organization_id' => $org->id, 'legal_entity_id' => $entity->id,
                'ledger_account_id' => LedgerAccount::query()->ofEntity($org->id, $entity->id)->where('code', '521')->firstOrFail()->id,
                'name' => 'Synthetic bank', 'currency' => 'XOF', 'masked_number' => '•• 0101',
            ]);
        } elseif ($evidence === 'fixed asset') {
            DB::table('fixed_assets')->insert([
                'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'tag' => 'FA-001',
                'name' => 'Synthetic asset', 'cost' => '1.2345', 'currency' => 'XOF', 'acquired_on' => '2026-02-01',
                'useful_months' => 36, 'created_at' => now(), 'updated_at' => now(),
            ]);
        } else {
            $this->currencyIntegrityPost($org, $actor, $entity, 'XOF', $evidence);
        }
        $update = app(UpdateLegalEntity::class);
        foreach ([['currency' => 'XAF'], ['country' => 'GH']] as $change) {
            try {
                $update->handle($org, $actor, $entity, $change);
                $this->fail('Expected a currency validation error.');
            } catch (ValidationException $error) {
                expect($error->errors())->toHaveKey('currency');
            }
        }
        expect($entity->refresh()->currency)->toBe('XOF')->and($entity->country)->toBe('TG')
            ->and(AuditEvent::where('action', 'legal_entity.updated')->where('record_id', $entity->id)->count())->toBe(0);
        $saved = $update->handle($org, $actor, $entity, ['name' => 'Corrected entity name', 'currency' => 'XOF']);
        expect($saved->currency)->toBe('XOF')->and($saved->name)->toBe('Corrected entity name');
    }

    public function test_legacy_journal_mismatch_blocks_new_postings(): void
    {
        [$org, $actor, $entity] = $this->currencyIntegrityFixture();
        $this->currencyIntegrityPost($org, $actor, $entity, 'XOF');
        // Simulate pre-guard data; normal entity settings can no longer create it.
        DB::table('legal_entities')->where('id', $entity->id)->update(['currency' => 'XAF']);
        expect(fn () => $this->currencyIntegrityPost($org, $actor, $entity, 'XAF'))->toThrow(ValidationException::class);
        expect(JournalEntry::query()->ofEntity($org->id, $entity->id)->count())->toBe(1)
            ->and(JournalEntry::query()->ofEntity($org->id, $entity->id)->sole()->currency)->toBe('XOF');
    }

    public function test_drafts_and_issuance_use_locked_entity_currency(): void
    {
        [$org, $actor, $primary] = $this->currencyIntegrityFixture();
        $entity = app(CreateLegalEntity::class)->handle($org, $actor, [
            'name' => 'Other currency entity', 'legal_form' => 'SARL', 'country' => 'BJ', 'currency' => 'XAF',
        ]);
        $account = app(CreateAccount::class)->handle($org, $actor, [
            'name' => 'Synthetic billing account', 'kind' => 'public', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
        ]);
        $project = app(CreateProject::class)->handle($org, $actor, [
            'account_id' => $account->id, 'contract_id' => null, 'code' => 'PRJ-CURR-01', 'name' => 'Synthetic project',
            'manager_id' => $actor->id, 'status' => 'active', 'starts' => '2026-01-01', 'ends' => '2026-06-30', 'currency' => 'XOF',
        ]);
        $data = ['project_id' => $project->id, 'title' => 'Synthetic draft', 'amount' => '12.3400', 'due' => '2026-12-20'];
        $writer = app(SaveInvoiceDraft::class);
        $invoice = $writer->handle($org, $actor, $data, null, $entity->id);
        $primaryInvoice = $writer->handle($org, $actor, $data, null, $primary->id);
        expect($invoice->currency)->toBe('XAF')
            ->and($primaryInvoice->currency)->toBe('XOF');
        expect(fn () => app(UpdateLegalEntity::class)->handle($org, $actor, $entity, ['currency' => 'XOF']))
            ->toThrow(ValidationException::class, 'The functional currency cannot change after this entity has financial records.');

        // Simulate a persisted draft from before the entity-specific currency fix.
        DB::table('invoices')->where('id', $invoice->id)->update(['currency' => 'XOF']);
        expect(fn () => $writer->handle($org, $actor, $data, $invoice, $entity->id))
            ->toThrow(ValidationException::class, 'This invoice draft uses a different currency from its legal entity.');
        expect(fn () => $writer->handle($org, $actor, $data, null, $entity->id))
            ->toThrow(ValidationException::class, 'Existing financial records use another currency.');
        expect(fn () => app(IssueInvoices::class)->handle($org, $actor, [$primaryInvoice->id, $invoice->id]))
            ->toThrow(ValidationException::class, 'This invoice draft uses a different currency from its legal entity.');
        expect($invoice->refresh()->currency)->toBe('XOF')
            ->and($invoice->status)->toBe('draft')
            ->and($primaryInvoice->refresh()->status)->toBe('draft');
        expect(app(IssueInvoices::class)->handle($org, $actor, [$primaryInvoice->id]))->toBe(1)
            ->and($primaryInvoice->refresh()->status)->toBe('issued');
    }

    /** @return list<array{string}> */
    public static function evidenceCases(): array
    {
        return [['posted'], ['draft'], ['bank'], ['fixed asset']];
    }

    /** @return array{Organization, Membership, LegalEntity} */
    private function currencyIntegrityFixture(): array
    {
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Currency integrity', 'currency-integrity', 'XOF');
        $actor = Membership::where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $entity = LegalEntity::where('organization_id', $org->id)->where('is_primary', true)->firstOrFail();
        app(ApplyChartOfAccounts::class)->handle($org, $entity->id);

        return [$org, $actor, $entity];
    }

    private function currencyIntegrityPost(Organization $org, Membership $actor, LegalEntity $entity, string $currency, string $status = 'posted'): JournalEntry
    {
        $ids = LedgerAccount::query()->ofEntity($org->id, $entity->id)->pluck('id', 'code')->all();

        return app(PostJournalEntry::class)->handle($org, $actor, [
            'legal_entity_id' => $entity->id, 'transaction_date' => '2026-02-02',
            'journal' => 'OD', 'description' => 'Synthetic currency integrity fixture', 'currency' => $currency, 'status' => $status,
            'lines' => [['ledger_account_id' => $ids['521'], 'debit' => '10.0001', 'credit' => 0], ['ledger_account_id' => $ids['101'], 'debit' => 0, 'credit' => '10.0001']],
        ]);
    }
}
