<?php

namespace Modules\Finance\Tests\Feature;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\LedgerReports;
use Modules\Finance\Services\ReportCurrencyMismatch;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

final class ReportCurrencyIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 5, 15));
    }

    public function test_opening_poison_blocks_reports_exports_and_mutations_but_not_original_entry(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture('report-mismatch');
        $poison = $this->postEntry($org, $actor, $entity, '2026-02-05', '521');
        $valid = $this->postEntry($org, $actor, $entity, '2026-04-05', '411');
        DB::table('journal_entries')->where('id', $poison->id)->update(['currency' => 'XAF']);
        $base = "/work/{$org->slug}/finance";
        $cash = $this->idFor($org, $entity, '521');
        $clients = $this->idFor($org, $entity, '411');
        $period = FiscalPeriod::query()->ofEntity($org->id, $entity)->whereKey($valid->period_id)->firstOrFail();
        $this->actingAs($owner);

        foreach (['overview', 'banking', 'chart', 'trial-balance'] as $section) {
            $this->get($base.'?'.http_build_query(['entity' => $entity, 'section' => $section, 'as_at' => '2026-05-01']))->assertInertia(
                fn (AssertableInertia $page) => $page->where('reportIssue.code', 'posted_currency_mismatch')
                    ->where('reportIssue.expectedCurrency', 'XOF')->where('reportIssue.currencies.0', 'XAF')
                    ->where('reportIssue.entityId', $entity)->where('reportIssue.from', null)
                    ->missing('data.trial')->missing('data.headline')->missing('data.accounts'),
            );
        }

        $window = ['entity' => $entity, 'account' => $cash, 'from' => '2026-04-01', 'to' => '2026-05-01'];
        $this->get($base.'?'.http_build_query($window + ['section' => 'ledger']))->assertInertia(
            fn (AssertableInertia $page) => $page->where('reportIssue.accountId', $cash)->where('reportIssue.through', '2026-05-01')
                ->where('data.from', '2026-04-01')->where('data.accountId', $cash)->missing('data.ledger'),
        );
        $this->getJson($base.'/export/ledger?'.http_build_query($window))
            ->assertStatus(409)->assertJsonPath('reportIssue.accountId', $cash)->assertHeaderMissing('Content-Disposition');
        $this->get($base.'/export/trial-balance?'.http_build_query(['entity' => $entity, 'from' => '2026-04-01', 'as_at' => '2026-05-01']))
            ->assertStatus(409)->assertHeaderMissing('Content-Disposition');
        $this->getJson($base.'/export/ledger?'.http_build_query(array_replace($window, ['account' => $clients])))
            ->assertOk()->assertDownload('general-ledger-411.csv');
        foreach ([
            ['from' => '2026-03-01', 'to' => '2026-02-01'], // Poison is in the would-be opening but after the inverted end.
            ['from' => '2026-02-30', 'to' => '2026-05-01'],
            ['from' => ['2026-04-01'], 'to' => '2026-05-01'],
        ] as $bad) {
            $range = array_replace($window, $bad);
            $this->get($base.'?'.http_build_query($range + ['section' => 'ledger']))->assertInertia(
                fn (AssertableInertia $page) => $page->where('reportIssue.code', 'invalid_ledger_range')
                    ->where('data.accountId', $cash)->missing('data.ledger'),
            );
            $this->getJson($base.'/export/ledger?'.http_build_query($range))
                ->assertUnprocessable()->assertJsonPath('reportIssue.code', 'invalid_ledger_range')->assertHeaderMissing('Content-Disposition');
            $this->get($base.'/export/ledger?'.http_build_query($range))->assertUnprocessable()->assertHeaderMissing('Content-Disposition');
        }
        $this->get($base.'/export/ledger?'.http_build_query(array_replace($window, ['account' => $clients, 'from' => '2026-04-05', 'to' => '2026-04-05'])))
            ->assertOk()->assertDownload('general-ledger-411.csv');
        $this->get($base.'?'.http_build_query(array_replace($window, ['section' => 'ledger', 'account' => $clients])))->assertInertia(
            fn (AssertableInertia $page) => $page->where('reportIssue', null)->where('data.ledger.closing', '10.1234'),
        );
        $this->get($base.'?'.http_build_query(['entity' => $entity, 'section' => 'journals', 'account' => $cash, 'open' => $poison->id]))->assertInertia(
            fn (AssertableInertia $page) => $page->where('reportIssue', null)->where('data.table.rows.0.currency', 'XAF')
                ->where('data.entry.currency', 'XAF'),
        );

        $this->postJson($base."/periods/{$period->id}/close?entity={$entity}")->assertUnprocessable()->assertJsonValidationErrors('period');
        $this->postJson($base."/accounts/{$cash}/active?entity={$entity}", ['active' => false])->assertUnprocessable()->assertJsonValidationErrors('account');
        $this->assertSame('open', $period->refresh()->status);
        $this->assertTrue(LedgerAccount::findOrFail($cash)->active);
    }

    public function test_posted_cutoff_ignores_later_drafts_and_other_entity_or_org_records(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture('report-cutoffs');
        [, $otherOrg, $otherActor, $otherEntity] = $this->fixture('report-foreign');
        $second = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Other entity', 'legal_form' => 'SARL', 'country' => 'BJ']);
        app(ApplyChartOfAccounts::class)->handle($org, $second->id);
        $this->postEntry($org, $actor, $entity, '2026-02-05', '521');
        $draft = $this->postEntry($org, $actor, $entity, '2026-03-05', '521', 'draft');
        $later = $this->postEntry($org, $actor, $entity, '2026-05-05', '521');
        $other = $this->postEntry($otherOrg, $otherActor, $otherEntity, '2026-02-05', '521');
        $otherSameOrg = $this->postEntry($org, $actor, $second->id, '2026-02-05', '521');
        DB::table('journal_entries')->whereIn('id', [$draft->id, $later->id, $other->id, $otherSameOrg->id])->update(['currency' => 'XAF']);
        $reports = app(LedgerReports::class);
        $trial = $reports->trialBalance($org->id, $entity, '2026-04-01', '2026-01-01');
        $this->assertSame('10.1234', $trial['totals']['move_debit']);
        $this->assertTrue($trial['balanced']);
        $this->assertSame('10.1234', $reports->cashByMonth($org->id, $entity, '2026-02-28', 1)[0]['in']);

        try {
            $reports->cashByMonth($org->id, $entity, '2026-05-15', 1);
            $this->fail('Expected a mismatch in the cash window.');
        } catch (ReportCurrencyMismatch $issue) {
            $this->assertSame('2026-05-01', $issue->from);
            $this->assertSame(['XAF'], $issue->currencies);
        }

        // A read using a previously selected empty entity's currency must not mislabel newly posted values.
        try {
            $reports->sums($org->id, $entity, '2026-01-01', '2026-02-28', 'XAF');
            $this->fail('Expected stale display currency to fail closed.');
        } catch (ReportCurrencyMismatch $issue) {
            $this->assertSame('XAF', $issue->expectedCurrency);
            $this->assertSame(['XOF'], $issue->currencies);
        }

        // Move the synthetic later entry beyond today's chart cutoff; all-history deactivation remains blocked.
        DB::table('journal_entries')->where('id', $later->id)->update(['transaction_date' => '2026-06-05']);
        $this->actingAs($owner)->get("/work/{$org->slug}/finance?section=chart&entity={$entity}")->assertInertia(
            fn (AssertableInertia $page) => $page->where('reportIssue', null)->has('data.accounts'),
        );
    }

    /** @return array{User, Organization, Membership, int} */
    private function fixture(string $slug): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic report books', $slug);
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $entity = (int) DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->value('id');
        app(ApplyChartOfAccounts::class)->handle($org, $entity);

        return [$owner, $org, $actor, $entity];
    }

    private function idFor(Organization $org, int $entity, string $code): int
    {
        return LedgerAccount::query()->ofEntity($org->id, $entity)->where('code', $code)->firstOrFail()->id;
    }

    private function postEntry(Organization $org, Membership $actor, int $entity, string $day, string $code, string $status = 'posted'): JournalEntry
    {
        return app(PostJournalEntry::class)->handle($org, $actor, [
            'legal_entity_id' => $entity, 'transaction_date' => $day, 'journal' => 'OD', 'description' => 'Synthetic ledger entry',
            'currency' => 'XOF', 'status' => $status, 'lines' => [
                ['ledger_account_id' => $this->idFor($org, $entity, $code), 'debit' => '10.1234', 'credit' => '0'],
                ['ledger_account_id' => $this->idFor($org, $entity, '101'), 'debit' => '0', 'credit' => '10.1234'],
            ],
        ]);
    }
}
