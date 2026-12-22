<?php

namespace Modules\Integrations\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Integrations\Services\HubSpot\HubSpotCompanyPreview;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class HubSpotCompanyPreviewController
{
    public function __invoke(Request $request, Organization $organization, HubSpotCompanyPreview $preview): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $input = $request->validate([
            'companyId' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,19}\z/'],
            'connectionRevision' => ['required', 'integer', 'min:1'],
        ]);

        try {
            return response()->json($preview->read($organization, $actor->id, (string) $input['companyId'], (int) $input['connectionRevision']))
                ->header('Cache-Control', 'private, no-store');
        } catch (HttpExceptionInterface $failure) {
            return response()->json(null, $failure->getStatusCode())->header('Cache-Control', 'private, no-store');
        }
    }
}
