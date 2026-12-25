<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Learning\ClientAssessments;
use App\Contracts\Portal\ClientLanding;
use App\Models\User;
use App\Support\PublicCommerce;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class ClientAssessmentController
{
    public function show(Request $request, string $grant, string $version, ClientAssessments $assessments, ClientLanding $landing): Response
    {
        $user = $this->user($request);
        $valid = $request->validate(['locale' => ['nullable', 'string', 'max:24']]);
        $assessment = $assessments->view($user, (int) $grant, (int) $version, $valid['locale'] ?? null);
        abort_if($assessment === null, 404);
        $response = Inertia::render('portal/learning-assessment', ['assessment' => $assessment, 'projects' => $landing->projects($user->id), 'commerceOrdersUrl' => PublicCommerce::ordersUrl($user)])->toResponse($request);
        $response->headers->add(['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer']);

        return $response;
    }

    public function start(Request $request, string $grant, string $version, ClientAssessments $assessments): RedirectResponse
    {
        $user = $this->user($request);
        $valid = $request->validate(['locale' => ['required', 'string', 'max:24']]);
        abort_unless($assessments->start($user, (int) $grant, (int) $version, $valid['locale']), 404);

        return to_route('portal.learning.assessment', ['grant' => $grant, 'version' => $version, 'locale' => $valid['locale']]);
    }

    public function draft(Request $request, string $grant, string $version, string $attempt, ClientAssessments $assessments): Response
    {
        $user = $this->user($request);
        try {
            $valid = Validator::make($request->only('answers', 'revision'), ['answers' => ['present', 'array', 'max:100'], 'revision' => ['required', 'integer', 'min:0']])->validate();
            abort_unless($assessments->draft($user, (int) $grant, (int) $version, (int) $attempt, (int) $valid['revision'], $valid['answers']), 404);
        } catch (ValidationException $e) {
            return $request->expectsJson() ? response()->json(['errors' => $e->errors()], 422) : to_route('portal.learning.assessment', ['grant' => $grant, 'version' => $version])->withErrors($e->errors());
        }

        return to_route('portal.learning.assessment', ['grant' => $grant, 'version' => $version]);
    }

    public function submit(Request $request, string $grant, string $version, string $attempt, ClientAssessments $assessments): Response
    {
        $user = $this->user($request);
        try {
            $valid = Validator::make($request->only('answers'), ['answers' => ['required', 'array', 'max:100']])->validate();
            abort_unless($assessments->submit($user, (int) $grant, (int) $version, (int) $attempt, $valid['answers']), 404);
        } catch (ValidationException $e) {
            // Never flash potentially private assessment answers into the session.
            return $request->expectsJson() ? response()->json(['errors' => $e->errors()], 422) : to_route('portal.learning.assessment', ['grant' => $grant, 'version' => $version])->withErrors($e->errors());
        }

        return to_route('portal.learning.assessment', ['grant' => $grant, 'version' => $version]);
    }

    public function evidence(Request $request, string $grant, string $version, string $attempt, ClientAssessments $assessments): Response
    {
        $user = $this->user($request);
        try {
            $valid = Validator::make($request->all(), ['question' => ['required', 'string', 'max:48'], 'file' => ['required', 'file', 'max:8192']])->validate();
            $file = $request->file('file');
            abort_unless($file instanceof UploadedFile, 422);
            $row = $assessments->uploadEvidence($user, (int) $grant, (int) $version, (int) $attempt, $valid['question'], $file);
            abort_if($row === null, 404);

            return response()->json($row, 201)->header('Cache-Control', 'private, no-store');
        } catch (ValidationException $e) {
            return response()->json(['errors' => $e->errors()], 422);
        }
    }

    public function downloadEvidence(Request $request, string $grant, string $version, string $attempt, string $key, ClientAssessments $assessments): Response
    {
        $response = $assessments->downloadEvidence($this->user($request), (int) $grant, (int) $version, (int) $attempt, $key);
        abort_if($response === null, 404);

        return $response;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasVerifiedEmail(), 404);

        return $user;
    }
}
