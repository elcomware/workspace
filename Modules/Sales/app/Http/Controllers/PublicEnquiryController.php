<?php

namespace Modules\Sales\Http\Controllers;

use App\Contracts\Marketing\CampaignDirectory;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Sales\Actions\CaptureEnquiry;

final class PublicEnquiryController
{
    public function store(Request $request, Organization $organization, CaptureEnquiry $action, CampaignDirectory $campaigns): JsonResponse|RedirectResponse
    {
        $request->validate([
            'site_id' => ['nullable', 'integer', 'min:1'],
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

        $code = $request->input('campaignCode');
        $campaignId = is_string($code) && strlen($code) === 36 && Str::isUuid($code, 4)
            ? $campaigns->resolvePublicCode($organization->id, $code)
            : null;

        $action->handle($organization, null, [
            'site_id' => $request->filled('site_id') ? $request->integer('site_id') : null,
            'contact_id' => null,
            'campaign_id' => $campaignId,
            'sender' => $request->string('sender')->toString(),
            'email' => $request->string('email')->toString(),
            'needs' => $request->string('needs')->toString(),
            'answers' => $answers,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['received' => true], 201)->header('Cache-Control', 'no-store');
        }

        return back()->with('status', 'Your brief has been received.');
    }
}
