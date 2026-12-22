<?php

namespace Modules\Access\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Services\OrganizationReportingCalendar;

final class SetOrganizationReportingYear
{
    public function __construct(
        private readonly OrganizationReportingCalendar $calendar,
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(Organization $org, Membership $actor, int $month, string $effective): void
    {
        DB::transaction(function () use ($org, $actor, $month, $effective): void {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail(['id']);
            $member = Membership::query()->where('organization_id', $org->id)->whereKey($actor->id)
                ->where('user_id', $actor->user_id)->where('status', 'active')->first();
            $user = $member === null ? null : User::query()->find($member->user_id);
            abort_unless($member !== null && $user !== null && $user->hasVerifiedEmail()
                && $this->access->hasPermission($user, $org, 'access.manage'), 403);
            $today = now()->toDateString();
            $latest = $this->calendar->rules($org->id)->orderByDesc('effective_from')->first();
            if ($month < 1 || $month > 12) {
                throw ValidationException::withMessages(['start_month' => __('Choose a start month.')]);
            }
            if ($effective < $today || ($latest !== null && $latest->effective_from > $today)) {
                throw ValidationException::withMessages(['effective_from' => __('Choose an effective date that is not in the past or already scheduled.')]);
            }

            $oldWindow = $this->calendar->resolve($org->id, $today);
            if ($oldWindow !== null) {
                $next = CarbonImmutable::parse($oldWindow['end'])->addDay()->toDateString();
                if ($effective !== $next || $effective <= $today) {
                    throw ValidationException::withMessages(['effective_from' => __('Schedule the change at the next reporting year boundary.')]);
                }
                if ($month === $oldWindow['startMonth']) {
                    throw ValidationException::withMessages(['start_month' => __('Choose a different start month.')]);
                }
            }
            $window = OrganizationReportingCalendar::window($effective, $month, $effective);
            $id = $this->calendar->rules($org->id)->insertGetId([
                'organization_id' => $org->id, 'start_month' => $month, 'effective_from' => $effective,
                'recorded_by' => $member->id, 'recorded_at' => now(),
            ]);
            $this->audit->record($org, $member, 'organization.reporting_year.configured', 'organization_reporting_year_rule', $id, [
                'previous_window' => $oldWindow, 'new_window' => $window, 'effective_from' => $effective,
            ]);
        });
    }
}
