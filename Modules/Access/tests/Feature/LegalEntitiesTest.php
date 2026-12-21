<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\MakePrimaryLegalEntity;
use Modules\Access\Models\LegalEntity;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    seed(JurisdictionPackSeeder::class);
});

/** @return array{0: User, 1: Organization, 2: Membership, 3: LegalEntity} */
function legalEntityFixture(string $name = 'Alpha Studio', string $slug = 'alpha-studio'): array
{
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, $name, $slug, 'XOF');
    $membership = Membership::query()->where('organization_id', $org->id)->where('user_id', $founder->id)->firstOrFail();
    $primary = LegalEntity::query()->where('organization_id', $org->id)->where('is_primary', true)->firstOrFail();

    return [$founder, $org, $membership, $primary];
}

it('creates one primary legal entity for every organisation', function () {
    [$founder, $org, $membership, $primary] = legalEntityFixture();

    expect(LegalEntity::query()->where('organization_id', $org->id)->count())->toBe(1)
        ->and($primary->is_primary)->toBeTrue()
        ->and($primary->status)->toBe('active')
        ->and($primary->legal_form)->toBe('OTHER')
        ->and($primary->country)->toBe('TG')
        ->and($primary->pack_code)->toBe('TG')
        ->and($primary->currency)->toBe('XOF');

    $codes = DB::table('permissions')
        ->join('role_permissions', 'role_permissions.permission_id', '=', 'permissions.id')
        ->join('role_assignments', 'role_assignments.role_id', '=', 'role_permissions.role_id')
        ->where('role_assignments.member_id', $membership->id)
        ->pluck('permissions.code')
        ->all();

    expect($codes)->toContain('entities.manage');
});

it('allows only one primary legal entity per organisation', function () {
    [$founder, $org, $membership, $primary] = legalEntityFixture();

    $second = LegalEntity::create([
        'organization_id' => $org->id,
        'name' => 'Alpha Second',
        'legal_form' => 'SARL',
        'country' => 'TG',
        'currency' => 'XOF',
        'pack_code' => 'TG',
        'fiscal_year_start_month' => 1,
        'is_primary' => false,
        'status' => 'active',
    ]);

    app(MakePrimaryLegalEntity::class)->handle($org, $membership, $second);

    expect($primary->refresh()->is_primary)->toBeFalse()
        ->and($second->refresh()->is_primary)->toBeTrue()
        ->and(LegalEntity::query()->where('organization_id', $org->id)->where('is_primary', true)->count())->toBe(1);

    expect(fn () => LegalEntity::create([
        'organization_id' => $org->id,
        'name' => 'Alpha Third',
        'legal_form' => 'SARL',
        'country' => 'TG',
        'currency' => 'XOF',
        'pack_code' => 'TG',
        'fiscal_year_start_month' => 1,
        'is_primary' => true,
        'status' => 'active',
    ]))->toThrow(QueryException::class);
});

it('refuses to archive the primary legal entity', function () {
    [$founder, $org, , $primary] = legalEntityFixture();

    actingAs($founder)
        ->post("/work/{$org->slug}/access/entities/{$primary->id}/archive")
        ->assertRedirect()
        ->assertSessionHasErrors('entity');

    expect($primary->refresh()->status)->toBe('active')
        ->and($primary->is_primary)->toBeTrue();
});

it('forbids a member without entities.manage', function () {
    [$founder, $org, $founderMember, $primary] = legalEntityFixture();

    $member = User::factory()->create();
    app(OrganizationProvisioning::class)->addMember($org, $member, 'Volunteer', 'volunteer', $founderMember);

    actingAs($member)
        ->get("/work/{$org->slug}/access/entities")
        ->assertForbidden();

    actingAs($member)
        ->post("/work/{$org->slug}/access/entities", [
            'name' => 'Forbidden Entity',
            'legal_form' => 'SARL',
            'country' => 'TG',
        ])
        ->assertForbidden();

    expect(LegalEntity::query()->where('name', 'Forbidden Entity')->exists())->toBeFalse();
});

it('keeps organisations isolated from each other legal entities', function () {
    [$alice, $alpha, , $alphaPrimary] = legalEntityFixture('Alpha Studio', 'alpha-studio');
    [, $bravo, , $bravoPrimary] = legalEntityFixture('Bravo Agency', 'bravo-agency');

    actingAs($alice)
        ->get("/work/{$bravo->slug}/access/entities")
        ->assertNotFound();

    actingAs($alice)
        ->get("/work/{$alpha->slug}/access/entities")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('access/entities')
            ->has('entities', 1)
            ->where('entities.0.id', $alphaPrimary->id));

    actingAs($alice)
        ->patch("/work/{$alpha->slug}/access/entities/{$bravoPrimary->id}", ['name' => 'Hijacked'])
        ->assertNotFound();

    actingAs($alice)
        ->post("/work/{$alpha->slug}/access/entities/{$bravoPrimary->id}/archive")
        ->assertNotFound();

    expect($bravoPrimary->refresh()->name)->toBe('Bravo Agency')
        ->and($bravoPrimary->status)->toBe('active');
});

