<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Documents\Models\Document;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

uses(TestCase::class, RefreshDatabase::class);

it('limits the official starter stationery to the configured owner and preserves the saved tagline', function () {
    $user = User::factory()->create();
    $provision = app(OrganizationProvisioning::class);
    $owner = $provision->bootstrap($user, 'Elcomware Studio', 'stationery-owner');
    $other = $provision->bootstrap($user, 'Other Studio', 'stationery-other');
    config(['app.public_site_organization' => $owner->slug]);
    actingAs($user);

    $base = "/work/{$owner->slug}/documents";
    $otherBase = "/work/{$other->slug}/documents";
    get($base)->assertOk()->assertInertia(fn ($page) => $page
        ->where('contact.officialStationery', true)
        ->where('contact.organisation', 'Elcomware Studio'));
    get($otherBase)->assertOk()->assertInertia(fn ($page) => $page
        ->where('contact.officialStationery', false)
        ->where('contact.organisation', 'Other Studio'));

    $tagline = 'Pensé pour votre métier';
    $payload = [
        'ready' => false,
        'create_attempt' => (string) Str::uuid(),
        'draft' => [
            'kind' => 'Letter',
            'title' => 'Épreuve bureautique',
            'body' => 'Brouillon synthétique.',
            'date' => '2026-12-22',
            'brand' => [
                'id' => 'classic', 'name' => 'Stationery', 'organisation' => 'Elcomware Studio',
                'logo' => 'mark', 'tagline' => $tagline, 'footer' => 'Separate footer',
                'ink' => '#202932', 'accent' => '#D4A853',
                'typeface' => 'Georgia', 'layout' => 'Classic',
            ],
        ],
    ];
    post($base.'/studio/draft', $payload)->assertRedirect();
    $saved = Document::query()->where('organization_id', $owner->id)->sole()->versions()->sole();
    expect($saved->content['brand']['tagline'])->toBe($tagline);
    expect($saved->content['brand']['logo'])->toBe('mark');
    get($base)->assertOk()->assertInertia(fn ($page) => $page
        ->where('records.0.revisions.0.draft.brand.tagline', $tagline)
        ->where('records.0.revisions.0.draft.brand.footer', 'Separate footer'));

    postJson($otherBase.'/studio/draft', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('draft.brand.tagline');
    expect(Document::query()->where('organization_id', $other->id)->count())->toBe(0);
});
