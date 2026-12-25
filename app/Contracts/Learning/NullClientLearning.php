<?php

namespace App\Contracts\Learning;

use App\Contracts\Calendar\CalendarWindow;
use App\Models\User;
use Symfony\Component\HttpFoundation\Response;

final class NullClientLearning implements ClientLearning
{
    public function available(User $user): bool
    {
        return false;
    }

    public function agenda(User $user, CalendarWindow $window, string $timezone): array
    {
        return ['entries' => [], 'truncated' => false];
    }

    public function session(User $user, int $grantId, int $sessionId): ?array
    {
        return null;
    }

    public function page(User $user, int $page, array $filters = []): array
    {
        return ['rows' => [], 'total' => 0, 'page' => 1, 'lastPage' => 1];
    }

    public function course(User $user, int $grantId, ?int $nodeId, ?string $locale): ?array
    {
        return null;
    }

    public function record(User $user, int $recordId): ?array
    {
        return null;
    }

    public function transcript(User $user, int $grantId, int $page): ?array
    {
        return null;
    }

    public function cover(User $user, int $grantId, ?string $locale = null): ?Response
    {
        return null;
    }

    public function certificate(User $user, int $recordId, int $credentialId, bool $preview = false): ?Response
    {
        return null;
    }

    public function complete(User $user, int $grantId, int $nodeId, ?string $locale): bool
    {
        return false;
    }

    public function download(User $user, int $grantId, int $nodeId, string $locale, int $resource): ?Response
    {
        return null;
    }

    public function saveNote(User $user, int $grantId, int $nodeId, string $body, int $revision): ?array
    {
        return null;
    }

    public function captions(User $user, int $grantId, int $nodeId, string $locale, int $resource, int $track): ?Response
    {
        return null;
    }

    public function playback(User $user, int $grantId, int $nodeId, string $locale, int $resource, ?string $range): ?Response
    {
        return null;
    }
}
