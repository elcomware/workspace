<?php

namespace Modules\Performance\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Performance\Actions\AcknowledgeQuestionnairePublication;
use Modules\Performance\Actions\PublishQuestionnaireResult;
use Modules\Performance\Services\QuestionnairePublishedResult;
use Modules\Performance\Services\QuestionnaireRecipientDesk;
use Modules\Performance\Support\ReviewTemplateAuthorizer;
use Symfony\Component\HttpFoundation\Response;

final class QuestionnaireResultController
{
    public function index(Request $request, Organization $organization, QuestionnaireRecipientDesk $desk): Response
    {
        $input = $request->validate(['after' => ['nullable', 'integer', 'min:1', 'max:999999999999999999']]);
        $response = Inertia::render('performance/questionnaire-results', [
            'organization' => ['slug' => $organization->slug],
            ...$desk->page($organization, $this->actor($request), isset($input['after']) ? (int) $input['after'] : null),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function acknowledge(Request $request, Organization $organization, string $target, AcknowledgeQuestionnairePublication $action): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($request->expectsJson() && $request->isJson(), 406);
        abort_if(strlen($request->getContent()) > 1024, 413);
        $input = $request->validate(['version' => ['required', 'integer', 'min:1', 'max:2147483647'], 'confirmed' => ['accepted']]);
        $action->handle($organization, $actor, (int) $target, (int) $input['version']);

        return response()->json(['acknowledged' => true], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function show(Request $request, Organization $organization, string $target, QuestionnairePublishedResult $results): Response
    {
        $input = $request->validate(['version' => ['nullable', 'integer', 'min:1', 'max:2147483647'], 'before' => ['nullable', 'integer', 'min:1', 'max:2147483647']]);
        $result = $results->show($organization, $this->actor($request), (int) $target, isset($input['version']) ? (int) $input['version'] : null, isset($input['before']) ? (int) $input['before'] : null);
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
