<?php

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Models\AuditEvent;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\ReverseJournalEntry;
use Modules\Finance\Actions\SetBankTransactionMatch;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\JournalLine;
use Modules\Finance\Models\LedgerAccount;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class BankTransactionMatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
    }

    public function test_matching_and_unmatching_is_exact_audited_and_retry_safe(): void
    {
        [$owner, $organization, $actor, $bank] = $this->fixture();
        [$entry, $line] = $this->journal($organization, $actor, $bank, true);
        $statement = $this->transaction($bank, '-120.1234');
        $duplicate = $this->transaction($bank, '-120.1234');
        $before = $entry->refresh()->getAttributes();
        $action = app(SetBankTransactionMatch::class);
        $args = [$organization, $owner, $bank->legal_entity_id, $bank->id, $statement->id];

        $first = $action->match(...[...$args, $line->id]);
        $this->assertSame($entry->id, $statement->refresh()->entry_id);
        $this->assertSame($line->id, $first->journal_line_id);
        $this->assertSame($actor->id, $first->matched_by);
        $this->expectStatus(409, fn () => $action->match($organization, $owner, $bank->legal_entity_id, $bank->id, $duplicate->id, $line->id));
        $this->assertNull($duplicate->refresh()->entry_id);

        $action->unmatch(...[...$args, $first->id]);
        $this->assertNull($statement->refresh()->entry_id);
        $second = $action->match(...[...$args, $line->id]);
        $this->assertNotSame($first->id, $second->id);
        $this->expectStatus(409, fn () => $action->unmatch(...[...$args, $first->id]));
        $this->assertSame($entry->id, $statement->refresh()->entry_id);
        $this->assertSame($before, $entry->refresh()->getAttributes());
        $this->assertSame(2, JournalLine::query()->count());
        $changes = AuditEvent::query()->where('action', 'finance.bank_transaction.unmatched')->sole()->changes;
        $this->assertIsArray($changes);
        ksort($changes);
        $this->assertSame([
            'bank_transaction_id' => $statement->id, 'journal_entry_id' => $entry->id, 'journal_line_id' => $line->id, 'match_id' => $first->id,
        ], $changes);
        $this->assertSame(2, AuditEvent::query()->where('action', 'finance.bank_transaction.matched')->count());
    }

    public function test_matching_refuses_ineligible_or_unowned_records_and_preserves_legacy_links(): void
    {
        [$owner, $organization, $actor, $bank] = $this->fixture();
        [$entry, $line] = $this->journal($organization, $actor, $bank);
        $statement = $this->transaction($bank, '120.1234');
        $legacy = $this->transaction($bank, '120.1234');
        $legacy->update(['entry_id' => $entry->id]);
        $action = app(SetBankTransactionMatch::class);
        $args = [$organization, $owner, $bank->legal_entity_id, $bank->id, $statement->id];
        $this->expectStatus(409, fn () => $action->match(...[...$args, $line->id]));
        $this->expectStatus(409, fn () => $action->unmatch($organization, $owner, $bank->legal_entity_id, $bank->id, $legacy->id, 1));
        $this->assertSame($entry->id, $legacy->refresh()->entry_id);

        $member = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($organization, $member, $member->name, 'member', $actor);
        $this->expectStatus(403, fn () => $action->match($organization, $member, $bank->legal_entity_id, $bank->id, $statement->id, $line->id));
        [, $other, $otherActor, $otherBank] = $this->fixture('elsewhere');
        [, $otherLine] = $this->journal($other, $otherActor, $otherBank);
        $this->expectStatus(404, fn () => $action->match(...[...$args, $otherLine->id]));
        $entity = app(CreateLegalEntity::class)->handle($organization, $actor, ['name' => 'Different entity', 'country' => 'BJ', 'legal_form' => 'SARL']);
        $this->expectStatus(404, fn () => $action->match($organization, $owner, $entity->id, $bank->id, $statement->id, $line->id));

        [$openEntry, $openLine] = $this->journal($organization, $actor, $bank);
        $mismatch = $this->transaction($bank, '120.1235');
        $wrongSign = $this->transaction($bank, '-120.1234');
        $wrongDate = $this->transaction($bank, '120.1234', '2026-02-06');
        foreach ([$mismatch, $wrongSign, $wrongDate] as $ineligible) {
            $this->expectStatus(422, fn () => $action->match($organization, $owner, $bank->legal_entity_id, $bank->id, $ineligible->id, $openLine->id));
            $this->assertNull($ineligible->refresh()->entry_id);
        }
        $otherAccountLine = $openEntry->lines()->where('ledger_account_id', '<>', $bank->ledger_account_id)->sole();
        $this->expectStatus(422, fn () => $action->match(...[...$args, $otherAccountLine->id]));
        [, $draftLine] = $this->journal($organization, $actor, $bank, status: 'draft');
        $this->expectStatus(422, fn () => $action->match(...[...$args, $draftLine->id]));
        $bank->update(['currency' => 'EUR']);
        $this->expectStatus(422, fn () => $action->match(...[...$args, $openLine->id]));
        $bank->update(['currency' => 'XOF']);
        $match = $action->match(...[...$args, $openLine->id]);
        $reversal = app(ReverseJournalEntry::class)->handle($organization, $actor, $openEntry, $openEntry->period_id, '2026-02-05');
        $creditedLine = $reversal->lines()->where('ledger_account_id', $bank->ledger_account_id)->sole();
        $this->expectStatus(422, fn () => $action->match($organization, $owner, $bank->legal_entity_id, $bank->id, $wrongSign->id, $creditedLine->id));
        $action->unmatch(...[...$args, $match->id]);
        $this->expectStatus(422, fn () => $action->match(...[...$args, $openLine->id]));
        $this->assertNull($statement->refresh()->entry_id);
        $this->assertSame(1, AuditEvent::query()->where('action', 'finance.bank_transaction.matched')->count());
    }

    public function test_routes_review_eligible_lines_and_distinguish_reversed_and_legacy_links(): void
    {
        [$owner, $organization, $actor, $bank] = $this->fixture();
        [$entry, $line] = $this->journal($organization, $actor, $bank);
        [$legacyEntry] = $this->journal($organization, $actor, $bank);
        $this->journal($organization, $actor, $bank, true);
        $this->journal($organization, $actor, $bank, status: 'draft');
        $statement = $this->transaction($bank, '120.1234');
        $legacy = $this->transaction($bank, '120.1234');
        $legacy->update(['entry_id' => $legacyEntry->id]);
        $member = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($organization, $member, $member->name, 'member', $actor);
        $base = "/work/{$organization->slug}/finance";
        $url = $base.'/bank-matches';
        $payload = ['entity' => $bank->legal_entity_id, 'bank_id' => $bank->id, 'bank_transaction_id' => $statement->id];
        $this->actingAs($member)->getJson($url.'/candidates?'.http_build_query($payload))->assertForbidden();
        $this->postJson($url, $payload + ['journal_line_id' => $line->id])->assertForbidden();
        $this->actingAs($owner)->getJson($url.'/candidates?'.http_build_query($payload))
            ->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.id', $line->id)
            ->assertJsonPath('next', null)->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson($url.'/candidates?'.http_build_query($payload + ['after' => $line->id]))
            ->assertOk()->assertJsonCount(0, 'rows');
        $match = $this->postJson($url, $payload + ['journal_line_id' => $line->id])->assertCreated()->json('matchId');
        $this->assertIsInt($match);
        $this->getJson($url.'/candidates?'.http_build_query($payload))->assertConflict();
        app(ReverseJournalEntry::class)->handle($organization, $actor, $entry, $entry->period_id, '2026-02-05');
        $this->get($base.'?section=banking&entity='.$bank->legal_entity_id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('data.transactions.0.id', $legacy->id)
            ->where('data.transactions.0.matchStatus', 'legacy')
            ->where('data.transactions.0.matchId', null)
            ->where('data.transactions.1.id', $statement->id)
            ->where('data.transactions.1.matchStatus', 'review')
            ->where('data.transactions.1.matchId', $match));
        $this->deleteJson($url, array_replace($payload, ['bank_transaction_id' => $legacy->id, 'match_id' => $match]))->assertConflict();
        $this->deleteJson($url, $payload + ['match_id' => $match])->assertOk()->assertJsonPath('matchId', null);
        $this->assertNull($statement->refresh()->entry_id);
        $this->assertSame($legacyEntry->id, $legacy->refresh()->entry_id);
    }

    public function test_permission_is_checked_again_before_each_mutation(): void
    {
        [$owner, $organization, $actor, $bank] = $this->fixture();
        [$entry, $line] = $this->journal($organization, $actor, $bank);
        $statement = $this->transaction($bank, '120.1234');
        $unmatched = $this->transaction($bank, '120.1234');
        $real = app(SetBankTransactionMatch::class);
        $match = $real->match($organization, $owner, $bank->legal_entity_id, $bank->id, $statement->id, $line->id);

        foreach (['match', 'unmatch'] as $operation) {
            $access = $this->mock(AccessControl::class);
            $access->shouldReceive('activeMembership')->with($owner, $organization)->twice()->andReturn($actor);
            $access->shouldReceive('hasPermission')->with($owner, $organization, 'finance.manage')->twice()->andReturn(true, false);
            $reviewed = app(SetBankTransactionMatch::class);
            if ($operation === 'match') {
                [, $otherLine] = $this->journal($organization, $actor, $bank);
                $this->expectStatus(403, fn () => $reviewed->match($organization, $owner, $bank->legal_entity_id, $bank->id, $unmatched->id, $otherLine->id));
            } else {
                $this->expectStatus(403, fn () => $reviewed->unmatch($organization, $owner, $bank->legal_entity_id, $bank->id, $statement->id, $match->id));
            }
        }

        $this->assertNull($unmatched->refresh()->entry_id);
        $this->assertSame($entry->id, $statement->refresh()->entry_id);
        $this->assertSame(1, AuditEvent::query()->where('action', 'finance.bank_transaction.matched')->count());
        $this->assertSame(0, AuditEvent::query()->where('action', 'finance.bank_transaction.unmatched')->count());
    }

    public function test_a_two_sided_line_is_not_eligible_even_if_the_net_equals_the_statement(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('PostgreSQL rejects malformed two-sided journal lines at database level.');
        }

        [$owner, $organization, $actor, $bank] = $this->fixture();
        [, $line] = $this->journal($organization, $actor, $bank);
        $statement = $this->transaction($bank, '120.1234');
        $line->update(['debit' => '130.1234', 'credit' => '10.0000']);
        $action = app(SetBankTransactionMatch::class);
        $this->expectStatus(422, fn () => $action->match($organization, $owner, $bank->legal_entity_id, $bank->id, $statement->id, $line->id));
        $this->assertNull($statement->refresh()->entry_id);
    }

    /** @return array{User, Organization, Membership, BankAccount} */
    private function fixture(string $suffix = 'one'): array
    {
        $owner = User::factory()->create();
        $organization = app(OrganizationProvisioning::class)->bootstrap($owner, 'Bank matching test', 'bank-match-'.$suffix);
        $actor = Membership::query()->where('organization_id', $organization->id)->where('user_id', $owner->id)->sole();
        $entity = app(LegalEntities::class)->primary($organization->id);
        $this->assertNotNull($entity);
        app(ApplyChartOfAccounts::class)->handle($organization, $entity->id);
        $ledger = LedgerAccount::query()->ofEntity($organization->id, $entity->id)->where('code', '521')->sole();
        $bank = BankAccount::create([
            'organization_id' => $organization->id, 'legal_entity_id' => $entity->id, 'ledger_account_id' => $ledger->id,
            'name' => 'Synthetic bank', 'currency' => $entity->currency, 'masked_number' => '•• 0101',
        ]);

        return [$owner, $organization, $actor, $bank];
    }

    /** @return array{JournalEntry, JournalLine} */
    private function journal(Organization $organization, Membership $actor, BankAccount $bank, bool $credit = false, string $status = 'posted'): array
    {
        $equity = LedgerAccount::query()->ofEntity($organization->id, $bank->legal_entity_id)->where('code', '101')->sole();
        $entry = app(PostJournalEntry::class)->handle($organization, $actor, [
            'legal_entity_id' => $bank->legal_entity_id, 'transaction_date' => '2026-02-05', 'journal' => 'BQ',
            'description' => 'Synthetic bank matching test', 'currency' => $bank->currency, 'status' => $status,
            'lines' => [
                ['ledger_account_id' => $bank->ledger_account_id, 'debit' => $credit ? '0' : '120.1234', 'credit' => $credit ? '120.1234' : '0'],
                ['ledger_account_id' => $equity->id, 'debit' => $credit ? '120.1234' : '0', 'credit' => $credit ? '0' : '120.1234'],
            ],
        ]);

        return [$entry, $entry->lines()->where('ledger_account_id', $bank->ledger_account_id)->sole()];
    }

    private function transaction(BankAccount $bank, string $amount, string $date = '2026-02-05'): BankTransaction
    {
        return BankTransaction::create([
            'organization_id' => $bank->organization_id, 'bank_id' => $bank->id, 'booked_on' => $date,
            'reference' => fake()->uuid(), 'amount' => $amount,
        ]);
    }

    private function expectStatus(int $status, Closure $call): void
    {
        try {
            $call();
            $this->fail('Expected HTTP '.$status);
        } catch (ModelNotFoundException) {
            $this->assertSame(404, $status);
        } catch (HttpException $failure) {
            $this->assertSame($status, $failure->getStatusCode());
        }
    }
}
