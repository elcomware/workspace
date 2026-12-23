<?php

namespace Modules\Performance\Support;

use Illuminate\Validation\ValidationException;

/** Pure normalization for preview confirmation; the action owns tenant and freshness checks. */
final class QuestionnaireRosterSeats
{
    /**
     * @param  list<array{role:string,performance:string,development:string}>  $rules  Published version only
     * @param  array<string,mixed>  $requested  Untrusted explicitly chosen manager_id, peer_id, override_reason
     * @param  array<int,int>  $eligibleAccounts  Current staff employee => active membership
     * @param  list<int>  $collectiveMembers  Current scope members eligible as representatives
     * @return list<array{role:string,reviewer_employee_id:int,reviewer_membership_id:int,performance_weight:string,development_weight:string}>
     */
    public function seats(array $rules, string $kind, ?int $employeeId, ?int $suggestedManagerId, array $requested, array $eligibleAccounts, array $collectiveMembers = []): array
    {
        if (! in_array($kind, ['employee', 'team', 'unit', 'organization'], true)
            || (($kind === 'employee') !== ($employeeId !== null && $employeeId > 0))) {
            $this->invalid('Choose a valid questionnaire subject.');
        }

        $byRole = [];
        foreach ($rules as $rule) {
            $role = $rule['role'];
            if (! in_array($role, ['self', 'manager', 'peer'], true) || isset($byRole[$role])) {
                $this->invalid('Choose a published questionnaire with valid review roles.');
            }
            $byRole[$role] = $rule;
        }
        if ($byRole === []) {
            $this->invalid('Choose a published questionnaire with valid review roles.');
        }
        $allowed = [];
        if ($kind !== 'employee' && isset($byRole['self'])) {
            $allowed[] = 'self_id';
            if (! in_array($requested['self_id'] ?? null, $collectiveMembers, true)) {
                $this->invalid('Choose a current group member as its representative.');
            }
        }
        if (isset($byRole['manager'])) {
            $allowed[] = 'manager_id';
            $allowed[] = 'override_reason';
        }
        if (isset($byRole['peer'])) {
            $allowed[] = 'peer_id';
        }
        if (array_diff(array_keys($requested), $allowed) !== []) {
            $this->invalid('Choose only the reviewers required by this questionnaire.');
        }

        if (isset($byRole['manager'])) {
            $manager = $requested['manager_id'] ?? null;
            $reason = $requested['override_reason'] ?? '';
            if (! is_string($reason) || mb_strlen(trim($reason)) > 500 || ($manager !== $suggestedManagerId && trim($reason) === '')) {
                $this->invalid('Explain the manager override.');
            }
        }

        // Fixed role order makes normalized confirmation payload independent of transport order.
        $result = [];
        $seen = [];
        foreach (['self', 'manager', 'peer'] as $role) {
            if (! isset($byRole[$role])) {
                continue;
            }
            $rule = $byRole[$role];
            $reviewer = $role === 'self' ? ($employeeId ?? ($requested['self_id'] ?? null)) : ($requested[$role.'_id'] ?? null);
            if (! is_int($reviewer) || $reviewer < 1 || ($role !== 'self' && $reviewer === $employeeId)) {
                $this->invalid('Choose different eligible reviewers with active accounts.');
            }
            $account = $eligibleAccounts[$reviewer] ?? null;
            // The employee's account may not stand in as manager/peer through a
            // duplicate employee-to-membership mapping, even if self is unused.
            if ($account === null || $account < 1 || isset($seen[$account])
                || ($role !== 'self' && $employeeId !== null && ($eligibleAccounts[$employeeId] ?? null) === $account)) {
                $this->invalid('Choose different eligible reviewers with active accounts.');
            }
            $seen[$account] = true;
            $result[] = [
                'role' => $role,
                'reviewer_employee_id' => $reviewer,
                'reviewer_membership_id' => $account,
                'performance_weight' => $rule['performance'],
                'development_weight' => $rule['development'],
            ];
        }

        return $result;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['assignments' => __($message)]);
    }
}
