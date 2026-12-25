<?php

namespace App\Contracts\Learning;

use App\Models\User;
use Illuminate\Container\Attributes\Bind;
use Symfony\Component\HttpFoundation\Response;

#[Bind(NullClientLearning::class)]
interface ClientLearning
{
    public function available(User $user): bool;

    /** @return array<string,mixed> */
    public function page(User $user, int $page): array;

    /** @return array<string,mixed>|null */
    public function course(User $user, int $grantId, ?int $nodeId, ?string $locale): ?array;

    /** @return array<string,mixed>|null */
    public function record(User $user, int $recordId): ?array;

    /** @return array<string,mixed>|null */
    public function transcript(User $user, int $grantId, int $page): ?array;

    public function certificate(User $user, int $recordId, int $credentialId): ?Response;

    public function complete(User $user, int $grantId, int $nodeId, ?string $locale): bool;

    public function download(User $user, int $grantId, int $nodeId, string $locale, int $resource): ?Response;
}
