<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Documents\DocumentLibrary;
use App\Contracts\Documents\LetterDrafts;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Documents\Actions\CreateDocument;
use Modules\Documents\Actions\SaveDocumentVersion;
use Modules\Documents\Actions\SaveStudioDraft;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travelTo;

uses(TestCase::class, RefreshDatabase::class);

it('allocates internal references once across all document creation paths without changing printed references', function () {
    travelTo(now()->setDate(2026, 12, 22));
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Reference QA', 'document-ref');
    $actor = $org->memberships()->firstOrFail();
    $other = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Other QA', 'document-ref-other');
    $otherActor = $other->memberships()->firstOrFail();
    $legacy = Document::query()->create(['organization_id' => $org->id, 'owner_id' => $actor->id, 'kind' => 'Letter', 'title' => 'Historical', 'status' => 'draft']);
    $legacyContent = ['reference' => 'OLD/2024/ABC', 'body' => 'Historical'];
    DocumentVersion::create(['organization_id' => $org->id, 'document_id' => $legacy->id, 'revision' => 1, 'editor_id' => $actor->id, 'content' => $legacyContent]);
    actingAs($owner);
    post('/work/'.$org->slug.'/documents', ['kind' => 'Letter', 'title' => 'Direct', 'body' => 'New document', 'internal_reference' => 'FORGED'])->assertRedirect();
    $direct = Document::query()->where('organization_id', $org->id)->where('title', 'Direct')->sole();
    expect($direct->internal_reference)->toBe('DOC-2026-0001');
    $draft = ['kind' => 'Letter', 'title' => 'Studio', 'body' => 'Body', 'reference' => 'EXTERNAL/007', 'date' => '2024-01-01'];
    $attempt = (string) Str::uuid();
    $studio = app(SaveStudioDraft::class);
    $first = $studio->handle($org, $actor, null, $draft, false, null, $attempt);
    $retry = $studio->handle($org, $actor, null, $draft, false, null, $attempt);
    expect($retry->id)->toBe($first->id);
    $document = Document::query()->findOrFail($first->document_id);
    expect($document->internal_reference)->toBe('DOC-2026-0002')->and($first->content['reference'])->toBe('EXTERNAL/007');
    $revision = $studio->handle($org, $actor, $document, array_replace($draft, ['title' => 'Revised', 'reference' => 'EXTERNAL/008']), false, 1, null);
    expect($revision->content['reference'])->toBe('EXTERNAL/008')->and($document->refresh()->internal_reference)->toBe('DOC-2026-0002');
    $libraryId = app(DocumentLibrary::class)->draft($org, $actor, 'Letter', 'Library', 'Body');
    $letterId = app(LetterDrafts::class)->draft($org, $actor, 'Letter', 'Contract handoff', 'Body');
    foreach ([$libraryId => 'DOC-2026-0003', $letterId => 'DOC-2026-0004'] as $versionId => $expected) {
        $row = DocumentVersion::query()->findOrFail($versionId);
        expect(Document::query()->findOrFail($row->document_id)->internal_reference)->toBe($expected);
    }
    $otherId = app(DocumentLibrary::class)->draft($other, $otherActor, 'Letter', 'Other', 'Body');
    expect(Document::query()->findOrFail(DocumentVersion::query()->findOrFail($otherId)->document_id)->internal_reference)->toBe('DOC-2026-0001');
    expect($legacy->refresh()->internal_reference)->toBeNull();
    $savedLegacy = $legacy->versions()->sole()->content;
    expect($savedLegacy)->toHaveCount(2)->and($savedLegacy['reference'])->toBe($legacyContent['reference'])->and($savedLegacy['body'])->toBe($legacyContent['body']);
    get('/work/'.$org->slug.'/documents')->assertOk()->assertInertia(fn ($page) => $page->has('records', 5)->where('records.0.internalReference', 'DOC-2026-0004'));
});

it('uses the configured pattern, skips an already issued reference and rolls back allocation with creation', function () {
    travelTo(now()->setDate(2026, 12, 22));
    $org = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Reference QA', 'document-ref-custom');
    $actor = $org->memberships()->firstOrFail();
    DB::table('numbering_schemes')->where('organization_id', $org->id)->where('document_type', 'document')->update(['pattern' => 'COR-{YYYY}-{SEQ:3}']);
    $create = app(CreateDocument::class);
    $data = ['template_id' => null, 'project_id' => null, 'account_id' => null, 'kind' => 'Letter', 'title' => 'QA', 'content' => ['reference' => 'Print only']];
    $first = $create->handle($org, $actor, $data);
    expect($first->internal_reference)->toBe('COR-2026-001');
    DB::table('numbering_counters')->whereIn('scheme_id', DB::table('numbering_schemes')->where('organization_id', $org->id)->where('document_type', 'document')->select('id'))->update(['last_value' => 0]);
    $second = $create->handle($org, $actor, $data);
    expect($second->internal_reference)->toBe('COR-2026-002');
    try {
        DB::transaction(function () use ($create, $org, $actor, $data): void {
            expect($create->handle($org, $actor, $data)->internal_reference)->toBe('COR-2026-003');
            throw new RuntimeException('Synthetic rollback');
        });
    } catch (RuntimeException $error) {
        expect($error->getMessage())->toBe('Synthetic rollback');
    }
    $third = $create->handle($org, $actor, $data);
    expect($third->internal_reference)->toBe('COR-2026-003');
    app(SaveDocumentVersion::class)->handle($org, $actor, $first, ['title' => 'Changed', 'kind' => 'Report', 'status' => 'review', 'output_id' => null, 'content' => ['reference' => 'Changed print'], 'internal_reference' => 'FORGED']);
    expect($first->refresh()->internal_reference)->toBe('COR-2026-001')->and(Document::query()->where('organization_id', $org->id)->count())->toBe(3);
});
