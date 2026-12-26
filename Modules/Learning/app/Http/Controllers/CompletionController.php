<?php

namespace Modules\Learning\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Learning\Actions\IssueLearningCredential;
use Modules\Learning\Actions\RecordLearningCompletion;
use Modules\Learning\Actions\ReissueLearningCredential;
use Modules\Learning\Actions\WithdrawLearningCredential;
use Modules\Learning\Models\LearningCompletionRecord;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Services\CertificateDesigns;
use Modules\Learning\Services\CertificateDesk;
use Modules\Learning\Services\CompletionEvidence;
use Modules\Learning\Services\CredentialDirectory;
use Modules\Learning\Services\LearnerDesk;
use Modules\Learning\Services\LearningRegister;
use Modules\Learning\Services\LearningTranscript;
use Symfony\Component\HttpFoundation\Response;

final readonly class CompletionController
{
    public function __construct(private AccessControl $access) {}

    public function index(Request $request, Organization $organization, LearningRegister $register, LearnerDesk $desk): Response
    {
        $actor = $this->actor($request, $organization);
        $valid = $request->validate(['view' => ['nullable', 'in:learners,enrolments'], 'search' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', 'in:all,active,suspended,revoked,expired,not_started'], 'page' => ['nullable', 'integer', 'min:1', 'max:1000'], 'perPage' => ['nullable', 'integer', 'in:10,20,50'], 'learner' => ['nullable', 'integer', 'min:1'], 'grant' => ['nullable', 'integer', 'min:1'], 'tab' => ['nullable', 'in:enrolments,results,documents,history'], 'detailPage' => ['nullable', 'integer', 'min:1', 'max:1000'], 'tabPage' => ['nullable', 'integer', 'min:1', 'max:1000']]);
        $search = trim($valid['search'] ?? '');
        $state = $valid['state'] ?? 'all';
        $page = (int) ($valid['page'] ?? 1);
        $perPage = (int) ($valid['perPage'] ?? 20);
        $rows = $request->expectsJson() && ($valid['view'] ?? 'enrolments') === 'enrolments'
            ? $register->load($organization, $search, $state, $page, $perPage)
            : $desk->load($organization, $actor, $search, $state, $page, $perPage, isset($valid['learner']) ? (int) $valid['learner'] : null, isset($valid['grant']) ? (int) $valid['grant'] : null, $valid['tab'] ?? 'enrolments', (int) ($valid['detailPage'] ?? 1), (int) ($valid['tabPage'] ?? 1));
        $headers = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex'];
        if ($request->expectsJson()) {
            return response()->json($rows)->withHeaders($headers);
        }
        $response = Inertia::render('learning/records', ['organization' => ['id' => $organization->id, 'slug' => $organization->slug, 'name' => $organization->name], 'register' => $rows])->toResponse($request);
        $response->headers->add($headers);

        return $response;
    }

    public function designs(Request $request, Organization $organization, CertificateDesigns $designs): Response
    {
        $this->actor($request, $organization);
        $data = $designs->studio($organization, max(1, min(1000, $request->integer('page', 1))));
        $headers = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex'];
        if ($request->expectsJson()) {
            return response()->json($data)->withHeaders($headers);
        }

        $response = Inertia::render('learning/certificate-templates', ['organization' => ['id' => $organization->id, 'slug' => $organization->slug, 'name' => $organization->name], 'studio' => $data])->toResponse($request);
        $response->headers->add($headers);

        return $response;
    }

    public function publishDesign(Request $request, Organization $organization, CertificateDesigns $designs): RedirectResponse
    {
        $actor = $this->actor($request, $organization);
        $valid = $request->validate(['label' => ['required', 'string', 'max:100'], 'palette' => ['required', 'in:classic,teal,navy,plum'], 'expectedVersion' => ['required', 'integer', 'min:0']]);
        $designs->publish($organization, $actor, $valid['label'], $valid['palette'], (int) $valid['expectedVersion']);

        return to_route('learning.certificate-templates.index', ['organization' => $organization->slug]);
    }

    public function designPreview(Request $request, Organization $organization, string $palette, CertificateDesigns $designs): Response
    {
        $this->actor($request, $organization);
        $valid = $request->validate(['locale' => ['nullable', 'in:en,fr']]);
        $image = $designs->preview($organization, $palette, $valid['locale'] ?? 'en');
        abort_if($image === null, 404);

        return response($image, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer']);
    }

    public function certificates(Request $request, Organization $organization, CertificateDesk $desk): Response
    {
        $this->actor($request, $organization);
        $valid = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', 'in:all,unissued,pending,failed,ready,withdrawn'], 'page' => ['nullable', 'integer', 'min:1', 'max:1000'], 'grant' => ['nullable', 'integer', 'min:1']]);
        $data = $desk->load($organization, trim($valid['search'] ?? ''), $valid['state'] ?? 'all', (int) ($valid['page'] ?? 1), isset($valid['grant']) ? (int) $valid['grant'] : null);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex'];
        if ($request->expectsJson()) {
            return response()->json($data)->withHeaders($headers);
        }
        $response = Inertia::render('learning/certificates', ['organization' => ['id' => $organization->id, 'slug' => $organization->slug, 'name' => $organization->name], 'desk' => $data])->toResponse($request);
        $response->headers->add($headers);

        return $response;
    }

    public function show(Request $request, Organization $organization, string $grant, CompletionEvidence $evidence, CredentialDirectory $credentials): Response
    {
        $this->actor($request, $organization);
        $row = LearningGrant::query()->where('organization_id', $organization->id)->whereKey((int) $grant)->firstOrFail();
        $offering = LearningOffering::query()->where('organization_id', $organization->id)->whereKey($row->offering_id)->firstOrFail();
        $learner = User::query()->whereKey($row->user_id)->firstOrFail();
        $record = LearningCompletionRecord::query()->where('organization_id', $organization->id)->where('grant_id', $row->id)->first();
        $response = Inertia::render('learning/completion', ['organization' => ['id' => $organization->id, 'slug' => $organization->slug, 'name' => $organization->name], 'grant' => ['id' => $row->id, 'learner' => $learner->name, 'offeringId' => $offering->id, 'course' => $offering->title], 'completion' => $evidence->evaluate($row), 'record' => $record === null ? null : ['reference' => $record->reference, 'recordedAt' => $record->recorded_at->toIso8601String(), 'evidence' => $record->evidence, 'reviewNeeded' => $evidence->reviewNeeded($record)], 'credentials' => $record === null ? [] : $credentials->forRecord($record)])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function transcript(Request $request, Organization $organization, string $grant, LearningTranscript $transcripts): Response
    {
        $this->actor($request, $organization);
        $row = LearningGrant::query()->where('organization_id', $organization->id)->whereKey((int) $grant)->firstOrFail();
        $report = $transcripts->report($row, max(1, min(1000, $request->integer('page', 1))));
        $headers = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer'];
        if ($request->expectsJson()) {
            return response()->json($report)->withHeaders($headers);
        }
        if ($request->boolean('print')) {
            return response()->view('learning-transcript-print', ['transcript' => $report])->withHeaders($headers);
        }

        $response = Inertia::render('learning/transcript', ['organization' => ['id' => $organization->id, 'slug' => $organization->slug, 'name' => $organization->name], 'transcript' => $report])->toResponse($request);
        $response->headers->add($headers);

        return $response;
    }

    public function record(Request $request, Organization $organization, string $grant, RecordLearningCompletion $record): RedirectResponse
    {
        $record->handle($organization, $this->actor($request, $organization), (int) $grant);

        return to_route('learning.completions.show', ['organization' => $organization->slug, 'grant' => $grant]);
    }

    public function certificate(Request $request, Organization $organization, string $grant, IssueLearningCredential $issue): RedirectResponse
    {
        $actor = $this->actor($request, $organization);
        $record = LearningCompletionRecord::query()->where('organization_id', $organization->id)->where('grant_id', (int) $grant)->firstOrFail();
        $issue->handle($organization, $actor, $record->id);

        return to_route('learning.completions.show', ['organization' => $organization->slug, 'grant' => $grant]);
    }

    public function downloadCertificate(Request $request, Organization $organization, string $grant, string $credential, CredentialDirectory $credentials): Response
    {
        $this->actor($request, $organization);
        $record = LearningCompletionRecord::query()->where('organization_id', $organization->id)->where('grant_id', (int) $grant)->firstOrFail();
        $response = $credentials->download($record, (int) $credential, $request->boolean('preview'));
        abort_if($response === null, 404);

        return $response;
    }

    public function reissueCertificate(Request $request, Organization $organization, string $grant, ReissueLearningCredential $reissue): Response
    {
        $actor = $this->actor($request, $organization);
        $record = LearningCompletionRecord::query()->where('organization_id', $organization->id)->where('grant_id', (int) $grant)->firstOrFail();
        try {
            $valid = Validator::make($request->only('credential', 'reason'), ['credential' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:1000']])->validate();
            $reissue->handle($organization, $actor, $record->id, (int) $valid['credential'], $valid['reason']);
        } catch (ValidationException $e) {
            return $request->expectsJson() ? response()->json(['errors' => $e->errors()], 422) : back()->withErrors($e->errors());
        }

        return to_route('learning.completions.show', ['organization' => $organization->slug, 'grant' => $grant]);
    }

    public function withdrawCertificate(Request $request, Organization $organization, string $grant, WithdrawLearningCredential $withdraw): Response
    {
        $actor = $this->actor($request, $organization);
        $record = LearningCompletionRecord::query()->where('organization_id', $organization->id)->where('grant_id', (int) $grant)->firstOrFail();
        try {
            $valid = Validator::make($request->only('credential', 'reason'), ['credential' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:1000']])->validate();
            $withdraw->handle($organization, $actor, $record->id, (int) $valid['credential'], $valid['reason']);
        } catch (ValidationException $e) {
            return $request->expectsJson() ? response()->json(['errors' => $e->errors()], 422) : back()->withErrors($e->errors());
        }

        return to_route('learning.completions.show', ['organization' => $organization->slug, 'grant' => $grant]);
    }

    private function actor(Request $request, Organization $organization): Membership
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->hasPermission($user, $organization, 'learning.manage'), 403);
        $member = $this->access->activeMembership($user, $organization);
        abort_if($member === null, 403);

        return $member;
    }
}
