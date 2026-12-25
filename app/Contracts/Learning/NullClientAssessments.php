<?php

namespace App\Contracts\Learning;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

final class NullClientAssessments implements ClientAssessments
{
    public function view(User $user, int $grant, int $version, ?string $locale): ?array
    {
        return null;
    }

    public function start(User $user, int $grant, int $version, string $locale): bool
    {
        return false;
    }

    public function draft(User $user, int $grant, int $version, int $attempt, int $revision, array $answers): bool
    {
        return false;
    }

    public function uploadEvidence(User $user, int $grant, int $version, int $attempt, string $question, UploadedFile $file): ?array
    {
        return null;
    }

    public function downloadEvidence(User $user, int $grant, int $version, int $attempt, string $key): ?Response
    {
        return null;
    }

    /** @param array<string,mixed> $answers */
    public function submit(User $user, int $grant, int $version, int $attempt, array $answers): bool
    {
        return false;
    }
}
