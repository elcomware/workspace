<?php

namespace Modules\Performance\Support;

use Modules\Performance\Models\Appraisal;

/**
 * The annual review sequence: three reviewers in turn, moderation, release
 * of the result and the employee's acknowledgement.
 */
final class ReviewFlow
{
    /** @var list<string> */
    public const array STEPS = ['Self', 'Peer', 'Manager', 'Moderation', 'Released', 'Acknowledged'];

    /** @var list<string> */
    public const array REVIEWERS = ['Self', 'Peer', 'Manager'];

    /** @var list<string> */
    public const array DEFAULT_LABELS = ['Needs support', 'Developing', 'Meets expectations', 'Exceeds expectations', 'Exceptional'];

    /** @var list<int> */
    public const array DEFAULT_WEIGHTS = [20, 20, 60];

    public static function next(string $phase): string
    {
        $index = array_search($phase, self::STEPS, true);

        return self::STEPS[min(count(self::STEPS) - 1, ($index === false ? 0 : $index) + 1)];
    }

    public static function isActive(Appraisal $appraisal): bool
    {
        return in_array($appraisal->phase, self::REVIEWERS, true);
    }

    public static function isClosed(Appraisal $appraisal): bool
    {
        return in_array($appraisal->phase, ['Released', 'Acknowledged'], true);
    }

    /** The reviewer step an employee holds in this review: Self, Peer, Manager or ''. */
    public static function roleOf(Appraisal $appraisal, ?int $employeeId): string
    {
        return match (true) {
            $employeeId === null => '',
            $appraisal->employee_id === $employeeId => 'Self',
            $appraisal->peer_id === $employeeId => 'Peer',
            $appraisal->manager_id === $employeeId => 'Manager',
            default => '',
        };
    }

    /** Employee expected to give the current step's feedback. */
    public static function assignee(Appraisal $appraisal): ?int
    {
        return match ($appraisal->phase) {
            'Self' => $appraisal->employee_id,
            'Peer' => $appraisal->peer_id,
            default => $appraisal->manager_id,
        };
    }

    /** @return list<string> */
    public static function labels(Appraisal $appraisal): array
    {
        $labels = $appraisal->labels;

        return is_array($labels) && count($labels) === 5 ? array_map('strval', $labels) : self::DEFAULT_LABELS;
    }
}
