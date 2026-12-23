<?php

namespace Modules\Performance\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Performance\Actions\ReassignQuestionnaireReviewer;
use Modules\Performance\Services\QuestionnaireReassignmentWorkspace;
use Modules\Performance\Support\ReviewTemplateAuthorizer;
use Symfony\Component\HttpFoundation\Response;

final class QuestionnaireReassignmentController
{
    public function __construct(private readonly ReviewTemplateAuthorizer $authorizer, private readonly QuestionnaireReassignmentWorkspace $workspace) {}

    public function index(Request $request, Organization $organization): Response
    {
        $actor = $this->manager($request, $organization);
        $x = $request->validate(['cycle' => ['required', 'integer', 'min:1'], 'after' => ['nullable', 'integer', 'min:1']]);
        $cycle = (int) $x['cycle'];
        $seats = $this->workspace->list($organization, $actor, $cycle, (int) ($x['after'] ?? 0));

        return $this->page($request, $organization, ['cycle' => $cycle, 'seats' => $seats, 'seat' => null, 'find' => '']);
    }

    public function detail(Request $request, Organization $organization, string $assignment): Response
    {
        $actor = $this->manager($request, $organization);
        $x = $request->validate(['find' => ['nullable', 'string', 'max:100']]);
        $find = trim($x['find'] ?? '');
        $seat = $this->workspace->detail($organization, $actor, (int) $assignment, $find);

        return $this->page($request, $organization, ['cycle' => $seat['cycle_id'], 'seats' => null, 'seat' => $seat, 'find' => $find]);
    }

    public function replace(Request $request, Organization $organization, string $assignment, ReassignQuestionnaireReviewer $action): RedirectResponse
    {
        $destination = ['organization' => $organization->slug, 'assignment' => $assignment];
        try {
            $actor = $this->manager($request, $organization);
            abort_if(strlen($request->getContent()) > 16384, 413);
            $x = $request->validate([
                'version_id' => ['required', 'integer', 'min:1'],
                'revision' => ['required', 'integer', 'min:0'],
                'employee_id' => ['required', 'integer', 'min:1'],
                'reason' => ['required', 'string', 'max:500'],
            ]);
            $action->handle($organization, $actor, (int) $assignment, (int) $x['version_id'], (int) $x['revision'], (int) $x['employee_id'], $x['reason']);
        } catch (ValidationException $error) {
            if ($request->expectsJson()) {
                throw $error;
            }
            $request->session()->forget('_old_input');

            return to_route('performance.questionnaires.reassignment.detail', $destination)->withErrors($error->errors(), $error->errorBag);
        } finally {
            $request->replace([]);
            $request->query->replace([]);
        }

        return to_route('performance.questionnaires.reassignment.detail', $destination);
    }

    /** @param array<string,mixed> $props */
    private function page(Request $request, Organization $org, array $props): Response
    {
        $response = Inertia::render('performance/questionnaire-reassignment', ['organization' => ['slug' => $org->slug]] + $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function manager(Request $request, Organization $org): Membership
    {
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership, 403);

        return $this->authorizer->manager($org, $actor);
    }
}
