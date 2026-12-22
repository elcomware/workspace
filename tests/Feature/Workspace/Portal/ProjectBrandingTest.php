<?php

namespace Tests\Feature\Workspace\Portal;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Delivery\Actions\CreateProject;
use Modules\Delivery\Models\Project;
use Modules\Media\Jobs\GenerateMediaRenditions;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Services\LibraryIngest;
use Modules\Media\Services\MediaStorage;
use Modules\Portal\Actions\GrantPortalAccess;
use Modules\Portal\Services\ProjectBranding;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\CreateContact;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class ProjectBrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_select_pinned_project_rasters_and_clients_only_read_their_selected_slots(): void
    {
        Storage::fake(MediaStorage::PRIVATE_DISK);
        $dir = app(OrganizationProvisioning::class);
        $owner = User::factory()->create();
        $org = $dir->bootstrap($owner, 'Brand office', 'brand-office');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $account = app(CreateAccount::class)->handle($org, $actor, [
            'name' => 'Shared client', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
        ]);
        $projects = [];
        foreach (['north', 'south'] as $code) {
            $project = app(CreateProject::class)->handle($org, $actor, [
                'account_id' => $account->id, 'contract_id' => null, 'code' => $code, 'name' => $code, 'manager_id' => $actor->id,
                'status' => 'active', 'starts' => now()->toDateString(), 'ends' => null, 'currency' => 'XOF',
            ]);
            $project->update(['client_access' => true]);
            $projects[] = $project;
        }
        [$north, $south] = $projects;
        $northSafe = $this->image($org, $actor, $north, 'Branding', 'Client mark', 40);
        $northPrivate = $this->image($org, $actor, $north, 'Internal', 'Private file', 80);
        $southSafe = $this->image($org, $actor, $south, 'Branding', 'Other mark', 120);
        $client = User::factory()->create();
        $contact = app(CreateContact::class)->handle($org, $actor, [
            'account_id' => $account->id, 'name' => 'Client reader', 'email' => $client->email, 'phone' => null, 'job_title' => null, 'consented' => true,
        ]);
        $grant = app(GrantPortalAccess::class)->handle($org, $actor, [
            'project_id' => $north->id, 'contact_id' => $contact->id, 'user_id' => $client->id, 'can_approve' => false, 'expires_at' => null,
        ]);
        $staff = "/work/{$org->slug}/portal";
        $endpoint = $staff."/branding/{$north->id}";
        $preview = $staff."/preview/{$north->id}";
        $live = "/portal/{$org->slug}/projects/{$north->id}";
        $this->actingAs($owner)->getJson($endpoint)->assertOk()->assertJsonCount(1, 'choices.logo')
            ->assertJsonPath('choices.logo.0.versionId', $northSafe)->assertJsonMissing(['versionId' => $northPrivate])->assertJsonMissing(['versionId' => $southSafe]);
        foreach ([$northPrivate, $southSafe] as $versionId) {
            $this->putJson($endpoint, ['revision' => 0, 'logo_version_id' => $versionId, 'cover_version_id' => null])->assertUnprocessable();
        }
        $this->putJson($endpoint, ['revision' => 0, 'logo_version_id' => $northSafe, 'cover_version_id' => $northSafe])->assertOk()->assertJsonPath('revision', 1);
        $this->putJson($endpoint, ['revision' => 0, 'logo_version_id' => null, 'cover_version_id' => null])->assertUnprocessable()->assertJsonValidationErrors('revision');
        $portalOnly = User::factory()->create();
        $role = Role::query()->create(['organization_id' => $org->id, 'code' => 'portal_only', 'title' => 'Portal only']);
        $permission = Permission::query()->where('organization_id', $org->id)->where('code', 'portal.manage')->sole();
        $role->permissions()->attach($permission->id, ['organization_id' => $org->id]);
        $dir->addMember($org, $portalOnly, $portalOnly->name, 'portal_only', $actor);
        $this->actingAs($portalOnly)->getJson($endpoint)->assertOk()->assertJsonCount(0, 'choices.logo');
        $this->putJson($endpoint, ['revision' => 1, 'logo_version_id' => null, 'cover_version_id' => $northSafe])->assertOk()->assertJsonPath('revision', 2);
        $this->putJson($endpoint, ['revision' => 2, 'logo_version_id' => $northSafe, 'cover_version_id' => $northSafe])->assertUnprocessable()->assertJsonValidationErrors('logo_version_id');
        $this->get($preview.'/branding/cover?grant='.$grant->id)->assertNotFound();
        $this->actingAs($owner)->putJson($endpoint, ['revision' => 2, 'logo_version_id' => $northSafe, 'cover_version_id' => $northSafe])->assertOk()->assertJsonPath('revision', 3);
        $this->get($preview.'?grant='.$grant->id)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('readOnly', true)->where('branding.logo', $preview.'/branding/logo?grant='.$grant->id)->missing('branding.logoVersionId'));
        $this->get($preview.'/branding/logo?grant='.$grant->id)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get($preview.'/branding/logo?grant=999999')->assertNotFound();
        $initial = $this->actingAs($client)->get($live.'/branding/logo')->assertOk()
            ->assertHeader('Content-Type', 'image/webp')->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->streamedContent();
        $this->get($live)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('branding.logo', $live.'/branding/logo')->where('branding.cover', $live.'/branding/cover')->missing('branding.logoVersionId'));
        $this->get("/portal/{$org->slug}/projects/{$south->id}/branding/logo")->assertForbidden();
        $this->putJson($endpoint, ['logo_version_id' => null, 'cover_version_id' => null])->assertNotFound();

        $replacement = $this->image($org, $actor, $north, 'Branding', 'Client mark', 200);
        $this->assertNotSame($northSafe, $replacement);
        $this->get($live.'/branding/logo')->assertOk();
        $this->assertSame($initial, $this->get($live.'/branding/logo')->streamedContent());
        $this->actingAs($owner)->putJson($endpoint, ['revision' => 3, 'logo_version_id' => null, 'cover_version_id' => $northSafe])->assertOk();
        $this->actingAs($client)->get($live.'/branding/logo')->assertNotFound();
        $this->get($live.'/branding/cover')->assertOk();
        $grant->update(['revoked_at' => now()]);
        $this->get($live.'/branding/cover')->assertForbidden();

        // The actor was hydrated as verified before the write waited for its lock.
        $actor->load('user');
        $this->assertTrue($actor->user->hasVerifiedEmail());
        DB::table('users')->where('id', $actor->user_id)->update(['email_verified_at' => null]);
        try {
            app(ProjectBranding::class)->save($org, $actor, $north->id, ['logo' => null, 'cover' => null], 4);
            $this->fail('Branding writes must recheck current user verification under the lock.');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertDatabaseHas('portal_project_branding', ['organization_id' => $org->id, 'project_id' => $north->id, 'cover_version_id' => $northSafe, 'revision' => 4]);
    }

    private function image(Organization $org, Membership $actor, Project $project, string $folder, string $name, int $colour): int
    {
        $library = MediaLibrary::query()->where('organization_id', $org->id)->where('scope_type', 'project')->where('scope_id', $project->id)->sole();
        $frame = imagecreatetruecolor(80, 50);
        $this->assertNotFalse($frame);
        imagefill($frame, 0, 0, (int) imagecolorallocate($frame, max(0, min(255, $colour)), 10, 10));
        ob_start();
        imagepng($frame);
        $bytes = (string) ob_get_clean();
        $item = app(LibraryIngest::class)->file($org, $library, $folder, $actor, $name, 'brand.png', $bytes)['item'];
        $version = (int) $item->current_version_id;
        (new GenerateMediaRenditions($version))->handle(app(MediaStorage::class));

        return $version;
    }
}
