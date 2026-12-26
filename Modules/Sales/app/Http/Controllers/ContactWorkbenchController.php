<?php

namespace Modules\Sales\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Access\RequestPermissionSnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Sales\Services\ContactWorkbenchData;

final class ContactWorkbenchController
{
    public function __construct(private readonly AccessControl $access, private readonly RequestPermissionSnapshot $permissions) {}

    public function accounts(Request $request, Organization $organization, ContactWorkbenchData $data): JsonResponse
    {
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $codes = $this->permissions->codes($request, $organization, $actor);
        abort_unless($this->access->allowsPermissionCodes($codes, 'sales.accounts.view'), 403);
        $search = mb_substr(trim($request->string('search')->toString()), 0, 100);
        $page = max(1, min(10000, $request->integer('page', 1)));

        return response()->json($data->accounts($organization->id, $search, $page), headers: ['Cache-Control' => 'private, no-store']);
    }

    public function profile(Request $request, Organization $organization, string $record, ContactWorkbenchData $data): JsonResponse
    {
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $codes = $this->permissions->codes($request, $organization, $actor);
        abort_unless($this->access->allowsPermissionCodes($codes, 'sales.contacts.view'), 403);
        $accounts = $this->access->allowsPermissionCodes($codes, 'sales.accounts.view');
        $pipeline = $this->access->allowsPermissionCodes($codes, 'sales.pipeline.view');
        abort_if(($record[0] === 'a' && ! $accounts) || (in_array($record[0], ['e', 'o'], true) && ! $pipeline), 403);

        return response()->json($data->profile($organization->id, $record, $accounts, $pipeline), headers: ['Cache-Control' => 'private, no-store']);
    }
}
