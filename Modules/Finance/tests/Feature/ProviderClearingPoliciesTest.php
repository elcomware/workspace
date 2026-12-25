<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Finance\ProviderClearingPolicies;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Actions\AddSubAccount;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\BillingBook;
use Modules\Finance\Services\LedgerChart;
use Modules\Finance\Services\PostedCashPosition;
use Modules\Finance\Services\ProviderClearingPolicyVersions;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

final class ProviderClearingPoliciesTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_independently_approved_effective_exact_provider_context_and_dedicated_account_resolves(): void
    {
        [$org, $author, $reviewer, $clearing, $receivable, $cash] = $this->fixture();
        $context = new CheckoutContext('synthetic_provider', 'synthetic-merchant', 'sandbox');
        $service = app(ProviderClearingPolicyVersions::class);
        $read = app(ProviderClearingPolicies::class);
        expect(fn () => $service->submit($org, $author, $clearing->legal_entity_id, $context, $cash->id, $receivable->id, '2026-06-10', null, $reviewer->id, null))->toThrow(ValidationException::class);
        expect(fn () => $service->submit($org, $author, $clearing->legal_entity_id, $context, $clearing->id, $receivable->id, '2026-06-10', null, $author->id, null))->toThrow(ValidationException::class);
        $pending = $service->submit($org, $author, $clearing->legal_entity_id, $context, $clearing->id, $receivable->id, '2026-06-10', '2026-06-30', $reviewer->id, null);
        expect($clearing->refresh()->role)->toBeNull();
        expect($read->find($org->id, $clearing->legal_entity_id, 'XOF', $context, '2026-06-10T12:01:00+00:00'))->toBeNull();
        $service->decide($org, $reviewer, $clearing->legal_entity_id, $pending->id, $pending->binding, 'approved');
        expect($clearing->refresh()->role)->toBe('provider_clearing');
        expect(LedgerChart::keysByAccount($org->id, $clearing->legal_entity_id)[$clearing->id])->toBe('provider_clearing');
        expect($read->find($org->id, $clearing->legal_entity_id, 'XOF', $context, '2026-06-10T12:01:00+00:00'))->toBeNull(); // dedicated posting gate defaults off
        config(['finance-provider-capture.enabled' => true]);
        $this->travelTo(now()->addMinutes(2));
        $active = $read->find($org->id, $clearing->legal_entity_id, 'XOF', $context, '2026-06-10T12:01:00+00:00');
        if (DB::getDriverName() === 'pgsql') {
            expect($active?->id)->toBe($pending->id)->and($active?->clearingAccountId)->toBe($clearing->id)->and($active?->receivableAccountId)->toBe($receivable->id);
            expect(DB::transaction(fn () => $read->lock($org->id, $clearing->legal_entity_id, 'XOF', $context, '2026-06-10T12:01:00+00:00')))->toEqual($active);
        } else {
            expect($active)->toBeNull();
        }
        foreach (['2026-06-10T11:59:59+00:00', '2026-07-01T00:00:00+00:00'] as $date) {
            expect($read->find($org->id, $clearing->legal_entity_id, 'XOF', $context, $date))->toBeNull();
        }
        expect($read->find($org->id, $clearing->legal_entity_id, 'EUR', $context, '2026-06-10T12:01:00+00:00'))->toBeNull();
        expect($read->find($org->id, $clearing->legal_entity_id, 'XOF', new CheckoutContext('synthetic_provider', 'different-merchant', 'sandbox'), '2026-06-10T12:01:00+00:00'))->toBeNull();
        expect($read->find($org->id, $clearing->legal_entity_id, 'XOF', new CheckoutContext('synthetic_provider', 'synthetic-merchant', 'live'), '2026-06-10T12:01:00+00:00'))->toBeNull();
        expect(fn () => $service->submit($org, $author, $clearing->legal_entity_id, $context, $clearing->id, $receivable->id, '2026-06-11', null, $reviewer->id, $pending->id))->toThrow(ValidationException::class);
        expect(fn () => app(AddSubAccount::class)->handle($org, $author, $clearing->legal_entity_id, $clearing->id, $clearing->code.'1', 'Unsafe nested clearing'))->toThrow(ValidationException::class);
        $otherContext = new CheckoutContext('another_provider', 'other-merchant', 'sandbox');
        $other = $service->submit($org, $author, $clearing->legal_entity_id, $otherContext, $clearing->id, $receivable->id, '2026-06-10', null, $reviewer->id, null);
        $service->decide($org, $reviewer, $clearing->legal_entity_id, $other->id, $other->binding, 'approved');
        $this->travelTo(now()->addMinutes(2));
        if (DB::getDriverName() === 'pgsql') {
            expect($read->find($org->id, $clearing->legal_entity_id, 'XOF', $otherContext, '2026-06-10T12:03:00+00:00')?->id)->toBe($other->id);
        }
        $service->revoke($org, $author, $clearing->legal_entity_id, $pending->id);
        expect($clearing->refresh()->role)->toBe('provider_clearing')->and($read->find($org->id, $clearing->legal_entity_id, 'XOF', $context, '2026-06-10T12:01:00+00:00'))->toBeNull();
        expect(DB::table('payments')->count())->toBe(0)->and(DB::table('journal_entries')->count())->toBe(0);
    }

    public function test_prior_activity_prevents_reclassification_and_capture_like_clearing_is_not_cash_until_payout(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exact posted cash reports require PostgreSQL.');
        }
        [$org, $author, $reviewer, $clearing, $receivable, $cash] = $this->fixture();
        $used = app(AddSubAccount::class)->handle($org, $author, $clearing->legal_entity_id, $receivable->id, $receivable->code.'98', 'Synthetic already-used receivable');
        $this->postSynthetic($org, $author, $clearing->legal_entity_id, $used->id, $receivable->id, '10.0000', 'Synthetic prior activity');
        $context = new CheckoutContext('synthetic_provider', 'synthetic-merchant', 'sandbox');
        $service = app(ProviderClearingPolicyVersions::class);
        expect(fn () => $service->submit($org, $author, $clearing->legal_entity_id, $context, $used->id, $receivable->id, '2026-06-10', null, $reviewer->id, null))->toThrow(ValidationException::class);
        $pending = $service->submit($org, $author, $clearing->legal_entity_id, $context, $clearing->id, $receivable->id, '2026-06-10', null, $reviewer->id, null);
        $service->decide($org, $reviewer, $clearing->legal_entity_id, $pending->id, $pending->binding, 'approved');
        // Synthetic GL classification rehearsal, not actual provider capture or payout.
        $capture = $this->postSynthetic($org, $author, $clearing->legal_entity_id, $clearing->id, $receivable->id, '100.0000', 'Synthetic clearing entry');
        $cashPosition = app(PostedCashPosition::class);
        $position = $cashPosition->forEntity($org->id, $clearing->legal_entity_id, '2026-06-10');
        $this->assertSame('available', $position['state']);
        expect($position['positive'])->toBe('0.0000');
        $row = collect(app(BillingBook::class)->postings($org->id, $clearing->legal_entity_id, false, []))->firstWhere('entryId', $capture->id);
        expect($row['debit'])->toBe('provider_clearing')->and($row['credit'])->toBe('receivable')->and($row['flow'])->toBe('');
        $payout = $this->postSynthetic($org, $author, $clearing->legal_entity_id, $cash->id, $clearing->id, '100.0000', 'Synthetic clearing payout');
        $position = $cashPosition->forEntity($org->id, $clearing->legal_entity_id, '2026-06-10');
        $this->assertSame('available', $position['state']);
        expect($position['positive'])->toBe('100.0000');
        $row = collect(app(BillingBook::class)->postings($org->id, $clearing->legal_entity_id, false, []))->firstWhere('entryId', $payout->id);
        expect($row['debit'])->toBe('cash')->and($row['credit'])->toBe('provider_clearing');
        expect(DB::table('payments')->count())->toBe(0);
    }

    public function test_new_usage_during_pending_review_refuses_classification_without_rewriting_history(): void
    {
        [$org, $author, $reviewer, $clearing, $receivable] = $this->fixture();
        $context = new CheckoutContext('synthetic_provider', 'synthetic-merchant', 'sandbox');
        $service = app(ProviderClearingPolicyVersions::class);
        $pending = $service->submit($org, $author, $clearing->legal_entity_id, $context, $clearing->id, $receivable->id, '2026-06-10', null, $reviewer->id, null);
        $this->postSynthetic($org, $author, $clearing->legal_entity_id, $clearing->id, $receivable->id, '15.0000', 'Synthetic intervening usage');
        expect(fn () => $service->decide($org, $reviewer, $clearing->legal_entity_id, $pending->id, $pending->binding, 'approved'))->toThrow(ValidationException::class);
        expect($clearing->refresh()->role)->toBeNull()->and($pending->refresh()->status)->toBe('pending');
        expect(DB::table('journal_entries')->count())->toBe(1);
        $service->decide($org, $reviewer, $clearing->legal_entity_id, $pending->id, $pending->binding, 'rejected');
        expect($pending->refresh()->status)->toBe('rejected')->and($clearing->refresh()->role)->toBeNull();
        $clearing->forceFill(['role' => 'provider_clearing'])->save(); // Synthetic unauthorized classification without approval.
        expect(fn () => $service->submit($org, $author, $clearing->legal_entity_id, new CheckoutContext('other_provider', 'synthetic-other', 'sandbox'), $clearing->id, $receivable->id, '2026-06-10', null, $reviewer->id, null))->toThrow(ValidationException::class);
    }

    public function test_staff_configuration_uses_selected_identity_while_transport_is_disabled_and_protected_review(): void
    {
        [$org, $author, $reviewer, $clearing, $receivable] = $this->fixture();
        $entity = $clearing->legal_entity_id;
        $base = '/work/'.$org->slug.'/finance/provider-clearing';
        config()->set(['commerce-checkout.provider' => 'paydunya', 'integrations-paydunya.enabled' => false,
            'integrations-paydunya.mode' => 'sandbox', 'integrations-paydunya.currency' => 'XOF',
            'integrations-paydunya.sandbox.merchant_id' => 'synthetic-merchant-1234',
            'integrations-paydunya.sandbox.master_key' => 'synthetic-private-never-project']);
        $this->actingAs($author->user);
        $this->getJson($base.'?entity='.$entity)->assertOk()->assertJsonPath('rows', []);
        $this->getJson($base.'/options?entity='.$entity.'&account_search=nonexistent&reviewer_search=nonexistent')->assertOk()->assertJsonPath('clearingAccounts', [])->assertJsonPath('reviewers', []);
        $otherOrg = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Other policy org', 'other-policy-org');
        $otherEntity = app(LegalEntities::class)->primary($otherOrg->id);
        $this->getJson($base.'?entity='.$otherEntity->id)->assertNotFound();
        $this->getJson($base.'/options?entity='.$otherEntity->id)->assertNotFound();
        $options = $this->getJson($base.'/options?entity='.$entity)->assertOk()
            ->assertJsonPath('context.provider', 'paydunya')->assertJsonPath('context.mode', 'sandbox')
            ->assertJsonPath('context.currency', 'XOF')->assertJsonMissing(['merchant' => 'synthetic-merchant-1234'])
            ->assertJsonPath('clearingAccounts.0.id', $clearing->id)->assertJsonPath('receivable.id', $receivable->id)
            ->assertJsonPath('reviewers.0.id', $reviewer->id)->json();
        $this->assertStringNotContainsString('synthetic-private-never-project', json_encode($options, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('synthetic-merchant-1234', json_encode($options, JSON_THROW_ON_ERROR));
        $input = ['entity' => $entity, 'clearing_account_id' => $clearing->id, 'receivable_account_id' => $receivable->id,
            'effective_from' => '2026-06-10', 'effective_to' => null, 'reviewer_id' => $reviewer->id,
            'expected_latest' => null, 'context_fingerprint' => $options['context']['fingerprint']];
        config()->set('integrations-paydunya.sandbox.merchant_id', 'synthetic-changed-5678');
        $this->postJson($base, $input)->assertUnprocessable();
        config()->set('integrations-paydunya.sandbox.merchant_id', 'synthetic-merchant-1234');
        $id = $this->postJson($base, $input + ['provider' => 'forged', 'merchant' => 'not-authority', 'mode' => 'live'])->assertCreated()->json('id');
        $this->assertDatabaseHas('provider_clearing_policy_versions', ['id' => $id, 'merchant' => 'synthetic-merchant-1234', 'provider' => 'paydunya', 'mode' => 'sandbox', 'status' => 'pending']);
        $this->postJson($base, $input)->assertUnprocessable();
        $this->getJson($base.'/'.$id.'/review?entity='.$entity)->assertForbidden();
        $otherReviewer = app(OrganizationProvisioning::class)->addMember($org, User::factory()->create(), 'Other reviewer', 'executive_director', $reviewer);
        $this->actingAs($otherReviewer->user);
        $this->getJson($base.'/'.$id.'/review?entity='.$entity)->assertNotFound();
        $this->postJson($base.'/'.$id.'/decide', ['entity' => $entity, 'binding' => str_repeat('0', 64), 'decision' => 'approved'])->assertNotFound();
        $this->actingAs($reviewer->user);
        $review = $this->getJson($base.'/'.$id.'/review?entity='.$entity)->assertOk()->assertJsonPath('row.id', $id)->json();
        $this->assertStringNotContainsString('synthetic-merchant-1234', json_encode($review, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('synthetic-private-never-project', json_encode($review, JSON_THROW_ON_ERROR));
        $this->postJson($base.'/'.$id.'/decide', ['entity' => $entity, 'binding' => str_repeat('0', 64), 'decision' => 'approved'])->assertUnprocessable();
        $this->postJson($base.'/'.$id.'/decide', ['entity' => $entity, 'binding' => $review['binding'], 'decision' => 'approved'])->assertOk()->assertJsonPath('status', 'approved');
        expect($clearing->refresh()->role)->toBe('provider_clearing');
        $this->actingAs($author->user);
        $this->postJson($base.'/'.$id.'/revoke', ['entity' => $entity])->assertOk()->assertJsonPath('status', 'revoked');
        expect($clearing->refresh()->role)->toBe('provider_clearing');
        config()->set('commerce-checkout.provider', null);
        $this->getJson($base.'/options?entity='.$entity)->assertOk()->assertJsonPath('context', null)->assertJsonPath('clearingAccounts', []);
        $this->postJson($base, $input)->assertUnprocessable();
        $history = $this->getJson($base.'?entity='.$entity)->assertOk()->assertJsonPath('rows.0.status', 'revoked')->assertJsonPath('contextAvailable', false)->json();
        $this->assertStringNotContainsString('synthetic-merchant-1234', json_encode($history, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('binding', json_encode($history, JSON_THROW_ON_ERROR));
        expect(DB::table('journal_entries')->count())->toBe(0)->and(DB::table('payments')->count())->toBe(0)
            ->and(config('integrations-paydunya.enabled'))->toBeFalse();
    }

    /** @return array{Organization,Membership,Membership,LedgerAccount,LedgerAccount,LedgerAccount} */
    private function fixture(): array
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10)->setTime(12, 0));
        $owner = User::factory()->create();
        $directory = app(OrganizationProvisioning::class);
        $org = $directory->bootstrap($owner, 'Synthetic clearing policy', 'synthetic-clearing-policy');
        $reviewer = Membership::query()->where('organization_id', $org->id)->sole();
        $author = $directory->addMember($org, User::factory()->create(), 'Synthetic finance officer', 'finance_officer', $reviewer);
        $seller = app(LegalEntities::class)->primary($org->id);
        $this->assertNotNull($seller);
        app(ApplyChartOfAccounts::class)->handle($org, $seller->id);
        $receivable = LedgerAccount::query()->ofEntity($org->id, $seller->id)->where('role', 'receivable')->sole();
        $cash = LedgerAccount::query()->ofEntity($org->id, $seller->id)->where('role', 'cash')->sole();
        $clearing = app(AddSubAccount::class)->handle($org, $author, $seller->id, $receivable->id, $receivable->code.'99', 'Synthetic provider clearing');

        return [$org, $author, $reviewer, $clearing, $receivable, $cash];
    }

    private function postSynthetic(Organization $org, Membership $actor, int $entityId, int $debit, int $credit, string $amount, string $description): JournalEntry
    {
        return app(PostJournalEntry::class)->handle($org, $actor, ['legal_entity_id' => $entityId, 'transaction_date' => '2026-06-10', 'journal' => 'OD', 'description' => $description, 'currency' => 'XOF', 'lines' => [
            ['ledger_account_id' => $debit, 'debit' => $amount, 'credit' => '0'],
            ['ledger_account_id' => $credit, 'debit' => '0', 'credit' => $amount],
        ]]);
    }
}
