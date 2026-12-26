<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Learning\ClientLearning;
use App\Contracts\Learning\ClientLearningResults;
use App\Contracts\Portal\ClientLanding;
use App\Models\User;
use App\Support\CalendarPeriod;
use App\Support\PublicCommerce;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

final readonly class ClientLearningController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff'];

    public function index(Request $request, ClientLearning $learning, ClientLanding $landing): Response
    {
        $user = $this->user($request);
        $page = max(1, min(100, $request->integer('page', 1)));
        abort_unless($learning->available($user), 404);

        $valid = $request->validate(['filter' => ['nullable', 'in:current,completed,all'], 'search' => ['nullable', 'string', 'max:120'], 'locale' => ['nullable', 'string', 'max:24'], 'sort' => ['nullable', 'in:recent,name,enrolment']]);

        return $this->render($request, $user, $landing, 'portal/learning-home', ['learning' => $learning->page($user, $page, ['filter' => $valid['filter'] ?? 'current', 'search' => trim($valid['search'] ?? ''), 'locale' => $valid['locale'] ?? 'all', 'sort' => $valid['sort'] ?? 'recent'])]);
    }

    public function results(Request $request, ClientLearningResults $results, ClientLearning $learning, ClientLanding $landing): Response
    {
        $user = $this->user($request);
        abort_unless($learning->available($user), 404);
        $valid = $request->validate(['grant' => ['nullable', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:100'], 'coursePage' => ['nullable', 'integer', 'min:1', 'max:1000'], 'page' => ['nullable', 'integer', 'min:1', 'max:1000'], 'tab' => ['nullable', 'in:results,certificates,transcript']]);
        $data = $results->read($user, isset($valid['grant']) ? (int) $valid['grant'] : null, trim($valid['search'] ?? ''), (int) ($valid['coursePage'] ?? 1), (int) ($valid['page'] ?? 1), $valid['tab'] ?? 'results');
        abort_if($data === null, 404);
        if ($request->expectsJson()) {
            return response()->json($data)->withHeaders(self::HEADERS);
        }

        return $this->render($request, $user, $landing, 'portal/learning-results', ['results' => $data]);
    }

    public function calendar(Request $request, ClientLearning $learning, ClientLanding $landing): Response
    {
        $user = $this->user($request);
        abort_unless($learning->available($user), 404);
        try {
            $timezone = $request->query('timezone', $user->timezone);
            $view = $request->query('view', 'month');
            if (! is_string($timezone) || ! in_array($timezone, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true) || ! is_string($view)) {
                throw new InvalidArgumentException;
            }
            $today = now($timezone)->toDateString();
            $anchor = $request->query('anchor', $today);
            if (! is_string($anchor)) {
                throw new InvalidArgumentException;
            }
            $period = CalendarPeriod::resolve($anchor, $view);
        } catch (InvalidArgumentException) {
            return response(__('Choose a valid calendar date or view.'), 422, self::HEADERS);
        }
        $agenda = $learning->agenda($user, $period->window, $timezone);
        $projects = $landing->projects($user->id);
        $entries = $agenda['entries'];
        foreach ($projects as $project) {
            if ($project->due === null || $project->stage === 'Complete' || ! $period->window->contains($project->due)) {
                continue;
            }
            $entries[] = ['key' => 'project-'.$project->url, 'kind' => 'delivery', 'date' => $project->due, 'title' => $project->name, 'course' => null, 'timezone' => null, 'startUtc' => null, 'endUtc' => null, 'deadlineUtc' => null, 'href' => $project->url, 'status' => 'pending', 'mode' => null, 'icsHref' => null];
        }
        usort($entries, fn ($a, $b) => [$a['date'], $a['startUtc'] ?? $a['deadlineUtc'] ?? '', $a['key']] <=> [$b['date'], $b['startUtc'] ?? $b['deadlineUtc'] ?? '', $b['key']]);
        $response = Inertia::render('portal/learning-calendar', ['calendar' => ['today' => $today, 'anchor' => $anchor, 'view' => $view, 'timezone' => $timezone, 'first' => $period->window->first, 'last' => $period->window->last, 'previous' => $period->previous, 'next' => $period->next, 'entries' => $entries, 'truncated' => $agenda['truncated']], 'projects' => $projects, 'commerceOrdersUrl' => PublicCommerce::ordersUrl($user)])->toResponse($request);
        $response->headers->add(self::HEADERS);

        return $response;
    }

    public function session(Request $request, string $grant, string $session, ClientLearning $learning, ClientLanding $landing): Response
    {
        $user = $this->user($request);
        $row = $learning->session($user, (int) $grant, (int) $session);
        abort_if($row === null, 404);

        return $this->render($request, $user, $landing, 'portal/learning-session', ['session' => $row]);
    }

    public function ics(Request $request, string $grant, string $session, ClientLearning $learning): Response
    {
        $row = $learning->session($this->user($request), (int) $grant, (int) $session);
        abort_if($row === null || $row['state'] !== 'scheduled', 404);
        $escape = fn (string $value) => str_replace(['\\', ';', ',', "\r\n", "\r", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'], $value);
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Elcomware//Learning//EN', 'BEGIN:VEVENT', 'UID:learning-'.$row['id'].'-'.$row['grantId'].'@elcomware.com', 'DTSTAMP:'.gmdate('Ymd\THis\Z'), 'DTSTART:'.Carbon::parse($row['startsAt'])->utc()->format('Ymd\THis\Z'), 'DTEND:'.Carbon::parse($row['endsAt'])->utc()->format('Ymd\THis\Z'), 'SUMMARY:'.$escape($row['title']), 'END:VEVENT', 'END:VCALENDAR'];

        $folded = [];
        foreach ($lines as $line) {
            while (strlen($line) > 75) {
                $chunk = mb_strcut($line, 0, 75, 'UTF-8');
                $folded[] = $chunk;
                $line = ' '.substr($line, strlen($chunk));
            }
            $folded[] = $line;
        }

        return response(implode("\r\n", $folded)."\r\n", 200, self::HEADERS + ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename="learning-session-'.$row['id'].'.ics"']);
    }

    public function show(Request $request, string $grant, ClientLearning $learning, ClientLanding $landing): Response
    {
        $user = $this->user($request);
        $valid = $request->validate(['node' => ['nullable', 'integer', 'min:1'], 'locale' => ['nullable', 'string', 'max:24']]);
        $course = $learning->course($user, (int) $grant, isset($valid['node']) ? (int) $valid['node'] : null, $valid['locale'] ?? null);
        abort_if($course === null, 404);

        return $this->render($request, $user, $landing, 'portal/learning-course', ['course' => $course]);
    }

    public function transcript(Request $request, string $grant, ClientLearning $learning, ClientLanding $landing): Response
    {
        $user = $this->user($request);
        $row = $learning->transcript($user, (int) $grant, max(1, min(1000, $request->integer('page', 1))));
        abort_if($row === null, 404);
        if ($request->expectsJson()) {
            return response()->json($row)->withHeaders(self::HEADERS);
        }
        if ($request->boolean('print')) {
            return response()->view('learning-transcript-print', ['transcript' => $row, 'preview' => $request->boolean('preview')])->withHeaders(self::HEADERS);
        }

        return $this->render($request, $user, $landing, 'portal/learning-transcript', ['transcript' => $row]);
    }

    public function record(Request $request, string $record, ClientLearning $learning, ClientLanding $landing): Response
    {
        $user = $this->user($request);
        $row = $learning->record($user, (int) $record);
        abort_if($row === null, 404);

        return $this->render($request, $user, $landing, 'portal/learning-record', ['record' => $row]);
    }

    public function certificate(Request $request, string $record, string $credential, ClientLearning $learning): Response
    {
        $response = $learning->certificate($this->user($request), (int) $record, (int) $credential, $request->boolean('preview'));
        abort_if($response === null, 404);
        $response->headers->add(self::HEADERS);

        return $response;
    }

    public function complete(Request $request, string $grant, string $node, ClientLearning $learning): RedirectResponse
    {
        $user = $this->user($request);
        $valid = $request->validate(['locale' => ['nullable', 'string', 'max:24']]);
        abort_unless($learning->complete($user, (int) $grant, (int) $node, $valid['locale'] ?? null), 404);

        return to_route('portal.learning.course', ['grant' => $grant, 'node' => $node, 'locale' => $valid['locale'] ?? null]);
    }

    public function cover(Request $request, string $grant, ClientLearning $learning): Response
    {
        $user = $this->user($request);
        $validated = $request->validate(['locale' => ['nullable', 'string', 'max:24']]);
        $response = $learning->cover($user, (int) $grant, $validated['locale'] ?? null);
        abort_if($response === null, 404);
        $response->headers->add(self::HEADERS);

        return $response;
    }

    public function download(Request $request, string $grant, string $node, string $resource, ClientLearning $learning): Response
    {
        $user = $this->user($request);
        abort_if($request->headers->has('Range'), 404);
        $valid = $request->validate(['locale' => ['required', 'string', 'max:24']]);
        $response = $learning->download($user, (int) $grant, (int) $node, $valid['locale'], (int) $resource);
        abort_if($response === null, 404);
        $response->headers->add(self::HEADERS);

        return $response;
    }

    public function captions(Request $request, string $grant, string $node, string $resource, string $track, ClientLearning $learning): Response
    {
        $valid = $request->validate(['locale' => ['required', 'string', 'max:24']]);
        $response = $learning->captions($this->user($request), (int) $grant, (int) $node, $valid['locale'], (int) $resource, (int) $track);
        abort_if($response === null, 404);
        $response->headers->add(self::HEADERS);

        return $response;
    }

    public function playback(Request $request, string $grant, string $node, string $resource, ClientLearning $learning): Response
    {
        $user = $this->user($request);
        $valid = $request->validate(['locale' => ['required', 'string', 'max:24']]);
        $response = $learning->playback($user, (int) $grant, (int) $node, $valid['locale'], (int) $resource, $request->header('If-Range') === null ? $request->header('Range') : null);
        abort_if($response === null, 404);
        $response->headers->add(self::HEADERS);

        return $response;
    }

    public function saveNote(Request $request, string $grant, string $node, ClientLearning $learning): Response
    {
        $user = $this->user($request);
        try {
            $valid = Validator::make($request->only('body', 'revision'), ['body' => ['present', 'nullable', 'string', 'max:12000'], 'revision' => ['required', 'integer', 'min:0', 'max:2147483646']])->validate();
            $note = $learning->saveNote($user, (int) $grant, (int) $node, $valid['body'] ?? '', (int) $valid['revision']);
            abort_if($note === null, 404);

            return response()->json($note, 200, self::HEADERS);
        } catch (ValidationException $e) {
            // Private notes are never flashed as old input, even on a non-JSON request.
            return response()->json(['errors' => $e->errors()], 422, self::HEADERS);
        }
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasVerifiedEmail(), 404);

        return $user;
    }

    /** @param array<string,mixed> $props */
    private function render(Request $request, User $user, ClientLanding $landing, string $page, array $props): Response
    {
        $response = Inertia::render($page, $props + ['projects' => $landing->projects($user->id), 'commerceOrdersUrl' => PublicCommerce::ordersUrl($user)])->toResponse($request);
        $response->headers->add(self::HEADERS);

        return $response;
    }
}
