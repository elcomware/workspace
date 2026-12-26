<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Documents\Models\BrandProfile;
use Modules\Documents\Models\Template;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

uses(TestCase::class, RefreshDatabase::class);

it('checks shared brand and template creation separately from revisions', function () {
    $owner = User::factory()->create();
    $staff = User::factory()->create();
    $provision = app(OrganizationProvisioning::class);
    $org = $provision->bootstrap($owner, 'Shared design permissions', 'shared-design-permissions');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $provision->addMember($org, $staff, 'Design reader', 'member', $actor);
    $role = DB::table('roles')->where('organization_id', $org->id)->where('code', 'member')->value('id');
    $grant = static function (string $code) use ($org, $role): void {
        $id = DB::table('permissions')->where('organization_id', $org->id)->where('code', $code)->value('id');
        expect($id)->not->toBeNull();
        DB::table('role_permissions')->insert(['organization_id' => $org->id, 'role_id' => $role, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
    };
    $base = "/work/{$org->slug}/documents";
    $brand = ['name' => 'Synthetic stationery', 'organisation' => 'Design team', 'ink' => '#202932', 'accent' => '#ac7b32', 'typeface' => 'Georgia', 'layout' => 'Classic', 'uses' => ['Report']];
    $template = ['name' => 'Synthetic template', 'kind' => 'Report', 'title' => 'Synthetic report', 'body' => 'A private example.', 'brand_id' => 'classic'];
    actingAs($staff);
    post($base.'/studio/letterheads', $brand)->assertForbidden();
    post($base.'/studio/templates', $template)->assertForbidden();
    $grant('documents.brands.create');
    post($base.'/studio/letterheads', $brand)->assertRedirect();
    $letterhead = BrandProfile::query()->where('organization_id', $org->id)->sole();
    put($base.'/studio/letterheads/'.$letterhead->id, [...$brand, 'name' => 'Unauthorized revision'])->assertForbidden();
    post($base.'/studio/letterheads', [...$brand, 'name' => 'Unauthorized competing default'])->assertForbidden();
    expect($letterhead->refresh()->name)->toBe('Synthetic stationery');
    expect($letterhead->uses)->toBe(['Report']);
    expect(BrandProfile::query()->where('organization_id', $org->id)->count())->toBe(1);
    $grant('documents.brands.update');
    put($base.'/studio/letterheads/'.$letterhead->id, [...$brand, 'name' => 'Authorized revision'])->assertRedirect();
    expect($letterhead->refresh()->name)->toBe('Authorized revision');
    $grant('documents.templates.create');
    post($base.'/studio/templates', $template)->assertRedirect();
    post($base.'/studio/templates', [...$template, 'title' => 'Unauthorized revision'])->assertForbidden();
    expect(Template::query()->where('organization_id', $org->id)->count())->toBe(1);
    $grant('documents.templates.update');
    post($base.'/studio/templates', [...$template, 'title' => 'Authorized revision'])->assertRedirect();
    expect(Template::query()->where('organization_id', $org->id)->orderBy('revision')->pluck('revision')->all())->toBe([1, 2]);
    expect(DB::table('permissions')->where('organization_id', $org->id)->where('code', 'documents.manage')->exists())->toBeFalse();
});
