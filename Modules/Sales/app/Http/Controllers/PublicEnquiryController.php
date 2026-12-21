<?php

namespace Modules\Sales\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Sales\Actions\CaptureEnquiry;

final class PublicEnquiryController
{
    public function store(Request $request, Organization $organization, CaptureEnquiry $action): JsonResponse|RedirectResponse
    {
        $request->validate([
            'site_id' => ['nullable', 'integer', 'min:1'],
            'campaign_id' => ['nullable', 'integer', 'min:1'],
            'sender' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:254'],
            'needs' => ['required', 'string', 'max:10000'],
            'answers' => ['nullable', 'array', 'max:50'],
            'answers.*.question_id' => ['required_with:answers', 'integer', 'min:1'],
            'answers.*.response' => ['present'],
        ]);

        /** @var array<int, array{question_id: int, response: mixed}> $answers */
        $answers = [];
        $rawAnswers = $request->input('answers', []);
        if (is_array($rawAnswers)) {
            foreach ($rawAnswers as $row) {
                if (! is_array($row) || ! isset($row['question_id']) || ! is_numeric($row['question_id'])) {
                    continue;
                }
                $answers[] = [
                    'question_id' => (int) $row['question_id'],
                    'response' => $row['response'] ?? null,
                ];
            }
        }

        $enquiry = $action->handle($organization, null, [
            'site_id' => $request->filled('site_id') ? $request->integer('site_id') : null,
            'contact_id' => null,
            'campaign_id' => $request->filled('campaign_id') ? $request->integer('campaign_id') : null,
            'sender' => $request->string('sender')->toString(),
            'email' => $request->string('email')->toString(),
            'needs' => $request->string('needs')->toString(),
            'answers' => $answers,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'id' => $enquiry->id,
                'status' => $enquiry->status,
            ], 201);
        }

        return back()->with('status', 'Your brief has been received.');
    }
}
