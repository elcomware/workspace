<?php

namespace Tests\Feature\Workspace\Delivery;

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Portal\NullPortalGrants;
use App\Contracts\Portal\PortalGrants;
use App\Contracts\Support\ClientSupport;
use App\Contracts\Support\NullClientSupport;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Actions\CreateDeliverable;
use Modules\Delivery\Actions\CreateProject;
use Modules\Delivery\Actions\UpdateProject;
use Modules\Delivery\Models\Project;
use Modules\Portal\Actions\GrantPortalAccess;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\CreateContact;
use Modules\Support\Actions\CreateThread;
use Tests\TestCase;

final class ProjectTransferHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_reassignment_preserves_client_history_and_allows_only_verified_clean_projects(): void
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Transfer scope', 'transfer-scope');
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        $client = User::factory()->create();
        $old = app(CreateAccount::class)->handle($org, $actor, ['name' => 'Old client', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id]);
        $new = app(CreateAccount::class)->handle($org, $actor, ['name' => 'New client', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id]);
        $contact = app(CreateContact::class)->handle($org, $actor, ['account_id' => $old->id, 'name' => 'Client contact', 'email' => $client->email, 'phone' => null, 'job_title' => null, 'consented' => true]);
        $make = static fn (string $code): Project => app(CreateProject::class)->handle($org, $actor, [
            'account_id' => $old->id, 'contract_id' => null, 'code' => $code, 'name' => $code, 'manager_id' => $actor->id,
            'status' => 'active', 'starts' => today()->toDateString(), 'ends' => null, 'currency' => 'XOF',
        ]);
        $move = static fn (Project $project): Project => app(UpdateProject::class)->handle($org, $actor, $project, [
            'name' => $project->name, 'account_id' => $new->id, 'manager_id' => $actor->id, 'ends' => null, 'stage' => 'Discover', 'description' => null,
        ]);
        $deny = function (Project $project) use ($move, $old): void {
            try {
                $move($project);
                $this->fail('Client history must prevent account reassignment.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('account_id', $e->errors());
            }
            $this->assertSame($old->id, $project->refresh()->account_id);
        };

        $withMessage = $make('TRANSFER-MESSAGE');
        $withMessage->forceFill(['client_access' => true])->save();
        $grant = app(GrantPortalAccess::class)->handle($org, $actor, [
            'project_id' => $withMessage->id, 'contact_id' => $contact->id, 'user_id' => $client->id, 'can_approve' => true, 'expires_at' => null,
        ]);
        $this->actingAs($client)->post("/portal/{$org->slug}/projects/{$withMessage->id}/messages", ['body' => 'Confidential old client discussion'])->assertRedirect();
        $withMessage->forceFill(['client_access' => false])->save();
        $grant->forceFill(['revoked_at' => now()])->save();
        $deny($withMessage);
        $this->assertDatabaseHas('messages', ['organization_id' => $org->id, 'body' => 'Confidential old client discussion']);

        // Previously granted access remains historical even without a message.
        $withGrant = $make('TRANSFER-GRANT');
        app(GrantPortalAccess::class)->handle($org, $actor, [
            'project_id' => $withGrant->id, 'contact_id' => $contact->id, 'user_id' => $client->id, 'can_approve' => false, 'expires_at' => now()->subDay()->toDateTimeString(),
        ]);
        $deny($withGrant);

        // A staff-authored client conversation must not travel to another client either.
        $withThread = $make('TRANSFER-THREAD');
        app(CreateThread::class)->handle($org, $actor, ['project_id' => $withThread->id, 'expected_account_id' => $old->id, 'subject' => 'Private context for client', 'visibility' => 'client']);
        $deny($withThread);

        $withPost = $make('TRANSFER-POST');
        DB::table('project_client_posts')->insert(['project_id' => $withPost->id, 'author_id' => $actor->id, 'title' => 'Old client update', 'summary' => 'Scheduled private details', 'versions' => '[]', 'publish_at' => now()->addDay()]);
        $deny($withPost);

        $withInvite = $make('TRANSFER-INVITATION');
        DB::table('portal_invitations')->insert(['organization_id' => $org->id, 'project_id' => $withInvite->id, 'contact_id' => $contact->id, 'user_id' => $client->id, 'invited_by' => $actor->id, 'email' => $client->email, 'token_hash' => hash('sha256', 'synthetic historical invitation'), 'can_approve' => false, 'expires_at' => now()->subDay(), 'revoked_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $deny($withInvite);

        $withBrand = $make('TRANSFER-BRANDING');
        DB::table('portal_project_branding')->insert(['organization_id' => $org->id, 'project_id' => $withBrand->id, 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $deny($withBrand);

        $withDeliverable = $make('TRANSFER-DELIVERABLE');
        app(CreateDeliverable::class)->handle($org, $actor, $withDeliverable, ['output_id' => null, 'title' => 'Client deliverable', 'due_on' => today()->addDay()->toDateString(), 'status' => 'draft']);
        $deny($withDeliverable);

        $withUnsharedHistory = $make('TRANSFER-RECORD');
        $record = DB::table('delivery_records')->insertGetId(['project_id' => $withUnsharedHistory->id, 'kind' => 'Report', 'title' => 'Previously shared', 'status' => 'Done', 'shared' => false, 'revision' => 2, 'data' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('delivery_record_history')->insert(['record_id' => $record, 'revision' => 1, 'actor' => 'Synthetic fixture', 'at' => now(), 'snapshot' => json_encode(['shared' => true])]);
        $deny($withUnsharedHistory);

        // Purely unshared project with no external history can move.
        $clean = $make('TRANSFER-CLEAN');
        $this->assertSame($new->id, $move($clean)->account_id);

        // Optional module absence cannot be treated as proof of no history.
        $unknownPortal = $make('TRANSFER-UNKNOWN-PORTAL');
        $this->app->instance(PortalGrants::class, new NullPortalGrants);
        $deny($unknownPortal);
        $this->app->forgetInstance(PortalGrants::class);
        $unknownSupport = $make('TRANSFER-UNKNOWN-SUPPORT');
        $this->app->instance(ClientSupport::class, new NullClientSupport);
        $deny($unknownSupport);
    }
}
