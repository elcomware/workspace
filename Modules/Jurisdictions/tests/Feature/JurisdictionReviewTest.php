<?php

namespace Modules\Jurisdictions\Tests\Feature;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Jurisdictions\JurisdictionPacks;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Models\AuditEvent;
use Modules\Access\Services\ControlsEvidence;
use Modules\Jurisdictions\Actions\RecordJurisdictionReview;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Jurisdictions\Models\JurisdictionPack;
use Modules\Jurisdictions\Models\JurisdictionReview;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class JurisdictionReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(now()->setDate(2026, 6, 10)->startOfDay());
    }

    public function test_actual_actor_evidence_is_scoped_and_old_global_flags_never_become_org_evidence(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture('review-organization');
        [$otherOwner, $other, $otherActor] = $this->fixture('review-other');
        $sibling = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Same-country sibling', 'legal_form' => 'SARL', 'country' => $entity->country]);
        $pack = JurisdictionPack::query()->where('code', $entity->packCode)->firstOrFail();
        $pack->forceFill(['status' => 'verified', 'verified_by' => 'UNTRUSTED LEGACY CLAIM', 'verified_at' => now()->subYear()])->save();
        app(AuditTrail::class)->record($other, $otherActor, 'jurisdiction_pack.verified', 'jurisdiction_pack', $pack->id, ['verified_by' => 'UNTRUSTED LEGACY CLAIM']);
        $before = $pack->refresh()->getRawOriginal();
        $base = "/work/{$org->slug}/jurisdictions";
        $url = $base.'/'.$pack->code.'/verify';

        $this->actingAs($owner)->postJson($url, ['verified_by' => 'User-supplied name'])->assertUnprocessable()
            ->assertJsonValidationErrors(['legal_entity_id', 'source_reference', 'effective_from']);
        $this->assertSame('missing', app(ControlsEvidence::class)->forOrganization($other->id, true, true)['jurisdiction']['state']);
        $this->actingAs($otherOwner)->get("/work/{$other->slug}/jurisdictions?pack={$pack->code}")
            ->assertOk()->assertDontSee('UNTRUSTED LEGACY CLAIM')->assertInertia(
                fn (AssertableInertia $page) => $page->where('selected.summary.status', 'unverified_reference')
                    ->where('selected.summary.verified', false)->where('selected.review', null),
            );
        $reference = app(JurisdictionPacks::class)->find($pack->code);
        $this->assertSame(false, $reference?->verified);
        $this->assertSame('unverified_reference', $reference->status);
        $this->actingAs($owner)->post($url, [
            'legal_entity_id' => $entity->id, 'source_reference' => 'Synthetic adviser memo 2026/06',
            'effective_from' => '2026-06-01', 'effective_to' => '2026-06-11',
            'verified_by' => 'IGNORE THIS CLIENT-AUTHORED NAME', 'recorded_by' => $otherActor->id,
        ])->assertRedirect();
        $row = JurisdictionReview::query()->sole();
        $this->assertSame($actor->id, $row->recorded_by);
        $this->assertSame($org->id, $row->organization_id);
        $this->assertSame($entity->id, $row->legal_entity_id);
        $this->assertSame($pack->code, $row->pack_code);
        $this->assertSame($pack->source, $row->reference_source);
        $this->assertMatchesRegularExpression('/^sha256:[0-9a-f]{64}$/D', $row->reference_version);
        $this->assertSame($before, $pack->refresh()->getRawOriginal());
        $audit = AuditEvent::query()->where('action', 'jurisdiction_review.recorded')->sole();
        $this->assertSame($actor->id, $audit->actor_id);
        $this->assertSame($row->id, $audit->record_id);
        $this->assertEquals(['legal_entity_id' => $entity->id, 'pack_code' => $pack->code], $audit->changes);
        $this->assertSame('recorded', app(ControlsEvidence::class)->forOrganization($org->id, true, true)['jurisdiction']['state']);
        $this->assertSame('missing', app(ControlsEvidence::class)->forOrganization($other->id, true, true)['jurisdiction']['state']);

        $this->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('entity.id', $entity->id)->where('canRecordReview', true)
            ->where('selected.review.intervalState', 'current')->where('selected.review.referenceChanged', false)
            ->where('selected.review.sourceReference', 'Synthetic adviser memo 2026/06')
            ->missing('selected.review.recorded_by')->where('selected.summary.verified', false));
        $this->get($base.'?entity='.$sibling->id)->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->where('entity.id', $sibling->id)->where('selected.review', null),
        );
        $this->travel(2)->days();
        DB::table('jurisdiction_filing_obligations')->where('pack_code', $pack->code)->update(['source' => 'Synthetic updated app source']);
        $this->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selected.review.intervalState', 'expired')->where('selected.review.referenceChanged', true));
        $this->assertSame($row->reference_version, $row->refresh()->reference_version);
    }

    public function test_foreign_or_wrong_country_framework_and_unbounded_input_are_not_recorded(): void
    {
        [$owner, $org, $actor, $entity] = $this->fixture('review-input');
        [, , , $foreign] = $this->fixture('review-input-other');
        $different = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Benin entity', 'legal_form' => 'SARL', 'country' => 'BJ']);
        $officer = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $officer, 'Finance Officer', 'finance_officer', $actor);
        $base = "/work/{$org->slug}/jurisdictions";
        $url = $base.'/'.$entity->packCode.'/verify';
        $request = ['legal_entity_id' => $entity->id, 'source_reference' => 'https://example.org/review-notice', 'effective_from' => '2026-06-11', 'effective_to' => '2026-06-11'];

        $this->actingAs($officer)->postJson($url, $request)->assertForbidden();
        $this->actingAs($owner)->get($base.'?entity='.$foreign->id)->assertNotFound();
        $this->postJson($url, array_replace($request, ['legal_entity_id' => $foreign->id]))->assertNotFound();
        $this->postJson($url, array_replace($request, ['legal_entity_id' => $different->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('legal_entity_id');
        $this->postJson($base.'/SYSCOHADA-2017/verify', $request)->assertNotFound();
        foreach (['https://example.org/memo?secret=synthetic', 'https://example.org/memo#secret', 'https://user:secret@example.org/memo', str_repeat('a', 321), 'http://example.org/memo'] as $unsafe) {
            $this->postJson($url, array_replace($request, ['source_reference' => $unsafe]))->assertUnprocessable()->assertJsonValidationErrors('source_reference');
        }
        $this->postJson($url, array_replace($request, ['effective_to' => '2026-06-09']))->assertUnprocessable()->assertJsonValidationErrors('effective_to');
        $this->postJson($url, array_replace($request, ['effective_from' => '2026-02-29']))->assertUnprocessable()->assertJsonValidationErrors('effective_from');
        $this->assertSame(0, JurisdictionReview::count());

        $this->post($url, $request)->assertRedirect();
        $this->get($base)->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->where('selected.review.intervalState', 'future'),
        );
        $this->travel(1)->day();
        $this->get($base)->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->where('selected.review.intervalState', 'current'),
        );
        $this->travel(1)->day();
        $this->get($base)->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->where('selected.review.intervalState', 'expired'),
        );
        $this->post($url, array_replace($request, ['source_reference' => 'Synthetic later evidence', 'effective_from' => '2026-06-12', 'effective_to' => null]))->assertRedirect();
        $this->assertSame(2, JurisdictionReview::count());
        $this->assertSame('https://example.org/review-notice', JurisdictionReview::query()->oldest('id')->firstOrFail()->source_reference);
    }

    public function test_stale_membership_cannot_record_after_access_grant_or_verification_is_removed(): void
    {
        $action = app(RecordJurisdictionReview::class);
        foreach (['role', 'membership', 'user'] as $case) {
            [$owner, $org, $actor, $entity] = $this->fixture('review-stale-'.$case);
            match ($case) {
                'role' => DB::table('role_assignments')->where('organization_id', $org->id)->where('member_id', $actor->id)->delete(),
                'membership' => Membership::query()->whereKey($actor->id)->update(['status' => 'suspended']),
                'user' => User::query()->whereKey($owner->id)->update(['email_verified_at' => null]),
            };

            try {
                $action->handle($org, $actor, $entity->packCode, [
                    'legal_entity_id' => $entity->id, 'source_reference' => 'Synthetic changed access',
                    'effective_from' => '2026-06-01', 'effective_to' => null,
                ]);
                $this->fail('The stale actor must not be able to record after losing access.');
            } catch (HttpException $error) {
                $this->assertSame(403, $error->getStatusCode(), $case);
            }
        }

        $this->assertSame(0, JurisdictionReview::count());
        $this->assertSame(0, AuditEvent::query()->where('action', 'jurisdiction_review.recorded')->count());
    }

    /** @return array{User, Organization, Membership, LegalEntitySummary} */
    private function fixture(string $slug): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic reviewer', $slug);
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertInstanceOf(LegalEntitySummary::class, $entity);

        return [$owner, $org, $actor, $entity];
    }
}
