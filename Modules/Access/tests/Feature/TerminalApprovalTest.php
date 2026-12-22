<?php

namespace Modules\Access\Tests\Feature;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\CreateApprovalRequest;
use Modules\Access\Actions\DecideApprovalStep;
use Modules\Access\Models\ApprovalRequest;
use Modules\Access\Models\AuditEvent;
use Modules\Access\Services\ControlsEvidence;
use Tests\TestCase;

final class TerminalApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejected_request_cannot_accept_stale_pending_step_or_show_its_buttons(): void
    {
        [$org, $requester, $actors] = $this->fixture('terminal-rejection', 3);
        $request = $this->request($org, $requester, $actors);
        [$approved, $rejected, $pending] = $request->steps;
        $staleRequest = ApprovalRequest::query()->findOrFail($request->id);
        $action = app(DecideApprovalStep::class);

        $this->freezeSecond();
        // The prior affirmative decision remains genuine; another approver then terminates the request.
        $action->handle($org, $actors[0], $request, $approved, 'approved');
        $prior = app(ControlsEvidence::class)->forOrganization($org->id, true, true)['approval'];
        $this->assertSame('recorded', $prior['state']);
        $this->travel(1)->minute();
        $action->handle($org, $actors[1], $request, $rejected, 'rejected');

        try {
            $action->handle($org, $actors[2], $staleRequest, $pending, 'approved');
            $this->fail('A stale pending action must not add evidence to a rejected request.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('decision', $error->errors());
        }
        $this->assertSame('rejected', $request->refresh()->status);
        $this->assertSame('approved', $approved->refresh()->decision);
        $this->assertSame('pending', $pending->refresh()->decision);
        $this->assertNull($pending->decided_at);
        $this->assertSame(2, AuditEvent::query()->where('organization_id', $org->id)->where('action', 'approval.step_decided')->count());
        $this->assertSame($prior, app(ControlsEvidence::class)->forOrganization($org->id, true, true)['approval']);

        $base = "/work/{$org->slug}/access";
        $this->actingAs(User::query()->findOrFail($actors[2]->user_id))->get($base)->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->where('approvals.0.status', 'rejected')
                ->where('approvals.0.steps.2.decision', 'pending')->where('approvals.0.steps.2.can_decide', false),
        );
        $this->postJson($base."/approvals/{$request->id}/steps/{$pending->id}/decide", ['decision' => 'approved'])
            ->assertUnprocessable()->assertJsonValidationErrors('decision');
    }

    public function test_parallel_approvers_are_not_forced_into_sequence_and_unauthorized_steps_do_not_mutate(): void
    {
        [$org, $requester, $actors] = $this->fixture('parallel-approvals', 2);
        [$foreignOrg, $foreignRequester, $foreignActors] = $this->fixture('foreign-approvals', 1);
        $request = $this->request($org, $requester, $actors);
        [$first, $second] = $request->steps;
        $foreignRequest = $this->request($foreignOrg, $foreignRequester, $foreignActors);
        $base = "/work/{$org->slug}/access";
        $url = fn (ApprovalRequest $approval, int $step): string => $base."/approvals/{$approval->id}/steps/{$step}/decide";

        $this->actingAs(User::query()->findOrFail($foreignActors[0]->user_id))->postJson($url($request, $first->id), ['decision' => 'approved'])->assertNotFound();
        $this->actingAs(User::query()->findOrFail($actors[1]->user_id))->postJson($url($foreignRequest, $first->id), ['decision' => 'approved'])->assertNotFound();
        $this->postJson($url($request, $first->id), ['decision' => 'approved'])->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->assertSame(0, AuditEvent::query()->where('action', 'approval.step_decided')->count());

        $action = app(DecideApprovalStep::class);
        $partial = $action->handle($org, $actors[1], $request, $second, 'approved');
        $this->assertSame('pending', $partial->status);
        $this->assertSame('pending', $first->refresh()->decision);
        $complete = $action->handle($org, $actors[0], $request, $first, 'approved');
        $this->assertSame('approved', $complete->status);
        $this->assertSame('pending', $foreignRequest->refresh()->status);
        $this->assertSame(2, AuditEvent::query()->where('action', 'approval.step_decided')->count());
    }

    public function test_stale_assigned_approver_cannot_decide_after_suspension_or_loss_of_verification(): void
    {
        $action = app(DecideApprovalStep::class);
        foreach (['suspended', 'unverified'] as $status) {
            [$org, $requester, $actors] = $this->fixture('approval-'.$status, 1);
            $actor = $actors[0];
            $request = $this->request($org, $requester, $actors);
            $step = $request->steps()->sole();
            if ($status === 'suspended') {
                Membership::query()->whereKey($actor->id)->update(['status' => 'suspended']);
            } else {
                User::query()->whereKey($actor->user_id)->update(['email_verified_at' => null]);
            }

            try {
                $action->handle($org, $actor, $request, $step, 'approved');
                $this->fail('A stale actor who lost access must not decide an approval.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('decision', $error->errors(), $status);
            }
            $this->assertSame('pending', $step->refresh()->decision);
            $this->assertSame('pending', $request->refresh()->status);
        }
        $this->assertSame(0, AuditEvent::query()->where('action', 'approval.step_decided')->count());
    }

    /** @return array{Organization, Membership, list<Membership>} */
    private function fixture(string $slug, int $approvers): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic approvals', $slug);
        $requester = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $actors = [];
        for ($i = 0; $i < $approvers; $i++) {
            $user = User::factory()->create();
            $actors[] = app(OrganizationProvisioning::class)->addMember($org, $user, $user->name, 'member', $requester);
        }

        return [$org, $requester, $actors];
    }

    /** @param list<Membership> $approvers */
    private function request(Organization $org, Membership $requester, array $approvers): ApprovalRequest
    {
        return app(CreateApprovalRequest::class)->handle($org, $requester, [
            'subject' => 'Synthetic multi-step procedure',
            'approver_ids' => array_map(static fn (Membership $member): int => $member->id, $approvers),
        ]);
    }
}
