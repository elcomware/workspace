<?php

namespace Modules\Sales\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Sales\Services\ContactWorkbenchData;

final class ContactWorkbenchController
{
    public function accounts(Request $request, Organization $organization, ContactWorkbenchData $data): JsonResponse
    {
        $search = mb_substr(trim($request->string('search')->toString()), 0, 100);
        $page = max(1, min(10000, $request->integer('page', 1)));

        return response()->json($data->accounts($organization->id, $search, $page), headers: ['Cache-Control' => 'private, no-store']);
    }

    public function profile(Organization $organization, string $record, ContactWorkbenchData $data): JsonResponse
    {
        return response()->json($data->profile($organization->id, $record), headers: ['Cache-Control' => 'private, no-store']);
    }
}
