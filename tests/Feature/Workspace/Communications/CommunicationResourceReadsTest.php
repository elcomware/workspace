<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Communications\Models\Conversation;
use Modules\Communications\Models\ConversationMessage;

it('separates shared conversations and mail queue visibility from membership', function () {
    $owner = User::factory()->create();
    $reader = User::factory()->create();
    $provision = app(OrganizationProvisioning::class);
    $org = $provision->bootstrap($owner, 'Communication permissions', 'communication-permissions');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $provision->addMember($org, $reader, 'Reader', 'member', $actor);
    $role = DB::table('roles')->where('organization_id', $org->id)->where('code', 'member')->value('id');
    $grant = static function (string $code) use ($org, $role): void {
        $id = DB::table('permissions')->where('organization_id', $org->id)->where('code', $code)->value('id');
        expect($id)->not->toBeNull();
        DB::table('role_permissions')->insert(['organization_id' => $org->id, 'role_id' => $role, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
    };
    $thread = Conversation::query()->create(['organization_id' => $org->id, 'title' => 'Private thread', 'contact_name' => 'Synthetic contact', 'channel' => 'email', 'contact' => 'contact@example.test', 'last_message_at' => now()]);
    ConversationMessage::query()->create(['organization_id' => $org->id, 'conversation_id' => $thread->id, 'direction' => 'client', 'body' => 'Private conversation', 'sent_at' => now()]);
    $base = "/work/{$org->slug}/communications";
    $this->actingAs($reader)->get($base)->assertForbidden();
    $this->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('workspace.unread', 0)->where('workspace.navigation.canViewCommunications', false));
    $grant('communications.conversations.view');
    $this->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('view', 'inbox')->has('conversations', 1)->where('conversations.0.id', $thread->id)
        ->where('workspace.unread', 1)->where('workspace.navigation.canViewCommunications', true)
        ->where('canViewMail', false)->where('mailQueueTable', null)->where('stats.queued', 0));
    $this->get($base.'?view=queue')->assertForbidden();
    DB::table('role_permissions')->where('organization_id', $org->id)->where('role_id', $role)->where('permission_id', DB::table('permissions')->where('organization_id', $org->id)->where('code', 'communications.conversations.view')->value('id'))->delete();
    $grant('communications.mail.view');
    $this->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('view', 'queue')->has('conversations', 0)->where('threadTable', null)->where('workspace.unread', 0)->where('canViewConversations', false));
    $this->get($base.'?view=threads')->assertForbidden();
});
