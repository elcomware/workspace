<?php

use App\Contracts\Jurisdictions\JurisdictionPacks;
use App\Contracts\Jurisdictions\NullJurisdictionPacks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Jurisdictions\Models\JurisdictionPackAccount;
use Tests\TestCase;

use function Pest\Laravel\seed;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    seed(JurisdictionPackSeeder::class);
});

it('returns the 121 SYSCOHADA accounts for Togo through UEMOA', function () {
    $accounts = app(JurisdictionPacks::class)->accounts('TG');

    expect($accounts)->toHaveCount(121)
        ->and($accounts[0]->code)->not->toBeEmpty();
});

it('returns Togo VAT and no Benin tax rates', function () {
    $packs = app(JurisdictionPacks::class);

    $togo = $packs->taxRates('TG', now()->toDateString());
    expect($togo)->toHaveCount(1)
        ->and($togo[0]->code)->toBe('VAT_STANDARD')
        ->and($togo[0]->rate)->toBe('18.0000');

    expect($packs->taxRates('BJ', now()->toDateString()))->toBe([]);
});

it('walks the chain from Togo to its framework', function () {
    $chain = app(JurisdictionPacks::class)->chain('TG');

    expect(array_map(fn ($pack) => $pack->code, $chain))->toBe(['TG', 'UEMOA', 'SYSCOHADA-2017']);
});

it('lists country packs sorted by name', function () {
    $countries = app(JurisdictionPacks::class)->countries();

    expect($countries)->toHaveCount(15)
        ->and($countries[0]->name)->toBe('Benin');
});

it('uses the null implementation when the module is unavailable', function () {
    app()->bind(JurisdictionPacks::class, NullJurisdictionPacks::class);
    $packs = app(JurisdictionPacks::class);

    expect($packs)->toBeInstanceOf(NullJurisdictionPacks::class)
        ->and($packs->countries())->toBe([])
        ->and($packs->find('TG'))->toBeNull()
        ->and($packs->chain('TG'))->toBe([])
        ->and($packs->accounts('TG'))->toBe([])
        ->and($packs->taxRates('TG', now()->toDateString()))->toBe([]);
});

it('loads all inherited account rows in one query with child overrides and no sibling rows', function () {
    $base = JurisdictionPackAccount::query()->where('pack_code', 'SYSCOHADA-2017')->where('code', '101')->sole();
    foreach (['UEMOA' => 'QA region', 'TG' => 'QA country', 'BJ' => 'QA sibling'] as $pack => $name) {
        $override = $base->replicate();
        $override->forceFill(['pack_code' => $pack, 'name_en' => $name])->save();
    }
    $siblingOnly = $base->replicate();
    $siblingOnly->forceFill(['pack_code' => 'BJ', 'code' => '999999', 'name_en' => 'QA sibling only'])->save();

    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        $rows = app(JurisdictionPacks::class)->accounts('TG');
        $queries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'jurisdiction_pack_accounts'));
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    $indexed = collect($rows)->keyBy('code');
    expect($indexed)->toHaveCount(121)
        ->and($indexed['101']->nameEn)->toBe('QA country')
        ->and($indexed->has('999999'))->toBeFalse()
        ->and(collect($rows)->pluck('code')->all())->toBe(collect($rows)->pluck('code')->sort(SORT_NATURAL)->values()->all())
        ->and($queries)->toHaveCount(1);
    expect(collect(app(JurisdictionPacks::class)->accounts('BJ'))->keyBy('code')['101']->nameEn)->toBe('QA sibling')
        ->and(collect(app(JurisdictionPacks::class)->accounts('UEMOA'))->keyBy('code')['101']->nameEn)->toBe('QA region');
});

it('preserves the legacy per-pack lookup when one pack has multiple dated rows for a code', function () {
    $base = JurisdictionPackAccount::query()->where('pack_code', 'SYSCOHADA-2017')->where('code', '101')->sole();
    foreach (['2020-01-01' => 'QA dated first', '2024-01-01' => 'QA dated later'] as $date => $name) {
        $version = $base->replicate();
        $version->forceFill(['pack_code' => 'TG', 'effective_from' => $date, 'name_en' => $name])->save();
    }
    // The legacy query had no secondary ordering for ties. Match that exact
    // lookup instead of introducing a new accounting effective-date policy.
    $legacy = JurisdictionPackAccount::query()->where('pack_code', 'TG')->orderBy('code')->get()->keyBy('code')['101']->name_en;
    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        $rows = app(JurisdictionPacks::class)->accounts('TG');
        $queries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'jurisdiction_pack_accounts'));
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    expect(collect($rows)->keyBy('code')['101']->nameEn)->toBe($legacy)
        ->and($queries)->toHaveCount(2);
});
