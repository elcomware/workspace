<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Learning\ClientLearningAccessRecords;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Portal\Actions\RevokeClientProjectAccess;
use Modules\Portal\Queries\ClientAccountRegister;
use Modules\Portal\Queries\ClientProjectAccessRegister;

final class ClientAccountController
{
    public function index(Request $request, Organization $organization, ClientAccountRegister $register, ClientProjectAccessRegister $projects): Response
    {
        Gate::authorize('viewClientAccounts', $organization);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'source' => ['nullable', 'in:all,projects,purchases,learning'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000'], 'client' => ['nullable', 'integer', 'min:1'], 'detail' => ['nullable', 'in:account,projects,learning'], 'detail_page' => ['nullable', 'integer', 'min:1', 'max:10000']]);

        $detail = $data['detail'] ?? 'account';
        $canViewProjects = Gate::allows('viewClientProjects', $organization);
        if ($detail === 'projects') {
            Gate::authorize('viewClientProjects', $organization);
        }
        $hasLearning = app()->bound(ClientLearningAccessRecords::class);
        $canViewLearning = $hasLearning && Gate::allows('viewClientLearning', $organization);
        if ($detail === 'learning') {
            Gate::authorize('viewClientLearning', $organization);
            abort_unless($hasLearning, 404);
        }
        $records = $register->read($organization, trim((string) ($data['search'] ?? '')), $data['source'] ?? 'all', (int) ($data['page'] ?? 1), isset($data['client']) ? (int) $data['client'] : null);
        $selected = $records['selected'];

        return Inertia::render('portal/client-accounts', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'register' => $records,
            'detail' => $detail,
            'canViewProjects' => $canViewProjects,
            'canViewLearning' => $canViewLearning,
            'learningAccess' => $detail === 'learning' && $selected !== null ? app(ClientLearningAccessRecords::class)->read($organization, (int) $selected['id'], (bool) $selected['emailVerified'], (int) ($data['detail_page'] ?? 1)) : null,
            'canRevokeProjects' => $canViewProjects && Gate::allows('revokeClientProjects', $organization),
            'projectAccess' => $detail === 'projects' && $selected !== null ? $projects->read($organization, (int) $selected['id'], (bool) $selected['emailVerified'], (int) ($data['detail_page'] ?? 1)) : null,
        ]);
    }

    public function revokeProject(Request $request, Organization $organization, int $client, int $grant, RevokeClientProjectAccess $action): RedirectResponse
    {
        Gate::authorize('viewClientAccounts', $organization);
        Gate::authorize('viewClientProjects', $organization);
        Gate::authorize('revokeClientProjects', $organization);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $client, $grant, $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Portal access revoked.')]);

        return back();
    }
}
