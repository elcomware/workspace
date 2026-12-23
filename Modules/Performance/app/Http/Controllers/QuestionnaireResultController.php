<?php

namespace Modules\Performance\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Performance\Actions\PublishQuestionnaireResult;
use Modules\Performance\Services\QuestionnairePublishedResult;
use Modules\Performance\Support\ReviewTemplateAuthorizer;
use Symfony\Component\HttpFoundation\Response;

final class QuestionnaireResultController
{
    public function show(Request $request, Organization $organization, string $target, QuestionnairePublishedResult $results): Response
    {
        $result = $results->show($organization, $this->actor($request), (int) $target);
        $response = Inertia::render('performance/questionnaire-result', [
            'organization' => ['slug' => $organization->slug],
            'result' => $result,
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function publish(Request $request, Organization $organization, PublishQuestionnaireResult $publish, ReviewTemplateAuthorizer $authorizer): JsonResponse
    {
        $actor = $authorizer->manager($organization, $this->actor($request));
        abort_unless($request->expectsJson() && $request->isJson(), 406);
        abort_if(strlen($request->getContent()) > 8192, 413);
        $input = $request->validate([
            'target' => ['required', 'integer', 'min:1'],
            'moderation' => ['required', 'integer', 'min:1'],
            'previous' => ['present', 'nullable', 'integer', 'min:1'],
            'confirmed' => ['accepted'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $result = $publish->handle($organization, $actor, (int) $input['target'], (int) $input['moderation'], isset($input['previous']) ? (int) $input['previous'] : null, true, $input['reason']);

        return response()->json(['version' => $result->version], 201, ['Cache-Control' => 'private, no-store']);
    }

    private function actor(Request $request): Membership
    {
        $membership = $request->attributes->get('active_membership');
        abort_unless($membership instanceof Membership, 404);

        return $membership;
    }
}
