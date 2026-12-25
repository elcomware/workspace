<?php

namespace Modules\Learning\Services;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Learning\Models\LearningAssessmentVersion;
use Modules\Learning\Models\LearningAttempt;
use Modules\Learning\Models\LearningAttemptEvidence;
use Modules\Learning\Models\LearningGrant;
use Symfony\Component\HttpFoundation\Response;

final readonly class AttemptEvidence
{
    private const MAX_BYTES = PrivateLearningArtifacts::EVIDENCE_MAX_BYTES;

    private const MAX_ATTEMPT_BYTES = 80 * 1024 * 1024;

    private const TYPES = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg'];

    public function __construct(private LearnerAccess $access, private PrivateLearningArtifacts $artifacts) {}

    /** @return array<string,mixed>|null */
    public function upload(User $user, int $grantId, int $versionId, int $attemptId, string $question, UploadedFile $file): ?array
    {
        $stored = null;
        try {
            return DB::transaction(function () use ($user, $grantId, $versionId, $attemptId, $question, $file, &$stored): ?array {
                $locked = LearningGrant::query()->where('user_id', $user->id)->whereKey($grantId)->lockForUpdate()->first();
                $grant = $locked === null ? null : $this->access->active($user, $grantId);
                if ($grant === null) {
                    return null;
                }
                $attempt = LearningAttempt::query()->where('organization_id', $grant->organization_id)->where('grant_id', $grantId)->where('version_id', $versionId)->where('user_id', $user->id)->whereKey($attemptId)->lockForUpdate()->first();
                if ($attempt === null) {
                    return null;
                }
                if ($attempt->state !== 'started' || ($attempt->deadline_at !== null && $attempt->deadline_at <= now())) {
                    $this->invalid();
                }
                $version = LearningAssessmentVersion::query()->where('organization_id', $grant->organization_id)->whereKey($versionId)->firstOrFail();
                $allowed = false;
                foreach ($version->definition['sections'] as $section) {
                    foreach ($section['questions'] as $q) {
                        $allowed = $allowed || ($q['id'] === $question && $q['type'] === 'file');
                    }
                }
                $size = $file->getSize();
                $mime = $file->getMimeType();
                if (! $allowed || ! $file->isValid() || $size === false || $size < 1 || $size > self::MAX_BYTES || ! isset(self::TYPES[$mime])) {
                    $this->invalid();
                }
                $checksum = hash_file('sha256', $file->getPathname());
                if ($checksum === false) {
                    $this->invalid();
                }
                $query = LearningAttemptEvidence::query()->where('organization_id', $grant->organization_id)->where('attempt_id', $attemptId);
                $existing = (clone $query)->where('question_key', $question)->where('checksum', $checksum)->first();
                if ($existing !== null) {
                    if ($this->artifacts->evidence($existing)['status'] !== 'valid') {
                        $this->invalid();
                    }

                    return $this->metadata($existing);
                }
                if ((clone $query)->count() >= 30 || (clone $query)->sum('bytes') + $size > self::MAX_ATTEMPT_BYTES) {
                    throw ValidationException::withMessages(['evidence' => __('This attempt has reached its evidence storage limit.')]);
                }
                $key = (string) Str::ulid();
                $path = 'learning-evidence/'.$grant->organization_id.'/'.$attemptId.'/'.$key.'.'.self::TYPES[$mime];
                $stored = Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));
                if ($stored !== $path) {
                    $this->invalid();
                }
                $name = Str::limit(preg_replace('/[\p{C}\/\\\\]/u', '', $file->getClientOriginalName()) ?? '', 140, '');
                $row = LearningAttemptEvidence::query()->create(['organization_id' => $grant->organization_id, 'attempt_id' => $attemptId, 'question_key' => $question, 'public_key' => $key, 'name' => $name === '' ? 'evidence.'.self::TYPES[$mime] : $name, 'mime' => $mime, 'bytes' => $size, 'checksum' => $checksum, 'storage_key' => $path]);

                return $this->metadata($row);
            });
        } catch (\Throwable $e) {
            if (is_string($stored)) {
                Storage::disk('local')->delete($stored);
            }
            throw $e;
        }
    }

    /** @return array<string,mixed> */
    public function metadata(LearningAttemptEvidence $row): array
    {
        return ['key' => $row->public_key, 'question' => $row->question_key, 'name' => $row->name, 'bytes' => $row->bytes];
    }

    /** @return list<array<string,mixed>> */
    public function files(LearningAttempt $attempt): array
    {
        return array_values(LearningAttemptEvidence::query()->where('organization_id', $attempt->organization_id)->where('attempt_id', $attempt->id)->orderByDesc('id')->limit(30)->get()->map(fn (LearningAttemptEvidence $row) => $this->metadata($row))->all());
    }

    /**
     * @param  array<string,mixed>  $definition
     * @param  array<string,mixed>  $answers
     */
    public function verify(LearningAttempt $attempt, array $definition, array $answers, bool $checkBytes = true): void
    {
        $expected = [];
        foreach ($definition['sections'] as $section) {
            foreach ($section['questions'] as $q) {
                if ($q['type'] === 'file' && isset($answers[$q['id']]) && $answers[$q['id']] !== '') {
                    $expected[$q['id']] = $answers[$q['id']];
                }
            }
        }
        if ($expected === []) {
            return;
        }
        $rows = LearningAttemptEvidence::query()->where('organization_id', $attempt->organization_id)->where('attempt_id', $attempt->id)->whereIn('public_key', array_values($expected))->get()->keyBy('public_key');
        foreach ($expected as $question => $key) {
            $row = $rows->get($key);
            if ($row === null || $row->question_key !== $question || ($checkBytes ? $this->artifacts->evidence($row)['status'] !== 'valid' : ! Storage::disk('local')->exists($row->storage_key))) {
                $this->invalid();
            }
        }
    }

    public function learnerDownload(User $user, int $grantId, int $versionId, int $attemptId, string $key): ?Response
    {
        $grant = $this->access->active($user, $grantId);
        if ($grant === null) {
            return null;
        }
        $attempt = LearningAttempt::query()->where('organization_id', $grant->organization_id)->where('grant_id', $grantId)->where('version_id', $versionId)->where('user_id', $user->id)->whereKey($attemptId)->first();
        if ($attempt === null) {
            return null;
        }

        return $this->download($attempt, $key, false);
    }

    public function staffDownload(Organization $organization, int $attemptId, string $key): ?Response
    {
        $attempt = LearningAttempt::query()->where('organization_id', $organization->id)->whereIn('state', ['pending_marking', 'graded'])->whereKey($attemptId)->first();

        return $attempt === null ? null : $this->download($attempt, $key, true);
    }

    private function download(LearningAttempt $attempt, string $key, bool $submittedOnly): ?Response
    {
        $row = LearningAttemptEvidence::query()->where('organization_id', $attempt->organization_id)->where('attempt_id', $attempt->id)->where('public_key', $key)->first();
        if ($row === null || ($submittedOnly && ($attempt->answers[$row->question_key] ?? null) !== $key)) {
            return null;
        }
        $bytes = $this->artifacts->evidence($row, true)['bytes'];
        if ($bytes === null) {
            return null;
        }

        return response()->streamDownload(static function () use ($bytes): void {
            echo $bytes;
        }, 'evidence-'.$row->public_key.'.'.self::TYPES[$row->mime], ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex']);
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['evidence' => __('Choose a PDF, PNG or JPEG up to 8 MB for this active attempt.')]);
    }
}
