<?php

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Access\Models\Unit;
use Modules\Strategy\Actions\RecordKeyResultCheckin;
use Modules\Strategy\Actions\RecordManualIndicatorReading;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\KeyResult;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\AuthoritativeIndicatorReadings;
use Modules\Strategy\Services\ContributionCheckins;
use Modules\Strategy\Services\ContributionDefinitions;
use Modules\Strategy\Services\DirectionDashboardData;
use Modules\Strategy\Services\IndicatorSourcePolicies;

// This is a synthetic two-revision rehearsal, never an application installation command.
$mode = $argv[1] ?? '';
if (! in_array($mode, ['prepare', 'verify'], true) || getenv('WORKSPACE_R0_SYNTHETIC') !== '1' || getenv('APP_ENV') !== 'testing') {
    fwrite(STDERR, "Explicit synthetic testing mode required.\n");
    exit(2);
}

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function requireR0(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

requireR0($app->environment('testing') && config('database.default') === 'pgsql', 'Only testing PostgreSQL is supported.');
requireR0(config('database.connections.pgsql.host') === '127.0.0.1' && (string) config('database.connections.pgsql.port') === '55432', 'Use the dedicated loopback fixture server.');
$expected = $mode === 'prepare' ? 'elcomware_freshcheck' : 'workspace_r0_upgrade';
requireR0(config('database.connections.pgsql.database') === $expected, 'Wrong configured fixture database.');
requireR0(DB::selectOne('select current_database() as name')->name === $expected, 'Wrong connected fixture database.');
Carbon::setTestNow('2026-12-24 10:00:00');

function snapshotR0(int $org): string
{
    $snapshot = [];
    $tables = [
        'strategic_plans' => ['id', 'organization_id', 'name', 'starts', 'ends', 'status', 'owner_id'],
        'annual_plans' => ['id', 'organization_id', 'plan_id', 'year', 'unit_id', 'owner_id'],
        'objectives' => ['id', 'organization_id', 'annual_plan_id', 'title', 'owner_id', 'weight'],
        'indicators' => ['id', 'organization_id', 'objective_id', 'name', 'unit', 'baseline', 'target', 'direction'],
        'measurements' => ['id', 'organization_id', 'indicator_id', 'period_end', 'actual', 'recorded_by'],
        'key_results' => ['id', 'organization_id', 'objective_id', 'title', 'current_value', 'owner_id'],
        'key_result_checkins' => ['id', 'organization_id', 'key_result_id', 'observed_on', 'value', 'recorded_by'],
        'strategic_contributions' => ['id', 'organization_id', 'objective_id', 'indicator_id', 'unit_id', 'relationship'],
        'contribution_definitions' => ['id', 'organization_id', 'contribution_id', 'revision', 'status', 'baseline', 'target', 'measurement_kind'],
        'contribution_checkins' => ['id', 'organization_id', 'contribution_id', 'definition_id', 'revision', 'status', 'numerator', 'denominator'],
    ];
    foreach ($tables as $table => $columns) {
        $snapshot[$table] = DB::table($table)->where('organization_id', $org)->orderBy('id')->get($columns)->all();
        requireR0(count($snapshot[$table]) > 0, 'Missing synthetic records: '.$table);
    }

    return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
}

if ($mode === 'prepare') {
    requireR0(! Schema::hasTable('indicator_source_periods') && ! Schema::hasTable('indicator_source_allocations'), 'Historical source tables unexpectedly exist.');
    requireR0(! User::query()->exists() && ! Organization::query()->exists(), 'Fixture database must be empty before preparation.');
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(['email' => 'r0-owner@example.invalid']), 'Synthetic R0', 'synthetic-r0', 'XOF');
    $founder = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $reviewer = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create(['email' => 'r0-reviewer@example.invalid'])->id, 'status' => 'active']);
    $role = Role::query()->where('organization_id', $org->id)->where('code', 'executive_director')->firstOrFail();
    app(GrantRoleAssignment::class)->handle($org, $founder, ['member_id' => $reviewer->id, 'role_id' => $role->id]);
    $root = Unit::create(['organization_id' => $org->id, 'name' => 'Synthetic direction', 'code' => 'R0DIR']);
    $unit = Unit::create(['organization_id' => $org->id, 'name' => 'Synthetic operations', 'code' => 'R0OPS', 'parent_id' => $root->id]);
    $plan = StrategicPlan::create(['organization_id' => $org->id, 'name' => '2026 fixture', 'starts' => '2026-01-01', 'ends' => '2026-12-31', 'purpose' => 'Synthetic upgrade test', 'status' => 'active', 'owner_id' => $founder->id]);
    $annual = AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => 2026, 'unit_id' => $root->id, 'owner_id' => $founder->id]);
    $objective = Objective::create(['organization_id' => $org->id, 'annual_plan_id' => $annual->id, 'pillar' => 'process', 'title' => 'Synthetic process', 'owner_id' => $founder->id, 'weight' => '100', 'due_on' => '2026-12-31', 'level' => 'company']);
    $indicator = function (string $name) use ($org, $objective, $founder): Indicator {
        return Indicator::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'owner_id' => $founder->id, 'name' => $name, 'unit' => '%', 'baseline' => '0', 'target' => '80', 'direction' => 'increase', 'cadence' => 'monthly']);
    };
    $manual = $indicator('R0 manual');
    $ratio = $indicator('R0 ratio');
    $indicator('R0 unknown');
    Measurement::create(['organization_id' => $org->id, 'indicator_id' => $manual->id, 'period_end' => '2026-01-31', 'actual' => '12.345678', 'recorded_by' => $founder->id, 'recorded_at' => now()]);
    Measurement::create(['organization_id' => $org->id, 'indicator_id' => $manual->id, 'period_end' => '2026-06-30', 'actual' => '0', 'recorded_by' => $founder->id, 'recorded_at' => now()]);
    $kr = KeyResult::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'owner_id' => $founder->id, 'title' => 'R0 recorded result', 'metric_type' => 'percent', 'unit' => '%', 'baseline' => '0', 'target' => '80', 'current_value' => '0', 'direction' => 'increase', 'method' => 'latest', 'confidence' => 60, 'weight' => '1', 'due_on' => '2026-12-31']);
    app(RecordKeyResultCheckin::class)->handle($org, $founder, $kr, ['observed_on' => '2026-02-28', 'value' => '25.125', 'confidence' => 75]);
    $definitions = app(ContributionDefinitions::class);
    $rootContribution = $definitions->propose($org, $founder, ['objective_id' => $objective->id, 'indicator_id' => $ratio->id, 'relationship' => 'candidate_result', 'scope' => 'unit', 'subject_id' => $unit->id, 'definition' => ['title' => 'Synthetic checklist', 'baseline' => '0', 'target' => '80', 'unit' => '%', 'direction' => 'increase', 'starts' => '2026-01-01', 'ends' => '2026-03-31', 'method' => 'Checklist', 'measurement_kind' => 'ratio']]);
    $definitions->submit($org, $founder, $rootContribution->id, 1);
    $version = $definitions->decide($org, $reviewer, $rootContribution->id, 1, 'validated', 'Synthetic independent review');
    $checkins = app(ContributionCheckins::class);
    $entry = $checkins->submit($org, $founder, $rootContribution->id, $version->id, 0, ['period_start' => '2026-01-01', 'period_end' => '2026-03-31', 'observed_on' => '2026-03-31', 'kind' => 'ratio', 'numerator' => '9', 'denominator' => '10', 'note' => 'Synthetic evidence']);
    $checkins->decide($org, $reviewer, $entry->id, 'validated', 'Synthetic independent review');
    echo 'Pre-upgrade snapshot: '.snapshotR0($org->id).PHP_EOL;
    exit(0);
}

