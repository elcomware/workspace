<?php

namespace Modules\Integrations\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Integrations\Services\Google\GoogleDriveCopies;

final class GoogleDriveCopyController
{
    public function index(Request $request, Organization $organization, GoogleDriveCopies $copies): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return response()->json($copies->choices($organization, $actor->id))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Organization $organization, GoogleDriveCopies $copies): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $input = $request->validate([
            'versionId' => ['required', 'integer', 'min:1'],
            'connectionRevision' => ['required', 'integer', 'min:1'],
        ]);
        $copies->copy($organization, $actor->id, (int) $input['versionId'], (int) $input['connectionRevision']);

        return response()->json(['state' => 'copied'])->header('Cache-Control', 'private, no-store');
    }
}
