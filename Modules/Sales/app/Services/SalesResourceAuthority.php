<?php

namespace Modules\Sales\Services;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Access\RequestPermissionSnapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SalesResourceAuthority
{
    public function __construct(private readonly AccessControl $access, private readonly RequestPermissionSnapshot $snapshot) {}

    /** @param list<string> $operations */
    public function authorize(Request $request, Organization $organization, array $operations, string $view = 'sales.pipeline.view'): Membership
    {
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $codes = $this->snapshot->codes($request, $organization, $actor);
        foreach ([$view, ...$operations] as $code) {
            abort_unless($this->access->allowsPermissionCodes($codes, $code), 403);
        }

        return $actor;
    }

    /**
     * @template T
     *
     * @param  list<string>  $operations
     * @param  callable(Membership): T  $work
     * @return T
     */
    public function run(Organization $organization, Membership $actor, array $operations, callable $work, string $view = 'sales.pipeline.view'): mixed
    {
        return DB::transaction(function () use ($organization, $actor, $operations, $work, $view) {
            foreach ([$view, ...$operations] as $code) {
                $actor = $this->access->lockGlobalPermission($organization, $actor, $code);
            }

            return $work($actor);
        });
    }
}
