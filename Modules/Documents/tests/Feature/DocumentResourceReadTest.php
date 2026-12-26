<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Documents\Models\BrandProfile;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Models\Template;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(TestCase::class, RefreshDatabase::class);

it('requires explicit document read authority and scopes records and counts to the reader', function () {
    $owner = User::factory()->create();
    $reader = User::factory()->create();
    $provision = app(OrganizationProvisioning::class);
    $org = $provision->bootstrap($owner, 'Document access', 'document-access');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $provision->addMember($org, $reader, 'Reader', 'volunteer', $actor);
    $member = Membership::query()->where('organization_id', $org->id)->where('user_id', $reader->id)->sole();
    $make = static function (Membership $membership, string $title): Document {
        $doc = Document::query()->create([
            'organization_id' => $membership->organization_id, 'owner_id' => $membership->id,
            'kind' => 'letter', 'title' => $title, 'status' => 'draft',
        ]);
        DocumentVersion::query()->create([
            'organization_id' => $membership->organization_id, 'document_id' => $doc->id,
            'editor_id' => $membership->id, 'revision' => 1, 'content' => ['body' => $title],
        ]);

        return $doc;
    };
    $make($actor, 'Private executive document');
    $own = $make($member, 'Reader document');
    $brand = BrandProfile::query()->create([
        'organization_id' => $org->id, 'name' => 'Private brand', 'footer' => 'Synthetic footer',
        'colors' => ['primary' => '#202932'], 'typography' => ['body' => 'Georgia'],
    ]);
    Template::query()->create([
        'organization_id' => $org->id, 'brand_id' => $brand->id, 'kind' => 'Letter',
        'name' => 'Private template', 'revision' => 1, 'layout' => ['page' => 'A4'],
        'body' => ['text' => 'Synthetic template content'],
    ]);
    $base = "/work/{$org->slug}/documents";

    actingAs($reader);
    get($base)->assertForbidden();
    $role = DB::table('roles')->where('organization_id', $org->id)->where('code', 'volunteer')->value('id');
    $grant = static function (string $code) use ($org, $role): void {
        $id = DB::table('permissions')->where('organization_id', $org->id)->where('code', $code)->value('id');
        expect($id)->not->toBeNull();
        DB::table('role_permissions')->insert(['organization_id' => $org->id, 'role_id' => $role, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
    };
    $grant('documents.entries.view');
    get($base)->assertOk()->assertInertia(fn ($page) => $page
        ->where('workspace.navigation.canViewDocuments', true)
        ->has('records', 1)
        ->where('records.0.id', (string) $own->id)
        ->where('stats.documents', 1)
        ->where('stats.versions', 1)
        ->has('brands', 0)->has('templates', 0)
        ->where('canViewBrands', false)->where('canViewTemplates', false)
        ->has('mergeGroups', 0)
        ->where('brandOperations.create', false)->where('brandOperations.update', false)->where('templateOperations.create', false)->where('templateOperations.update', false));
    $grant('documents.brands.view');
    get($base)->assertOk()->assertInertia(fn ($page) => $page->has('brands', 1)->has('templates', 0)->where('canViewBrands', true)->where('canViewTemplates', false));
    $grant('documents.templates.view');
    get($base)->assertOk()->assertInertia(fn ($page) => $page->has('brands', 1)->has('templates', 1)->where('canViewBrands', true)->where('canViewTemplates', true));
    $grant('documents.entries.view_all');
    get($base)->assertOk()->assertInertia(fn ($page) => $page->has('records', 2)->where('stats.versions', 2));
});
