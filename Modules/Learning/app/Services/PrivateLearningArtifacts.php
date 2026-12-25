<?php

namespace Modules\Learning\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Learning\Models\LearningAttemptEvidence;
use Modules\Learning\Models\LearningCredential;
use Throwable;

/** Private storage integrity, never a public artifact URL or malware scan. */
final class PrivateLearningArtifacts
{
    public const CERTIFICATE_MAX_BYTES = 16 * 1024 * 1024;

    public const EVIDENCE_MAX_BYTES = 8 * 1024 * 1024;

    private const EVIDENCE_TYPES = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg'];

    /** @return array{status:string,bytes:?string} */
    public function credential(LearningCredential $row, bool $includeBytes = false): array
    {
        $key = $row->storage_key;
        $prefix = 'learning-certificates/'.$row->organization_id.'/'.$row->reference.'-';
        if (! Str::isUlid($row->reference) || ! is_string($key) || ! str_starts_with($key, $prefix) || ! str_ends_with($key, '.pdf') || ! Str::isUlid(substr($key, strlen($prefix), -4))) {
            return ['status' => 'corrupt', 'bytes' => null];
        }

        return $this->inspect($key, $row->bytes, $row->checksum, self::CERTIFICATE_MAX_BYTES, $includeBytes);
    }

    /** @return array{status:string,bytes:?string} */
    public function evidence(LearningAttemptEvidence $row, bool $includeBytes = false): array
    {
        $extension = self::EVIDENCE_TYPES[$row->mime] ?? null;
        if ($extension === null || ! Str::isUlid($row->public_key) || $row->storage_key !== 'learning-evidence/'.$row->organization_id.'/'.$row->attempt_id.'/'.$row->public_key.'.'.$extension) {
            return ['status' => 'corrupt', 'bytes' => null];
        }

        return $this->inspect($row->storage_key, $row->bytes, $row->checksum, self::EVIDENCE_MAX_BYTES, $includeBytes);
    }

    /** @return array{status:string,bytes:?string} */
    private function inspect(string $key, ?int $expected, ?string $checksum, int $limit, bool $includeBytes): array
    {
        if ($expected === null || $expected < 1 || $expected > $limit || $checksum === null || preg_match('/\A[a-f0-9]{64}\z/', $checksum) !== 1) {
            return ['status' => 'corrupt', 'bytes' => null];
        }
        $stream = null;
        try {
            $disk = Storage::disk('local');
            if (! $disk->exists($key)) {
                return ['status' => 'missing', 'bytes' => null];
            }
            $stream = $disk->readStream($key);
            if (! is_resource($stream)) {
                return ['status' => 'unavailable', 'bytes' => null];
            }
            $hash = hash_init('sha256');
            $size = 0;
            $bytes = $includeBytes ? '' : null;
            // Read at most the exact recorded size plus one byte. Never load
            // attacker-controlled or corrupt metadata-sized unbounded files.
            while (! feof($stream) && $size <= $expected) {
                $chunk = fread($stream, max(1, min(65536, $expected + 1 - $size)));
                if ($chunk === false || ($chunk === '' && ! feof($stream))) {
                    return ['status' => 'unavailable', 'bytes' => null];
                }
                $size += strlen($chunk);
                hash_update($hash, $chunk);
                if ($bytes !== null) {
                    $bytes .= $chunk;
                }
            }
            if ($size !== $expected || ! hash_equals($checksum, hash_final($hash))) {
                return ['status' => 'corrupt', 'bytes' => null];
            }

            return ['status' => 'valid', 'bytes' => $bytes];
        } catch (Throwable) {
            // Do not disclose storage paths, connection details, or private names.
            return ['status' => 'unavailable', 'bytes' => null];
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}
