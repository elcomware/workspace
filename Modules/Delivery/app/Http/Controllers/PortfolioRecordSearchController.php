<?php

namespace Modules\Delivery\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Delivery\Services\PortfolioRecordSearch;

final class PortfolioRecordSearchController
{
    public function __invoke(Request $request, Organization $organization, PortfolioRecordSearch $search): JsonResponse
    {
        $member = $request->attributes->get('active_membership');
        abort_unless($member instanceof Membership && $member->organization_id === $organization->id, 404);

        $headers = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];
        $term = $request->query('q', '');
        if (! is_string($term) || strlen($term) > 320 || ! mb_check_encoding($term, 'UTF-8') || str_contains($term, chr(0)) || mb_strlen($term) > 80) {
            return response()->json(['message' => __('Enter a shorter record search.')], 422, $headers);
        }
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return response()->json(['items' => [], 'more' => false], 200, $headers);
        }

        return response()->json($search->find($organization, $term), 200, $headers);
    }
}
