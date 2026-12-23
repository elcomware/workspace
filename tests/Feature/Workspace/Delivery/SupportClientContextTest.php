<?php

namespace Tests\Feature\Workspace\Delivery;

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Delivery\ClientContextLock;
use App\Contracts\Delivery\NullClientContextLock;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Delivery\Actions\CreateProject;
use Modules\Delivery\Actions\UpdateProject;
use Modules\Sales\Actions\CreateAccount;
use Tests\TestCase;

final class SupportClientContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_writers_reject_stale_or_missing_client_context_without_a_counter_or_history(): void
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Context scope', 'context-scope');
        $actor = Membership::query()->where('organization_id', $org->id)->sole();
        $old = app(CreateAccount::class)->handle($org, $actor, ['name' => 'Old account', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id]);
        $new = app(CreateAccount::class)->handle($org, $actor, ['name' => 'New account', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id]);
        $project = app(CreateProject::class)->handle($org, $actor, [
            'account_id' => $old->id, 'contract_id' => null, 'code' => 'STALE-SUPPORT', 'name' => 'Context project', 'manager_id' => $actor->id,
            'status' => 'active', 'starts' => today()->toDateString(), 'ends' => null, 'currency' => 'XOF',
        ]);
        $base = "/work/{$org->slug}/support";
        $thread = ['project_id' => $project->id, 'subject' => 'Old context thread', 'visibility' => 'client'];
        $ticket = ['project_id' => $project->id, 'subject' => 'Old context ticket', 'details' => 'Old client details', 'priority' => 3];
        $this->actingAs($owner)->get($base)->assertInertia(fn (Assert $p) => $p->where('projects.0.accountId', (string) $old->id));
        app(UpdateProject::class)->handle($org, $actor, $project, [
            'name' => $project->name, 'account_id' => $new->id, 'manager_id' => $actor->id, 'ends' => null, 'stage' => 'Discover', 'description' => null,
        ]);

        foreach (['threads' => $thread, 'tickets' => $ticket] as $path => $body) {
            $this->postJson($base.'/'.$path, $body + ['expected_account_id' => $old->id])->assertUnprocessable()->assertJsonValidationErrors('expected_account_id');
            $this->postJson($base.'/'.$path, $body)->assertUnprocessable()->assertJsonValidationErrors('expected_account_id');
            $this->postJson($base.'/'.$path, $body + ['expected_account_id' => '9223372036854775808'])->assertUnprocessable()->assertJsonValidationErrors('expected_account_id');
        }
        $this->assertFalse(app(ClientContextLock::class)->lockClientContext($org->id, $project->id, $old->id));
        $other = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Foreign context', 'foreign-context');
        $this->assertFalse(app(ClientContextLock::class)->lockClientContext($other->id, $project->id, $new->id));
        $this->app->instance(ClientContextLock::class, new NullClientContextLock);
        foreach (['threads' => $thread, 'tickets' => $ticket] as $path => $body) {
            $this->postJson($base.'/'.$path, $body + ['expected_account_id' => $new->id])->assertUnprocessable()->assertJsonValidationErrors('expected_account_id');
        }
        $this->app->forgetInstance(ClientContextLock::class);
        $this->assertDatabaseCount('threads', 0);
        $this->assertDatabaseCount('tickets', 0);
        $this->get($base)->assertInertia(fn (Assert $p) => $p->where('projects.0.accountId', (string) $new->id));
        $this->postJson($base.'/threads', array_replace($thread, ['visibility' => 'internal']))->assertRedirect();
        $this->postJson($base.'/threads', $thread + ['expected_account_id' => $new->id])->assertRedirect();
        $this->postJson($base.'/tickets', $ticket + ['expected_account_id' => $new->id])->assertRedirect();
        $this->assertDatabaseHas('tickets', ['reference' => 'SUP-00001', 'project_id' => $project->id]);
        $this->assertDatabaseCount('threads', 2);
        $this->assertDatabaseCount('tickets', 1);
    }
}
