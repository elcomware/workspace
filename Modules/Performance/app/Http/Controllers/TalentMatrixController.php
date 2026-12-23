<?php

namespace Modules\Performance\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Performance\Services\TalentMatrixCohorts;
use Modules\Performance\Support\ReviewTemplateAuthorizer;
use Symfony\Component\HttpFoundation\Response;

final class TalentMatrixController
{
    public function index(Request $request, Organization $organization, ReviewTemplateAuthorizer $authorizer, TalentMatrixCohorts $cohorts): Response
    {
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership, 403);
        $actor = $authorizer->manager($organization, $actor);
        $input = $request->query->all();
        foreach (['cycle', 'launch', 'before'] as $field) {
            $value = $input[$field] ?? null;
            abort_unless($value === null || (is_string($value) && preg_match('/^[1-9][0-9]{0,17}$/D', $value) === 1), 422);
        }
        abort_unless(isset($input['cycle']) === isset($input['launch']), 422);
        $props = $cohorts->page($organization, $actor,
            isset($input['cycle']) ? (int) $input['cycle'] : null,
            isset($input['launch']) ? (int) $input['launch'] : null,
            isset($input['before']) ? (int) $input['before'] : null);
        $response = Inertia::render('performance/talent-matrix', ['organization' => ['slug' => $organization->slug]] + $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
