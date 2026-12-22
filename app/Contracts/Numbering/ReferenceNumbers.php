<?php

namespace App\Contracts\Numbering;

use App\Support\Numbering\DatabaseReferenceNumbers;
use Illuminate\Container\Attributes\Bind;

/**
 * The one place that hands out reference numbers (project codes, invoice, receipt, payslip,
 * employee numbers and so on). Implemented by the core, so every module may use it.
 */
#[Bind(DatabaseReferenceNumbers::class)]
interface ReferenceNumbers
{
    /**
     * Takes the next number. Call it INSIDE the same database transaction that saves the record,
     * so that a failed save gives the number back.
     *
     * @param  string  $date  the record's date, Y-m-d
     * @param  string  $scope  the value for {SCOPE} (client code, journal code), when the pattern uses it
     */
    public function next(int $organizationId, string $documentType, string $date, ?int $legalEntityId = null, string $scope = ''): string;

    /**
     * What the next number would be, without taking it (for previews).
     *
     * @param  string  $date  Y-m-d
     */
    public function preview(int $organizationId, string $documentType, string $date, ?int $legalEntityId = null, string $scope = ''): string;

    /**
     * Historical, nonempty project scopes with allocated counters.
     *
     * @param  list<string>  $scopes
     * @return list<string>
     */
    public function usedProjectScopes(int $organizationId, array $scopes): array;

    /** @return list<SchemeSummary> */
    public function schemes(int $organizationId): array;
}
