<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Documents\Models\BrandProfile;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\Template;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

uses(TestCase::class, RefreshDatabase::class);

it('pre-fills document studio safely from query parameters and persists studio actions', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Studio QA', 'studio-qa');
    actingAs($user);

    $base = "/work/{$org->slug}/documents";

    // Query-param handoff normalizes kind, strips control characters and passes raw text for escaping
    get($base.'?title='.urlencode("Q4\r\nReport").'&kind=payslip&body='.urlencode('Net pay <b>450000</b> XOF').'&email=not-an-email')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('documents/index')
            ->where('incoming.kind', 'Payslip')
            ->where('incoming.title', 'Q4 Report')
            ->where('incoming.body', 'Net pay <b>450000</b> XOF')
            ->where('incoming.email', '')
        );

    // Invalid kind falls back to Letter
    get($base.'?kind=unknown-kind&title=Hello')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('incoming.kind', 'Letter')
            ->where('incoming.title', 'Hello')
        );

    // Save studio letterhead
    post($base.'/studio/letterheads', [
        'name' => 'Executive',
        'organisation' => 'Studio QA',
        'address' => 'Lomé, Togo',
        'contact' => 'hello@example.org',
        'footer' => 'Studio QA Footer',
        'ink' => '#202932',
        'accent' => '#ac7b32',
        'typeface' => 'Georgia',
        'layout' => 'Classic',
        'logo' => 'mark',
        'uses' => ['Report', 'Payslip'],
    ])->assertRedirect();

    $brand = BrandProfile::query()->where('organization_id', $org->id)->firstOrFail();
    expect($brand->uses)->toBe(['Report', 'Payslip']);

    // Save studio template using built-in letterhead
    post($base.'/studio/templates', [
        'name' => 'Monthly summary',
        'kind' => 'Report',
        'title' => 'Monthly update',
        'body' => 'Summary text',
        'closing' => 'Regards,',
        'brand_id' => 'brief',
    ])->assertRedirect();

    $template = Template::query()->where('organization_id', $org->id)->firstOrFail();
    expect($template->brand_id)->toBeNull();
    expect($template->layout)->toBe(['page' => 'A4', 'brand' => 'brief']);

    // Save studio draft, update to rev 2 and mark ready
    $draftPayload = [
        'kind' => 'Payslip',
        'title' => 'April payslip',
        'body' => 'Net pay 450000 XOF',
        'recipient' => 'Kofi',
        'email' => 'kofi@example.org',
        'date' => '2026-12-20',
        'reference' => 'EW-20261220-TEST',
        'signer' => 'Director',
        'role' => 'Executive Director',
        'closing' => 'Regards,',
        'imported' => true,
        'brand' => [
            'id' => 'b'.$brand->id,
            'name' => $brand->name,
            'organisation' => $brand->organisation,
            'address' => $brand->address,
            'contact' => $brand->contact,
            'footer' => $brand->footer,
            'ink' => '#202932',
            'accent' => '#ac7b32',
            'typeface' => 'Georgia',
            'layout' => 'Classic',
            'logo' => 'mark',
        ],
    ];

    post($base.'/studio/draft', [
        'ready' => false,
        'draft' => $draftPayload,
    ])->assertRedirect();

    $doc = Document::query()->where('organization_id', $org->id)->sole();
    expect($doc->status)->toBe('draft');
    expect($doc->versions()->count())->toBe(1);

    put($base.'/studio/draft/'.$doc->id, [
        'ready' => true,
        'base_revision' => 1,
        'draft' => [...$draftPayload, 'body' => 'Updated net pay 475000 XOF'],
    ])->assertRedirect();

    expect($doc->refresh()->status)->toBe('review');
    expect($doc->versions()->count())->toBe(2);

    // Archive and reopen
    post($base.'/studio/archive', [
        'ids' => [$doc->id],
        'archive' => true,
    ])->assertRedirect();
    expect($doc->refresh()->status)->toBe('archived');

    post($base.'/studio/archive', [
        'ids' => [$doc->id],
        'archive' => false,
    ])->assertRedirect();
    expect($doc->refresh()->status)->toBe('draft');
});

it('opens legacy team stationery and template wording without rewriting saved content', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Legacy Studio QA', 'legacy-studio-qa');
    actingAs($user);
    $brand = BrandProfile::query()->create([
        'organization_id' => $org->id,
        'name' => 'Existing stationery',
        'footer' => 'Original footer',
        'colors' => ['primary' => '#18202b', 'accent' => '#d4a853'],
        'typography' => ['body' => 'Inter'],
    ]);
    $template = Template::query()->create([
        'organization_id' => $org->id,
        'brand_id' => $brand->id,
        'kind' => 'letter',
        'name' => 'Existing project letter',
        'revision' => 1,
        'layout' => ['margin' => '24mm'],
        'body' => ['heading' => 'Original project update', 'salutation' => 'Dear Partner,'],
    ]);

    get("/work/{$org->slug}/documents")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('documents/index')
            ->where('brands.0.organisation', 'Legacy Studio QA')
            ->where('brands.0.footer', 'Original footer')
            ->where('templates.0.title', 'Original project update')
            ->where('templates.0.body', 'Dear Partner,'));
    expect($brand->refresh()->organisation)->toBe('');
    expect($template->refresh()->body)->toBe(['heading' => 'Original project update', 'salutation' => 'Dear Partner,']);
});
