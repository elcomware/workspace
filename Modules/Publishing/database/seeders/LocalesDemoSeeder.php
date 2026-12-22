<?php

namespace Modules\Publishing\Database\Seeders;

use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;

/**
 * Idempotent demo metadata for the Locale builder (organisation elcomware-studio):
 * populates labels, regional formatting defaults, fallback links and enabled
 * site_locales for English (en-GB), French (fr-TG) and Arabic (ar-EG).
 */
class LocalesDemoSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::assertAllowed();

        $organization = Organization::query()->where('slug', 'elcomware-studio')->first();
        $site = $organization === null ? null : Site::query()->where('organization_id', $organization->id)->orderBy('id')->first();
        if ($organization === null || $site === null) {
            return;
        }

        $en = Locale::query()->where('organization_id', $organization->id)->where('tag', 'en-GB')->first();
        if ($en === null) {
            return;
        }

        $en->forceFill([
            'label' => 'English',
            'direction' => 'ltr',
            'numbering_system' => 'latn',
            'grouping' => true,
            'decimal_mark' => '',
            'group_mark' => '',
            'min_fraction_digits' => 0,
            'precision_digits' => 2,
            'percent_digits' => 1,
            'currency' => 'XOF',
            'currency_display' => 'symbol',
            'currency_rate' => 1,
            'currency_digits' => 0,
            'date_style' => 'long',
            'date_pattern' => 'j F Y',
            'hour_cycle' => 'h23',
            'calendar' => 'gregory',
            'timezone' => 'Africa/Lome',
            'first_day' => 1,
            'fallback_id' => null,
        ])->save();

        SiteLocale::query()->updateOrCreate(
            ['organization_id' => $organization->id, 'site_id' => $site->id, 'locale_id' => $en->id],
            ['enabled' => true],
        );

        $fr = Locale::query()->where('organization_id', $organization->id)->where('tag', 'fr-TG')->first();
        if ($fr !== null) {
            $fr->forceFill([
                'label' => 'Français',
                'direction' => 'ltr',
                'numbering_system' => 'latn',
                'grouping' => true,
                'decimal_mark' => '',
                'group_mark' => '',
                'min_fraction_digits' => 0,
                'precision_digits' => 2,
                'percent_digits' => 1,
                'currency' => 'XOF',
                'currency_display' => 'symbol',
                'currency_rate' => 1,
                'currency_digits' => 0,
                'date_style' => 'long',
                'date_pattern' => 'j F Y',
                'hour_cycle' => 'h23',
                'calendar' => 'gregory',
                'timezone' => 'Africa/Lome',
                'first_day' => 1,
                'fallback_id' => $en->id,
            ])->save();

            SiteLocale::query()->updateOrCreate(
                ['organization_id' => $organization->id, 'site_id' => $site->id, 'locale_id' => $fr->id],
                ['enabled' => true],
            );
        }

        $ar = Locale::query()->where('organization_id', $organization->id)->where('tag', 'ar-EG')->first()
            ?? Locale::query()->where('organization_id', $organization->id)->where('tag', 'ar')->first();
        if ($ar !== null) {
            $hasArEg = Locale::query()->where('organization_id', $organization->id)->where('tag', 'ar-EG')->exists();
            if ($ar->tag === 'ar' && ! $hasArEg) {
                $ar->tag = 'ar-EG';
            }
            $ar->forceFill([
                'label' => 'العربية',
                'direction' => 'rtl',
                'numbering_system' => 'arab',
                'grouping' => true,
                'decimal_mark' => '',
                'group_mark' => '',
                'min_fraction_digits' => 0,
                'precision_digits' => 2,
                'percent_digits' => 1,
                'currency' => 'XOF',
                'currency_display' => 'symbol',
                'currency_rate' => 1,
                'currency_digits' => 0,
                'date_style' => 'long',
                'date_pattern' => 'j F Y',
                'hour_cycle' => 'h23',
                'calendar' => 'gregory',
                'timezone' => 'Africa/Cairo',
                'first_day' => 6,
                'fallback_id' => $en->id,
            ])->save();

            SiteLocale::query()->updateOrCreate(
                ['organization_id' => $organization->id, 'site_id' => $site->id, 'locale_id' => $ar->id],
                ['enabled' => true],
            );
        }
    }
}
