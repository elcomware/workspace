<?php

namespace Modules\Sales\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Delivery\ClientProjectUsage;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\Numbering\ClientShortCode;
use App\Support\Numbering\ProjectAllocationLock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Models\Account;

final class ClientShortCodeController
{
    public function __construct(private readonly AccessControl $access, private readonly AuditTrail $audit, private readonly ClientProjectUsage $projects, private readonly ReferenceNumbers $numbers) {}

    private function manager(Request $request, Organization $organization): Membership
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $user = User::query()->findOrFail($actor->id);
        $member = $this->access->activeMembership($user, $organization);
        abort_unless($user->hasVerifiedEmail() && $member instanceof Membership, 403);
        $codes = $this->access->effectivePermissionCodes($member);
        abort_unless($this->access->allowsPermissionCodes($codes, 'sales.accounts.view')
            && $this->access->allowsPermissionCodes($codes, 'sales.accounts.update'), 403);

        return $member;
    }

    public function index(Request $request, Organization $organization): JsonResponse
    {
        $this->manager($request, $organization);
        $search = mb_substr(trim($request->string('search')->toString()), 0, 100);
        $query = Account::query()->where('organization_id', $organization->id);
        if ($search !== '') {
            $like = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($q) => $q->whereRaw("lower(name) like ? escape '!'", [$like])->orWhereRaw("lower(coalesce(short_code, '')) like ? escape '!'", [$like]));
        }
        $page = $query->orderBy('name')->orderBy('id')->paginate(20, ['id', 'name', 'short_code']);
        $accounts = $page->getCollection();
        $locked = $this->projects->accountsWithProjects($organization->id, array_values($accounts->modelKeys()));
        $scopes = $this->numbers->usedProjectScopes($organization->id, array_values($accounts->pluck('short_code')->filter()->all()));

        return response()->json(['accounts' => $accounts->map(fn (Account $account) => ['id' => $account->id, 'name' => $account->name, 'short_code' => $account->short_code, 'locked' => in_array($account->id, $locked, true) || in_array($account->short_code, $scopes, true)])->values()->all(), 'page' => $page->currentPage(), 'lastPage' => $page->lastPage()], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function update(Request $request, Organization $organization, int $account): JsonResponse
    {
        $this->manager($request, $organization);
        $value = $request->input('short_code');
        $code = is_string($value) ? strtoupper(trim($value)) : '';
        if (! ClientShortCode::isValid($code)) {
            return response()->json(['message' => __('Use 3 or 4 capital letters.')], 422);
        }
        try {
            $result = DB::transaction(function () use ($request, $organization, $account, $code): array {
                ProjectAllocationLock::acquire($organization->id);
                $record = Account::query()->where('organization_id', $organization->id)->whereKey($account)->lockForUpdate()->firstOrFail();
                $actor = $this->manager($request, $organization);
                $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.accounts.view');
                $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.accounts.update');
                $old = $record->short_code;
                $scopes = $this->numbers->usedProjectScopes($organization->id, $old === null ? [$code] : [$old, $code]);
                $locked = $this->projects->accountsWithProjects($organization->id, [$record->id]) !== [] || in_array($old, $scopes, true);
                if ($old === $code) {
                    return ['short_code' => $old, 'locked' => $locked];
                }
                abort_if($locked, 409, __('The client code is locked after the first project.'));
                if (in_array($code, $scopes, true) || Account::query()->where('organization_id', $organization->id)->where('short_code', $code)->exists()) {
                    return ['duplicate' => true];
                }
                $record->forceFill(['short_code' => $code])->save();
                $this->audit->record($organization, $actor, 'account.short_code_changed', 'account', $record->id, ['from' => $old, 'to' => $code]);

                return ['short_code' => $code, 'locked' => false];
            });
        } catch (UniqueConstraintViolationException) {
            $result = ['duplicate' => true];
        }
        if (isset($result['duplicate'])) {
            return response()->json(['message' => __('This client code is already in use.')], 422);
        }

        return response()->json($result, headers: ['Cache-Control' => 'private, no-store']);
    }
}