it('creates and updates legal entities with pack defaults and audits actions', function () {
    [$founder, $org] = legalEntityFixture();

    actingAs($founder)
        ->post("/work/{$org->slug}/access/entities", [
            'name' => 'Alpha Lomé SARL',
            'legal_form' => 'SARL',
            'country' => 'tg',
            'fiscal_year_start_month' => 7,
            'tax_id' => '1001234567',
            'registration_number' => 'TG-LOM-2026-B-123',
            'address' => '12 rue du Marché, Lomé',
        ])
        ->assertRedirect();

    $entity = LegalEntity::query()->where('name', 'Alpha Lomé SARL')->firstOrFail();
    expect($entity->country)->toBe('TG')
        ->and($entity->pack_code)->toBe('TG')
        ->and($entity->currency)->toBe('XOF')
        ->and($entity->fiscal_year_start_month)->toBe(7)
        ->and($entity->is_primary)->toBeFalse()
        ->and($entity->status)->toBe('active');

    actingAs($founder)
        ->patch("/work/{$org->slug}/access/entities/{$entity->id}", [
            'name' => 'Alpha Accra Ltd',
            'legal_form' => 'OTHER',
            'country' => 'GH',
        ])
        ->assertRedirect();

    expect($entity->refresh()->name)->toBe('Alpha Accra Ltd')
        ->and($entity->country)->toBe('GH')
        ->and($entity->pack_code)->toBe('GH')
        ->and($entity->currency)->toBe('GHS');

    actingAs($founder)
        ->post("/work/{$org->slug}/access/entities/{$entity->id}/archive")
        ->assertRedirect();

    expect($entity->refresh()->status)->toBe('archived');

    $actions = DB::table('audit_events')
        ->where('organization_id', $org->id)
        ->where('entity', 'legal_entity')
        ->where('record_id', $entity->id)
        ->orderBy('id')
        ->pluck('action')
        ->all();

    expect($actions)->toBe(['legal_entity.created', 'legal_entity.updated', 'legal_entity.archived']);
});

it('rejects a country without a jurisdiction pack', function () {
    [$founder, $org] = legalEntityFixture();

    actingAs($founder)
        ->postJson("/work/{$org->slug}/access/entities", [
            'name' => 'Nowhere Ltd',
            'legal_form' => 'SARL',
            'country' => 'ZZ',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('country');

    expect(LegalEntity::query()->where('name', 'Nowhere Ltd')->exists())->toBeFalse();
});

it('answers legal entity contract queries for the organisation only', function () {
    [$founder, $org, , $primary] = legalEntityFixture();
    [, $other] = legalEntityFixture('Bravo Agency', 'bravo-agency');

    $contract = app(LegalEntities::class);

    expect($contract->primary($org->id)?->id)->toBe($primary->id)
        ->and($contract->forOrganization($org->id))->toHaveCount(1)
        ->and($contract->find($org->id, $primary->id)?->name)->toBe('Alpha Studio')
        ->and($contract->primary($other->id)?->id)->not->toBe($primary->id)
        ->and($contract->find($org->id, 999999))->toBeNull();
});

it('serves the legal entities page in under 30 queries', function () {
    [$founder, $org] = legalEntityFixture();

    DB::flushQueryLog();
    DB::enableQueryLog();
    actingAs($founder)
        ->get("/work/{$org->slug}/access/entities")
        ->assertOk();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($count)->toBeLessThan(30);
});

it('shares the matching English and French dictionary on legal entities', function (string $preference, string $locale, string $title) {
    [$staff, $organization] = legalEntityFixture();
    $staff->update(['locale' => $preference]);

    actingAs($staff)
        ->get("/work/{$organization->slug}/access/entities")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('access/entities')
            ->where('locale', $locale)
            ->where('translations', fn ($translations) => $translations['Legal entities'] === $title)
            ->etc());
})->with([
    ['fr-FR', 'fr', 'Entités juridiques'],
    ['fr-TG', 'fr', 'Entités juridiques'],
    ['en-GB', 'en', 'Legal entities'],
    ['pt-PT', 'en', 'Legal entities'],
]);

it('switches language in place without changing other preferences', function () {
    [$staff, $organization] = legalEntityFixture();
    $address = "/work/{$organization->slug}/access/entities";
    $staff->update(['locale' => 'en-US', 'timezone' => 'Europe/Paris', 'theme' => 'dark']);

    actingAs($staff)
        ->from($address)
        ->patch('/settings/language', ['locale' => 'fr'])
        ->assertStatus(303)
        ->assertRedirect($address);

    $staff->refresh();
    expect($staff->locale)->toBe('fr-TG')
        ->and($staff->timezone)->toBe('Europe/Paris')
        ->and($staff->theme)->toBe('dark');

    actingAs($staff)
        ->from($address)
        ->patch('/settings/language', ['locale' => 'pt'])
        ->assertSessionHasErrors('locale');

    expect($staff->refresh()->locale)->toBe('fr-TG');
});
