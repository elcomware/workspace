<?php

namespace Modules\Portal\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Portal\Queries\ClientAccountRegister;
use Modules\Portal\Queries\ClientProjectAccessRegister;

final class ClientAccountController
{
    public function index(Request $request, Organization $organization, ClientAccountRegister $register, ClientProjectAccessRegister $projects): Response
    {
        Gate::authorize('viewClientAccounts', $organization);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'source' => ['nullable', 'in:all,projects,purchases,learning'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000'], 'client' => ['nullable', 'integer', 'min:1'], 'detail' => ['nullable', 'in:account,projects'], 'detail_page' => ['nullable', 'integer', 'min:1', 'max:10000']]);

        $detail = $data['detail'] ?? 'account';
        $canViewProjects = Gate::allows('viewClientProjects', $organization);
        if ($detail === 'projects') {
            Gate::authorize('viewClientProjects', $organization);
        }
        $records = $register->read($organization, trim((string) ($data['search'] ?? '')), $data['source'] ?? 'all', (int) ($data['page'] ?? 1), isset($data['client']) ? (int) $data['client'] : null);
        $selected = $records['selected'];

        return Inertia::render('portal/client-accounts', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'register' => $records,
            'detail' => $detail,
            'canViewProjects' => $canViewProjects,
            'projectAccess' => $detail === 'projects' && $selected !== null ? $projects->read($organization, (int) $selected['id'], (bool) $selected['emailVerified'], (int) ($data['detail_page'] ?? 1)) : null,
        ]);
    }
}
