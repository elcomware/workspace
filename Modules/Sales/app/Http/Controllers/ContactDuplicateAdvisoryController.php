<?php

namespace Modules\Sales\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Services\ContactDuplicateAdvisory;

final class ContactDuplicateAdvisoryController
{
    public function __invoke(Request $request, Organization $organization, AccessControl $access, ContactDuplicateAdvisory $advisory): JsonResponse
    {
        // Never redirect a form request and flash the private advisory inputs.
        $request->headers->set('Accept', 'application/json');
        $user = $request->user();
        $scope = $request->input('scope');
        abort_unless($user !== null, 403);
        if ($scope === 'contacts') {
            abort_unless($access->hasPermission($user, $organization, 'sales.contacts.view')
                && $access->hasPermission($user, $organization, 'sales.accounts.view')
                && $access->hasPermission($user, $organization, 'sales.contacts.create'), 403);
        } else {
            abort_unless($access->hasPermission($user, $organization, 'sales.pipeline.view') && $access->hasPermission($user, $organization, 'sales.pipeline.create'), 403);
        }
        $validated = $request->validate([
            'contacts' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'contacts.*' => ['required', 'string', 'max:254'],
            'brief' => ['sometimes', 'required', 'string', 'max:2500'],
            'scope' => ['sometimes', 'in:contacts'],
        ]);
        /** @var list<string> $contacts */
        $contacts = $validated['contacts'];
        $brief = $request->has('brief') ? $request->string('brief')->toString() : null;
        if ($brief !== null && $scope === 'contacts') {
            throw ValidationException::withMessages(['brief' => __('Check one contact with a brief.')]);
        }
        if ($brief !== null && count($contacts) !== 1) {
            throw ValidationException::withMessages(['contacts' => __('Check one contact with a brief.')]);
        }
        $email = $brief === null ? '/^[^\s@]+@[^\s@]+\.[^\s@]+$/Du' : '/^[^\s@]+@[^\s@]+$/Du';
        foreach ($contacts as $index => $contact) {
            $phone = $brief === null ? ContactDuplicateAdvisory::key($contact) : (string) preg_replace('/\D/', '', $contact);
            if (preg_match($email, $contact) !== 1
                && (preg_match('/^\+?[\d ().-]+$/D', $contact) !== 1
                    || preg_match('/^\d{7,15}$/D', $phone) !== 1)) {
                throw ValidationException::withMessages(['contacts.'.$index => __('Enter a valid email or number.')]);
            }
        }
        $matches = $advisory->matches($organization->id, $contacts, $brief, $scope !== 'contacts', $access->hasPermission($user, $organization, 'sales.contacts.view'));

        return response()->json($matches === null ? ['matches' => null] : ['matches' => $matches], $matches === null ? 503 : 200,
            ['Cache-Control' => 'private, no-store']);
    }
}
