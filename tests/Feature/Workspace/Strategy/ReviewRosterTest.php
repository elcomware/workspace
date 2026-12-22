<?php

use App\Contracts\Access\ReviewScopeDirectory;
use App\Contracts\Access\ReviewScopeSnapshot;
use App\Contracts\Access\ReviewTeamScope;
use App\Contracts\Access\ReviewUnitScope;
use App\Contracts\People\ReviewStaffDirectory;
use App\Contracts\People\ReviewStaffMember;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Location;
use Modules\Access\Models\Unit;
use Modules\People\Models\Position;
use Modules\Performance\Services\ReviewRoster;

it('previews distinct subjects and eligible current manager or leads without assigning a peer', function () {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $directory = Mockery::mock(ReviewStaffDirectory::class);
    $staff = [
        new ReviewStaffMember(1, 'Cleaner', 11, null, 2),
        new ReviewStaffMember(2, 'Manager', 11, 20, null),
        new ReviewStaffMember(3, 'Team worker', 11, 30, null),
        new ReviewStaffMember(4, 'Suspended manager', 11, 40, null),
        new ReviewStaffMember(5, 'Other worker', 12, 50, 4),
        new ReviewStaffMember(6, 'Unassigned', null, null, null),
        new ReviewStaffMember(7, 'Self conflict', 11, 70, 7),
    ];
    $directory->shouldReceive('onDate')->with(99, '2026-12-22')->andReturn($staff);
    $directory->shouldReceive('onDate')->with(99, '2026-01-01')->andReturn([
        new ReviewStaffMember(8, 'Former worker', 11, 80, null),
    ]);
    $scope = Mockery::mock(ReviewScopeDirectory::class);
    $units = [10 => new ReviewUnitScope(10, 'Operations', null, 20), 11 => new ReviewUnitScope(11, 'Delivery', 10, 20), 12 => new ReviewUnitScope(12, 'Other', null, null)];
    $teams = [100 => new ReviewTeamScope(100, 'Delivery A', 11, 20, [20, 30, 40, 70])];
    $scope->shouldReceive('onDate')->with(99, '2026-12-22')->andReturn(new ReviewScopeSnapshot($units, $teams, [20, 30, 50, 70, 80]));
    $scope->shouldReceive('onDate')->with(99, '2026-01-01')->andReturn(new ReviewScopeSnapshot($units, $teams, [20, 30, 50, 70, 80]));
    $roster = new ReviewRoster($directory, $scope);

    $unit = $roster->preview(99, '2026-12-22', 'unit', 10, true);
    $rows = collect($unit['subjects'])->keyBy('employee_id');
    expect($rows->keys()->all())->toBe([1, 2, 3, 4, 7])
        ->and($rows[1]['manager_id'])->toBe(2)
        ->and($rows[1]['manager_source'])->toBe('recorded_manager')
        ->and($rows[3]['manager_id'])->toBe(2)
        ->and($rows[3]['manager_source'])->toBe('unit_head')
        ->and($rows[2]['manager_id'])->toBeNull()
        ->and($rows[7]['manager_id'])->toBeNull()
        ->and($rows[7]['manager_source'])->toBe('unresolved')
        ->and(collect($unit['reviewers'])->pluck('employee_id')->all())->toBe([2, 3, 5, 7]);
    $team = $roster->preview(99, '2026-12-22', 'team', 100);
    expect(collect($team['subjects'])->pluck('employee_id')->all())->toBe([2, 3, 4, 7])
        ->and($team['subjects'][1]['manager_source'])->toBe('team_lead')
        ->and($team['subjects'][1]['peer_id'])->toBeNull()
        ->and($team['options']['team'])->toBe([['id' => 100, 'name' => 'Delivery A · Delivery']])
        ->and(collect($team['options']['individual'])->pluck('id')->all())->toBe([1, 2, 3, 4, 5, 6, 7]);
    expect($roster->preview(99, '2026-12-22', 'team', 999))->toBeNull()
        ->and($roster->preview(99, '2026-12-22', 'unit', 10)['subjects'])->toBe([])
        ->and($roster->preview(99, '2026-12-22', 'individual', 5)['subjects'][0]['manager_id'])->toBeNull();
    $historical = $roster->preview(99, '2026-01-01', 'unit', 11);
    expect($historical['subjects'][0]['employee_id'])->toBe(8)
        ->and($historical['subjects'][0]['manager_id'])->toBeNull()
        ->and($historical['subjects'][0]['manager_source'])->toBe('unresolved')
        ->and(collect($historical['reviewers'])->pluck('employee_id')->all())->not->toContain(8);
    $this->travelBack();
});

