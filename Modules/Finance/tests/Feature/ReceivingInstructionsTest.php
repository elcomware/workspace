<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Finance\ReceivingInstructions;
use App\Contracts\Finance\ReceivingMethod;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\ReceivingInstructionVersions;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

final class ReceivingInstructionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_exact_independently_approved_effective_destination_is_available_and_remains_masked(): void
    {
        [$org, $actor, $reviewer, $bank] = $this->fixture();
        $service = app(ReceivingInstructionVersions::class);
        $reader = app(ReceivingInstructions::class);
        $input = $this->input($reviewer, $bank);
        $pending = $service->submit($org, $actor, $bank->legal_entity_id, $input);
        $raw = DB::table('receiving_instruction_versions')->where('id', $pending->id)->value('destination');
        $this->assertNotSame($input['destination'], $raw);
        $this->assertStringNotContainsString($input['destination'], json_encode($pending, JSON_THROW_ON_ERROR));
        $this->assertNull($reader->find($org->id, $bank->legal_entity_id, 'XOF', 'TG', ReceivingMethod::Bank, '2026-02-02'));
        $review = $service->review($org, $reviewer, $bank->legal_entity_id, $pending->id);
        $this->assertSame($input['destination'], $review['destination']);
        $this->assertSame($input['payee'], $review['payee']);
        $service->decide($org, $reviewer, $bank->legal_entity_id, $pending->id, $review['binding'], 'approved');
        $active = app(ReceivingInstructions::class)->find($org->id, $bank->legal_entity_id, 'XOF', 'TG', ReceivingMethod::Bank, '2026-02-02');
        $this->assertNotNull($active);
        $this->assertSame($pending->id, $active->id);
        $this->assertSame($bank->id, $active->bankAccountId);
        $this->assertStringEndsWith('0101', $active->maskedDestination);
        $this->assertStringNotContainsString($input['destination'], json_encode($active, JSON_THROW_ON_ERROR));
        $this->assertNull($reader->find($org->id, $bank->legal_entity_id, 'XOF', 'TG', ReceivingMethod::Bank, '2026-01-31'));
        $this->assertNull($reader->find($org->id, $bank->legal_entity_id, 'XOF', 'TG', ReceivingMethod::Bank, '2026-03-01'));
        $this->assertNull($reader->find($org->id, $bank->legal_entity_id, 'EUR', 'TG', ReceivingMethod::Bank, '2026-02-02'));
        $this->assertNull($reader->find($org->id, $bank->legal_entity_id, 'XOF', 'BJ', ReceivingMethod::Bank, '2026-02-02'));
        $this->assertNull($reader->find($org->id, $bank->legal_entity_id, 'XOF', 'TG', ReceivingMethod::MobileMoney, '2026-02-02'));
        $service->revoke($org, $actor, $bank->legal_entity_id, $pending->id);
        $this->assertNull($reader->find($org->id, $bank->legal_entity_id, 'XOF', 'TG', ReceivingMethod::Bank, '2026-02-02'));
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, DB::table('journal_entries')->count());
    }

    public function test_conflicting_versions_invalid_mapping_and_self_review_cannot_enable_payment_instructions(): void
    {
        [$org, $actor, $reviewer, $bank] = $this->fixture();
        $service = app(ReceivingInstructionVersions::class);
        $data = $this->input($reviewer, $bank);
        $this->refused(fn () => $service->submit($org, $actor, $bank->legal_entity_id, array_replace($data, ['reviewer_id' => $actor->id])));
        $this->refused(fn () => $service->submit($org, $actor, $bank->legal_entity_id, array_replace($data, ['destination' => 'SYNTHETIC'.str_repeat('0', 8).'9999'])));
        $pending = $service->submit($org, $actor, $bank->legal_entity_id, $data);
        $this->refused(fn () => $service->submit($org, $actor, $bank->legal_entity_id, $data));
        $this->refused(fn () => $service->decide($org, $reviewer, $bank->legal_entity_id, $pending->id, str_repeat('0', 64), 'approved'));
        $review = $service->review($org, $reviewer, $bank->legal_entity_id, $pending->id);
        $service->decide($org, $reviewer, $bank->legal_entity_id, $pending->id, $review['binding'], 'approved');
        $this->refused(fn () => $service->submit($org, $actor, $bank->legal_entity_id, array_replace($data, ['expected_latest' => $pending->id])));
        $bank->update(['currency' => 'EUR']);
        $this->assertNull(app(ReceivingInstructions::class)->find($org->id, $bank->legal_entity_id, 'XOF', 'TG', ReceivingMethod::Bank, '2026-02-02'));
    }

    public function test_http_config_never_flashes_destination_and_only_named_reviewer_can_read_it(): void
    {
        [$org, $actor, $reviewer, $bank] = $this->fixture();
        $author = User::query()->findOrFail($actor->user_id);
        $reviewUser = User::query()->findOrFail($reviewer->user_id);
        $base = '/work/'.$org->slug.'/finance/receiving-instructions';
        $data = [...$this->input($reviewer, $bank), 'entity' => $bank->legal_entity_id];
        $this->actingAs($author)->post($base, array_replace($data, ['destination' => 'INVALID'.str_repeat('0', 8)]))->assertStatus(422)->assertSessionMissing('_old_input.destination');
        $created = $this->actingAs($author)->postJson($base, $data)->assertCreated();
        $id = $created->json('id');
        $this->assertIsInt($id);
        $list = $this->actingAs($author)->getJson($base.'?entity='.$bank->legal_entity_id)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $content = $list->getContent();
        $this->assertIsString($content);
        $this->assertStringNotContainsString($data['destination'], $content);
        $this->actingAs($author)->getJson($base.'/'.$id.'/review?entity='.$bank->legal_entity_id)->assertForbidden();
        $worker = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $worker, 'Synthetic staff', 'member', $reviewer);
        $this->actingAs($worker)->getJson($base.'?entity='.$bank->legal_entity_id)->assertForbidden();
        $this->actingAs($worker)->getJson($base.'/'.$id.'/review?entity='.$bank->legal_entity_id)->assertForbidden();
        $foreign = User::factory()->create();
        app(OrganizationProvisioning::class)->bootstrap($foreign, 'Other synthetic tenant', 'foreign-receiving');
        $this->actingAs($foreign)->getJson($base.'?entity='.$bank->legal_entity_id)->assertNotFound();
        $review = $this->actingAs($reviewUser)->getJson($base.'/'.$id.'/review?entity='.$bank->legal_entity_id)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $review->assertJsonPath('destination', $data['destination']);
        $this->actingAs($reviewUser)->postJson($base.'/'.$id.'/decision', ['entity' => $bank->legal_entity_id, 'binding' => $review->json('binding'), 'decision' => 'approved'])->assertOk();
        $this->actingAs($reviewUser)->getJson($base.'/'.$id.'/review?entity='.$bank->legal_entity_id)->assertNotFound();
        $this->assertStringNotContainsString($data['destination'], json_encode(DB::table('audit_events')->get(), JSON_THROW_ON_ERROR));
    }

    public function test_mobile_money_version_is_independently_reviewed_and_never_crosses_seller_scope(): void
    {
        [$org, $actor, $reviewer, $bank] = $this->fixture();
        $service = app(ReceivingInstructionVersions::class);
        $reader = app(ReceivingInstructions::class);
        $data = array_replace($this->input($reviewer, $bank), [
            'method' => 'mobile_money',
            'destination' => '+999'.str_repeat('0', 6).'0101',
            'institution' => 'Synthetic wallet',
        ]);
        $this->refused(fn () => $service->submit($org, $actor, $bank->legal_entity_id, array_replace($data, ['routing' => 'INVALID'])));
        $pending = $service->submit($org, $actor, $bank->legal_entity_id, $data);
        $review = $service->review($org, $reviewer, $bank->legal_entity_id, $pending->id);
        $service->decide($org, $reviewer, $bank->legal_entity_id, $pending->id, $review['binding'], 'approved');
        $found = $reader->find($org->id, $bank->legal_entity_id, 'XOF', 'TG', ReceivingMethod::MobileMoney, '2026-02-02');
        $this->assertNotNull($found);
        $this->assertSame($pending->id, $found->id);
        $this->assertStringNotContainsString($data['destination'], json_encode($found, JSON_THROW_ON_ERROR));
        $this->assertNull($reader->find($org->id, $bank->legal_entity_id, 'XOF', 'TG', ReceivingMethod::Bank, '2026-02-02'));
        $foreign = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Other tenant', 'unrelated-receiving');
        $other = app(LegalEntities::class)->primary($foreign->id);
        $this->assertNotNull($other);
        $this->assertNull($reader->find($foreign->id, $bank->legal_entity_id, 'XOF', 'TG', ReceivingMethod::MobileMoney, '2026-02-02'));
        $this->assertNull($reader->find($org->id, $other->id, 'XOF', 'TG', ReceivingMethod::MobileMoney, '2026-02-02'));
    }

    private function refused(Closure $action): void
    {
        try {
            $action();
            $this->fail('Expected configuration validation refusal');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    /** @return array{Organization, Membership, Membership, BankAccount} */
    private function fixture(): array
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 2, 1)->startOfDay());
        $directory = app(OrganizationProvisioning::class);
        $owner = User::factory()->create();
        $organization = $directory->bootstrap($owner, 'Synthetic receiving instructions', 'synthetic-receiving');
        $author = User::factory()->create();
        $ownerMember = Membership::query()->where('organization_id', $organization->id)->where('user_id', $owner->id)->sole();
        $actor = $directory->addMember($organization, $author, 'Synthetic Finance officer', 'finance_officer', $ownerMember);
        $reviewer = $ownerMember;
        $entity = app(LegalEntities::class)->primary($organization->id);
        $this->assertNotNull($entity);
        app(ApplyChartOfAccounts::class)->handle($organization, $entity->id);
        $ledger = LedgerAccount::query()->ofEntity($organization->id, $entity->id)->where('role', 'cash')->sole();
        $bank = BankAccount::create(['organization_id' => $organization->id, 'legal_entity_id' => $entity->id, 'ledger_account_id' => $ledger->id, 'name' => 'Synthetic bank', 'currency' => $entity->currency, 'masked_number' => '•• 0101']);

        return [$organization, $actor, $reviewer, $bank];
    }

    /** @return array<string,mixed> */
    private function input(Membership $reviewer, BankAccount $bank): array
    {
        return ['bank_id' => $bank->id, 'method' => 'bank', 'region' => 'TG', 'payee' => 'Synthetic recipient', 'institution' => 'Synthetic bank', 'destination' => 'SYNTHETIC'.str_repeat('0', 8).'0101', 'routing' => null, 'effective_from' => '2026-02-01', 'effective_to' => '2026-02-28', 'reviewer_id' => $reviewer->id, 'expected_latest' => null];
    }
}
