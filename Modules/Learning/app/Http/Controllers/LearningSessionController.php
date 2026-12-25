<?php

namespace Modules\Learning\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Learning\Actions\RecordLearningAttendance;
use Modules\Learning\Actions\ScheduleLearningSession;
use Modules\Learning\Services\LearningSessionWorkspace;
use Symfony\Component\HttpFoundation\Response;

final readonly class LearningSessionController
{
    public function __construct(private AccessControl $access) {}

    public function index(Request $request, Organization $organization, LearningSessionWorkspace $workspace): Response
    {
        $actor = $this->actor($request, $organization);
        $valid = $request->validate(['offering' => ['nullable', 'integer', 'min:1'], 'session' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1', 'max:1000'], 'rosterPage' => ['nullable', 'integer', 'min:1', 'max:1000']]);
        $data = $workspace->load($organization, $actor, isset($valid['offering']) ? (int) $valid['offering'] : null, isset($valid['session']) ? (int) $valid['session'] : null, (int) ($valid['page'] ?? 1), (int) ($valid['rosterPage'] ?? 1));
        $response = Inertia::render('learning/sessions', ['organization' => ['id' => $organization->id, 'slug' => $organization->slug, 'name' => $organization->name]] + $data)->toResponse($request);
        $response->headers->add(['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);

        return $response;
    }

    public function save(Request $request, Organization $organization, ScheduleLearningSession $schedule): Response
    {
        try {
            $valid = Validator::make($request->only('offering', 'session', 'revision', 'titles', 'day', 'start', 'end', 'timezone', 'mode', 'location', 'joinUrl', 'instructor'), ['offering' => ['required', 'integer', 'min:1'], 'session' => ['nullable', 'integer', 'min:1'], 'revision' => ['required', 'integer', 'min:0'], 'titles' => ['required', 'array', 'max:12'], 'titles.*' => ['required', 'string', 'max:180'], 'day' => ['required', 'date_format:Y-m-d'], 'start' => ['required', 'date_format:H:i'], 'end' => ['required', 'date_format:H:i'], 'timezone' => ['required', 'string', 'max:64'], 'mode' => ['required', 'in:online,in_person'], 'location' => ['nullable', 'string', 'max:300'], 'joinUrl' => ['nullable', 'string', 'max:2048'], 'instructor' => ['nullable', 'integer', 'min:1']])->validate();
            $session = $schedule->save($organization, $this->actor($request, $organization), (int) $valid['offering'], isset($valid['session']) ? (int) $valid['session'] : null, (int) $valid['revision'], $valid['titles'], $valid['day'], $valid['start'], $valid['end'], $valid['timezone'], $valid['mode'], $valid['location'] ?? null, $valid['joinUrl'] ?? null, isset($valid['instructor']) ? (int) $valid['instructor'] : null);
        } catch (ValidationException $e) {
            return $request->expectsJson() ? response()->json(['errors' => $e->errors()], 422) : back()->withErrors($e->errors());
        }

        return to_route('learning.sessions.index', ['organization' => $organization->slug, 'offering' => $session->offering_id, 'session' => $session->id]);
    }

    public function cancel(Request $request, Organization $organization, string $session, ScheduleLearningSession $schedule): Response
    {
        try {
            $v = Validator::make($request->only('revision', 'reason'), ['revision' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:500']])->validate();
            $schedule->cancel($organization, $this->actor($request, $organization), (int) $session, (int) $v['revision'], $v['reason']);
        } catch (ValidationException $e) {
            return $request->expectsJson() ? response()->json(['errors' => $e->errors()], 422) : back()->withErrors($e->errors());
        }

        return back();
    }

    public function attendance(Request $request, Organization $organization, string $session, RecordLearningAttendance $attendance): Response
    {
        try {
            $v = Validator::make($request->only('grant', 'revision', 'status', 'reason'), ['grant' => ['required', 'integer', 'min:1'], 'revision' => ['required', 'integer', 'min:0'], 'status' => ['required', 'in:attended,absent,excused'], 'reason' => ['nullable', 'string', 'max:500']])->validate();
            $attendance->record($organization, $this->actor($request, $organization), (int) $session, (int) $v['grant'], (int) $v['revision'], $v['status'], $v['reason'] ?? null);
        } catch (ValidationException $e) {
            return $request->expectsJson() ? response()->json(['errors' => $e->errors()], 422) : back()->withErrors($e->errors());
        }

        return back();
    }

    private function actor(Request $request, Organization $organization): Membership
    {
        $user = $request->user();
        abort_unless($user instanceof User, 404);
        $actor = $this->access->activeMembership($user, $organization);
        abort_if($actor === null, 403);

        return $actor;
    }
}
