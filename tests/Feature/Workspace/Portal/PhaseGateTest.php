<?php

use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Delivery\ClientReviews;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Delivery\Actions\CreateProject;
use Modules\Delivery\Actions\RaiseChangeRequest;
use Modules\Delivery\Services\GateData;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Services\LibraryIngest;
use Modules\Portal\Actions\GrantPortalAccess;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\CreateContact;

it('isolates client gate revisions and locks agreed scope', function () {
    $founder = User::factory()->create();
    $clientUser = User::factory()->create();
    $viewerClient = User::factory()->create();

    $org = app(BootstrapOrganization::class)->handle($founder, 'Portal Studio', 'portal-studio', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    $account = app(CreateAccount::class)->handle($org, $actor, [
        'name' => 'Client Org', 'kind' => 'client', 'status' => 'active',
        'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
    ]);
    $contact = app(CreateContact::class)->handle($org, $actor, [
        'account_id' => $account->id, 'name' => 'Client Approver',
        'email' => $clientUser->email, 'phone' => null, 'job_title' => 'Director', 'consented' => true,
    ]);
    $project = app(CreateProject::class)->handle($org, $actor, [
        'account_id' => $account->id, 'contract_id' => null, 'code' => 'PRJ-PRT-01',
        'name' => 'Website Redesign', 'manager_id' => $actor->id, 'status' => 'active',
        'starts' => '2026-01-01', 'ends' => null, 'currency' => 'XOF',
    ]);

    // Grant approver access to clientUser (no org membership!)
    $grant = app(GrantPortalAccess::class)->handle($org, $actor, [
        'project_id' => $project->id, 'contact_id' => $contact->id, 'user_id' => $clientUser->id,
        'can_approve' => true, 'expires_at' => now()->addMonth()->toDateTimeString(),
    ]);

    // Grant read-only portal access to viewerClient
    app(GrantPortalAccess::class)->handle($org, $actor, [
        'project_id' => $project->id, 'contact_id' => $contact->id, 'user_id' => $viewerClient->id,
        'can_approve' => false, 'expires_at' => null,
    ]);

    // Client user cannot access internal staff workspace
    $this->actingAs($clientUser)->get("/work/{$org->slug}/delivery")->assertNotFound();

    // The team opens client review; the published version becomes visible to the client.
    $project->forceFill(['client_access' => true])->save();
    $phase = $project->phases()->firstOrFail();
    $path = "/work/{$org->slug}/delivery/projects/{$project->id}/gates";
    $portal = "/portal/{$org->slug}/projects/{$project->id}";
    $item = ['title' => 'Screen design', 'criteria' => 'Bilingual', 'format' => 'PDF', 'owner' => $actor->id, 'due' => '2026-05-01', 'shared' => true, 'value' => 987654];
    $check = DB::table('delivery_records')->insertGetId(['project_id' => $project->id, 'shared' => false, 'title' => 'Check proof', 'kind' => 'Quality', 'revision' => 1, 'status' => 'Open', 'data' => '{}']);
    $input = ['phase_id' => $phase->id, 'revision' => 0, 'position' => 1, 'name' => 'Discovery', 'starts' => '2026-02-01', 'ends' => '2026-05-01', 'shared' => true, 'approval' => true, 'items' => [$item, array_merge($item, ['title' => 'Team finances', 'shared' => false])], 'checks' => [$check]];
    $this->actingAs($founder)->post($path, $input)->assertSessionHasNoErrors();
    $gate = DB::table('phase_gates')->firstOrFail();
    $other = $project->replicate();
    $other->code = 'OTHER';
    $other->save();
    foreach ([[$project->id, true, 'Public risk'], [$project->id, false, 'Private risk'], [$other->id, true, 'Other project risk']] as [$id,$shared,$title]) {
        DB::table('delivery_records')->insert(['project_id' => $id, 'shared' => $shared, 'title' => $title, 'kind' => 'Risk', 'revision' => 1, 'status' => 'Open', 'data' => '{"notes":"Secret notes"}']);
    }
    $this->actingAs($clientUser)->get($portal)->assertInertia(fn ($page) => $page->where('updates.phases.0.0.items.0.title', 'Screen design')->missing('updates.phases.0.0.items.0.value')->has('updates.phases.0.0.items', 1)->has('updates.records', 1)->where('updates.records.0.title', 'Public risk')->missing('updates.records.0.data'))->assertDontSee('Secret notes')->assertDontSee('Team finances');
    $this->get('/portal')->assertInertia(fn ($p) => $p->where('projects.0.decisions.0.title', 'Discovery · exit gate'));
    $previousLocale = app()->getLocale();
    try {
        app()->setLocale('fr');
        $decision = app(ClientReviews::class)->decisions($org->id, [$project->id])[$project->id][0];
        expect($decision['title'])->toBe('Discovery · validation d’étape')
            ->and($decision['url'])->toBe('#gate-'.$gate->id);
    } finally {
        app()->setLocale($previousLocale);
    }
    Storage::fake('local');
    $library = MediaLibrary::where('organization_id', $org->id)->where('code', 'project-prj-prt-01')->firstOrFail();
    $file = app(LibraryIngest::class)->file($org, $library, 'Deliverables', $actor, 'Screen design', 'design.pdf', '%PDF-1.4 Review')['item'];
    $deliver = "/work/{$org->slug}/delivery/projects/{$project->id}/deliver";
    foreach ([0, 1] as $index) {
        $this->actingAs($founder)->post($deliver, ['gate' => $gate->id, 'index' => $index, 'item' => $file->id])->assertRedirect()->assertSessionHasNoErrors();
        $version = DB::table('deliverable_versions')->latest('id')->firstOrFail();
        $this->assertDatabaseHas('media_attachments', ['mediable_id' => $version->id, 'mediable_type' => 'deliverable_version', 'version_id' => $file->current_version_id]);
        $download = $this->actingAs($clientUser)->get($portal.'/versions/'.$version->id.'/asset');
        if ($index === 0) {
            $download->assertDownload('design.pdf');
        } else {
            $download->assertNotFound();
        }
    }
    $this->actingAs($clientUser)->get('/portal')->assertOk()->assertInertia(fn ($p) => $p->has('highlights.project.files', 1)->where('highlights.project.files.0.native', true)->where('highlights.project.summary.name', 'Website Redesign'));
    $internal = app(LibraryIngest::class)->file($org, $library, 'Internal/Estimates', $actor, 'Private notes', 'costs.pdf', '%PDF-1.4 private')['item'];
    $this->actingAs($founder)->post($deliver, ['gate' => $gate->id, 'index' => 0, 'item' => $internal->id])->assertSessionHasErrors('item');
    $go = ['operation' => 'decision', 'phase_id' => $phase->id, 'revision' => 1, 'decision' => 'Go'];
    $this->post($path, $go)->assertSessionHasErrors('decision');
    $this->post($deliver, ['mode' => 'deliver', 'gate' => $gate->id, 'index' => 1, 'item' => $file->id])->assertSessionHasErrors('item');
    $this->post($deliver, ['mode' => 'attach', 'gate' => $gate->id, 'index' => 0, 'item' => $internal->id])->assertSessionHasNoErrors();
    expect(DB::table('deliverable_versions')->count())->toBe(2);
    $query = app(GateData::class);
    $staff = $query->forProject($project)['phases'][0]['history'][0];
    expect($staff->items[0]['attachment'])->toBe('Private notes')->and($staff->items[0]['status'])->toBe('Delivered');
    $this->actingAs($clientUser)->get($portal)->assertInertia(fn ($p) => $p->missing('updates.phases.0.0.items.0.attachment')->missing('updates.phases.0.0.items.0.key'))->assertDontSee('Private notes');
    $versionId = DB::table('deliverable_versions')->whereNotNull('published_at')->value('id');
    foreach (['changes_requested' => 'Rejected', 'approved' => 'Accepted'] as $review => $expected) {
        expect(app(ClientProjects::class)->respond($org->id, $project->id, $versionId, 'Reviewer', '', $review))->toBeTrue();
        expect($query->shared($project->id)['phases'][0][0]['items'][0]['status'])->toBe($expected);
    }
    $url = $portal.'/updates/gate/'.$gate->id;
    $decision = ['decision' => 'approved', 'revision' => 1, 'comment' => 'Ready'];
    $this->actingAs($viewerClient)->post($url, $decision)->assertForbidden();
    $this->actingAs($clientUser)->post($url, $decision)->assertRedirect();
    $this->post($url, $decision)->assertNotFound();
    $this->assertDatabaseHas('phase_gates', ['response' => 'Approved', 'client_id' => $clientUser->id, 'revision' => 1, 'comment' => 'Ready']);
    $this->actingAs($founder)->post($path, $go)->assertSessionHasErrors('checks');
    DB::table('delivery_records')->where('id', $check)->update(['status' => 'Verified']);
    $this->post($path, $go)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('phase_gates', ['id' => $gate->id, 'revision' => 1, 'decision' => 'Go', 'decided_by' => $actor->id, 'response' => 'Approved']);
    $staff = $query->forProject($project)['phases'][0]['history'][0];
    expect($staff->client_name)->toBe($clientUser->name)->and($staff->decided_at)->not->toBeNull();
    $input['items'] = array_reverse($staff->items);
    $input['revision'] = 1;
    $input['name'] = 'Updated discovery';
    $this->actingAs($founder)->post($path, $input)->assertSessionHasErrors('change_id');
    $change = app(RaiseChangeRequest::class)->handle($org, $actor, $project, ['details' => 'Update discovery', 'cost_delta' => 0, 'days_delta' => 0]);
    $input['change_id'] = $change->id;
    $this->post($path, $input)->assertSessionHasErrors('change_id');
    $change->forceFill(['decision' => 'Approved', 'decided_by' => $actor->id, 'decided_at' => now()])->save();
    $this->post($path, $input)->assertSessionHasNoErrors();
    $this->post($path, $go)->assertSessionHasErrors('revision');
    $staff = $query->forProject($project)['phases'][0]['history'][0];
    expect($staff->decision)->toBeNull()->and($staff->changes)->toContain('Phase name changed')->and($staff->items[1]['status'])->toBe('Accepted');
    $this->actingAs($clientUser)->get($portal)->assertInertia(fn ($p) => $p->where('updates.phases.0.0.revision', 2)->where('updates.phases.0.1.response', 'Approved'));

    $privateFolder = $library->folders()->where('name', 'Internal')->firstOrFail();
    $this->actingAs($founder)->post("/media/items/{$file->id}/share")->assertSessionHasNoErrors();
    $this->post('/media/items/bulk-move', ['folder_id' => $privateFolder->id, 'ids' => [$file->id]])->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('media_shares', ['version_id' => $file->current_version_id, 'revoked_at' => null]);
    $this->post("/media/items/{$file->id}/share")->assertSessionHasErrors('item');
    $this->post('/media/items/bulk-share', ['ids' => [$file->id], 'shared' => true])->assertSessionHasErrors('item');
    $this->post("/media/{$library->id}/items", ['folder_id' => $library->folders()->where('name', 'Deliverables')->value('id'), 'internal' => true, 'title' => 'Project cost assumptions', 'file' => UploadedFile::fake()->image('private.png', 50, 50)])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('media_items', ['title' => 'Project cost assumptions', 'folder_id' => $privateFolder->id]);
    $this->actingAs($clientUser)->get($portal)->assertInertia(fn ($p) => $p->has('files', 0));
    $this->get($portal.'/versions/'.$versionId.'/asset')->assertNotFound();
});
