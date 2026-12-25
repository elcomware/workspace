<?php

namespace Modules\Learning\Services;

use App\Contracts\Learning\PublicCredentialVerification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Learning\Models\LearningCompletionRecord;
use Modules\Learning\Models\LearningCredential;
use Symfony\Component\HttpFoundation\Response;

final readonly class CredentialDirectory implements PublicCredentialVerification
{
    public function __construct(private CompletionEvidence $evidence, private CredentialStatus $status) {}

    /** @return list<array<string,mixed>> */
    public function forRecord(LearningCompletionRecord $record): array
    {
        $credentials = LearningCredential::query()->where('organization_id', $record->organization_id)->where('completion_record_id', $record->id)->orderByDesc('revision')->limit(20)->get();
        if ($credentials->isEmpty()) {
            return [];
        }
        $revisions = $this->evidence->revisions($record->organization_id, array_values($credentials->map(fn (LearningCredential $row) => $row->snapshot['evidence'])->all()));
        $events = DB::table('learning_credential_events')->where('organization_id', $record->organization_id)->whereIn('credential_id', $credentials->pluck('id'))->get(['credential_id', 'kind'])->groupBy('credential_id');
        $rows = [];
        foreach ($credentials as $row) {
            $kinds = $events->get($row->id)?->pluck('kind')->all() ?? [];
            $changed = $this->evidence->changed($row->snapshot['evidence'], $revisions);
            $status = in_array('withdrawn', $kinds, true) ? 'withdrawn' : (in_array('superseded', $kinds, true) ? 'superseded' : ($row->state === 'ready' ? ($changed ? 'review_required' : 'valid') : $row->state));
            $rows[] = ['id' => $row->id, 'reference' => $row->reference, 'state' => $row->state, 'status' => $status, 'reviewNeeded' => $status === 'review_required', 'issuedAt' => $row->issued_at->toIso8601String(), 'checksum' => $row->checksum, 'bytes' => $row->bytes, 'verificationPath' => '/'.(str_starts_with($row->snapshot['locale'], 'fr') ? 'fr' : 'en').'/verify/certificate/'.$row->reference];
        }

        return $rows;
    }

    public function verify(string $reference): ?array
    {
        $credential = LearningCredential::query()->where('reference', $reference)->where('state', 'ready')->first();
        if ($credential === null) {
            return null;
        }

        $status = $this->status->current($credential);
        if ($status === 'valid' && ($credential->storage_key === null || ! Storage::disk('local')->exists($credential->storage_key))) {
            $status = 'unavailable';
        }

        return ['reference' => $credential->reference, 'issuer' => $credential->snapshot['brand']['name'] ?? $credential->snapshot['issuer'], 'status' => $status, 'issued' => $credential->issued_at->format('Y-m-d'), 'checksum' => $credential->checksum];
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
