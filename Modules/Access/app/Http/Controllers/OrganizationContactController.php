<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Modules\Access\Actions\SaveOrganizationContact;

final class OrganizationContactController
{
    public function update(Request $request, Organization $organization, SaveOrganizationContact $action): RedirectResponse
    {
        Gate::authorize('manageOrganisation', $organization);

        $data = $request->validate([
            'contact' => ['required', 'array'],
            'contact.*' => ['nullable', 'string', 'max:350'],
            'socials' => ['sometimes', 'array', 'list', 'max:30'],
            'socials.*' => ['array:label,url'],
            'socials.*.label' => ['required', 'string', 'max:60'],
            'socials.*.url' => ['required', 'string', 'url:https', 'max:350', 'distinct'],
            'publish' => ['required', 'boolean'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $publish = (bool) $data['publish'];
        $values = $data['contact'];
        if (isset($data['socials'])) {
            $values['socials'] = $data['socials'];
        }
        $action->handle($organization, $actor, $values, $publish);

        Inertia::flash('toast', ['type' => 'success', 'message' => $publish ? 'Contact details published' : 'Contact draft saved']);

        return back();
    }
}
