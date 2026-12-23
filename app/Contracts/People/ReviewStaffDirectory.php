<?php

namespace App\Contracts\People;

use Illuminate\Container\Attributes\Bind;

/** Employment facts for a dated review roster, not reviewer authorization. */
#[Bind(NullReviewStaffDirectory::class)]
interface ReviewStaffDirectory
{
    /**
     * Include employees whose start and last employment date bracket the date.
     * An employee without a contract or account is still a potential subject.
     *
     * @param  string  $date  ISO local calendar date (YYYY-MM-DD)
     * @return list<ReviewStaffMember>
     */
    public function onDate(int $organizationId, string $date): array;

    /** Current active verified membership of one employed subject. */
    public function membershipIdForEmployee(int $organizationId, int $employeeId, string $date): ?int;

    /** Current active manager of one employee, for a private released-result audience. */
    public function managerMembershipId(int $organizationId, int $employeeId, string $date): ?int;

    /**
     * Active employment identity linked to one member, without other staff facts.
     *
     * @param  list<int>|null  $candidates
     * @return list<int>
     */
    public function employeeIdsForMember(int $organizationId, int $membershipId, string $date, ?array $candidates = null): array;

    /**
     * Active direct reports of this current manager (not an authorization grant).
     *
     * @return list<int>
     */
    public function managedEmployeeIds(int $organizationId, int $membershipId, string $date): array;

    /** Lock the exact current employee binding inside the caller's transaction. */
    public function lockSubjectEmployee(int $organizationId, int $membershipId, int $employeeId, string $date): bool;
}
