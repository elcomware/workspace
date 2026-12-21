<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Services\HierarchyGuard;

final class CreateLocale
{
    public function __construct(
        private readonly HierarchyGuard $guard,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param array{
     *   tag: string,
     *   direction: string,
     *   currency: string,
     *   timezone: string,
     *   decimal_mark: string,
     *   group_mark: string,
     *   precision_digits: int,
     *   date_pattern: string,
     *   percent_pattern: string,
     *   fallback_id?: int|null
     * } $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): Locale
    {
        $fallbackId = $data['fallback_id'] ?? null;
        if ($fallbackId !== null) {
            if (! Locale::query()->where('organization_id', $organization->id)->whereKey($fallbackId)->exists()) {
                throw ValidationException::withMessages(['fallback_id' => 'Fallback locale must belong to this organisation.']);
            }
            if ($this->guard->localeFallbackCreatesCycle($organization, null, $fallbackId)) {
                throw ValidationException::withMessages(['fallback_id' => 'Fallback locale cannot create a cycle.']);
            }
        }

        $locale = Locale::create([
            'organization_id' => $organization->id,
            'tag' => trim($data['tag']),
            'direction' => $data['direction'],
            'currency' => Str::upper($data['currency']),
            'timezone' => $data['timezone'],
            'decimal_mark' => $data['decimal_mark'],
            'group_mark' => $data['group_mark'],
            'precision_digits' => $data['precision_digits'],
            'date_pattern' => $data['date_pattern'],
            'percent_pattern' => $data['percent_pattern'],
            'fallback_id' => $fallbackId,
        ]);

        $this->audit->record($organization, $actor, 'locale.created', 'locale', $locale->id, [
            'tag' => $locale->tag,
            'direction' => $locale->direction,
        ]);

        return $locale;
    }
}
