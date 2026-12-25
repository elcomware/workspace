<?php

namespace App\Contracts\Learning;

use App\Models\User;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

#[Bind(NullClientAssessments::class)]
interface ClientAssessments
{
    /** @return array<string,mixed>|null */
    public function view(User $user, int $grant, int $version, ?string $locale): ?array;

    public function start(User $user, int $grant, int $version, string $locale): bool;

    /** @param array<string,mixed> $answers */
    public function draft(User $user, int $grant, int $version, int $attempt, int $revision, array $answers): bool;

    /** @return array<string,mixed>|null */
    public function uploadEvidence(User $user, int $grant, int $version, int $attempt, string $question, UploadedFile $file): ?array;

    public function downloadEvidence(User $user, int $grant, int $version, int $attempt, string $key): ?Response;

    /** @param array<string,mixed> $answers */
    public function submit(User $user, int $grant, int $version, int $attempt, array $answers): bool;
}
