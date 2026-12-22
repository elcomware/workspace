<?php

namespace Modules\Strategy\Services\Contracts;

use App\Contracts\Strategy\NullScorecard;
use App\Contracts\Strategy\Scorecard;
use App\Contracts\Strategy\ScorecardArea;
use App\Contracts\Strategy\ScorecardYear;
use Modules\Strategy\Services\PlanningState;

/**
 * The year's scorecard for the plan that covers it, computed exactly as the
 * strategy desk shows it.
 */
final class StrategyScorecard implements Scorecard
{
    public function __construct(private readonly PlanningState $planning) {}

    public function year(int $organizationId, int $year): ScorecardYear
    {
        $state = $this->planning->load($organizationId, includeOffers: false);
        $plan = null;
        foreach ($state['plans'] as $candidate) {
            if ($plan === null && $candidate['start'] <= $year && $year <= $candidate['end']) {
                $plan = $candidate;
            }
        }
        if ($plan === null) {
            return (new NullScorecard)->year($organizationId, $year);
        }

        $goals = array_values(array_filter($state['goals'], static fn (array $g): bool => $g['planId'] === $plan['id']));
        $goalIds = array_column($goals, 'area', 'id');
        $statuses = [];
        foreach ($state['stakeholders']['stakes'] as $stake) {
            if (isset($goalIds[$stake['goalId']])) {
                $statuses[] = [$goalIds[$stake['goalId']], PlanningState::stakeStatus($state, $stake, $year)];
            }
        }

        $areas = [];
        foreach (PlanningState::AREAS as $area) {
            $progress = [];
            $total = 0;
            foreach ($goals as $goal) {
                if ($goal['area'] !== $area) {
                    continue;
                }
                $total++;
                $result = PlanningState::annualResult($goal, $state['updates'], $year);
                if ($result['progress'] !== null) {
                    $progress[] = max(0, min(100, $result['progress']));
                }
            }
            $stakes = array_filter($statuses, static fn (array $s): bool => $s[0] === $area);
            $areas[] = new ScorecardArea(
                $area,
                count($progress),
                $total,
                $progress === [] ? null : (int) round(array_sum($progress) / count($progress)),
                count(array_filter($stakes, static fn (array $s): bool => $s[1] === 'Met')),
                count($stakes),
            );
        }
        $count = static fn (string $label): int => count(array_filter($statuses, static fn (array $s): bool => $s[1] === $label));

        return new ScorecardYear($year, $plan['name'], $areas, $count('Met'), $count('Shortfall'), $count('Unreported'));
    }
}
