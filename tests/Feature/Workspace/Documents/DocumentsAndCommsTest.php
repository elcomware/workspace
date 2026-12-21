<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Communications\Actions\MarkMailSent;
use Modules\Communications\Actions\QueueDocumentMail;
use Modules\Communications\Actions\SendNotification;
use Modules\Documents\Actions\CreateBrandProfile;
use Modules\Documents\Actions\CreateDocument;
use Modules\Documents\Actions\CreateTemplate;
use Modules\Documents\Actions\SaveDocumentVersion;

it('installs all 6 documents and communications tables', function () {
    foreach (['brand_profiles', 'templates', 'documents', 'document_versions', 'mail_queue', 'notifications'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Expected table [{$table}] to exist.");
    }
});

it('versions templates and documents, dispatches mail, and isolates member notifications', function () {
    $founder = User::factory()->create();
    $colleague = User::factory()->create();
    $otherUser = User::factory()->create();

    $org = app(BootstrapOrganization::class)->handle($founder, 'Docs Studio', 'docs-studio', 'XOF');
    app(BootstrapOrganization::class)->handle($otherUser, 'Other Studio', 'other-docs', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    $colleagueMember = Membership::create([
        'organization_id' => $org->id, 'user_id' => $colleague->id, 'status' => 'active',
    ]);
    $memberRole = Role::query()->where('organization_id', $org->id)->where('code', 'member')->firstOrFail();
    app(GrantRoleAssignment::class)->handle($org, $actor, [
        'member_id' => $colleagueMember->id, 'role_id' => $memberRole->id, 'starts' => now()->subMinute()->toDateTimeString(),
    ]);

    $brand = app(CreateBrandProfile::class)->handle($org, $actor, [
        'name' => 'Corporate Brand', 'logo_id' => null, 'letterhead_id' => null,
        'footer' => 'Elcomware Workspace', 'colors' => ['primary' => '#111'], 'typography' => ['body' => 'Inter'],
    ]);

    $tpl1 = app(CreateTemplate::class)->handle($org, $actor, [
        'brand_id' => $brand->id, 'kind' => 'letter', 'name' => 'Offer Letter',
        'layout' => ['page' => 'A4'], 'body' => ['text' => 'v1'],
    ]);
    $tpl2 = app(CreateTemplate::class)->handle($org, $actor, [
        'brand_id' => $brand->id, 'kind' => 'letter', 'name' => 'Offer Letter',
        'layout' => ['page' => 'A4'], 'body' => ['text' => 'v2'],
    ]);
    expect($tpl1->revision)->toBe(1);
    expect($tpl2->revision)->toBe(2);

    $doc = app(CreateDocument::class)->handle($org, $actor, [
        'template_id' => $tpl2->id, 'project_id' => null, 'account_id' => null,
        'kind' => 'letter', 'title' => 'Engagement Letter', 'content' => ['body' => 'Draft body'],
    ]);
    $v2 = app(SaveDocumentVersion::class)->handle($org, $actor, $doc, [
        'content' => ['body' => 'Final body'], 'output_id' => null, 'status' => 'final',
    ]);
    expect($v2->revision)->toBe(2);
    expect($doc->refresh()->status)->toBe('final');

    // Queue & mark sent
    $mail = app(QueueDocumentMail::class)->handle($org, $actor, [
        'version_id' => $v2->id, 'recipient' => 'client@example.org', 'send_after' => null,
    ]);
    expect($mail->status)->toBe('queued');
    $sent = app(MarkMailSent::class)->handle($org, $actor, $mail, 'PROV-123');
    expect($sent->status)->toBe('sent');
    expect($sent->provider_ref)->toBe('PROV-123');

    // Notification read isolation: colleague cannot mark founder's notification read
    $notif = app(SendNotification::class)->handle($org, [
        'member_id' => $actor->id, 'title' => 'Review due', 'body' => 'Check rev 2', 'link' => null,
    ]);
    $this->actingAs($colleague)
        ->post("/work/{$org->slug}/communications/notifications/{$notif->id}/read")
        ->assertForbidden();
    $this->actingAs($founder)
        ->post("/work/{$org->slug}/communications/notifications/{$notif->id}/read")
        ->assertRedirect();
    expect($notif->refresh()->read_at)->not->toBeNull();

    // Dashboard renders and cross-org blocked
    $this->actingAs($founder)->get("/work/{$org->slug}/documents")->assertOk()
        ->assertInertia(fn ($page) => $page->component('documents/index')->where('stats.versions', 2));
    $this->actingAs($founder)->get("/work/{$org->slug}/communications")->assertOk()
        ->assertInertia(fn ($page) => $page->component('communications/index')->where('stats.sent', 1));
    $this->actingAs($otherUser)->get("/work/{$org->slug}/documents")->assertNotFound();
    $this->actingAs($otherUser)->get("/work/{$org->slug}/communications")->assertNotFound();
});
