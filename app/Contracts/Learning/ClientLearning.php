<?php

namespace App\Contracts\Learning;

use App\Contracts\Calendar\CalendarWindow;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;
use Symfony\Component\HttpFoundation\Response;

#[Bind(NullClientLearning::class)]
interface ClientLearning
{
    public function available(User $user): bool;

    /** @return array{entries:list<array<string,mixed>>,truncated:bool} */
    public function agenda(User $user, CalendarWindow $window, string $timezone): array;

    /** @return array<string,mixed>|null */
    public function session(User $user, int $grantId, int $sessionId): ?array;

    /** @param array<string,string> $filters
     * @return array<string,mixed>
     */
    public function page(User $user, int $page, array $filters = []): array;

    /** @return array<string,mixed>|null */
    public function course(User $user, int $grantId, ?int $nodeId, ?string $locale): ?array;

    /** @return array<string,mixed>|null */
    public function record(User $user, int $recordId): ?array;

    /** @return array<string,mixed>|null */
    public function transcript(User $user, int $grantId, int $page): ?array;

    public function cover(User $user, int $grantId, ?string $locale = null): ?Response;

    public function certificate(User $user, int $recordId, int $credentialId, bool $preview = false): ?Response;

    public function complete(User $user, int $grantId, int $nodeId, ?string $locale): bool;

    public function download(User $user, int $grantId, int $nodeId, string $locale, int $resource): ?Response;

    /** @return array{body:string,revision:int,updatedAt:string}|null */
    public function saveNote(User $user, int $grantId, int $nodeId, string $body, int $revision): ?array;

    public function captions(User $user, int $grantId, int $nodeId, string $locale, int $resource, int $track): ?Response;

    public function playback(User $user, int $grantId, int $nodeId, string $locale, int $resource, ?string $range): ?Response;
}
