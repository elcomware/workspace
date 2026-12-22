<?php

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Delivery\Actions\CreateDeliverable;
use Modules\Delivery\Actions\CreateProject;
use Modules\Delivery\Actions\PublishDeliverableVersion;
use Modules\Delivery\Models\VersionComment;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\LibraryIngest;
use Modules\Portal\Actions\GrantPortalAccess;
use Modules\Portal\Models\ClientDecision;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\CreateContact;
use Modules\Support\Actions\CreateThread;
use Modules\Support\Actions\PostMessage;
use Modules\Support\Models\Message;
use Modules\Support\Models\Ticket;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'elcomware_freshcheck' || getenv('QA_PORTAL_WORKFLOW') !== '1') {
    exit(2);
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = config('database.connections.pgsql');
if (! app()->environment('testing') || config('database.default') !== 'pgsql' || ($db['database'] ?? null) !== 'elcomware_freshcheck'
    || ! in_array($db['host'] ?? null, ['localhost', '127.0.0.1', '::1'], true) || ! empty($db['url'])
    || config('cache.default') !== 'array' || config('mail.default') !== 'array' || config('queue.default') !== 'sync'
    || DB::selectOne('select current_database() as name')->name !== 'elcomware_freshcheck') {
    exit(3);
}
if (($argv[1] ?? '') === 'verify') {
    $fixture = json_decode(file_get_contents($argv[2]), true, flags: JSON_THROW_ON_ERROR);
    $projectId = (int) $fixture['project'];
    $orgId = (int) $fixture['organization'];
    if (! str_starts_with((string) Organization::query()->whereKey($orgId)->value('slug'), 'portal-qa-')) {
        exit(4);
    }
    $approved = ClientDecision::query()->where('version_id', $fixture['approved_version'])->where('decision', 'approved')->exists();
    $changes = ClientDecision::query()->where('version_id', $fixture['change_version'])->where('decision', 'changes_requested')->exists();
    $message = Message::query()->where('thread_id', $fixture['client_thread'])->where('body', 'QA browser client message')->exists();
    $ticket = Ticket::query()->where('organization_id', $orgId)->where('project_id', $projectId)->where('subject', 'QA browser support request')->sole();
    $reply = DB::table('ticket_replies')->where('ticket_id', $ticket->id)->where('body', 'QA browser support reply')->where('internal', false)->exists();
    $comment = VersionComment::query()->where('organization_id', $orgId)->where('version_id', $fixture['change_version'])->where('body', 'QA French reviewer comment')->where('from_client', true)->exists();
    $result = ['approved' => $approved, 'changes_requested' => $changes, 'message' => $message, 'ticket' => true, 'reply' => $reply, 'french_reviewer_comment' => $comment];
    echo json_encode($result).PHP_EOL;
    exit(in_array(false, $result, true) ? 5 : 0);
}
if (($argv[1] ?? '') !== 'seed' || ! is_string(getenv('QA_PORTAL_PASSWORD')) || strlen(getenv('QA_PORTAL_PASSWORD')) < 16) {
    exit(6);
}
$key = bin2hex(random_bytes(5));
$slug = 'portal-qa-'.$key;
$password = Hash::make(getenv('QA_PORTAL_PASSWORD'));
$founder = User::factory()->create(['name' => 'QA Project Director', 'email' => $key.'-staff@example.test']);
$client = User::factory()->create(['name' => 'QA Approver', 'email' => $key.'-approver@example.test', 'password' => $password, 'locale' => 'en-GB']);
$viewer = User::factory()->create(['name' => 'QA Reviewer', 'email' => $key.'-reviewer@example.test', 'password' => $password, 'locale' => 'fr-TG']);
$org = app(BootstrapOrganization::class)->handle($founder, 'QA Project Studio '.$key, $slug, 'XOF');
$actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $founder->id)->sole();
$account = app(CreateAccount::class)->handle($org, $actor, [
    'name' => 'QA Client Organization', 'kind' => 'client', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
]);
$projects = [];
foreach (['QA Website Redesign', 'QA Other Project', 'QA Empty Project'] as $i => $name) {
    $projects[] = app(CreateProject::class)->handle($org, $actor, [
        'account_id' => $account->id, 'contract_id' => null, 'code' => 'QA-'.strtoupper($key).'-'.($i + 1), 'name' => $name,
        'manager_id' => $actor->id, 'status' => 'active', 'starts' => today()->toDateString(), 'ends' => null, 'currency' => 'XOF',
    ]);
}
[$project,$other,$empty] = $projects;
foreach ($projects as $p) {
    $p->forceFill(['client_access' => true])->save();
}
foreach ([[$client, true], [$viewer, false]] as [$user,$canApprove]) {
    $contact = app(CreateContact::class)->handle($org, $actor, [
        'account_id' => $account->id, 'name' => $user->name, 'email' => $user->email, 'phone' => null, 'job_title' => 'QA reviewer', 'consented' => true,
    ]);
    app(GrantPortalAccess::class)->handle($org, $actor, [
        'project_id' => $project->id, 'contact_id' => $contact->id, 'user_id' => $user->id,
        'can_approve' => $canApprove, 'expires_at' => now()->addMonth()->toDateTimeString(),
    ]);
    if ($canApprove) {
        app(GrantPortalAccess::class)->handle($org, $actor, [
            'project_id' => $empty->id, 'contact_id' => $contact->id, 'user_id' => $user->id,
            'can_approve' => true, 'expires_at' => null,
        ]);
    }
}
$versions = [];
foreach (['QA Homepage Proof', 'QA Brand Proof'] as $i => $title) {
    $body = 'Synthetic client deliverable '.$title;
    $library = MediaLibrary::query()->where('organization_id', $org->id)->where('scope_type', 'project')->where('scope_id', $project->id)->sole();
    $item = app(LibraryIngest::class)->file($org, $library, 'Deliverables', $actor, $title, 'qa-proof-'.$i.'.txt', $body)['item'];
    $asset = MediaVersion::query()->findOrFail($item->current_version_id)->asset;
    $deliverable = app(CreateDeliverable::class)->handle($org, $actor, $project, [
        'output_id' => null, 'title' => $title, 'due_on' => today()->addWeek()->toDateString(), 'status' => 'draft',
    ]);
    $versions[] = app(PublishDeliverableVersion::class)->handle($org, $actor, $deliverable, $asset->id);
}
$thread = app(CreateThread::class)->handle($org, $actor, ['project_id' => $project->id, 'subject' => 'QA client thread', 'visibility' => 'client']);
$internal = app(CreateThread::class)->handle($org, $actor, ['project_id' => $project->id, 'subject' => 'QA internal thread', 'visibility' => 'internal']);
app(PostMessage::class)->handle($org, $founder, $thread, ['body' => 'QA visible team note']);
app(PostMessage::class)->handle($org, $founder, $internal, ['body' => 'QA INTERNAL NOT VISIBLE']);
echo json_encode([
    'slug' => $slug, 'organization' => $org->id, 'project' => $project->id, 'other' => $other->id, 'empty' => $empty->id,
    'approver' => $client->email, 'reviewer' => $viewer->email, 'client_thread' => $thread->id,
    'approved_version' => $versions[0]->id, 'change_version' => $versions[1]->id,
]).PHP_EOL;
