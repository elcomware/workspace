<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateApprovalRequest;
use Modules\Access\Actions\CreateUnit;
use Modules\Access\Actions\DecideApprovalStep;
use Modules\Access\Actions\UpdateUnit;
use Modules\Access\Models\AuditEvent;

it('prevents cycles when reparenting nested units', function () {
    $bootstrap = app(BootstrapOrganization::class);
    $createUnit = app(CreateUnit::class);
    $updateUnit = app(UpdateUnit::class);

    $owner = User::factory()->create();
    $org = $bootstrap->handle($owner, 'Tree Org', 'tree-org', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    $root = $createUnit->handle($org, $actor, ['code' => 'ROOT', 'name' => 'Headquarters']);
    $child = $createUnit->handle($org, $actor, ['code' => 'OPS', 'name' => 'Operations', 'parent_id' => $root->id]);
    $grandchild = $createUnit->handle($org, $actor, ['code' => 'DEL', 'name' => 'Delivery', 'parent_id' => $child->id]);

    expect(fn () => $updateUnit->handle($org, $actor, $root, ['parent_id' => $root->id]))
        ->toThrow(ValidationException::class);

    expect(fn () => $updateUnit->handle($org, $actor, $root, ['parent_id' => $grandchild->id]))
        ->toThrow(ValidationException::class);
});

it('blocks self-approval, completes peer approval, and writes audit events', function () {
    $bootstrap = app(BootstrapOrganization::class);
    $createApproval = app(CreateApprovalRequest::class);
    $decide = app(DecideApprovalStep::class);

    $requesterUser = User::factory()->create();
    $reviewerUser = User::factory()->create();

    $org = $bootstrap->handle($requesterUser, 'Gov Org', 'gov-org', 'XOF');
    $requester = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $reviewer = Membership::create([
        'organization_id' => $org->id,
        'user_id' => $reviewerUser->id,
        'status' => 'active',
    ]);

    // Cannot assign self as approver
    expect(fn () => $createApproval->handle($org, $requester, [
        'subject' => 'Self sign-off attempt',
        'approver_ids' => [$requester->id],
    ]))->toThrow(ValidationException::class);

    $request = $createApproval->handle($org, $requester, [
        'subject' => 'Approve hiring plan',
        'approver_ids' => [$reviewer->id],
    ]);

    $step = $request->steps()->sole();

    // Requester cannot decide their own request even if invoked directly
    expect(fn () => $decide->handle($org, $requester, $request, $step, 'approved'))
        ->toThrow(ValidationException::class);

    // Designated colleague approves and completes request
    $updated = $decide->handle($org, $reviewer, $request, $step, 'approved', 'Reviewed and aligned');

    expect($updated->status)->toBe('approved')
        ->and($updated->steps()->sole()->decision)->toBe('approved')
        ->and($updated->steps()->sole()->reason)->toBe('Reviewed and aligned');

    expect(AuditEvent::query()->where('organization_id', $org->id)->where('action', 'approval.step_decided')->exists())
        ->toBeTrue();
});
