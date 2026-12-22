<?php

namespace Modules\Access\Tests\Feature;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\CreateApprovalRequest;
use Modules\Access\Actions\CreateUnit;
use Modules\Access\Actions\DecideApprovalStep;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\ApprovalRequest;
use Modules\Access\Models\Role;
use Tests\TestCase;

final class ApprovalVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_uninvolved_member_and_unit_manager_never_receive_approval_subjects_reasons_or_ids(): void
    {
        [$owner, $org, $admin] = $this->organization('approval-privacy');
        [, $requester] = $this->member($org, $admin);
        [, $approver] = $this->member($org, $admin);
        [$reader, $unrelated] = $this->member($org, $admin);
        $this->approved($org, $requester, $approver, 'SYNTHETIC PRIVATE APPROVAL SUBJECT', 'SYNTHETIC PRIVATE APPROVAL REASON');
        $url = "/work/{$org->slug}/access";

        $this->assertContains('approvals.request', app(AccessControl::class)->effectivePermissionCodes($unrelated));
        $view = $this->actingAs($reader)->get($url)->assertOk();
        $view->assertInertia(fn (AssertableInertia $page) => $page->has('approvals', 0));
        $view->assertDontSee('SYNTHETIC PRIVATE APPROVAL SUBJECT')->assertDontSee('SYNTHETIC PRIVATE APPROVAL REASON');

        $unit = app(CreateUnit::class)->handle($org, $admin, ['code' => 'OPS', 'name' => 'Synthetic unit']);
        $executive = Role::query()->where('organization_id', $org->id)->where('code', 'executive_director')->firstOrFail();
        app(GrantRoleAssignment::class)->handle($org, $admin, ['member_id' => $unrelated->id, 'role_id' => $executive->id, 'unit_id' => $unit->id]);
        $access = app(AccessControl::class);
        $this->assertContains('access.manage', $access->effectivePermissionCodes($unrelated, $unit->id));
        $this->assertNotContains('access.manage', $access->effectivePermissionCodes($unrelated));
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('approvals', 0))
            ->assertDontSee('SYNTHETIC PRIVATE APPROVAL SUBJECT')->assertDontSee('SYNTHETIC PRIVATE APPROVAL REASON');

        [$auditor, $auditMember] = $this->member($org, $admin, 'finance_officer');
        $this->assertContains('audit.view', $access->effectivePermissionCodes($auditMember));
        $this->actingAs($auditor)->get($url)->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->has('approvals', 0)->has('auditEvents.0'),
        )->assertDontSee('SYNTHETIC PRIVATE APPROVAL REASON');

        $this->actingAs($owner)->get($url)->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->has('approvals', 1)->where('approvals.0.steps.0.reason', 'SYNTHETIC PRIVATE APPROVAL REASON'),
        );
    }

    public function test_requester_and_assigned_participant_get_only_their_own_requests_and_no_foreign_organization(): void
    {
        [$owner, $org, $admin] = $this->organization('approvals-participants');
        [$foreignOwner, $foreignOrg, $foreignAdmin] = $this->organization('approvals-other-tenant');
        [$reader, $requester] = $this->member($org, $admin);
        [$reviewer, $approver] = $this->member($org, $admin);
        [, $unrelatedRequester] = $this->member($org, $admin);
        [, $unrelatedApprover] = $this->member($org, $admin);
        [, $foreignApprover] = $this->member($foreignOrg, $foreignAdmin);
        $visible = $this->approved($org, $requester, $approver, 'SYNTHETIC SHARED SUBJECT', 'SYNTHETIC SHARED REASON');
        $other = $this->approved($org, $unrelatedRequester, $unrelatedApprover, 'SYNTHETIC UNRELATED SUBJECT', 'SYNTHETIC UNRELATED REASON');
        $this->approved($foreignOrg, $foreignAdmin, $foreignApprover, 'SYNTHETIC FOREIGN SUBJECT', 'SYNTHETIC FOREIGN REASON');

        $url = "/work/{$org->slug}/access";
        foreach ([$reader, $reviewer] as $participant) {
            $this->actingAs($participant)->get($url)->assertOk()->assertInertia(
                fn (AssertableInertia $page) => $page->has('approvals', 1)->where('approvals.0.id', $visible->id)
                    ->where('approvals.0.subject', 'SYNTHETIC SHARED SUBJECT')->where('approvals.0.steps.0.reason', 'SYNTHETIC SHARED REASON'),
            )->assertDontSee('SYNTHETIC UNRELATED SUBJECT')->assertDontSee('SYNTHETIC UNRELATED REASON')->assertDontSee('SYNTHETIC FOREIGN SUBJECT');
        }
        $this->actingAs($owner)->get($url)->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->has('approvals', 2)->where('approvals.0.id', $other->id)->where('approvals.1.id', $visible->id),
        )->assertDontSee('SYNTHETIC FOREIGN SUBJECT');
        $this->get("/work/{$foreignOrg->slug}/access")->assertNotFound();
        $this->actingAs($foreignOwner)->get($url)->assertNotFound();
    }

    /** @return array{User, Organization, Membership} */
    private function organization(string $slug): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic approvals', $slug);
        $member = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();

        return [$owner, $org, $member];
    }

    /** @return array{User, Membership} */
    private function member(Organization $org, Membership $admin, string $role = 'member'): array
    {
        $user = User::factory()->create();

        return [$user, app(OrganizationProvisioning::class)->addMember($org, $user, $user->name, $role, $admin)];
    }

    private function approved(Organization $org, Membership $requester, Membership $approver, string $subject, string $reason): ApprovalRequest
    {
        $request = app(CreateApprovalRequest::class)->handle($org, $requester, ['subject' => $subject, 'approver_ids' => [$approver->id]]);

        return app(DecideApprovalStep::class)->handle($org, $approver, $request, $request->steps()->sole(), 'approved', $reason);
    }
}
