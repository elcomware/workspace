<?php

namespace Tests\Feature\Workspace\Access;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Mockery\MockInterface;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Actions\ManageGovernanceReview;
use Modules\Access\Models\LegalEntity;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class GovernanceReviewCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_rechecks_current_permission_after_the_legal_entity_lock(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $user = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($user, 'Review QA', 'review-authority-qa', 'XOF');
        $actor = $org->memberships()->firstOrFail();
        $entity = app(LegalEntities::class)->primary($org->id);
        self::assertNotNull($entity);
        $directory = $this->mock(LegalEntities::class, function (MockInterface $mock) use ($org, $actor, $entity): void {
            $mock->shouldReceive('lock')->once()->with($org->id, $entity->id)->andReturnUsing(function () use ($actor, $entity) {
                // Model authority being lost during the lock wait. An external PostgreSQL race verifies real visibility.
                Membership::query()->whereKey($actor->id)->update(['status' => 'suspended']);

                return $entity;
            });
        });

        try {
            (new ManageGovernanceReview($directory, app(AccessControl::class), app(AuditTrail::class)))
                ->create($org, $actor, $entity->id, 'Review after revocation', today()->toDateString(), today()->toDateString(), null);
            self::fail('A stale manager committed a review after losing approval authority.');
        } catch (HttpExceptionInterface $e) {
            self::assertSame(403, $e->getStatusCode());
        }
        $this->assertDatabaseCount('governance_review_items', 0);
        $this->assertDatabaseCount('governance_review_revisions', 0);
        $this->assertDatabaseMissing('audit_events', ['organization_id' => $org->id, 'action' => 'governance.review.created']);
    }

    public function test_withdraws_only_the_exact_pending_revision_and_accepts_reviewed_replacement_on_same_date(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(Carbon::parse('2026-07-01 12:00'));
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Review QA', 'withdraw-review-qa', 'XOF');
        $actor = $org->memberships()->firstOrFail();
        $entity = LegalEntity::query()->where('organization_id', $org->id)->firstOrFail();
        $sibling = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Separate entity', 'legal_form' => 'SARL', 'country' => 'TG']);
        $url = '/work/'.$org->slug.'/access/review-calendar';
        $this->actingAs($owner)->post($url.'/items', ['entity' => $entity->id, 'title' => 'Internal review', 'effective_on' => '2026-07-05', 'due_on' => '2026-07-05'])->assertSessionHasNoErrors();
        $item = (int) DB::table('governance_review_items')->where('organization_id', $org->id)->value('id');
        $revision = DB::table('governance_review_revisions')->where('item_id', $item)->first();
        self::assertNotNull($revision);
        $withdraw = "$url/items/$item/withdraw";
        $this->post($withdraw, ['entity' => $sibling->id, 'revision_id' => $revision->id])->assertNotFound();
        $this->post($withdraw, ['entity' => $entity->id, 'revision_id' => $revision->id + 1])->assertSessionHasErrors('revision_id');
        $this->post($withdraw, ['entity' => $entity->id, 'revision_id' => $revision->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($withdraw, ['entity' => $entity->id, 'revision_id' => $revision->id])->assertSessionHasErrors('revision_id');
        $this->get("$url?entity={$entity->id}&item=$item")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('items.data.0.status', 'withdrawn')->where('items.data.0.baseWithdrawn', true)
            ->where('history.0.withdrawn', true)->where('history.0.dueOn', '2026-07-05'));
        $replacement = ['entity' => $entity->id, 'base_revision_id' => $revision->id, 'effective_on' => '2026-07-05', 'due_on' => '2026-07-09'];
        $this->post("$url/items/$item/revisions", $replacement)->assertSessionHasErrors('base_revision_id');
        $this->post("$url/items/$item/revisions", $replacement + ['base_withdrawn' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->get("$url?entity={$entity->id}&item=$item")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('items.data.0.status', 'scheduled')->where('items.data.0.dueOn', '2026-07-09')
            ->where('history.0.version', 2)->where('history.0.withdrawn', false)->where('history.1.withdrawn', true));
        $replacementId = (int) DB::table('governance_review_revisions')->where('item_id', $item)->where('version', 2)->value('id');
        $this->travelTo(Carbon::parse('2026-07-05 12:00'));
        $this->post($withdraw, ['entity' => $entity->id, 'revision_id' => $replacementId])->assertSessionHasErrors('revision_id');
        $this->post("$url/items/$item/complete", ['entity' => $entity->id, 'revision_id' => $revision->id])->assertSessionHasErrors('revision_id');
        $this->post("$url/items/$item/complete", ['entity' => $entity->id, 'revision_id' => $replacementId])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('governance_review_revisions', ['id' => $revision->id, 'version' => 1, 'due_on' => '2026-07-05']);
        $this->assertDatabaseHas('governance_review_withdrawals', ['revision_id' => $revision->id, 'withdrawn_by' => $actor->id]);
        $this->assertDatabaseCount('governance_review_withdrawals', 1);
    }

    public function test_review_calendar_preserves_effective_history_and_completion_with_a_future_revision(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(Carbon::parse('2026-07-01 12:00'));
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Review QA', 'review-calendar-qa', 'XOF');
        $actor = $org->memberships()->firstOrFail();
        $entity = LegalEntity::query()->where('organization_id', $org->id)->firstOrFail();
        $sibling = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'Separate scope', 'legal_form' => 'SARL', 'country' => 'TG', 'fiscal_year_start_month' => 10]);
        $url = '/work/'.$org->slug.'/access/review-calendar';
        $this->actingAs($owner);
        $this->post($url.'/items', ['entity' => $entity->id, 'title' => 'Internal review', 'effective_on' => '2026-07-01', 'due_on' => '2026-06-30'])->assertSessionHasErrors('due_on');
        $this->post($url.'/items', ['entity' => $entity->id, 'title' => 'Internal review', 'effective_on' => '2026-07-01', 'due_on' => '2026-07-03', 'source_reference' => 'Internal policy A'])->assertRedirect()->assertSessionHasNoErrors();
        $item = DB::table('governance_review_items')->where('organization_id', $org->id)->first();
        $initial = DB::table('governance_review_revisions')->where('item_id', $item->id)->first();
        $this->get($url.'?entity='.$entity->id)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('items.data.0.status', 'upcoming')->where('items.data.0.dueOn', '2026-07-03'));
        $this->get($url.'?entity='.$entity->id.'&search=INTERNAL')->assertInertia(fn (AssertableInertia $p) => $p->has('items.data', 1)->where('search', 'INTERNAL'));
        $this->get($url.'?entity='.$entity->id.'&search=%25')->assertInertia(fn (AssertableInertia $p) => $p->has('items.data', 0));
        $this->get($url.'?entity='.$sibling->id.'&item='.$item->id)->assertNotFound();
        $this->post($url.'/items/'.$item->id.'/revisions', ['entity' => $sibling->id, 'base_revision_id' => $initial->id, 'effective_on' => '2026-07-05', 'due_on' => '2026-07-10'])->assertNotFound();
        $this->post($url.'/items/'.$item->id.'/revisions', ['entity' => $entity->id, 'base_revision_id' => $initial->id, 'effective_on' => '2026-07-05', 'due_on' => '2026-07-10'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('governance_review_revisions', ['id' => $initial->id, 'due_on' => '2026-07-03', 'source_reference' => 'Internal policy A']);
        $this->post($url.'/items/'.$item->id.'/revisions', ['entity' => $entity->id, 'base_revision_id' => $initial->id, 'effective_on' => '2026-07-06', 'due_on' => '2026-07-11'])->assertSessionHasErrors('base_revision_id');
        $this->travelTo(Carbon::parse('2026-07-04 12:00'));
        $this->get($url.'?entity='.$entity->id)->assertInertia(fn (AssertableInertia $p) => $p->where('items.data.0.status', 'late')->where('items.data.0.dueOn', '2026-07-03'));
        $this->post($url.'/items/'.$item->id.'/complete', ['entity' => $entity->id, 'revision_id' => $initial->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('governance_review_completions', ['item_id' => $item->id, 'revision_id' => $initial->id, 'completed_by' => $actor->id]);
        $this->travelTo(Carbon::parse('2026-07-06 12:00'));
        $this->get($url.'?entity='.$entity->id.'&item='.$item->id)->assertInertia(fn (AssertableInertia $p) => $p->where('items.data.0.status', 'completed')->where('items.data.0.dueOn', '2026-07-03')->has('history', 2));
        $this->post($url.'/items/'.$item->id.'/complete', ['entity' => $entity->id, 'revision_id' => $initial->id])->assertSessionHasErrors('revision_id');
        $user = User::factory()->create();
        Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
        $this->actingAs($user)->get($url.'?entity='.$entity->id)->assertForbidden();
        $this->assertDatabaseCount('governance_review_revisions', 2);
        $this->assertDatabaseCount('governance_review_completions', 1);
    }
}
