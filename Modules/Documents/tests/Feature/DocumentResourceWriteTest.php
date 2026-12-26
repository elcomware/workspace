<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Documents\Models\Document;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(TestCase::class, RefreshDatabase::class);

it('distinguishes document creation, revision and archive from viewing', function () {
    $owner = User::factory()->create();
    $reader = User::factory()->create();
    $provision = app(OrganizationProvisioning::class);
    $org = $provision->bootstrap($owner, 'Document operations', 'document-operations');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $provision->addMember($org, $reader, 'Reader', 'member', $actor);
    $role = DB::table('roles')->where('organization_id', $org->id)->where('code', 'member')->value('id');
    $grant = static function (string $code) use ($org, $role): void {
        $id = DB::table('permissions')->where('organization_id', $org->id)->where('code', $code)->value('id');
        expect($id)->not->toBeNull();
        DB::table('role_permissions')->insert(['organization_id' => $org->id, 'role_id' => $role, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
    };
    $base = "/work/{$org->slug}/documents";
    $payload = ['kind' => 'Letter', 'title' => 'Synthetic letter', 'body' => 'Draft body'];

    actingAs($reader);
    post($base, $payload)->assertForbidden();
    $grant('documents.entries.create');
    get($base)->assertOk()->assertInertia(fn ($page) => $page
        ->where('entryOperations.create', true)->where('entryOperations.update', false)
        ->where('entryOperations.review', false)->where('entryOperations.export', false)
        ->where('entryOperations.archive', false));
    post($base, $payload)->assertRedirect();
    $doc = Document::query()->where('organization_id', $org->id)->sole();
    post($base.'/'.$doc->id.'/versions', ['body' => 'Revision'])->assertForbidden();
    post($base.'/studio/archive', ['ids' => [$doc->id], 'archive' => true])->assertForbidden();

    $grant('documents.entries.update');
    post($base.'/'.$doc->id.'/versions', ['body' => 'Revision'])->assertRedirect();
    expect($doc->versions()->count())->toBe(2);
    $other = Document::query()->create(['organization_id' => $org->id, 'owner_id' => $actor->id, 'kind' => 'Letter', 'title' => 'Private document', 'status' => 'draft']);
    post($base.'/'.$other->id.'/versions', ['body' => 'Not owned'])->assertForbidden();
    post($base.'/'.$doc->id.'/versions', ['body' => 'Submit review', 'status' => 'review'])->assertForbidden();
    post($base.'/'.$doc->id.'/versions', ['body' => 'Mark final', 'status' => 'final'])->assertForbidden();
    $grant('documents.entries.review');
    post($base.'/'.$doc->id.'/versions', ['body' => 'Submit review', 'status' => 'review'])->assertRedirect();
    expect($doc->refresh()->status)->toBe('review');
    $grant('documents.entries.finalize');
    post($base.'/'.$doc->id.'/versions', ['body' => 'Mark final', 'status' => 'final'])->assertRedirect();
    expect($doc->refresh()->status)->toBe('final');

    $grant('documents.entries.archive');
    post($base.'/studio/archive', ['ids' => [$doc->id, $other->id], 'archive' => true])->assertForbidden();
    expect($doc->refresh()->status)->toBe('final');
    post($base.'/studio/archive', ['ids' => [$doc->id], 'archive' => true])->assertRedirect();
    expect($doc->refresh()->status)->toBe('archived');
    post($base.'/studio/archive', ['ids' => [$other->id], 'archive' => true])->assertForbidden();
    expect($other->refresh()->status)->toBe('draft');
});
