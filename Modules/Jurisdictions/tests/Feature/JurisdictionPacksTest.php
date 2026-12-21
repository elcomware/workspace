<?php

use App\Contracts\Jurisdictions\JurisdictionPacks;
use App\Contracts\Jurisdictions\NullJurisdictionPacks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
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
