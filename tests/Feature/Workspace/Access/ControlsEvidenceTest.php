<?php

namespace Tests\Feature\Workspace\Access;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateApprovalRequest;
use Modules\Access\Actions\CreateUnit;
use Modules\Access\Actions\DecideApprovalStep;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Access\Services\ControlsEvidence;
use Modules\Finance\Actions\ClosePeriod;
use Modules\Finance\Actions\ReopenPeriod;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

class ControlsEvidenceTest extends TestCase
{
    use RefreshDatabase;

    private function member(Organization $org, User $user): Membership
    {
        return Membership::query()->where('organization_id', $org->id)->where('user_id', $user->id)->firstOrFail();
    }

    public function test_only_verified_active_members_with_an_organisation_wide_access_grant_can_view(): void
    {
        $owner = User::factory()->create();
        $staff = User::factory()->create();
        $otherOwner = User::factory()->create();
        $unverified = User::factory()->unverified()->create();
        $bootstrap = app(BootstrapOrganization::class);
        $org = $bootstrap->handle($owner, 'Evidence Alpha', 'evidence-alpha');
        $other = $bootstrap->handle($otherOwner, 'Evidence Beta', 'evidence-beta');
        $unverifiedOrg = $bootstrap->handle($unverified, 'Evidence Gamma', 'evidence-gamma');
        $actor = $this->member($org, $owner);
        $scoped = Membership::create(['organization_id' => $org->id, 'user_id' => $staff->id, 'status' => 'active']);
        $unit = app(CreateUnit::class)->handle($org, $actor, ['code' => 'QA', 'name' => 'QA']);
        $role = Role::query()->where('organization_id', $org->id)->where('code', 'executive_director')->firstOrFail();
        app(GrantRoleAssignment::class)->handle($org, $actor, [
            'member_id' => $scoped->id, 'role_id' => $role->id, 'unit_id' => $unit->id,
        ]);

        $url = "/work/{$org->slug}/access/controls";
        $this->get($url)->assertRedirect('/login');
        $this->actingAs($unverified)->get("/work/{$unverifiedOrg->slug}/access/controls")->assertRedirectToRoute('verification.notice');
        $this->actingAs($staff)->get($url)->assertForbidden();
        $this->actingAs($staff)->get("/work/{$org->slug}/access")->assertInertia(
            fn (AssertableInertia $page) => $page->where('workspace.navigation.canManageControls', false)->etc(),
        );
        $this->actingAs($owner)->get("/work/{$other->slug}/access/controls")->assertNotFound();
        $this->actingAs($owner)->get($url)->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->component('access/controls')
                ->where('workspace.navigation.canManageControls', true)
                ->where('evidence.period', ['state' => 'missing', 'event' => null, 'occurredAt' => null])
                ->where('evidence.jurisdiction.state', 'missing')
                ->where('evidence.approval.state', 'missing')
                ->where('sourceLinks.period', "/work/{$org->slug}/finance?section=periods")
                ->where('sourceLinks.jurisdiction', "/work/{$org->slug}/jurisdictions"),
        );
        $this->actingAs($owner)->post($url)->assertMethodNotAllowed();
    }

    public function test_it_reports_real_tenant_evidence_without_private_data(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $reviewer = User::factory()->create();
        $bootstrap = app(BootstrapOrganization::class);
        $org = $bootstrap->handle($owner, 'History Alpha', 'history-alpha');
        $other = $bootstrap->handle($otherOwner, 'History Beta', 'history-beta');
        $actor = $this->member($org, $owner);
        $peer = Membership::create(['organization_id' => $org->id, 'user_id' => $reviewer->id, 'status' => 'active']);
        $period = FiscalPeriod::create([
            'organization_id' => $org->id, 'starts' => '2025-01-01', 'ends' => '2025-12-31', 'status' => 'open',
        ]);
        $audit = app(AuditTrail::class);
        $this->freezeSecond();
        app(ClosePeriod::class)->handle($org, $actor, $period);
        app(ReopenPeriod::class)->handle($org, $actor, $period, 'SYNTHETIC PRIVATE REOPEN REASON');
        $originalAt = now()->toIso8601String();

        // Overshadowing in the same instant must use audit order, never the old close.
        $audit->record($org, $actor, 'finance.period.closed', 'unrelated', $period->id, ['note' => 'UNRELATED PRIVATE MARKER']);
        $audit->record($other, $this->member($other, $otherOwner), 'finance.period.closed', 'fiscal_period', $period->id, ['note' => 'OTHER TENANT MARKER']);

        $this->seed(JurisdictionPackSeeder::class);
        $entity = app(LegalEntities::class)->primary($org->id);
        $this->assertNotNull($entity);
        $this->actingAs($owner)->post("/work/{$org->slug}/jurisdictions/{$entity->packCode}/verify", [
            'legal_entity_id' => $entity->id,
            'source_reference' => 'SYNTHETIC PRIVATE SOURCE CITATION',
            'effective_from' => now()->toDateString(),
        ])->assertRedirect();

        $request = app(CreateApprovalRequest::class)->handle($org, $actor, [
            'subject' => 'SYNTHETIC PRIVATE APPROVAL SUBJECT', 'approver_ids' => [$peer->id],
        ]);
        $step = $request->steps()->sole();
        app(DecideApprovalStep::class)->handle($org, $peer, $request, $step, 'approved', 'SYNTHETIC PRIVATE APPROVAL REASON');
        $this->travel(1)->minute();
        // Even a later event for the same step is not evidence if the actor was not the assigned peer.
        $audit->record($org, $actor, 'approval.step_decided', 'approval_step', $step->id, ['note' => 'WRONG ACTOR MARKER']);
        // Match IDs and actor dimensions only inside the tenant.
        $audit->record($other, $this->member($other, $otherOwner), 'approval.step_decided', 'approval_step', $step->id, ['note' => 'OTHER APPROVAL MARKER']);

        $response = $this->actingAs($owner)->get("/work/{$org->slug}/access/controls")->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->where('evidence.period', ['state' => 'recorded', 'event' => 'reopened', 'occurredAt' => $originalAt])
            ->where('evidence.jurisdiction', ['state' => 'recorded', 'event' => 'reviewed', 'occurredAt' => $originalAt])
            ->where('evidence.approval', ['state' => 'recorded', 'event' => 'approved', 'occurredAt' => $originalAt]));
        foreach (['SYNTHETIC PRIVATE', 'OTHER TENANT MARKER', 'UNRELATED PRIVATE MARKER', 'WRONG ACTOR MARKER'] as $secret) {
            $response->assertDontSee($secret);
        }
        $this->actingAs($otherOwner)->get("/work/{$other->slug}/access/controls")->assertInertia(
            fn (AssertableInertia $page) => $page->where('evidence.jurisdiction.state', 'missing')->where('evidence.approval.state', 'missing')->etc(),
        );
        $this->travelBack();
    }

    public function test_an_audit_event_without_the_decided_step_is_not_evidence(): void
    {
        $owner = User::factory()->create();
        $peer = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Evidence Stale', 'evidence-stale');
        $actor = $this->member($org, $owner);
        $reviewer = Membership::create(['organization_id' => $org->id, 'user_id' => $peer->id, 'status' => 'active']);
        $request = app(CreateApprovalRequest::class)->handle($org, $actor, ['subject' => 'Synthetic approval', 'approver_ids' => [$reviewer->id]]);
        $step = $request->steps()->sole();
        app(AuditTrail::class)->record($org, $reviewer, 'approval.step_decided', 'approval_step', $step->id, ['decision' => 'approved']);

        $evidence = app(ControlsEvidence::class)->forOrganization($org->id, false, false);
        $this->assertSame(['state' => 'unavailable', 'event' => null, 'occurredAt' => null], $evidence['period']);
        $this->assertSame(['state' => 'unavailable', 'event' => null, 'occurredAt' => null], $evidence['jurisdiction']);
        $this->assertSame(['state' => 'missing', 'event' => null, 'occurredAt' => null], $evidence['approval']);
    }
}
