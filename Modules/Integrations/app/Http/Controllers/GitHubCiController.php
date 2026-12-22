<?php

namespace Modules\Integrations\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Integrations\Services\GitHub\GitHubCi;

final class GitHubCiController
{
    public function __construct(private readonly AccessControl $access, private readonly GitHubCi $ci) {}

    public function status(Request $request, Organization $organization): JsonResponse
    {
        $this->manager($request, $organization);

        return response()->json(['configured' => $this->ci->binding($organization->id) !== null])
            ->header('Cache-Control', 'private, no-store');
    }

    public function inspect(Request $request, Organization $organization): JsonResponse
    {
        $actor = $this->manager($request, $organization);
        $request->validate(['sha' => ['required', 'string', 'regex:/\A[0-9a-f]{40}\z/']]);
        abort_unless(array_diff(array_keys($request->except('_token')), ['sha']) === [], 422);
        $binding = $this->ci->binding($organization->id);
        $result = ['state' => 'not_configured', 'runUrl' => null];
        if ($binding !== null) {
            $stillAuthorized = function () use ($actor, $organization, $binding): bool {
                $current = $actor->fresh();

                return $current instanceof User && $this->access->hasPermission($current, $organization, 'integrations.manage')
                    && $binding === $this->ci->binding($organization->id);
            };
            $result = $this->ci->inspect($binding, $request->string('sha')->toString(), $stillAuthorized);
            $current = $actor->fresh();
            abort_unless($current instanceof User && $this->access->hasPermission($current, $organization, 'integrations.manage'), 403);
        }

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    private function manager(Request $request, Organization $organization): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $this->access->hasPermission($actor, $organization, 'integrations.manage'), 403);

        return $actor;
    }
}
