<?php

namespace Modules\Portal\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Portal\Queries\ClientAccountRegister;

final class ClientAccountController
{
    public function index(Request $request, Organization $organization, ClientAccountRegister $register): Response
    {
        Gate::authorize('viewClientAccounts', $organization);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'source' => ['nullable', 'in:all,projects,purchases,learning'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000'], 'client' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('portal/client-accounts', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'register' => $register->read($organization, trim((string) ($data['search'] ?? '')), $data['source'] ?? 'all', (int) ($data['page'] ?? 1), isset($data['client']) ? (int) $data['client'] : null),
        ]);
    }
}
