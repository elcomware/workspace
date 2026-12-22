<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Jurisdictions\JurisdictionPacks;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Jurisdictions\Models\JurisdictionPack;
use Modules\Jurisdictions\Services\JurisdictionCache;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

uses(TestCase::class);

beforeEach(function () {
    // Measure real committed requests, rather than bypassing caches in a test transaction.
    expect(DB::connection()->getDriverName())->toBe('sqlite')
        ->and(DB::connection()->getDatabaseName())->toBe(':memory:');
    expect(Artisan::call('migrate', ['--no-interaction' => true]))->toBe(0);
    seed(JurisdictionPackSeeder::class);
});

/** @return array{0: User, 1: Organization, 2: Membership} */
function jurisdictionFixture(): array
{
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Alpha Studio', 'alpha-studio', 'XOF');
    $membership = Membership::query()
        ->where('organization_id', $org->id)
        ->where('user_id', $founder->id)
        ->firstOrFail();

    return [$founder, $org, $membership];
}

it('renders country rules with Togo selected by default', function () {
    [$founder, $org] = jurisdictionFixture();

    actingAs($founder)
        ->get("/work/{$org->slug}/jurisdictions")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('jurisdictions/index')
            ->has('packs', 19)
            ->where('selected.summary.code', 'TG')
            ->where('selected.summary.verified', false)
            ->has('selected.accounts', 121)
            ->where('selected.taxRates.0.code', 'VAT_STANDARD')
            ->where('selected.taxRates.0.rate', '18.0000')
            ->where('selected.obligations.0.code', 'VAT_RETURN')
            ->where('selected.obligations.0.due_rule', null)
            ->where('canVerify', true));

    actingAs($founder)
        ->get("/work/{$org->slug}/jurisdictions?pack=SNC-CV")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('jurisdictions/index')
            ->where('selected.summary.code', 'SNC-CV')
            ->has('selected.accounts', 0)
            ->has('selected.taxRates', 0)
            ->has('selected.obligations', 0));

    actingAs($founder)
        ->get("/work/{$org->slug}/jurisdictions?pack=none")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('jurisdictions/index')
            ->where('selected', null));
});

it('allows finance managers to read rules but only access managers to verify them', function () {
    [$founder, $org, $founderMember] = jurisdictionFixture();

    $finance = User::factory()->create();
    app(OrganizationProvisioning::class)->addMember($org, $finance, 'Finance Officer', 'finance_officer', $founderMember);

    $volunteer = User::factory()->create();
    app(OrganizationProvisioning::class)->addMember($org, $volunteer, 'Volunteer', 'volunteer', $founderMember);

    actingAs($finance)
        ->get("/work/{$org->slug}/jurisdictions")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('jurisdictions/index')
            ->where('canVerify', false));

    actingAs($finance)
        ->post("/work/{$org->slug}/jurisdictions/TG/verify", ['verified_by' => 'Not allowed'])
        ->assertForbidden();

    actingAs($volunteer)
        ->get("/work/{$org->slug}/jurisdictions")
        ->assertForbidden();

    expect(JurisdictionPack::query()->where('code', 'TG')->firstOrFail()->status)->toBe('draft');
});

it('never trusts verified flags from pre-review reference caches', function () {
    expect(DB::transactionLevel())->toBe(0);
    Cache::put(JurisdictionCache::COUNTRIES_KEY, [[
        'code' => 'LEGACY', 'kind' => 'country', 'parent_code' => null, 'name' => 'Synthetic reference',
        'country' => 'TG', 'currency' => 'XOF', 'framework' => 'Synthetic', 'status' => 'verified', 'verified' => true,
    ]], 60);
    try {
        $pack = app(JurisdictionPacks::class)->countries()[0];
        expect($pack->code)->toBe('LEGACY')->and($pack->verified)->toBeFalse()->and($pack->status)->toBe('unverified_reference');
    } finally {
        Cache::forget(JurisdictionCache::COUNTRIES_KEY);
    }
});

it('serves the country rules page in under 30 queries', function () {
    [$founder, $org] = jurisdictionFixture();

    DB::flushQueryLog();
    DB::enableQueryLog();
    actingAs($founder)
        ->get("/work/{$org->slug}/jurisdictions")
        ->assertOk();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($count)->toBeLessThan(30);
});
