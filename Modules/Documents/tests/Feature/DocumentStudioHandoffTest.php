<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Documents\Models\BrandProfile;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\Template;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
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

    post($base.'/studio/templates', [
        'name' => 'Monthly summary',
        'kind' => 'Report',
        'title' => 'Revised monthly update',
        'body' => 'Revised summary text',
        'closing' => 'Regards,',
        'brand_id' => 'brief',
    ])->assertRedirect();

    expect(Template::query()->where('organization_id', $org->id)->where('name', 'Monthly summary')->orderBy('revision')->pluck('revision')->all())->toBe([1, 2]);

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
        'create_attempt' => (string) Str::uuid(),
        'draft' => $draftPayload,
    ])->assertRedirect();

    $doc = Document::query()->where('organization_id', $org->id)->sole();
    expect($doc->status)->toBe('draft');
    expect($doc->versions()->count())->toBe(1);

    foreach ([[], ['base_revision' => null]] as $missingRevision) {
        put($base.'/studio/draft/'.$doc->id, [
            ...$missingRevision,
            'ready' => false,
            'draft' => [...$draftPayload, 'title' => 'Unconditional overwrite'],
        ])->assertSessionHasErrors('base_revision');
    }
    expect($doc->refresh()->title)->toBe('April payslip');
    expect($doc->versions()->count())->toBe(1);

    put($base.'/studio/draft/'.$doc->id, [
        'ready' => true,
        'base_revision' => 1,
        'draft' => [...$draftPayload, 'body' => 'Updated net pay 475000 XOF', 'brand' => [...$draftPayload['brand'], 'contact' => null]],
    ])->assertRedirect();

    expect($doc->refresh()->status)->toBe('review');
    expect($doc->versions()->count())->toBe(2);
    expect($doc->versions()->where('revision', 2)->firstOrFail()->content['brand']['contact'])->toBeNull();
    get($base)->assertOk()->assertInertia(fn ($page) => $page
        ->where('records.0.revisions.0.number', 2)
        ->where('records.0.revisions.0.draft.brand.contact', '')
        ->where('records.0.revisions.0.draft.brand.footer', 'Studio QA Footer')
    );

    put($base.'/studio/draft/'.$doc->id, [
        'ready' => false,
        'base_revision' => 1,
        'draft' => [...$draftPayload, 'title' => 'Stale overwrite', 'body' => 'Stale body'],
    ])->assertSessionHasErrors('revision');
    expect($doc->refresh()->title)->toBe('April payslip');
    expect($doc->status)->toBe('review');
    expect($doc->versions()->pluck('revision')->sort()->values()->all())->toBe([1, 2]);
    expect($doc->versions()->where('revision', 2)->firstOrFail()->content['body'])->toBe('Updated net pay 475000 XOF');

    $otherOrg = app(OrganizationProvisioning::class)->bootstrap($user, 'Another Studio QA', 'another-studio-qa');
    put("/work/{$otherOrg->slug}/documents/studio/draft/{$doc->id}", [
        'ready' => false,
        'base_revision' => 2,
        'draft' => [...$draftPayload, 'title' => 'Cross-tenant overwrite'],
    ])->assertNotFound();
    expect($doc->refresh()->title)->toBe('April payslip');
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

it('makes a Studio create attempt idempotent within its organisation and creator', function () {
    $owner = User::factory()->create();
    $staff = User::factory()->create();
    $provision = app(OrganizationProvisioning::class);
    $org = $provision->bootstrap($owner, 'Studio Attempts', 'studio-attempts');
    $otherOrg = $provision->bootstrap($owner, 'Other Studio Attempts', 'other-studio-attempts');
    $ownerMember = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
    $staffMember = $provision->addMember($org, $staff, 'Studio editor', 'cms_editor', $ownerMember);
    $url = "/work/{$org->slug}/documents/studio/draft";
    $attempt = (string) Str::uuid();
    $draft = [
        'kind' => 'Letter',
        'title' => 'A test contract follow-up',
        'body' => 'This is only for testing draft receipts.',
        'date' => '2026-12-20',
        'brand' => [
            'id' => 'formal',
            'name' => 'Standard',
            'organisation' => 'Studio Attempts',
            'ink' => '#263342',
            'accent' => '#8a6b32',
            'typeface' => 'Georgia',
            'layout' => 'Classic',
        ],
    ];
    $payload = ['ready' => true, 'draft' => $draft, 'create_attempt' => $attempt];

    actingAs($owner);
    postJson($url, ['ready' => true, 'draft' => $draft])
        ->assertUnprocessable()->assertJsonValidationErrors('create_attempt');
    expect(Document::query()->where('organization_id', $org->id)->count())->toBe(0);
    post($url, $payload)->assertRedirect();

    $first = Document::query()->where('organization_id', $org->id)->sole();
    $receipt = ['id' => (string) $first->id, 'revision' => 1];
    expect($first->owner_id)->toBe($ownerMember->id);
    expect($first->studio_create_attempt)->toBe($attempt);
    $original = $first->versions()->sole();
    expect($original->approval_id)->not->toBeNull();

    $reorderedDraft = array_reverse($draft, true);
    $reorderedDraft['brand'] = array_reverse($draft['brand'], true);
    post($url, ['create_attempt' => strtoupper($attempt), 'draft' => $reorderedDraft, 'ready' => 1])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.savedDocument', $receipt);
    expect(Document::query()->where('organization_id', $org->id)->count())->toBe(1);
    expect($first->versions()->sole()->id)->toBe($original->id);
    expect(DB::table('approval_requests')->where('organization_id', $org->id)->count())->toBe(1);
    expect(DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'documents.document.created')->count())->toBe(1);

    postJson($url, [...$payload, 'draft' => [...$draft, 'title' => 'Conflicting retry']])
        ->assertUnprocessable()->assertJsonValidationErrors('create_attempt');
    put("/work/{$org->slug}/documents/studio/draft/{$first->id}", [...$payload, 'base_revision' => 1])
        ->assertSessionHasErrors('create_attempt');
    expect($first->refresh()->title)->toBe('A test contract follow-up');
    expect($first->versions()->count())->toBe(1);
    expect($first->versions()->sole()->content['body'])->toBe($draft['body']);

    actingAs($staff);
    post($url, $payload)->assertRedirect();
    $staffDraft = Document::query()->where('organization_id', $org->id)->where('owner_id', $staffMember->id)->sole();
    expect($staffDraft->id)->not->toBe($first->id);
    expect($staffDraft->studio_create_attempt)->toBe($attempt);

    actingAs($owner);
    post("/work/{$otherOrg->slug}/documents/studio/draft", $payload)->assertRedirect();
    $otherDraft = Document::query()->where('organization_id', $otherOrg->id)->sole();
    expect($otherDraft->id)->not->toBe($first->id);
    expect($otherDraft->studio_create_attempt)->toBe($attempt);
});
