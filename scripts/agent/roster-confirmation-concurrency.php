<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Location;
use Modules\People\Models\Employee;
use Modules\Performance\Actions\ConfirmReviewRoster;
use Modules\Performance\Services\ConfirmedReviewRoster;
use Modules\Performance\Services\ReviewRoster;

if ($argc < 4) {
    exit(2);
}
[$script, $repo, $mode, $slug] = $argv;
if (! preg_match('/^p1-roster-qa-[a-f0-9]{12}$/D', $slug) || getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'elcomware_freshcheck') {
    exit(3);
}
chdir($repo);
require $repo.'/vendor/autoload.php';
$app = require $repo.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$c = config('database.connections.pgsql');
if (! app()->environment('testing') || config('database.default') !== 'pgsql' || ($c['database'] ?? null) !== 'elcomware_freshcheck' || ! in_array($c['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true) || ! empty($c['url']) || config('mail.default') !== 'array' || config('queue.default') !== 'sync' || DB::selectOne('select current_database() as name')->name !== 'elcomware_freshcheck') {
    exit(4);
}

if ($mode === 'create') {
    if (Organization::query()->where('slug', $slug)->exists()) {
        exit(5);
    }
    $org = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Synthetic roster revision proof', $slug);
    $actor = $org->memberships()->firstOrFail();
    $peer = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'country' => 'TG', 'city' => 'Lomé', 'timezone' => 'UTC']);
    $make = fn (string $name, ?int $member, ?int $manager = null) => Employee::create(['organization_id' => $org->id, 'staff_no' => $name, 'legal_name' => $name, 'member_id' => $member, 'manager_id' => $manager, 'location_id' => $location->id, 'hired_on' => now()->subYear()->toDateString()]);
    $manager = $make('Manager', $actor->id);
    $peerEmployee = $make('Peer', $peer->id);
    $subject = $make('Subject', null, $manager->id);
    $date = now()->toDateString();
    $preview = app(ReviewRoster::class)->preview($org->id, $date, 'individual', $subject->id);
    $proposal = app(ConfirmReviewRoster::class)->handle($org, $actor, $date, 'individual', $subject->id, false, $preview['fingerprint'], null, [['employee_id' => $subject->id, 'manager_id' => $manager->id, 'peer_id' => $peerEmployee->id, 'reason' => '']]);
    echo json_encode(['previous_id' => $proposal->id, 'fingerprint' => $preview['fingerprint']]).PHP_EOL;
    exit;
}

$org = Organization::query()->where('slug', $slug)->sole();
$actor = $org->memberships()->firstOrFail();
$staff = Employee::query()->where('organization_id', $org->id)->get()->keyBy('staff_no');
$date = now()->toDateString();
$subject = $staff['Subject'];
$preview = app(ReviewRoster::class)->preview($org->id, $date, 'individual', $subject->id);

if ($mode === 'worker') {
    $previousId = (int) ($argv[4] ?? 0);
    $fingerprint = $argv[5] ?? '';
    $label = $argv[6] ?? '';
    $start = (float) ($argv[7] ?? 0);
    if (! preg_match('/^[AB]$/D', $label) || ! preg_match('/^[a-f0-9]{64}$/D', $fingerprint) || $previousId <= 0) {
        exit(6);
    }
    while (microtime(true) < $start) {
        usleep(1000);
    }
    try {
        $proposal = app(ConfirmReviewRoster::class)->handle($org, $actor, $date, 'individual', $subject->id, false, $fingerprint, $previousId, [['employee_id' => $subject->id, 'manager_id' => $staff['Peer']->id, 'peer_id' => $staff['Manager']->id, 'reason' => 'Concurrent test '.$label]]);
        echo json_encode(['worker' => $label, 'id' => $proposal->id, 'status' => $proposal->wasRecentlyCreated ? 'created' : 'repeated']).PHP_EOL;
    } catch (ValidationException) {
        echo json_encode(['worker' => $label, 'status' => 'stale']).PHP_EOL;
    }
} elseif ($mode === 'check') {
    $latest = app(ConfirmedReviewRoster::class)->latest($org->id, $actor->id, $preview['fingerprint']);
    echo json_encode([
        'proposals' => DB::table('review_roster_proposals')->where('organization_id', $org->id)->count(),
        'entries' => DB::table('review_roster_proposal_entries')->where('organization_id', $org->id)->count(),
        'audits' => DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'performance.roster_confirmed')->count(),
        'latest' => $latest['id'],
    ]).PHP_EOL;
} else {
    exit(7);
}
