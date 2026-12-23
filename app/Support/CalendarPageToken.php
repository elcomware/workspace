<?php

namespace App\Support;

use App\Contracts\Calendar\CalendarCursor;
use App\Contracts\Calendar\CalendarKind;
use App\Contracts\Calendar\CalendarWindow;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use JsonException;

final class CalendarPageToken
{
    private const PURPOSE = 'workspace/my-work/calendar:v1';

    public function encode(CalendarCursor $cursor, int $userId, string $view, string $anchor): string
    {
        return Crypt::encryptString(json_encode([
            'purpose' => self::PURPOSE, 'user' => $userId,
            'org' => $cursor->organizationId, 'member' => $cursor->membershipId,
            'first' => $cursor->first, 'last' => $cursor->last,
            'view' => $view, 'anchor' => $anchor, 'expires' => now()->addMinutes(20)->getTimestamp(),
            'date' => $cursor->date, 'kind' => $cursor->kind->value, 'id' => $cursor->id,
        ], JSON_THROW_ON_ERROR));
    }

    public function decode(string $token, int $userId, int $orgId, int $memberId, CalendarWindow $window, string $view, string $anchor): CalendarCursor
    {
        $decoded = base64_decode($token, true);
        if ($decoded === false || base64_encode($decoded) !== $token) {
            throw new InvalidArgumentException('Invalid calendar page.');
        }
        try {
            $data = json_decode(Crypt::decryptString($token), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw new InvalidArgumentException('Invalid calendar page.');
        }
        if (! is_array($data) || ($data['purpose'] ?? null) !== self::PURPOSE
            || ($data['user'] ?? null) !== $userId || ($data['org'] ?? null) !== $orgId
            || ($data['member'] ?? null) !== $memberId || ($data['first'] ?? null) !== $window->first
            || ($data['last'] ?? null) !== $window->last || ($data['view'] ?? null) !== $view
            || ($data['anchor'] ?? null) !== $anchor || ! is_int($data['expires'] ?? null)
            || $data['expires'] <= now()->getTimestamp() || ! is_int($data['id'] ?? null) || $data['id'] < 1
            || ! is_string($data['date'] ?? null) || ! $window->contains($data['date'])
            || ! is_string($data['kind'] ?? null) || ($kind = CalendarKind::tryFrom($data['kind'])) === null) {
            throw new InvalidArgumentException('Invalid calendar page.');
        }

        return new CalendarCursor($orgId, $memberId, $window->first, $window->last, $data['date'], $kind, $data['id']);
    }
}
