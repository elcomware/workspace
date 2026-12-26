<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Access\Approvals;
use App\Contracts\Access\ConfigurationApproval;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\CreateApprovalRequest;
use Modules\Access\Actions\DecideApprovalStep;
use Modules\Access\Models\ApprovalRequest;

final class ApprovalDirectory implements Approvals
{
    public function open(Organization $organization, Membership $requester, string $subject): int
    {
        return ApprovalRequest::create([
            'organization_id' => $organization->id,
            'subject' => $subject,
            'requested_by' => $requester->id,
            'requested_at' => now(),
            'status' => 'pending',
        ])->id;
    }

    public function openConfiguration(Organization $organization, Membership $requester, int $reviewerId, ConfigurationApproval $context): int
    {
        return app(CreateApprovalRequest::class)->handle($organization, $requester, [
            'subject' => __('Financial configuration review'),
            'approver_ids' => [$reviewerId],
        ], $context)->id;
    }

    public function decideConfiguration(Organization $organization, Membership $actor, int $approvalId, string $binding, string $decision): string
    {
        $request = ApprovalRequest::query()->where('organization_id', $organization->id)->where('protected_purpose', ConfigurationApproval::PURPOSE)
            ->whereKey($approvalId)->firstOrFail();
        abort_unless(in_array($decision, ['approved', 'rejected'], true), 422);

        return app(DecideApprovalStep::class)->handle($organization, $actor, $request, $request->steps()->sole(), $decision, configurationBinding: $binding)->status;
    }

    public function configurationReviewers(int $organizationId, int $requesterUserId, int $authorUserId, ?string $search = null, ?int $limit = null, ?int $onlyId = null): array
    {
        $now = now();
        $rows = DB::table('memberships as member')
            ->join('users as account', 'account.id', '=', 'member.user_id')
            ->leftJoin('member_profiles as profile', fn ($join) => $join
                ->on('profile.organization_id', '=', 'member.organization_id')->on('profile.member_id', '=', 'member.id'))
            ->where('member.organization_id', $organizationId)->where('member.status', 'active')
            ->whereNotNull('account.email_verified_at')->whereNotIn('member.user_id', [$requesterUserId, $authorUserId])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('role_assignments as grant')
                ->join('role_permissions as role_permission', fn ($join) => $join
                    ->on('role_permission.organization_id', '=', 'grant.organization_id')->on('role_permission.role_id', '=', 'grant.role_id'))
                ->join('permissions as permission', fn ($join) => $join
                    ->on('permission.organization_id', '=', 'role_permission.organization_id')->on('permission.id', '=', 'role_permission.permission_id'))
                ->whereColumn('grant.organization_id', 'member.organization_id')
                ->whereColumn('grant.member_id', 'member.id')->whereNull('grant.unit_id')->whereNull('grant.team_id')
                ->where('grant.starts', '<=', $now)->where(fn ($dates) => $dates->whereNull('grant.ends')->orWhere('grant.ends', '>=', $now))
                ->where('permission.code', 'access.manage'))
            ->selectRaw('member.id, COALESCE(profile.display_name, account.name) AS name')
            ->when($onlyId !== null, fn ($q) => $q->where('member.id', $onlyId))
            ->when($search !== null && $search !== '', fn ($q) => $q->whereRaw('LOWER(COALESCE(profile.display_name, account.name)) LIKE ?', ['%'.mb_strtolower($search).'%']))
            ->when($limit !== null, fn ($q) => $q->limit(max(1, min(100, $limit))))
            ->orderBy('name')->orderBy('member.id')->get();

        return array_values($rows->map(static fn (object $row): array => ['id' => (int) $row->id, 'name' => (string) $row->name])->all());
    }

    public function configurationState(int $organizationId, int $approvalId, string $binding): ?array
    {
        $request = ApprovalRequest::query()->where('organization_id', $organizationId)->whereKey($approvalId)
            ->where('protected_purpose', ConfigurationApproval::PURPOSE)->where('protected_binding', $binding)->first();
        if ($request === null) {
            return null;
        }
        $steps = $request->steps()->where('organization_id', $organizationId)->limit(2)->get();
        $step = $steps->first();
        if ($steps->count() !== 1 || $step === null || $step->decision !== $request->status
            || ($request->status !== 'pending' && $step->decided_at === null)) {
            return null;
        }

        return [
            'status' => $request->status, 'decidedAt' => $step->decided_at?->toIso8601String(),
            'requesterId' => $request->requested_by, 'reviewerId' => $step->approver_id,
            'authorUserId' => $request->protected_author_user_id,
        ];
    }

    public function statuses(int $organizationId, array $approvalIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $approvalIds))));
        if ($ids === []) {
            return [];
        }

        /** @var array<int, string> */
        return ApprovalRequest::query()
            ->where('organization_id', $organizationId)
            ->whereIn('id', $ids)
            ->pluck('status', 'id')
            ->map(fn (mixed $status): string => (string) $status)
            ->all();
    }

    public function timings(int $organizationId, array $approvalIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $approvalIds))));
        if ($ids === []) {
            return [];
        }

        return ApprovalRequest::query()->where('organization_id', $organizationId)->whereIn('id', $ids)
            ->get(['id', 'status', 'created_at'])
            ->mapWithKeys(static fn (ApprovalRequest $approval): array => [$approval->id => [
                'status' => $approval->status,
                'createdAt' => $approval->created_at->utc()->toIso8601String(),
            ]])->all();
    }

    public function exists(int $organizationId, int $approvalId): bool
    {
        return ApprovalRequest::query()
            ->where('organization_id', $organizationId)
            ->whereKey($approvalId)
            ->exists();
    }
}
