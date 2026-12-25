<?php

namespace Modules\Catalogue\Services;

use App\Contracts\Catalogue\DigitalAccessWindow;
use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PurchaseMode;
use App\Contracts\Commerce\DigitalCapabilities;
use App\Contracts\Commerce\DigitalCapability;
use App\Contracts\Commerce\DigitalRelease;
use App\Contracts\Commerce\EligibleDigitalReleases;
use Illuminate\Validation\ValidationException;

/** Immutable delivery metadata only: this service neither sells nor grants access. */
final class DigitalPolicyTerms
{
    public function __construct(private readonly EligibleDigitalReleases $releases, private readonly DigitalCapabilities $capabilities) {}

    /** @param array<string,mixed> $terms
     * @return array<string,mixed>
     */
    public function draft(int $organizationId, array $terms): array
    {
        if ($terms['mode'] !== PurchaseMode::Digital->value) {
            return $terms;
        }

        $kind = FulfilmentKind::from($terms['fulfilment']);
        if ($kind === FulfilmentKind::Software || $kind === FulfilmentKind::Template) {
            if (isset($terms['release_id'])) {
                $release = $this->releases->find($organizationId, (int) $terms['release_id']);
                if ($release === null) {
                    throw ValidationException::withMessages(['release_id' => __('Choose an eligible private release.')]);
                }
                $terms['release'] = get_object_vars($release);
            }

            return $terms;
        }

        if (isset($terms['feature_key'], $terms['capability_version'])) {
            $capability = $this->capabilities->find($organizationId, $kind, (string) $terms['feature_key'], (string) $terms['capability_version']);
            if ($capability === null) {
                throw ValidationException::withMessages(['feature_key' => __('Choose a supported digital capability.')]);
            }
            $terms['capability'] = self::capabilityFacts($capability);
        }

        return $terms;
    }

    /** @param array<string,mixed> $draft
     * @return array<string,mixed>
     */
    public function approve(int $organizationId, array $draft): array
    {
        $kind = FulfilmentKind::from($draft['fulfilment']);
        $mode = $draft['access_window'] ?? null;
        $days = $kind === FulfilmentKind::Premium ? ($draft['duration_days'] ?? null) : ($draft['access_days'] ?? null);
        $window = new DigitalAccessWindow('verified_settlement', $days === null ? null : (int) $days, $mode === 'non_expiring');
        if (! in_array($mode, ['finite', 'non_expiring'], true) || ! $window->validFor($kind, isset($draft['duration_days']) ? (int) $draft['duration_days'] : null)
            || ($kind === FulfilmentKind::Premium && isset($draft['access_days']))) {
            throw ValidationException::withMessages(['access_window' => __('Choose an explicit access window.')]);
        }
        $windowTerms = ['access_window' => $mode, 'access_days' => $kind === FulfilmentKind::Premium ? null : $window->durationDays, 'reviewed_access_window' => $window->facts()];
        [$release, $capability] = $this->resolve($organizationId, $draft);
        if ($release !== null) {
            return ['release_id' => $release->id, 'release' => get_object_vars($release), ...$windowTerms];
        }
        if ($capability !== null) {
            return [
                'feature_key' => $capability->key,
                'capability_version' => $capability->version,
                'capability' => self::capabilityFacts($capability),
                ...$windowTerms,
                ...($capability->kind === FulfilmentKind::Premium ? ['duration_days' => (int) $draft['duration_days']] : ['output_format' => (string) $draft['output_format'], 'generation_quota' => 1]),
            ];
        }

        throw ValidationException::withMessages(['fulfilment' => __('Choose an eligible private release or supported digital capability.')]);
    }

    /** @param array<string,mixed> $terms
     * @return array{?DigitalRelease,?DigitalCapability}
     */
    public function resolve(int $organizationId, array $terms): array
    {
        $kind = FulfilmentKind::tryFrom((string) ($terms['fulfilment'] ?? ''));
        if ($kind === FulfilmentKind::Software || $kind === FulfilmentKind::Template) {
            $release = isset($terms['release_id']) ? $this->releases->find($organizationId, (int) $terms['release_id']) : null;

            return [$release !== null && self::matches($terms['release'] ?? null, get_object_vars($release)) ? $release : null, null];
        }
        if (! in_array($kind, [FulfilmentKind::Premium, FulfilmentKind::Generation], true)
            || ! isset($terms['feature_key'], $terms['capability_version'])) {
            return [null, null];
        }
        $capability = $this->capabilities->find($organizationId, $kind, (string) $terms['feature_key'], (string) $terms['capability_version']);
        if ($capability === null || $capability->kind !== $kind || $capability->key !== $terms['feature_key']
            || $capability->version !== $terms['capability_version']
            || ! self::matches($terms['capability'] ?? null, self::capabilityFacts($capability))) {
            return [null, null];
        }
        $duration = (int) ($terms['duration_days'] ?? 0);
        $valid = $kind === FulfilmentKind::Premium
            ? $duration > 0 && $capability->maxDurationDays !== null && $duration <= $capability->maxDurationDays
            : in_array($terms['output_format'] ?? null, $capability->formats, true);

        return [null, $valid ? $capability : null];
    }

    /** @return array<string,mixed> */
    private static function capabilityFacts(DigitalCapability $capability): array
    {
        return [...get_object_vars($capability), 'kind' => $capability->kind->value];
    }

    /** @param array<string,mixed> $actual */
    private static function matches(mixed $saved, array $actual): bool
    {
        if (! is_array($saved)) {
            return false;
        }
        ksort($saved);
        ksort($actual);

        return $saved === $actual;
    }
}
