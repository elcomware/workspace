<?php

use App\Contracts\People\ReviewStaffDirectory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Location;
use Modules\Access\Models\Unit;
use Modules\People\Models\Employee;
use Modules\People\Models\EmploymentContract;
use Modules\People\Models\Position;

it('resolves dated staff and their effective position without inventing past managers', function () {
    $this->travelTo(now()->setDate(2026, 12, 22));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Roster', 'roster', 'XOF');
    $other = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other roster', 'other-roster', 'XOF');
    $location = Location::create(['organization_id' => $org->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $unit = Unit::create(['organization_id' => $org->id, 'name' => 'Operations', 'code' => 'OPS']);
    $otherUnit = Unit::create(['organization_id' => $org->id, 'name' => 'Services', 'code' => 'SVC']);
    $position = fn ($u) => Position::create(['organization_id' => $org->id, 'unit_id' => $u->id, 'title' => 'Staff', 'grade' => 'A', 'description' => '']);
    $oldPosition = $position($unit);
    $newPosition = $position($otherUnit);
    $employee = fn ($number, $hired, $left = null, $manager = null) => Employee::create([
        'organization_id' => $org->id, 'staff_no' => $number, 'legal_name' => $number, 'location_id' => $location->id,
        'hired_on' => $hired, 'left_on' => $left, 'manager_id' => $manager,
    ]);
    $manager = $employee('Manager', '2025-01-01');
    $cleaner = $employee('Cleaner', '2026-01-01', null, $manager->id);
    $leaver = $employee('Leaver', '2025-01-01', '2026-06-01');
    $future = $employee('Future', '2027-01-01');
    $foreignLocation = Location::create(['organization_id' => $other->id, 'name' => 'HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    Employee::create(['organization_id' => $other->id, 'staff_no' => 'Cleaner', 'legal_name' => 'Foreign cleaner', 'location_id' => $foreignLocation->id, 'hired_on' => '2020-01-01']);
    $contract = fn ($position, $starts, $ends = null) => EmploymentContract::create([
        'organization_id' => $org->id, 'employee_id' => $cleaner->id, 'position_id' => $position->id,
        'category' => 'permanent', 'starts' => $starts, 'ends' => $ends, 'base_pay' => 10000, 'frequency' => 'monthly', 'currency' => 'XOF',
    ]);
    $contract($oldPosition, '2026-01-01', '2026-06-30');
    $contract($newPosition, '2026-07-01');
    $contract($oldPosition, '2027-01-01');
    $directory = app(ReviewStaffDirectory::class);
    $past = collect($directory->onDate($org->id, '2026-06-01'))->keyBy('employeeId');
    expect($past->keys()->sort()->values()->all())->toBe(collect([$manager->id, $cleaner->id, $leaver->id])->sort()->values()->all())
        ->and($past[$cleaner->id]->unitId)->toBe($unit->id)
        ->and($past[$cleaner->id]->recordedManagerId)->toBeNull()
        ->and($past[$cleaner->id]->membershipId)->toBeNull()
        ->and($past[$manager->id]->unitId)->toBeNull();
    $today = collect($directory->onDate($org->id, '2026-12-22'))->keyBy('employeeId');
    expect($today->keys()->sort()->values()->all())->toBe(collect([$manager->id, $cleaner->id])->sort()->values()->all())
        ->and($today[$cleaner->id]->unitId)->toBe($otherUnit->id)
        ->and($today[$cleaner->id]->recordedManagerId)->toBe($manager->id);
    expect($directory->onDate($other->id, '2026-12-22'))->toHaveCount(1);
    $this->travelBack();
});

it('loads 25 or 500 roster subjects in a fixed number of database calls', function () {
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Scale roster', 'scale-roster', 'XOF');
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
    $directory = app(ReviewStaffDirectory::class);
    $measure = function (int $count) use ($directory, $org, $unit): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $roster = $directory->onDate($org->id, '2026-12-22');
            expect($roster)->toHaveCount($count)
                ->and(collect($roster)->pluck('unitId')->unique()->values()->all())->toBe([$unit->id]);

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    };
    $add(1, 25);
    $small = $measure(25);
    $add(26, 500);
    expect($measure(500))->toBe($small)->and($small)->toBe(1);
});