it('allows review managers to preview their own organization only and never grants access to ordinary or inactive accounts', function () {
    $founder = User::factory()->create();
    $foreign = User::factory()->create();
    $ordinary = User::factory()->create();
    $inactive = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Preview', 'preview', 'XOF');
    $other = app(BootstrapOrganization::class)->handle($foreign, 'Other Preview', 'other-preview', 'XOF');
    Membership::create(['organization_id' => $org->id, 'user_id' => $ordinary->id, 'status' => 'active']);
    Membership::create(['organization_id' => $org->id, 'user_id' => $inactive->id, 'status' => 'suspended']);
    $url = "/work/{$org->slug}/performance/review-roster?date=2026-12-22&scope=organization";
    $this->actingAs($founder)->getJson($url)->assertOk()->assertJsonStructure(['subjects', 'reviewers', 'options' => ['individual', 'unit', 'team']])->assertHeader('Cache-Control', 'no-store, private');
    $this->actingAs($ordinary)->getJson($url)->assertForbidden();
    $this->actingAs($inactive)->getJson($url)->assertNotFound();
    $this->actingAs($foreign)->getJson($url)->assertNotFound();
    $foreignUnit = Unit::create(['organization_id' => $other->id, 'name' => 'Foreign', 'code' => 'FO']);
    $this->actingAs($founder)->getJson("/work/{$org->slug}/performance/review-roster?date=2026-12-22&scope=unit&subject_id={$foreignUnit->id}")->assertNotFound();
    $this->getJson("/work/{$org->slug}/performance/review-roster?date=2026-02-31&scope=organization")->assertUnprocessable();
    $this->getJson("/work/{$org->slug}/performance/review-roster?date=2026-12-22&scope=team")->assertUnprocessable();
});

it('keeps actual preview query count constant from 25 to 500 contracted staff', function () {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Preview Scale', 'preview-scale', 'XOF');
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $unit = Unit::create(['organization_id' => $org->id, 'name' => 'Operations', 'code' => 'OPS']);
    $position = Position::create(['organization_id' => $org->id, 'unit_id' => $unit->id, 'title' => 'Staff', 'grade' => 'A', 'description' => '']);
    $add = function (int $from, int $to) use ($org, $location, $position): void {
        foreach (array_chunk(range($from, $to), 50) as $chunk) {
            DB::table('employees')->insert(array_map(fn ($n) => [
                'organization_id' => $org->id, 'staff_no' => 'S-'.$n, 'legal_name' => 'Staff '.$n,
                'hired_on' => '2026-01-01', 'location_id' => $location->id,
            ], $chunk));
            $ids = DB::table('employees')->where('organization_id', $org->id)->whereIn('staff_no', array_map(fn ($n) => 'S-'.$n, $chunk))->pluck('id')->all();
            DB::table('employment_contracts')->insert(array_map(fn ($id) => [
                'organization_id' => $org->id, 'employee_id' => $id, 'position_id' => $position->id,
                'category' => 'permanent', 'starts' => '2026-01-01', 'base_pay' => 10000, 'frequency' => 'monthly', 'currency' => 'XOF',
            ], $ids));
        }
    };
    $roster = app(ReviewRoster::class);
    $measure = function (int $count) use ($roster, $org, $unit): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $preview = $roster->preview($org->id, '2026-12-22', 'unit', $unit->id);
            expect($preview['subjects'])->toHaveCount($count)
                ->and($preview['reviewers'])->toBe([]);

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    };
    $add(1, 25);
    $small = $measure(25);
    $add(26, 500);
    expect($measure(500))->toBe($small)->and($small)->toBe(5);
    $this->travelBack();
});
