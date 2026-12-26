<?php

namespace Modules\Portal\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Portal\Queries\ClientInvitationRegister;

final class ClientInvitationRegisterController
{
    public function index(Request $request, Organization $organization, ClientInvitationRegister $register): Response
    {
        Gate::authorize('viewClientInvitations', $organization);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', 'in:all,pending,accepted,revoked,expired'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000'], 'invitation' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('portal/client-invitations', ['organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'register' => $register->read($organization, trim((string) ($data['search'] ?? '')), $data['state'] ?? 'all', (int) ($data['page'] ?? 1), isset($data['invitation']) ? (int) $data['invitation'] : null)]);
    }
}
