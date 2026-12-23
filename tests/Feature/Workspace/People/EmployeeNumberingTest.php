<?php

use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Location;
use Modules\Access\Models\Unit;
use Modules\People\Actions\CreatePosition;
use Modules\People\Actions\HireAcceptedOffer;
use Modules\People\Actions\HiringDesk;
use Modules\People\Actions\IssueJobOffer;
use Modules\People\Actions\OpenVacancy;
use Modules\People\Actions\SubmitApplication;
use Modules\People\Models\Employee;

it('allocates an employee number only for the actual locked hire, not retries or rolled-back hires', function (): void {
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, 'Synthetic staff numbers', 'synthetic-staff-numbers', 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $location = Location::create(['organization_id' => $org->id, 'name' => 'Synthetic HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
    $unit = Unit::create(['organization_id' => $org->id, 'name' => 'Synthetic team', 'kind' => 'department', 'code' => 'QA']);
    $position = app(CreatePosition::class)->handle($org, $actor, ['unit_id' => $unit->id, 'title' => 'Synthetic position', 'grade' => 'Q1', 'reports_to_id' => null, 'description' => 'Synthetic fixture']);
    $vacancy = app(OpenVacancy::class)->handle($org, $actor, ['position_id' => $position->id, 'closes_at' => now()->addMonth()->toDateTimeString(), 'status' => 'open']);
    $historical = Employee::create(['organization_id' => $org->id, 'staff_no' => 'EMP-0001', 'legal_name' => 'Synthetic legacy', 'location_id' => $location->id, 'hired_on' => '2026-01-01']);
    $newOffer = function (string $suffix) use ($org, $actor, $vacancy) {
        $application = app(SubmitApplication::class)->handle($org, $vacancy, ['full_name' => 'Synthetic '.$suffix, 'email' => $suffix.'@example.test', 'phone' => null]);
        $application->update(['outcome' => 'offer']);

        return [app(IssueJobOffer::class)->handle($org, $actor, $application, now()->addDays(14)->toDateString(), 'Synthetic letter'), $application];
    };
    [$offer] = $newOffer('first');
    $data = ['staff_no' => 'FORGED-999', 'location_id' => $location->id, 'base_pay' => '1000', 'currency' => 'XOF', 'hired_on' => '2026-01-01', 'onboarding_owner_id' => $actor->id];
    $hire = app(HireAcceptedOffer::class);
    $first = $hire->handle($org, $actor, $offer, $data);
    expect($first->staff_no)->toBe('EMP-0002');
    expect($hire->handle($org, $actor, $offer, array_replace($data, ['staff_no' => 'DIFFERENT']))->id)->toBe($first->id);
    expect(app(ReferenceNumbers::class)->preview($org->id, 'employee', '2026-01-01'))->toBe('EMP-0003');
    [$rolled] = $newOffer('rolled');
    $reserved = null;
    expect(function () use ($hire, $org, $actor, $rolled, $data, &$reserved): void {
        DB::transaction(function () use ($hire, $org, $actor, $rolled, $data, &$reserved): void {
            $reserved = $hire->handle($org, $actor, $rolled, $data)->staff_no;
            throw new RuntimeException('Synthetic rollback');
        });
    })->toThrow(RuntimeException::class, 'Synthetic rollback');
    expect($reserved)->toBe('EMP-0003');
    expect(Employee::query()->where('organization_id', $org->id)->where('hire_offer_id', $rolled->id)->exists())->toBeFalse();
    expect($rolled->refresh()->status)->toBe('issued');
    unset($data['staff_no']);
    $second = $hire->handle($org, $actor, $rolled, $data);
    expect($second->staff_no)->toBe('EMP-0003');
    [, $application] = $newOffer('desk');
    $third = app(HiringDesk::class)->convert($org, $actor, $application->refresh(), null, $actor->id);
    expect($third->staff_no)->toBe('EMP-0004');
    expect(app(ReferenceNumbers::class)->preview($org->id, 'employee', '2026-01-01'))->toBe('EMP-0005');
    expect($historical->refresh()->staff_no)->toBe('EMP-0001');
    expect(Employee::query()->where('organization_id', $org->id)->count())->toBe(4);
});
