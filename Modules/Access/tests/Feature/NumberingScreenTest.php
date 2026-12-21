<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\LegalEntity;
use Tests\TestCase;

use function Pest\Laravel\actingAs;

uses(TestCase::class, RefreshDatabase::class);

/** @return array{0: User, 1: Organization, 2: Membership} */
function numberingScreenFixture(string $name = 'Alpha Studio', string $slug = 'alpha-studio'): array
{
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, $name, $slug, 'XOF');
    $membership = Membership::query()->where('organization_id', $org->id)->where('user_id', $founder->id)->firstOrFail();

    return [$founder, $org, $membership];
}

it('shows every record type with its next number', function () {
    [$founder, $org] = numberingScreenFixture();

    actingAs($founder)
        ->get("/work/{$org->slug}/access/numbering")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('access/numbering')
            ->where('canEdit', true)
            ->has('schemes', count(config('numbering.types')))
            ->where('schemes.0.document_type', 'client')
            ->where('schemes.0.next_number', 'CL-0001')
            ->has('entities', 1)
            ->where('entities.0.code', 'TG1'));
});

it('lets every member view the screen but only managers change it', function () {
    [$founder, $org, $founderMember] = numberingScreenFixture();
    $member = User::factory()->create();
    app(OrganizationProvisioning::class)->addMember($org, $member, 'Volunteer', 'volunteer', $founderMember);

    actingAs($member)
        ->get("/work/{$org->slug}/access/numbering")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canEdit', false));

    actingAs($member)
        ->put("/work/{$org->slug}/access/numbering/invoice", ['pattern' => 'X-{SEQ:3}', 'reset' => 'never', 'start_at' => 1])
        ->assertForbidden();

    actingAs($member)
        ->delete("/work/{$org->slug}/access/numbering/invoice")
        ->assertForbidden();

    expect(DB::table('numbering_schemes')->where('organization_id', $org->id)->where('document_type', 'invoice')->value('pattern'))->toBe('INV-{YYYY}-{SEQ:5}');
});

it('saves a pattern, audits it and keeps references already given', function () {
    [$founder, $org] = numberingScreenFixture();

    actingAs($founder)
        ->put("/work/{$org->slug}/access/numbering/invoice", ['pattern' => 'FAC-{YY}-{SEQ:4}', 'reset' => 'yearly', 'start_at' => 10])
        ->assertRedirect();

    expect(DB::table('numbering_schemes')->where('organization_id', $org->id)->where('document_type', 'invoice')->value('pattern'))->toBe('FAC-{YY}-{SEQ:4}')
        ->and(DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'numbering.scheme.saved')->count())->toBe(1);

    actingAs($founder)
        ->delete("/work/{$org->slug}/access/numbering/invoice")
        ->assertRedirect();

    expect(DB::table('numbering_schemes')->where('organization_id', $org->id)->where('document_type', 'invoice')->value('pattern'))->toBe('INV-{YYYY}-{SEQ:5}');
});

it('explains a pattern that cannot be used', function () {
    [$founder, $org] = numberingScreenFixture();

    actingAs($founder)
        ->put("/work/{$org->slug}/access/numbering/invoice", ['pattern' => 'FAC-{SEQ:4}', 'reset' => 'yearly', 'start_at' => 1])
        ->assertSessionHasErrors('pattern');

    actingAs($founder)
        ->put("/work/{$org->slug}/access/numbering/nonsense", ['pattern' => 'FAC-{SEQ:4}', 'reset' => 'never', 'start_at' => 1])
        ->assertNotFound();
});

it('keeps organisations isolated on the numbering screen', function () {
    [$alice, $alpha] = numberingScreenFixture('Alpha Studio', 'alpha-studio');
    [, $bravo] = numberingScreenFixture('Bravo Agency', 'bravo-agency');
    $bravoEntity = LegalEntity::query()->where('organization_id', $bravo->id)->firstOrFail();

    actingAs($alice)->get("/work/{$bravo->slug}/access/numbering")->assertNotFound();
    actingAs($alice)
        ->put("/work/{$bravo->slug}/access/numbering/invoice", ['pattern' => 'X-{SEQ:3}', 'reset' => 'never', 'start_at' => 1])
        ->assertNotFound();

    actingAs($alice)
        ->put("/work/{$alpha->slug}/access/numbering/invoice", ['pattern' => 'X-{SEQ:3}', 'reset' => 'never', 'start_at' => 1, 'legal_entity_id' => $bravoEntity->id])
        ->assertSessionHasErrors('legal_entity_id');

    expect(DB::table('numbering_schemes')->where('organization_id', $bravo->id)->where('document_type', 'invoice')->value('pattern'))->toBe('INV-{YYYY}-{SEQ:5}');
});

it('serves the numbering page in under 30 queries', function () {
    [$founder, $org] = numberingScreenFixture();

    DB::flushQueryLog();
    DB::enableQueryLog();
    actingAs($founder)->get("/work/{$org->slug}/access/numbering")->assertOk();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($count)->toBeLessThan(30);
});

it('explains an unknown token and a rejected numbering change in French', function () {
    [$founder, $org] = numberingScreenFixture();
    $founder->update(['locale' => 'fr-TG']);
    $endpoint = "/work/{$org->slug}/access/numbering/invoice";
    $readPattern = fn () => DB::table('numbering_schemes')->where('organization_id', $org->id)
        ->where('document_type', 'invoice')->value('pattern');

    actingAs($founder)
        ->put($endpoint, ['pattern' => 'FAC-{BOGUS}-{SEQ:4}', 'reset' => 'never', 'start_at' => 1])
        ->assertSessionHasErrors(['pattern' => 'Partie inconnue : {BOGUS}.']);

    actingAs($founder)
        ->put($endpoint, ['pattern' => 'FAC-{SEQ:4}', 'reset' => 'yearly', 'start_at' => 1])
        ->assertSessionHasErrors(['pattern' => 'Affichez l’année pour éviter les références identiques.']);

    expect($readPattern())->toBe('INV-{YYYY}-{SEQ:5}');
});
