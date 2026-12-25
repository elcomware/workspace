<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Learning\ClientLearning;
use App\Contracts\Portal\ClientLanding;
use App\Models\User;
use App\Support\PublicCommerce;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class ClientLearningController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff'];

    public function index(Request $request, ClientLearning $learning, ClientLanding $landing): Response
    {
        $user = $this->user($request);
        $page = max(1, min(100, $request->integer('page', 1)));
        abort_unless($learning->available($user), 404);

        return $this->render($request, $user, $landing, 'portal/learning-home', ['learning' => $learning->page($user, $page)]);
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
            return response()->view('learning-transcript-print', ['transcript' => $row])->withHeaders(self::HEADERS);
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
        $response = $learning->certificate($this->user($request), (int) $record, (int) $credential);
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
