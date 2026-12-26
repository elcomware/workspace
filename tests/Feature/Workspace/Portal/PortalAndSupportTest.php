<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Delivery\Actions\CreateDeliverable;
use Modules\Delivery\Actions\CreateProject;
use Modules\Delivery\Actions\PublishDeliverableVersion;
use Modules\Delivery\Services\ClientProjectDocumentIndex;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Services\ClientInvoiceDocumentIndex;
use Modules\Media\Models\Asset;
use Modules\Portal\Actions\GrantPortalAccess;
use Modules\Portal\Actions\RevokePortalAccess;
use Modules\Portal\Models\ClientDecision;
use Modules\Portal\Notifications\SpaceInvitation;
use Modules\Portal\Services\ClientDocumentProjectScopes;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\CreateContact;
use Modules\Support\Actions\CreateThread;
use Modules\Support\Actions\PostMessage;
use Modules\Support\Models\Message;
use Modules\Support\Models\Ticket;

it('installs all 5 portal and support tables', function () {
    foreach (['portal_access', 'client_decisions', 'threads', 'messages', 'tickets'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Expected table [{$table}] to exist.");
    }
});

it('isolates external client portal access, enforces approval permissions, and hides internal threads', function () {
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

    $asset = Asset::create([
        'organization_id' => $org->id, 'disk' => 'local', 'object_key' => 'deliverables/design.pdf',
        'original_name' => 'design.pdf', 'media_type' => 'application/pdf', 'bytes' => 1024,
        'sha256' => hash('sha256', 'design'), 'scan_status' => 'clean', 'uploaded_by' => $actor->id,
    ]);
    $deliverable = app(CreateDeliverable::class)->handle($org, $actor, $project, [
        'output_id' => null, 'title' => 'Homepage Mockup', 'due_on' => '2026-03-01', 'status' => 'draft',
    ]);
    $version = app(PublishDeliverableVersion::class)->handle($org, $actor, $deliverable, $asset->id);

    $clientThread = app(CreateThread::class)->handle($org, $actor, [
        'project_id' => $project->id, 'expected_account_id' => $account->id, 'subject' => 'Design feedback', 'visibility' => 'client',
    ]);
    $internalThread = app(CreateThread::class)->handle($org, $actor, [
        'project_id' => $project->id, 'subject' => 'Internal margin notes', 'visibility' => 'internal',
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

    $this->actingAs($clientUser)->get('/portal')->assertInertia(fn ($page) => $page
        ->component('portal/home')->has('projects', 1)
        ->where('projects.0.pending', 1)->where('projects.0.canApprove', true)
        ->where('projects.0.url', "/portal/{$org->slug}/projects/{$project->id}"));

    foreach (['issued', 'draft', 'unrelated'] as $ref) {
        $invoice = Invoice::create([
            'organization_id' => $org->id, 'account_id' => $account->id,
            'project_id' => $ref === 'unrelated' ? null : $project->id, 'reference' => $ref,
            'issued_on' => today(), 'due_on' => today()->addWeek(), 'currency' => 'XOF',
            'status' => $ref === 'draft' ? 'draft' : 'issued',
        ]);
        $invoice->lines()->create(['organization_id' => $org->id, 'description' => 'Design', 'quantity' => 2, 'unit_price' => 50, 'tax_rate' => 10]);
    }

    $scope = app(ClientDocumentProjectScopes::class)->forUser($clientUser);
    expect(count($scope))->toBe(1);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $deliverables = app(ClientProjectDocumentIndex::class)->entries($clientUser, null, '', null, 21, $scope);
    $invoices = app(ClientInvoiceDocumentIndex::class)->entries($clientUser, null, '', null, 21, $scope);
    $sourceQueries = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($sourceQueries)->toBe(2);
    expect(count($deliverables))->toBe(1)->and($deliverables[0]->id)->toBe($version->id)->and($deliverables[0]->downloadUrl)->toContain('/versions/'.$version->id.'/asset');
    expect(count($invoices))->toBe(1)->and($invoices[0]->reference)->toBe('issued');
    $this->actingAs($clientUser)->get('/portal/documents')->assertOk()->assertInertia(fn ($p) => $p->component('portal/documents')->has('documents.rows', 2));
    $this->get('/portal/documents?kind=invoice')->assertOk()->assertInertia(fn ($p) => $p->has('documents.rows', 1)->where('documents.rows.0.reference', 'issued'));
    $this->get('/portal/documents?cursor=invalid')->assertUnprocessable();
    expect(app(ClientDocumentProjectScopes::class)->forUser($founder))->toBe([]);
    $project->forceFill(['client_access' => false])->save();
    expect(app(ClientProjectDocumentIndex::class)->entries($clientUser, null, '', null, 21, $scope))->toBe([]);
    $project->forceFill(['client_access' => true])->save();

    // Client user CAN view their portal projection: only client-visible messages, never internal threads
    app(PostMessage::class)->handle($org, $founder, $internalThread, ['body' => 'Margin is thin']);
    app(PostMessage::class)->handle($org, $founder, $clientThread, ['body' => 'Here is the first mockup']);
    $this->actingAs($clientUser)
        ->get("/portal/{$org->slug}/projects/{$project->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('portal/project')
            ->has('invoices', 1)->where('invoices.0.reference', 'issued')
            ->where('invoices.0.balance', 110)
            ->has('messages', 1)
            ->where('messages.0.body', 'Here is the first mockup')
            ->has('files', 1)
        );

    // Client user CAN message the team: it lands in the client-visible conversation
    $this->actingAs($clientUser)
        ->post("/portal/{$org->slug}/projects/{$project->id}/messages", [
            'body' => 'Looks great!',
        ])
        ->assertRedirect();
    expect(Message::query()->where('thread_id', $clientThread->id)->count())->toBe(2);
    expect(Message::query()->where('thread_id', $internalThread->id)->count())->toBe(1);

    // Client user CAN submit a support ticket
    $this->actingAs($clientUser)
        ->post("/portal/{$org->slug}/projects/{$project->id}/tickets", [
            'subject' => 'Font question', 'details' => 'Can we adjust heading size?',
        ])
        ->assertRedirect();
    expect(Ticket::query()->where('access_id', $grant->id)->count())->toBe(1);

    $ticket = Ticket::where('access_id', $grant->id)->sole();
    expect($ticket->reference)->toBe('SUP-00001');
    $this->actingAs($actor->user)->post("/work/{$org->slug}/support/tickets/{$ticket->id}/replies", ['body' => 'Private escalation 372', 'internal' => true])->assertSessionHasNoErrors()->assertRedirect();
    $this->assertDatabaseHas('ticket_replies', ['ticket_id' => $ticket->id, 'internal' => true, 'body' => 'Private escalation 372']);
    $projectUrl = "/portal/{$org->slug}/projects/{$project->id}";
    $this->actingAs($clientUser)->get($projectUrl)->assertInertia(fn ($page) => $page->has('tickets', 1)->where('tickets.0.reference', 'SUP-00001')->has('tickets.0.replies', 0))->assertDontSee('Private escalation 372');
    $this->actingAs($viewerClient)->get($projectUrl)->assertInertia(fn ($page) => $page->has('tickets', 0))->assertDontSee('Font question');
    $this->actingAs($viewerClient)->post($projectUrl."/tickets/{$ticket->id}/replies", ['body' => 'Wrong contact'])->assertNotFound();

    // Read-only portal user CANNOT approve deliverables
    $this->actingAs($viewerClient)
        ->post("/portal/{$org->slug}/projects/{$project->id}/versions/{$version->id}/decide", [
            'decision' => 'approved', 'comment' => 'Not allowed',
        ])
        ->assertForbidden();

    $this->actingAs($clientUser)
        ->post("/portal/{$org->slug}/projects/{$project->id}/versions/{$version->id}/decide", [
            'decision' => 'changes_requested', 'comment' => ' ',
        ])->assertSessionHasErrors('comment');

    // Approver CAN approve the pinned version
    $this->actingAs($clientUser)
        ->post("/portal/{$org->slug}/projects/{$project->id}/versions/{$version->id}/decide", [
            'decision' => 'approved', 'comment' => 'Approved!',
        ])
        ->assertRedirect();
    expect(ClientDecision::query()->where('version_id', $version->id)->firstOrFail()->decision)->toBe('approved');
    expect($deliverable->refresh()->status)->toBe('approved');

    $this->get('/portal')->assertInertia(fn ($page) => $page->where('projects.0.pending', 0)->where('projects.0.openTickets', 1));

    // Staff and the scoped client share the same organization numbering counter.
    $this->actingAs($founder)->post("/work/{$org->slug}/support/tickets", [
        'project_id' => $project->id, 'expected_account_id' => $account->id, 'subject' => 'Staff support request',
        'details' => 'Internal fixture', 'priority' => 3,
    ])->assertSessionHasNoErrors()->assertRedirect();
    $staffTicket = Ticket::query()->where('organization_id', $org->id)->where('subject', 'Staff support request')->sole();
    expect($staffTicket->reference)->toBe('SUP-00002');
    $this->actingAs($clientUser)->get($projectUrl)->assertInertia(fn ($page) => $page->has('tickets', 1)->where('tickets.0.reference', 'SUP-00001'))->assertDontSee('Staff support request');

    Notification::fake();
    $this->actingAs($founder)->post("/work/{$org->slug}/portal/grants", [
        'project_id' => $project->id, 'contact_id' => $contact->id, 'user_id' => $clientUser->id,
        'can_approve' => true, 'expires_at' => now()->addMonth()->toDateTimeString(), 'invite' => true,
    ])->assertNotFound();
    Notification::assertNothingSent();

    $endpoint = "/work/{$org->slug}/portal/grants/{$grant->id}";
    $this->actingAs($founder)->post($endpoint, ['action' => 'resend'])->assertRedirect();
    Notification::assertSentTo($clientUser, SpaceInvitation::class);
    $invitation = Notification::sent($clientUser, SpaceInvitation::class)->sole();
    expect($invitation)->toBeInstanceOf(ShouldQueue::class)
        ->and($invitation->queue)->toBe('mail')
        ->and($invitation->afterCommit)->toBeTrue()
        ->and($invitation->shouldSend($clientUser, 'mail'))->toBeTrue()
        ->and($invitation->shouldSend($viewerClient, 'mail'))->toBeFalse();
    $grant->update(['expires_at' => now()->subMinute()]);
    expect($invitation->shouldSend($clientUser, 'mail'))->toBeFalse();
    $grant->update(['expires_at' => now()->addMonth()]);
    $this->post($endpoint, ['action' => 'role', 'can_approve' => false])->assertRedirect();
    expect($grant->refresh()->can_approve)->toBeFalse();
    $this->actingAs($clientUser)->post($endpoint, ['action' => 'role', 'can_approve' => true])->assertNotFound();

    // Revoking portal access immediately blocks access and future decisions
    app(RevokePortalAccess::class)->handle($org, $actor, $grant);
    expect($invitation->shouldSend($clientUser, 'mail'))->toBeFalse();
    $this->get('/portal')->assertInertia(fn ($page) => $page->has('projects', 0));
    $this->actingAs($clientUser)->get("/portal/{$org->slug}/projects/{$project->id}")->assertForbidden();
});