requireR0(Schema::hasTable('indicator_source_periods') && Schema::hasTable('indicator_source_allocations'), 'Both source tables required.');
$org = Organization::query()->where('slug', 'synthetic-r0')->firstOrFail();
requireR0(Organization::query()->count() === 1 && User::query()->count() === 2, 'Unexpected fixture contents.');
$founder = Membership::query()->where('organization_id', $org->id)->whereHas('user', fn ($query) => $query->where('email', 'r0-owner@example.invalid'))->firstOrFail();
$hash = snapshotR0($org->id);
requireR0($hash === ($argv[2] ?? ''), 'Historical records changed across upgrade.');
echo 'Post-upgrade snapshot: '.$hash.PHP_EOL;
$indicators = Indicator::query()->where('organization_id', $org->id)->get()->keyBy('name');
$manual = $indicators['R0 manual'];
$ratio = $indicators['R0 ratio'];
$unknown = $indicators['R0 unknown'];
$reader = app(AuthoritativeIndicatorReadings::class);
requireR0($reader->period($org, $manual->id, '2026-01-01', '2026-01-31')['actual'] === '12.345678', 'Exact prior reading missing.');
requireR0($reader->period($org, $manual->id, '2026-06-01', '2026-06-30')['actual'] === '0.000000', 'Prior zero missing.');
requireR0($reader->period($org, $unknown->id, '2026-06-01', '2026-06-30')['actual'] === null, 'Unknown was not preserved.');
$dashboard = app(DirectionDashboardData::class)->forOrganization($org, $founder, null, 'kpis');
$items = $dashboard['direction']['annualKpis'] ?? null;
$visible = false;
if (is_array($items)) {
    foreach ($items as $item) {
        if (is_array($item) && ($item['id'] ?? null) === $manual->id) {
            $visible = true;
            break;
        }
    }
}
requireR0($visible, 'Populated manager dashboard failed.');
$definition = DB::table('contribution_definitions')->where('organization_id', $org->id)->where('status', 'validated')->sole();
app(IndicatorSourcePolicies::class)->configure($org, $founder, $ratio->id, ['period_start' => '2026-01-01', 'period_end' => '2026-03-31', 'source' => 'contribution', 'reducer' => 'ratio', 'definition_ids' => [$definition->id], 'reason' => 'Synthetic upgrade evidence']);
$reading = $reader->period($org, $ratio->id, '2026-01-01', '2026-03-31');
requireR0($reading['actual'] === '90.000000' && $reading['numerator'] === '9.000000' && $reading['denominator'] === '10.000000', 'Historical ratio evidence could not be reused.');
$writer = app(RecordManualIndicatorReading::class);
$written = $writer->handle($org, $founder, $manual->id, '2026-07-31', '23.456789', 'Synthetic ordinary manual reading');
requireR0($written->actual === '23.456789', 'Ordinary manual write failed.');
$count = Measurement::query()->where('organization_id', $org->id)->count();
try {
    $writer->handle($org, $founder, $ratio->id, '2026-07-31', '18', 'Synthetic invalid scalar on ratio KPI');
    throw new RuntimeException('Guard unexpectedly accepted a scalar reading on a ratio indicator.');
} catch (ValidationException) {
    requireR0(Measurement::query()->where('organization_id', $org->id)->count() === $count, 'Rejected write changed historical records.');
}
echo "PASS: manager KPI dashboard, exact reading, zero vs unknown, validated ratio, ordinary manual write and mixed-method rejection.\n";
