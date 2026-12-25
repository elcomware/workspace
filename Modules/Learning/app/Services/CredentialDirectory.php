<?php

namespace Modules\Learning\Services;

use Illuminate\Support\Facades\Storage;
use Modules\Learning\Models\LearningCompletionRecord;
use Modules\Learning\Models\LearningCredential;
use Symfony\Component\HttpFoundation\Response;

final readonly class CredentialDirectory
{
    public function __construct(private CompletionEvidence $evidence) {}

    /** @return list<array<string,mixed>> */
    public function forRecord(LearningCompletionRecord $record): array
    {
        $review = $this->evidence->reviewNeeded($record);

        return array_values(LearningCredential::query()->where('organization_id', $record->organization_id)->where('completion_record_id', $record->id)->orderByDesc('revision')->limit(20)->get()->map(fn (LearningCredential $credential) => ['id' => $credential->id, 'reference' => $credential->reference, 'state' => $credential->state, 'reviewNeeded' => $review, 'issuedAt' => $credential->issued_at->toIso8601String(), 'checksum' => $credential->checksum, 'bytes' => $credential->bytes])->all());
    }

    public function download(LearningCompletionRecord $record, int $credentialId): ?Response
    {
        $credential = LearningCredential::query()->where('organization_id', $record->organization_id)->where('completion_record_id', $record->id)->where('state', 'ready')->whereKey($credentialId)->first();
        if ($credential === null || $credential->storage_key === null || ! Storage::disk('local')->exists($credential->storage_key)) {
            return null;
        }
        $pdf = Storage::disk('local')->get($credential->storage_key);
        if ($pdf === null || $credential->checksum === null || ! hash_equals($credential->checksum, hash('sha256', $pdf))) {
            return null;
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="certificate-'.$credential->reference.'.pdf"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex']);
    }
}
