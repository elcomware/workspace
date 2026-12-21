<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Services\LocaleConfigs;

/**
 * Saves the locale builder's list as the site's shared draft, or publishes it:
 * locale rows are updated (or created for new tags), the fallback chain is
 * rewritten and each locale is enabled or hidden on the site.
 */
final class SaveLocaleBuilder
{
    public function __construct(
        private readonly LocaleConfigs $configs,
        private readonly AuditTrail $audit,
    ) {}

    /** @param list<array<string, mixed>> $list */
    public function saveDraft(Organization $organization, Membership $actor, Site $site, array $list): void
    {
        abort_unless($site->organization_id === $organization->id, 404);
        $clean = $this->validated($organization, $site, $list);

        $site->forceFill(['locale_draft' => json_encode($clean, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)])->save();

        $this->audit->record($organization, $actor, 'locales.draft_saved', 'site', $site->id);
    }

    /** @param list<array<string, mixed>> $list */
    public function publish(Organization $organization, Membership $actor, Site $site, array $list): void
    {
        abort_unless($site->organization_id === $organization->id, 404);
        $clean = $this->validated($organization, $site, $list);

        DB::transaction(function () use ($organization, $site, $clean): void {
            $ids = [];
            foreach ($clean as $c) {
                $columns = $this->configs->toColumns($c);
                $locale = ctype_digit($c['id'])
                    ? Locale::query()->where('organization_id', $organization->id)->findOrFail((int) $c['id'])
                    : (Locale::query()->where('organization_id', $organization->id)->where('tag', $c['tag'])->first()
                        ?? new Locale(['organization_id' => $organization->id, 'percent_pattern' => '{n}%']));
                $locale->forceFill($columns);
                $locale->save();
                $ids[$c['id']] = $locale->id;
            }

            foreach ($clean as $c) {
                Locale::query()->whereKey($ids[$c['id']])->update([
                    'fallback_id' => $c['fallback'] === '' ? null : $ids[$c['fallback']],
                ]);
                SiteLocale::query()->updateOrCreate(
                    ['organization_id' => $organization->id, 'site_id' => $site->id, 'locale_id' => $ids[$c['id']]],
                    ['enabled' => $c['enabled']],
                );
            }

            $site->forceFill(['locale_draft' => null])->save();
        });

        $this->audit->record($organization, $actor, 'locales.published', 'site', $site->id, [
            'locales' => array_map(fn (array $c): string => $c['tag'], $clean),
        ]);
    }

    /**
     * Same checks as the prototype's listIssue(), plus the fallback chain.
     *
     * @param  list<array<string, mixed>>  $list
     * @return list<array<string, mixed>>
     */
    private function validated(Organization $organization, Site $site, array $list): array
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['locales' => $message]);
        if ($list === [] || count($list) > 60) {
            $fail('Include at least one locale.');
        }

        $known = Locale::query()->where('organization_id', $organization->id)->pluck('tag', 'id');
        $ids = [];
        $tags = [];
        $clean = [];
        foreach ($list as $c) {
            if (is_array($c['dictionary'] ?? null) && array_is_list($c['dictionary']) && $c['dictionary'] !== []) {
                $fail('Check each translation. A phrase may contain up to 6,000 characters.');
            }
            $issue = $this->configs->issue($c);
            if ($issue !== '') {
                $fail(($c['label'] ?? '').' '.$issue);
            }
            if (ctype_digit($c['id']) && ! $known->has((int) $c['id'])) {
                $fail('Locale must belong to this organisation.');
            }
            $tag = strtolower($c['tag']);
            if (isset($ids[$c['id']]) || isset($tags[$tag])) {
                $fail('Use different language tags for each locale.');
            }
            $owner = $known->search(fn (string $t): bool => strtolower($t) === $tag);
            if ($owner !== false && (string) $owner !== $c['id'] && ! str_starts_with($c['id'], 'new-')) {
                $fail('Use different language tags for each locale.');
            }
            $ids[$c['id']] = true;
            $tags[$tag] = true;
            $c['dictionary'] = $c['dictionary'] === [] ? (object) [] : $c['dictionary'];
            $clean[] = array_intersect_key($c, array_flip([
                'id', 'tag', 'label', 'fallback', 'enabled', 'dir', 'numbering', 'grouping', 'decimal', 'group', 'minimum', 'maximum',
                'percent', 'currency', 'currencyDisplay', 'rate', 'currencyDigits', 'dateStyle', 'hourCycle', 'calendar', 'zone', 'firstDay', 'dictionary',
            ]));
        }

        if (! in_array(true, array_column($clean, 'enabled'), true)) {
            $fail('Keep at least one language visible to visitors.');
        }

        $default = (string) $site->default_locale_id;
        $parent = [];
        foreach ($clean as $c) {
            if ($c['id'] === $default && $c['fallback'] !== '') {
                $fail('The default language cannot fall back to another one.');
            }
            if ($c['id'] !== $default && ($c['fallback'] === '' || ! isset($ids[$c['fallback']]))) {
                $fail($c['label'].' needs a content fallback from this list.');
            }
            $parent[$c['id']] = $c['fallback'];
        }
        if (! isset($ids[$default])) {
            $fail('Keep the site’s default language in the list.');
        }
        foreach (array_keys($parent) as $start) {
            $seen = [];
            for ($cursor = (string) $start; $cursor !== ''; $cursor = $parent[$cursor] ?? '') {
                if (isset($seen[$cursor])) {
                    $fail('Fallback locale cannot create a cycle.');
                }
                $seen[$cursor] = true;
            }
        }

        return $clean;
    }
}
