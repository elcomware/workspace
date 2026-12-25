<?php

namespace Modules\Portal\Services\Commerce\Lifecycle;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** Immutable window calculated from an independently approved original anchor, never from a retry/hold. */
final readonly class EntitlementWindow
{
    public DateTimeImmutable $startsAt;

    public ?DateTimeImmutable $expiresAt;

    /** A null end must originate from independently approved non-expiring terms. */
    public function __construct(DateTimeImmutable $startsAt, ?DateTimeImmutable $expiresAt)
    {
        $utc = new DateTimeZone('UTC');
        $this->startsAt = $startsAt->setTimezone($utc);
        $this->expiresAt = $expiresAt?->setTimezone($utc);
        if ($this->expiresAt !== null && $this->expiresAt <= $this->startsAt) {
            throw new InvalidArgumentException('Expiry must follow the original approved anchor.');
        }
    }

    /** Caller must already have resolved the terms' approved start basis and capability's duration limit. */
    public static function fromApprovedDays(DateTimeImmutable $anchor, mixed $durationDays): self
    {
        if (! is_int($durationDays) || $durationDays < 1) {
            throw new InvalidArgumentException('Duration must be a positive whole number of days.');
        }
        $start = $anchor->setTimezone(new DateTimeZone('UTC'));

        return new self($start, $start->add(new DateInterval('P'.$durationDays.'D')));
    }

    /** Local time/hold/revoke computation only, not permission to access anything. */
    public function localStateAt(DateTimeImmutable $at, EntitlementRestrictions $restrictions): LocalEntitlementState
    {
        return match (true) {
            $restrictions->revoked => LocalEntitlementState::Revoked,
            $at < $this->startsAt => LocalEntitlementState::NotStarted,
            $this->expiresAt !== null && $at >= $this->expiresAt => LocalEntitlementState::Expired,
            $restrictions->activeHoldCount() > 0 => LocalEntitlementState::Held,
            default => LocalEntitlementState::WindowOpen,
        };
    }
}
