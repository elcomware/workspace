<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Access\ProcurementApprovals;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\ApprovalRequest;
use Modules\Access\Models\ApprovalStep;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\AuditLogger;

final class ProcurementApprovalDirectory implements ProcurementApprovals
{
    public function __construct(private readonly AccessContext $access, private readonly AuditLogger $audit) {}

    public function reviewerChoices(Organization $org, Membership $actor): array
    {
        $requester = User::findOrFail($actor->user_id);
        abort_unless($actor->organization_id === $org->id && $requester->hasVerifiedEmail()
            && $this->access->hasPermission($requester, $org, 'operations.manage'), 403);

        // Role and verification filters are repeated under the explicit submission and decision locks.
        $now = now();
        $members = DB::table('memberships as m')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.organization_id', $org->id)->where('m.status', 'active')
            ->where('m.user_id', '!=', $actor->user_id)->whereNotNull('u.email_verified_at')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('role_assignments as r')
                ->join('role_permissions as rp', fn ($j) => $j->on('rp.organization_id', '=', 'r.organization_id')->on('rp.role_id', '=', 'r.role_id'))
                ->join('permissions as p', fn ($j) => $j->on('p.organization_id', '=', 'rp.organization_id')->on('p.id', '=', 'rp.permission_id'))
                ->whereColumn('r.organization_id', 'm.organization_id')->whereColumn('r.member_id', 'm.id')->whereNull('r.unit_id')->whereNull('r.team_id')
                ->where('r.starts', '<=', $now)->where(fn ($d) => $d->whereNull('r.ends')->orWhere('r.ends', '>=', $now))
                ->whereIn('p.code', ['operations.manage', 'access.manage']))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('role_assignments as r')
                ->join('role_permissions as rp', fn ($j) => $j->on('rp.organization_id', '=', 'r.organization_id')->on('rp.role_id', '=', 'r.role_id'))
                ->join('permissions as p', fn ($j) => $j->on('p.organization_id', '=', 'rp.organization_id')->on('p.id', '=', 'rp.permission_id'))
                ->whereColumn('r.organization_id', 'm.organization_id')->whereColumn('r.member_id', 'm.id')->whereNull('r.unit_id')->whereNull('r.team_id')
                ->where('r.starts', '<=', $now)->where(fn ($d) => $d->whereNull('r.ends')->orWhere('r.ends', '>=', $now))
                ->whereIn('p.code', ['approvals.decide', 'access.manage']))
            ->orderBy('u.name')->orderBy('m.id')->get(['m.id', 'u.name']);

        return array_values($members->map(static fn (object $row): array => ['id' => (int) $row->id, 'name' => (string) $row->name])->all());
    }

    public function statuses(Organization $org, Membership $actor, array $approvalIds): array
    {
        if ($approvalIds === [] || ! $this->eligible($org, $actor, false)) {
            return [];
        }
        $canReview = $this->eligible($org, $actor, true);

        return ApprovalRequest::query()->where('organization_id', $org->id)->whereIn('id', $approvalIds)
            ->withCount('steps')
            ->withExists(['steps as assigned_to_me' => fn ($q) => $q->where('organization_id', $org->id)->where('approver_id', $actor->id)])
            ->get()->mapWithKeys(static function (ApprovalRequest $request) use ($canReview): array {
                $status = match ($request->status) {
                    'pending' => (int) $request->getAttribute('steps_count') === 0 ? 'unassigned' : 'pending',
                    'approved' => 'approved',
                    'rejected' => 'rejected',
                    default => 'unknown',
                };

                return [$request->id => ['status' => $status, 'assigned' => $canReview && $request->protected_purpose === self::PURPOSE && (bool) $request->getAttribute('assigned_to_me')]];
            })->all();
    }

    public function open(Organization $org, Membership $actor, int $reviewerId, string $binding): int
    {
        return DB::transaction(function () use ($org, $actor, $reviewerId, $binding): int {
            // Reciprocal submissions on different orders must acquire the same member locks in one order.
            $members = Membership::query()->where('organization_id', $org->id)
                ->whereIn('id', [$actor->id, $reviewerId])->where('status', 'active')
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $requester = $members->get($actor->id);
            abort_unless($requester !== null && $requester->user_id === $actor->user_id && $this->eligible($org, $requester, false), 403);
            $reviewer = $members->get($reviewerId);
            if ($reviewer === null || $reviewer->user_id === $requester->user_id || ! $this->eligible($org, $reviewer, true) || ! preg_match('/^[a-f0-9]{64}$/D', $binding)) {
                throw ValidationException::withMessages(['reviewer_id' => __('Choose an independent eligible reviewer.')]);
            }
            $request = ApprovalRequest::create(['organization_id' => $org->id, 'subject' => __('Purchase order review'), 'requested_by' => $actor->id, 'requested_at' => now(), 'status' => 'pending', 'protected_purpose' => self::PURPOSE, 'protected_binding' => $binding, 'protected_author_user_id' => $actor->user_id]);
            ApprovalStep::create(['organization_id' => $org->id, 'request_id' => $request->id, 'sequence' => 1, 'approver_id' => $reviewer->id, 'decision' => 'pending']);
            $this->audit->record($org, $requester, 'approval.requested', 'approval_request', $request->id, ['purpose' => self::PURPOSE, 'approver_ids' => [$reviewer->id]]);

            return $request->id;
        });
    }

    public function assignedState(Organization $org, Membership $actor, int $approvalId, string $binding): ?array
    {
        if ($actor->organization_id !== $org->id || ! $this->eligible($org, $actor, true)) {
            return null;
        }
        $request = ApprovalRequest::query()->where('organization_id', $org->id)->whereKey($approvalId)->where('protected_purpose', self::PURPOSE)->where('protected_binding', $binding)->first();
        if ($request === null || $request->protected_author_user_id === $actor->user_id) {
            return null;
        }
        $step = $request->steps()->where('organization_id', $org->id)->where('approver_id', $actor->id)->first();

        return $step === null ? null : ['status' => $request->status, 'canDecide' => $this->access->canDecideApprovalStep($actor, $request, $step)];
    }

    public function decide(Organization $org, Membership $actor, int $approvalId, string $binding, string $decision, ?string $reason): string
    {
        abort_unless(in_array($decision, ['approved', 'rejected'], true), 422);

        return DB::transaction(function () use ($org, $actor, $approvalId, $binding, $decision, $reason): string {
            $request = ApprovalRequest::query()->where('organization_id', $org->id)->whereKey($approvalId)->where('protected_purpose', self::PURPOSE)->where('protected_binding', $binding)->lockForUpdate()->firstOrFail();
            $step = $request->steps()->where('organization_id', $org->id)->where('approver_id', $actor->id)->lockForUpdate()->first();
            $reviewer = $this->current($org, $actor->id);
            abort_unless($step !== null && $reviewer !== null && $reviewer->user_id === $actor->user_id
                && $reviewer->user_id !== $request->protected_author_user_id && $this->eligible($org, $reviewer, true), 403);
            if (! $this->access->canDecideApprovalStep($reviewer, $request, $step)) {
                throw ValidationException::withMessages(['decision' => __('This review is no longer pending.')]);
            }
            $step->update(['decision' => $decision, 'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null, 'decided_at' => now()]);
            $request->update(['status' => $decision]);
            $this->audit->record($org, $reviewer, 'approval.step_decided', 'approval_step', $step->id, ['request_id' => $request->id, 'decision' => $decision, 'status' => $decision]);

            return $decision;
        });
    }

    private function current(Organization $org, int $id): ?Membership
    {
        return Membership::query()->where('organization_id', $org->id)->whereKey($id)->where('status', 'active')->lockForUpdate()->first();
    }

    private function eligible(Organization $org, Membership $actor, bool $reviewer): bool
    {
        $user = User::query()->find($actor->user_id);

        return $actor->organization_id === $org->id && $actor->status === 'active' && $user !== null && $user->hasVerifiedEmail()
            && $this->access->hasPermission($user, $org, 'operations.manage')
            && (! $reviewer || $this->access->hasPermission($user, $org, 'approvals.decide'));
    }
}
