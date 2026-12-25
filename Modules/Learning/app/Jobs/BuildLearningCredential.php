<?php

namespace Modules\Learning\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Learning\Models\LearningCredential;
use Modules\Learning\Services\CertificatePdf;
use Modules\Learning\Services\PrivateLearningArtifacts;

final class BuildLearningCredential implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $credentialId) {}

    public function handle(CertificatePdf $renderer): void
    {
        $path = null;
        try {
            DB::transaction(function () use ($renderer, &$path): void {
                $credential = LearningCredential::query()->whereKey($this->credentialId)->lockForUpdate()->first();
                if ($credential === null || $credential->state !== 'pending') {
                    return;
                }
                $pdf = $renderer->render($credential);
                if (strlen($pdf) > PrivateLearningArtifacts::CERTIFICATE_MAX_BYTES || ! str_starts_with($pdf, '%PDF-')) {
                    throw new \RuntimeException('Certificate output is invalid.');
                }
                $path = 'learning-certificates/'.$credential->organization_id.'/'.$credential->reference.'-'.Str::ulid().'.pdf';
                if (! Storage::disk('local')->put($path, $pdf)) {
                    throw new \RuntimeException('Certificate storage unavailable.');
                }
                $credential->update(['state' => 'ready', 'storage_key' => $path, 'checksum' => hash('sha256', $pdf), 'bytes' => strlen($pdf)]);
                $event = DB::table('learning_credential_events')->where('organization_id', $credential->organization_id)->where('credential_id', $credential->id)->where('kind', 'replacement_requested')->first();
                if ($event !== null) {
                    DB::table('learning_credential_events')->insert(['organization_id' => $credential->organization_id, 'credential_id' => $event->related_credential_id, 'actor_id' => $event->actor_id, 'related_credential_id' => $credential->id, 'kind' => 'superseded', 'reason' => $event->reason, 'created_at' => now(), 'updated_at' => now()]);
                }
            });
        } catch (\Throwable $e) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    public function failed(?\Throwable $exception): void
    {
        LearningCredential::query()->whereKey($this->credentialId)->where('state', 'pending')->update(['state' => 'failed']);
    }
}
