<?php

namespace Modules\Strategy\Database\Seeders;

use App\Contracts\Access\OrganizationUnits;
use App\Contracts\Delivery\InitiativeProjects;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Initiative;
use Modules\Strategy\Models\KeyResult;
use Modules\Strategy\Models\KeyResultCheckin;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\ObjectiveLink;
use Modules\Strategy\Models\Stakeholder;
use Modules\Strategy\Models\StakeholderInterest;
use Modules\Strategy\Models\StakeholderReading;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Models\StrategyPerspective;
use Modules\Strategy\Models\StrategyReview;
use Modules\Strategy\Services\KpiCalculator;

/**
 * Rich, idempotent strategy seed for "elcomware-studio":
 * - 1 three-year plan (2026-2028) with mission, vision & 4 values
 * - 4 Balanced Scorecard perspectives
 * - 10 objectives (company -> unit -> team) with 10 cause-effect links
 * - 25 key results with check-in history
 * - 15 KPIs with thresholds, KPI tree links & 12 monthly measurements each
 * - 6 strategic initiatives (2 linked to LOM-01 and SAV-02 via contract)
 * - 7 stakeholder groups with power/interest coordinates & commitments
 * - 2 quarterly strategy reviews (Q3 completed, Q4 scheduled)
 */
class StrategyDatabaseSeeder extends Seeder
{
    public function run(OrganizationUnits $units, InitiativeProjects $deliveryProjects, KpiCalculator $calculator): void
    {
        DemoData::assertAllowed();

        $organization = Organization::query()->where('slug', 'elcomware-studio')->first();
        if (! $organization instanceof Organization) {
            return;
        }
        $members = Membership::query()->where('organization_id', $organization->id)->where('status', 'active')->orderBy('id')->pluck('id')->all();
        $unitList = $units->forOrganization($organization->id);
        if ($members === [] || $unitList === []) {
            return;
        }
        $unitByCode = [];
        foreach ($unitList as $u) {
            $unitByCode[strtoupper($u->code)] = $u->id;
        }
        $unit = static fn (string $code, int $fallbackIdx = 0): int => $unitByCode[$code] ?? $unitList[$fallbackIdx % count($unitList)]->id;
        $member = static fn (int $i): int => $members[$i % count($members)];
        $owner = $members[0];

        $plan = StrategicPlan::query()->updateOrCreate(
            ['organization_id' => $organization->id, 'name' => 'Better work for institutions'],
            [
                'starts' => '2026-01-01',
                'ends' => '2028-12-31',
                'status' => 'active',
                'owner_id' => $owner,
                'approach' => 'Differentiation',
                'purpose' => 'Win on quality. Adapt each tool to its users and ensure local teams can maintain it independently after handover.',
                'mission' => 'Equip West African institutions with dependable software and capable internal teams.',
                'vision' => 'By 2028, every partner institution operates sovereign digital services without external dependency.',
                'values' => ['Handover first', 'Measured quality', 'Plain language', 'Long-term stewardship'],
            ],
        );

        // 4 Balanced Scorecard perspectives (top-down display order: Financial -> Customer -> Internal -> Learning).
        $perspectiveDefs = [
            ['financial', 'Financial', 'Sustainable revenue, margin health, and disciplined delivery economics.', 1, '--chart-1'],
            ['customer', 'Customer', 'Adoption, accessibility, retention, and measurable stakeholder trust.', 2, '--chart-2'],
            ['process', 'Internal Process', 'Fast, reliable, repeatable delivery with minimal manual handoffs.', 3, '--chart-3'],
            ['learning', 'Learning & Growth', 'Staff capability, independent handovers, and technical resilience.', 4, '--chart-1'],
        ];
        /** @var array<string, int> $perspIds */
        $perspIds = [];
        foreach ($perspectiveDefs as [$code, $name, $desc, $pos, $token]) {
            $p = StrategyPerspective::query()->updateOrCreate(
                ['organization_id' => $organization->id, 'plan_id' => $plan->id, 'code' => $code],
                ['name' => $name, 'description' => $desc, 'position' => $pos, 'color_token' => $token],
            );
            $perspIds[$code] = $p->id;
        }

        // 10 Objectives across the 4 perspectives (0..3 keep legacy goal_key threads intact).
        // [key, persp, pillar, title, desc, unitCode, ownerIdx, level, team, parentIdx, status, conf]
        $objDefs = [
            ['goal-0', 'learning', 'people', 'Enable staff to work independently', 'Build internal mastery so every delivery squad runs supervised handovers end-to-end.', 'PPL', 1, 'company', null, null, 'on_track', 78],
            ['goal-1', 'process', 'process', 'Remove manual handoffs', 'Streamline intake, scoping and staging so working software reaches users faster.', 'DEL', 0, 'company', null, null, 'at_risk', 62],
            ['goal-2', 'customer', 'purpose', 'Make services accessible', 'Embed WCAG and local-language usability checks in every classroom and public portal.', 'DEL', 1, 'company', null, null, 'on_track', 81],
            ['goal-3', 'financial', 'purpose', 'Meet commitments to shareholders', 'Deliver predictable distributions backed by positive operating cash flow.', 'DIR', 2, 'company', null, null, 'achieved', 92],
            ['obj-fin-rev', 'financial', 'purpose', 'Grow recurring institutional revenue', 'Expand multi-year support retainers and platform subscriptions across the region.', 'FIN', 0, 'unit', null, 3, 'on_track', 76],
            ['obj-fin-mar', 'financial', 'purpose', 'Protect project delivery margins', 'Keep implementation overruns below 5% via tighter scoping and milestone gates.', 'FIN', 2, 'unit', null, 3, 'at_risk', 58],
            ['obj-cus-nps', 'customer', 'purpose', 'Raise partner renewal and satisfaction', 'Maintain world-class client advocacy across schools, agencies, and cooperatives.', 'SAL', 1, 'unit', null, 2, 'on_track', 84],
            ['obj-cus-ado', 'customer', 'purpose', 'Drive daily active adoption at launch', 'Ensure client teams use shipped workflows within 30 days of go-live.', 'DEL', 1, 'team', 'Onboarding Squad', 2, 'off_track', 42],
            ['obj-pro-def', 'process', 'process', 'Eliminate post-release regressions', 'Expand automated tests and staging checklists before client handover.', 'DEL', 0, 'team', 'QA & Release', 1, 'on_track', 79],
            ['obj-lrn-cer', 'learning', 'people', 'Grow certified engineering & delivery leads', 'Cross-train associates on security, accessibility, and facilitation skills.', 'PPL', 1, 'unit', null, 0, 'at_risk', 55],
        ];

        /** @var array<int, array<int, int>> $objIds */
        $objIds = [];
        /** @var array<int, int> $obj2026 */
        $obj2026 = [];
        $annualPlansByUnitYear = [];
        foreach ($objDefs as $idx => [$keyName, $perspCode, $pillar, $title, $desc, $unitCode, $ownerIdx, $level, $team, $parentIdx, $status, $conf]) {
            $goalKey = $this->uuid($keyName);
            $uId = $unit($unitCode, $idx);
            $years = $idx < 4 ? [2026, 2027, 2028] : [2026];
            foreach ($years as $year) {
                $apKey = "{$year}:{$uId}";
                if (! isset($annualPlansByUnitYear[$apKey])) {
                    $annualPlansByUnitYear[$apKey] = AnnualPlan::query()->firstOrCreate(
                        ['organization_id' => $organization->id, 'plan_id' => $plan->id, 'year' => $year, 'unit_id' => $uId],
                        ['owner_id' => $owner],
                    );
                }
                $ap = $annualPlansByUnitYear[$apKey];
                $parentId = $year === 2026 && $parentIdx !== null ? ($obj2026[$parentIdx] ?? null) : null;
                $existingObj = Objective::query()
                    ->join('annual_plans as ap', 'ap.id', '=', 'objectives.annual_plan_id')
                    ->where('objectives.organization_id', $organization->id)
                    ->whereNull('objectives.archived_at')
                    ->where('ap.plan_id', $plan->id)
                    ->where('ap.year', $year)
                    ->where('objectives.goal_key', $goalKey)
                    ->orderByDesc('objectives.id')
                    ->first(['objectives.*']);
                $objAttrs = [
                    'annual_plan_id' => $ap->id,
                    'parent_id' => $parentId,
                    'perspective_id' => $perspIds[$perspCode],
                    'pillar' => $pillar,
                    'title' => $title,
                    'description' => $desc,
                    'owner_id' => $member($ownerIdx),
                    'weight' => '100',
                    'due_on' => $year.'-12-31',
                    'period' => 'FY'.$year,
                    'level' => $level,
                    'team_name' => $team,
                    'confidence' => $conf,
                    'status' => $status,
                    'audience' => $perspCode === 'customer' ? 'Institutions and end users' : 'Internal teams',
                    'milestone' => $desc,
                ];
                if ($existingObj instanceof Objective) {
                    $existingObj->fill($objAttrs)->save();
                    $obj = $existingObj;
                } else {
                    $obj = Objective::query()->create([
                        'organization_id' => $organization->id,
                        'goal_key' => $goalKey,
                        ...$objAttrs,
                    ]);
                }
                if ($year === 2026) {
                    $obj2026[$idx] = $obj->id;
                }
                $objIds[$idx][$year] = $obj->id;
            }
        }

        // Cause -> Effect Strategy Map links (bottom-up BSC flow).
        $links = [
            [0, 1, 'Independent teams remove waiting'],
            [9, 8, 'Certified leads cut defects'],
            [1, 2, 'Faster iterations improve usability'],
            [8, 6, 'Reliable releases raise renewals'],
            [1, 7, 'Shorter loops drive launch adoption'],
            [2, 6, 'Accessible tools keep partners'],
            [7, 4, 'Daily usage expands retainers'],
            [6, 4, 'Renewals compound ARR'],
            [8, 5, 'Fewer rework cycles guard margin'],
            [4, 3, 'Recurring revenue funds returns'],
        ];
        foreach ($links as [$fromIdx, $toIdx, $label]) {
            ObjectiveLink::query()->updateOrCreate(
                ['organization_id' => $organization->id, 'from_objective_id' => $obj2026[$fromIdx], 'to_objective_id' => $obj2026[$toIdx]],
                ['plan_id' => $plan->id, 'label' => $label],
            );
        }

        // 25 Key Results with check-in history.
        // [objIdx, title, metricType, unit, baseline, target, current, direction, conf, weight, checkinSeries]
        $krDefs = [
            [0, 'Colleagues completing a supervised handover', 'percent', '%', 70, 90, 84, 'increase', 80, 1, [72, 77, 81, 84]],
            [0, 'Internal runbooks authored and peer-reviewed', 'number', 'docs', 6, 20, 16, 'increase', 78, 1, [8, 11, 14, 16]],
            [0, 'Solo-operated client training workshops delivered', 'number', 'sessions', 2, 12, 9, 'increase', 75, 1, [3, 5, 7, 9]],
            [1, 'Median days from intake request to staging build', 'number', 'days', 22, 12, 16, 'decrease', 60, 2, [21, 19, 17, 16]],
            [1, 'Manual approval handoffs removed from pipeline', 'number', 'steps', 0, 8, 5, 'increase', 65, 1, [1, 3, 4, 5]],
            [1, 'Share of change requests scoped within 48h', 'percent', '%', 45, 90, 68, 'increase', 62, 1, [50, 56, 62, 68]],
            [2, 'Partner teams adopting agreed accessibility changes', 'number', 'teams', 0, 12, 10, 'increase', 85, 2, [2, 5, 8, 10]],
            [2, 'Core portals passing WCAG 2.1 AA audit', 'percent', '%', 40, 100, 85, 'increase', 80, 1, [50, 65, 75, 85]],
            [2, 'Public forms translated into local working language', 'percent', '%', 30, 100, 80, 'increase', 78, 1, [40, 55, 70, 80]],
            [3, 'Agreed shareholder distributions paid on schedule', 'percent', '%', 70, 100, 100, 'increase', 95, 2, [75, 88, 95, 100]],
            [3, 'Operating cash reserve maintained (months)', 'number', 'months', 2, 6, 5.8, 'increase', 90, 1, [2.8, 3.9, 4.9, 5.8]],
            [4, 'Annual recurring revenue from support retainers', 'currency', 'M FCFA', 42, 75, 64, 'increase', 76, 2, [45, 51, 58, 64]],
            [4, 'Net institutional accounts renewed', 'percent', '%', 78, 92, 88, 'increase', 82, 1, [80, 83, 86, 88]],
            [4, 'Average multi-year contract share', 'percent', '%', 25, 55, 43, 'increase', 70, 1, [28, 33, 38, 43]],
            [5, 'Gross delivery margin across active engagements', 'percent', '%', 28, 38, 33, 'increase', 60, 2, [29, 30, 32, 33]],
            [5, 'Fixed-bid projects exceeding hour budget by >10%', 'number', 'projects', 4, 0, 2, 'decrease', 55, 1, [4, 3, 2, 2]],
            [6, 'Partner Net Promoter Score (NPS)', 'number', 'pts', 36, 58, 52, 'increase', 84, 2, [40, 44, 48, 52]],
            [6, 'First-response SLA met on priority support tickets', 'percent', '%', 74, 95, 91, 'increase', 85, 1, [78, 82, 87, 91]],
            [7, 'Client staff logging in weekly 30 days post-launch', 'percent', '%', 35, 80, 46, 'increase', 40, 2, [36, 40, 43, 46]],
            [7, 'Onboarding checklists closed before launch day', 'percent', '%', 40, 95, 54, 'increase', 44, 1, [42, 46, 50, 54]],
            [8, 'Production releases with zero severity-1 regressions', 'percent', '%', 82, 98, 95, 'increase', 82, 2, [86, 90, 93, 95]],
            [8, 'Automated smoke & contract test coverage', 'percent', '%', 48, 85, 76, 'increase', 78, 1, [54, 62, 70, 76]],
            [8, 'Mean time to restore staging/production incidents', 'number', 'hours', 6, 2, 2.7, 'decrease', 76, 1, [5.2, 4.1, 3.2, 2.7]],
            [9, 'Delivery leads completing accessibility & security cert', 'number', 'leads', 1, 8, 4, 'increase', 55, 2, [1, 2, 3, 4]],
            [9, 'Quarterly learning hours logged per team member', 'number', 'hours', 8, 24, 15, 'increase', 56, 1, [9, 11, 13, 15]],
        ];

        $checkinDates = ['2026-03-28', '2026-06-28', '2026-09-28', '2026-12-15'];
        foreach ($krDefs as $idx => [$objIdx, $title, $type, $unitSym, $base, $target, $current, $dir, $conf, $weight, $series]) {
            $kr = KeyResult::query()->updateOrCreate(
                ['organization_id' => $organization->id, 'objective_id' => $obj2026[$objIdx], 'title' => $title],
                [
                    'owner_id' => $member($idx),
                    'metric_type' => $type,
                    'unit' => $unitSym,
                    'baseline' => $base,
                    'target' => $target,
                    'current_value' => $current,
                    'direction' => $dir,
                    'method' => 'latest',
                    'confidence' => $conf,
                    'weight' => $weight,
                    'due_on' => '2026-12-31',
                ],
            );
            foreach ($series as $ci => $val) {
                $obsDate = $checkinDates[$ci];
                KeyResultCheckin::query()->updateOrCreate(
                    ['organization_id' => $organization->id, 'key_result_id' => $kr->id, 'observed_on' => $obsDate],
                    [
                        'recorded_by' => $member($idx),
                        'value' => $val,
                        'confidence' => max(25, min(98, $conf - (3 - $ci) * 3)),
                        'comment' => $ci === count($series) - 1
                            ? "Q4 update: tracking at {$val} {$unitSym} toward {$target} {$unitSym}."
                            : "Periodic check-in recorded at {$val} {$unitSym}.",
                    ],
                );
            }
        }

        // 15 KPIs with definitions, formulas, thresholds, KPI tree links & 12 monthly readings.
        // [objIdx, name, unit, base, target, green, amber, red, dir, method, cadence, formula, def, parentKpiIdx, monthly12]
        $kpiDefs = [
            [0, 'Colleagues completing a supervised handover', '%', 70, 85, 82, 74, 65, 'increase', 'Latest', 'quarterly', '(Supervised handovers / New hires) × 100', 'Percentage of new or reassigned staff completing a live handover under peer review.', null, [71, 72, 74, 75, 76, 77, 79, 80, 81, 82, 83, 84]],
            [1, 'Days between a request and first working version', 'days', 22, 16, 15, 18, 21, 'decrease', 'Average', 'monthly', 'AVG(staging_ready_at - intake_at)', 'Average calendar days from accepted brief to first demonstrable staging build.', null, [21.5, 20.8, 20.1, 19.4, 18.8, 18.2, 17.6, 17.1, 16.5, 16.2, 15.9, 15.6]],
            [2, 'Teams adopting an agreed accessibility change', 'teams', 0, 8, 8, 5, 3, 'increase', 'Total', 'quarterly', 'COUNT(distinct teams with verified change)', 'Client teams using at least one audited WCAG or language improvement in production.', null, [1, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 10]],
            [3, 'Agreed distributions made on time', '%', 70, 90, 90, 80, 70, 'increase', 'Latest', 'quarterly', '(On-time payouts / Scheduled payouts) × 100', 'Share of board-approved distributions settled within the agreed calendar window.', null, [74, 76, 79, 82, 85, 87, 89, 90, 92, 94, 96, 100]],
            [4, 'Monthly recurring revenue (MRR)', 'M FCFA', 3.5, 6.25, 5.8, 4.8, 4.0, 'increase', 'Latest', 'monthly', 'SUM(active recurring retainer values)', 'Predictable monthly subscription and maintenance revenue.', 3, [3.7, 3.9, 4.1, 4.3, 4.5, 4.7, 4.9, 5.1, 5.2, 5.4, 5.6, 5.85]],
            [4, 'Partner retention rate', '%', 78, 92, 90, 83, 75, 'increase', 'Latest', 'quarterly', '(Renewed accounts / Expiring accounts) × 100', 'Share of institutional clients renewing annual agreements.', 4, [80, 81, 82, 83, 84, 85, 86, 87, 88, 88, 89, 90]],
            [5, 'Gross project delivery margin', '%', 28, 38, 36, 31, 26, 'increase', 'Average', 'monthly', '(Revenue - Direct delivery cost) / Revenue × 100', 'Average gross margin across all closed and active client engagements.', 3, [29, 30, 31, 30, 32, 31, 33, 32, 33, 34, 33, 34]],
            [5, 'Budget variance on fixed-price work', '%', 12, 4, 5, 8, 12, 'decrease', 'Average', 'monthly', 'ABS(actual_hours - baseline_hours) / baseline_hours', 'Average overrun percentage relative to signed project baselines.', 6, [11.2, 10.5, 9.8, 9.4, 8.8, 8.1, 7.6, 7.2, 6.8, 6.3, 5.9, 5.5]],
            [6, 'Partner Net Promoter Score', 'pts', 36, 58, 54, 42, 30, 'increase', 'Latest', 'quarterly', '% Promoters - % Detractors', 'Quarterly executive sponsor likelihood to recommend Elcomware.', null, [39, 40, 42, 43, 45, 46, 48, 49, 50, 51, 52, 53]],
            [6, 'First-response SLA attainment', '%', 74, 95, 92, 85, 78, 'increase', 'Average', 'monthly', '(Tickets answered in SLA / Total tickets) × 100', 'Priority support requests receiving an actionable reply within SLA.', 8, [78, 80, 82, 84, 85, 87, 88, 89, 90, 91, 92, 92]],
            [7, 'Day-30 weekly active client staff', '%', 35, 80, 75, 58, 45, 'increase', 'Latest', 'monthly', '(Weekly active users / Licensed seats) × 100', 'Adoption indicator measured 30 days after production handover.', 2, [36, 37, 38, 39, 40, 41, 43, 44, 45, 46, 46, 47]],
            [8, 'Zero-regression release rate', '%', 82, 98, 95, 88, 80, 'increase', 'Average', 'monthly', '(Clean releases / Total releases) × 100', 'Percentage of production releases with zero sev-1 issues within 14 days.', 1, [85, 86, 88, 89, 90, 91, 92, 93, 94, 95, 95, 96]],
            [8, 'Automated test coverage', '%', 48, 85, 80, 65, 50, 'increase', 'Latest', 'monthly', 'Covered lines / Total domain lines × 100', 'Contract and workflow regression test coverage across modules.', 11, [50, 53, 56, 59, 62, 65, 67, 70, 72, 74, 76, 78]],
            [8, 'Mean time to restore incidents', 'hours', 6, 2, 2.5, 4, 5.5, 'decrease', 'Average', 'monthly', 'AVG(resolved_at - detected_at)', 'Average hours to recover from client-facing production incidents.', 11, [5.4, 5.0, 4.7, 4.4, 4.0, 3.8, 3.5, 3.3, 3.0, 2.9, 2.7, 2.6]],
            [9, 'Quarterly learning hours per member', 'hours', 8, 24, 22, 15, 10, 'increase', 'Total', 'monthly', 'SUM(logged learning hrs) / Active headcount', 'Dedicated capability-building time invested per staff member.', 0, [9, 10, 10, 11, 12, 13, 13, 14, 15, 15, 16, 16]],
        ];

        $kpiIds = [];
        $legacyIndicators = [];
        foreach ($kpiDefs as $idx => [$objIdx, $name, $unitSym, $base, $target, $g, $a, $r, $dir, $method, $cadence, $formula, $def, $parentIdx, $monthly]) {
            $parentKpiId = $parentIdx !== null ? ($kpiIds[$parentIdx] ?? null) : null;
            $qTargets = [
                'Q1' => round($base + ($target - $base) * 0.25, 2),
                'Q2' => round($base + ($target - $base) * 0.50, 2),
                'Q3' => round($base + ($target - $base) * 0.75, 2),
                'Q4' => $target,
            ];
            $ind = Indicator::query()->updateOrCreate(
                ['organization_id' => $organization->id, 'objective_id' => $obj2026[$objIdx], 'name' => $name],
                [
                    'parent_indicator_id' => $parentKpiId,
                    'owner_id' => $member($idx),
                    'unit' => $unitSym,
                    'baseline' => $base,
                    'target' => $target,
                    'threshold_green' => $g,
                    'threshold_amber' => $a,
                    'threshold_red' => $r,
                    'direction' => $dir,
                    'cadence' => $cadence,
                    'method' => $method,
                    'formula' => $formula,
                    'definition' => $def,
                    'quarterly_targets' => $qTargets,
                ],
            );
            $kpiIds[$idx] = $ind->id;
            if ($idx < 4) {
                $legacyIndicators[$idx][2026] = $ind->id;
                foreach ([2027, 2028] as $futureYear) {
                    $futureObjId = $objIds[$idx][$futureYear] ?? null;
                    if ($futureObjId !== null) {
                        $fut = Indicator::query()->updateOrCreate(
                            ['organization_id' => $organization->id, 'objective_id' => $futureObjId, 'name' => $name],
                            [
                                'owner_id' => $member($idx),
                                'unit' => $unitSym,
                                'baseline' => $base,
                                'target' => $dir === 'decrease' ? max(1, $target - ($futureYear - 2026) * 3) : min($unitSym === '%' ? 100 : 999, $target + ($futureYear - 2026) * 6),
                                'direction' => $dir,
                                'cadence' => $cadence,
                                'method' => $method,
                                'definition' => $def,
                            ],
                        );
                        $legacyIndicators[$idx][$futureYear] = $fut->id;
                    }
                }
            }

            foreach ($monthly as $mi => $val) {
                $month = str_pad((string) ($mi + 1), 2, '0', STR_PAD_LEFT);
                $day = $mi === 11 ? '20' : ($mi === 1 ? '28' : '28');
                Measurement::query()->updateOrCreate(
                    ['organization_id' => $organization->id, 'indicator_id' => $ind->id, 'period_end' => "2026-{$month}-{$day}"],
                    [
                        'actual' => $val,
                        'recorded_by' => $member($idx),
                        'recorded_at' => now(),
                        'note' => "Monthly {$month}/2026 verified reading",
                    ],
                );
            }
        }

        // 6 Strategic Initiatives — 2 linked to seeded Delivery projects LOM-01 & SAV-02 via contract!
        $deliveryMap = [];
        foreach ($deliveryProjects->allForOrganization($organization->id) as $dp) {
            $deliveryMap[strtoupper($dp->code)] = $dp->id;
        }
        $lomId = $deliveryMap['LOM-01'] ?? null;
        $savId = $deliveryMap['SAV-02'] ?? null;

        $initDefs = [
            ['Lomé Academy Platform rollout', 2, $lomId, 'Deliver accessible institutional portal and independent team handover.', 'active', 'on_track', 48000000, 31500000, '2026-02-01', '2027-03-04', 65, 5, 4],
            ['Savannah Control Tower phase 1', 1, $savId, 'Replace spreadsheet coordination with live delivery intake and SLA boards.', 'active', 'at_risk', 36000000, 12800000, '2026-04-01', '2027-04-08', 35, 5, 5],
            ['WCAG 2.1 AA audit & toolkit', 2, null, 'Standardise accessible component patterns across all public portals.', 'active', 'on_track', 8500000, 6200000, '2026-01-15', '2026-11-30', 82, 4, 2],
            ['Automated handover academy', 0, null, 'Structured 6-week shadowing and runbook certification for new leads.', 'active', 'on_track', 6000000, 3900000, '2026-03-01', '2026-12-15', 74, 4, 2],
            ['Client onboarding launch kit', 7, null, 'Role-specific quickstart guides to raise Day-30 active staff usage.', 'on_hold', 'off_track', 4500000, 1200000, '2026-05-01', '2027-01-31', 28, 5, 2],
            ['Margin & estimating playbook', 5, null, 'Quarterly retrospective templates and baseline gates for fixed-bid work.', 'completed', 'completed', 3200000, 3050000, '2026-01-10', '2026-08-30', 100, 4, 1],
        ];
        foreach ($initDefs as $idx => [$title, $objIdx, $projectId, $desc, $status, $health, $budget, $spent, $start, $end, $prog, $valScore, $effScore]) {
            Initiative::query()->updateOrCreate(
                ['organization_id' => $organization->id, 'title' => $title],
                [
                    'plan_id' => $plan->id,
                    'objective_id' => $obj2026[$objIdx],
                    'project_id' => $projectId,
                    'description' => $desc,
                    'owner_id' => $member($idx),
                    'status' => $status,
                    'health' => $health,
                    'budget' => $budget,
                    'spent' => $spent,
                    'starts_on' => $start,
                    'ends_on' => $end,
                    'baseline_start' => $start,
                    'baseline_end' => $end,
                    'progress' => $prog,
                    'value_score' => $valScore,
                    'effort_score' => $effScore,
                ],
            );
        }

        // 7 Stakeholders with power/interest coordinates + existing commitments & readings.
        $stakes = [
            ['Customers', 'Teams can use the new tools independently', 2, 'Accessibility changes adopted', null, null, null, [], 5, 5, 'Manage closely'],
            ['Employees', 'Staff can run the service without outside help', 0, 'Successful handovers', null, null, null, [], 3, 5, 'Keep informed'],
            ['Leadership', 'Faster turnaround for client requests', 1, 'Time to first working version', null, null, null, [], 5, 4, 'Manage closely'],
            ['Shareholders', 'Receive the distribution agreed at the annual meeting', 3, 'Dividend per share', 'FCFA', 'Latest', 600, [420, 530, 580], 5, 3, 'Keep satisfied'],
            ['Public authorities', 'Receive complete filings on time', 1, 'On-time filings', '%', 'Average', 100, [90, 100, 100], 4, 2, 'Keep satisfied'],
            ['Inspection bodies', 'Close every corrective action', 2, 'Unresolved findings', 'findings', 'Latest', 0, [4, 2, 0], 4, 4, 'Manage closely'],
            ['Environment', 'Keep replaced equipment in use', 2, 'Equipment reused or refurbished', '%', 'Latest', 80, [61, 74, 85], 2, 3, 'Monitor'],
        ];
        foreach ($stakes as $i => [$group, $title, $goal, $measure, $symbol, $method, $target, $values, $power, $interestLevel, $strategy]) {
            $stakeholder = Stakeholder::query()->updateOrCreate(
                ['organization_id' => $organization->id, 'name' => $group],
                [
                    'kind' => 'group',
                    'power' => $power,
                    'interest_level' => $interestLevel,
                    'engagement_strategy' => $strategy,
                    'owner_id' => $member($i),
                ],
            );
            $direct = $method !== null;
            foreach ($legacyIndicators[$goal] ?? [] as $year => $indicatorId) {
                $interest = StakeholderInterest::query()->updateOrCreate(
                    ['organization_id' => $organization->id, 'stake_key' => $this->uuid('stake-'.$i), 'indicator_id' => $indicatorId],
                    [
                        'stakeholder_id' => $stakeholder->id,
                        'interest' => $title,
                        'weight' => '0',
                        'source' => $direct ? 'Direct' : 'Objective',
                        'measure' => $direct ? $measure : null,
                        'symbol' => $symbol,
                        'method' => $method ?? 'Latest',
                        'lower_is_better' => $i === 5,
                        'target' => $direct ? $target : null,
                    ],
                );
                if ($year === 2026) {
                    foreach ($values as $q => $value) {
                        StakeholderReading::query()->updateOrCreate(
                            ['organization_id' => $organization->id, 'interest_id' => $interest->id, 'observed_on' => '2026-0'.(3 + $q * 3).'-28'],
                            ['value' => $value, 'note' => 'Quarterly verified record · '.$measure, 'recorded_by' => $owner],
                        );
                    }
                }
            }
        }

        // 2 Quarterly Strategy Reviews (Q3 completed, Q4 scheduled with auto-generated at-risk agenda).
        StrategyReview::query()->updateOrCreate(
            ['organization_id' => $organization->id, 'plan_id' => $plan->id, 'quarter' => 'Q3 2026'],
            [
                'title' => 'Q3 2026 Strategy Review',
                'scheduled_on' => '2026-10-02',
                'status' => 'completed',
                'chair_id' => $owner,
                'summary' => 'Strong momentum on shareholder commitments and accessibility audits. Day-30 adoption and margin protection require focused Q4 action.',
                'agenda' => [
                    ['id' => 'q3-1', 'kind' => 'objective', 'title' => 'Drive daily active adoption at launch', 'status' => 'off_track', 'ref_id' => $obj2026[7], 'notes' => 'Identify drop-off points in week 2 after handover.'],
                    ['id' => 'q3-2', 'kind' => 'objective', 'title' => 'Protect project delivery margins', 'status' => 'at_risk', 'ref_id' => $obj2026[5], 'notes' => 'Review variance across fixed-bid scopes.'],
                ],
                'decisions' => [
                    ['id' => 'd1', 'text' => 'Mandate a Day-14 post-launch coaching clinic on every institutional rollout.'],
                    ['id' => 'd2', 'text' => 'Require CTO + CFO sign-off on change requests exceeding 8% of baseline hours.'],
                ],
                'actions' => [
                    ['id' => 'a1', 'title' => 'Ship role-based onboarding quickstart guides', 'owner' => 'Kofi Mensah', 'due' => '2026-11-30', 'status' => 'in_progress'],
                    ['id' => 'a2', 'title' => 'Audit LOM-01 accessibility checklist before milestone 3', 'owner' => 'Nadia Osei', 'due' => '2026-12-10', 'status' => 'done'],
                ],
            ],
        );

        // Compute dynamic agenda for Q4 review from live at-risk objectives & KPIs.
        $q4Agenda = [];
        foreach (Objective::query()->where('organization_id', $organization->id)->whereIn('status', ['off_track', 'at_risk'])->orderByRaw("case status when 'off_track' then 0 else 1 end")->limit(5)->get() as $ao) {
            $q4Agenda[] = [
                'id' => 'obj-'.$ao->id,
                'kind' => 'objective',
                'title' => $ao->title,
                'status' => $ao->status,
                'ref_id' => $ao->id,
                'notes' => "Confidence {$ao->confidence}% — agree recovery milestones for Q1 2027.",
            ];
        }
        foreach (Indicator::query()->where('organization_id', $organization->id)->limit(15)->get() as $ak) {
            $latest = Measurement::query()->where('organization_id', $organization->id)->where('indicator_id', $ak->id)->orderByDesc('period_end')->value('actual');
            $eval = $calculator->evaluateWithThresholds(
                $ak->direction,
                (float) $ak->baseline,
                (float) $ak->target,
                $latest !== null ? (float) $latest : null,
                $ak->threshold_green !== null ? (float) $ak->threshold_green : null,
                $ak->threshold_amber !== null ? (float) $ak->threshold_amber : null,
                $ak->threshold_red !== null ? (float) $ak->threshold_red : null,
            );
            if (in_array($eval['status'], ['off_track', 'at_risk'], true)) {
                $q4Agenda[] = [
                    'id' => 'kpi-'.$ak->id,
                    'kind' => 'kpi',
                    'title' => $ak->name,
                    'status' => $eval['status'],
                    'ref_id' => $ak->id,
                    'notes' => 'Latest '.($latest !== null ? (float) $latest : '—').' vs target '.((float) $ak->target).' '.$ak->unit.'.',
                ];
            }
        }

        StrategyReview::query()->updateOrCreate(
            ['organization_id' => $organization->id, 'plan_id' => $plan->id, 'quarter' => 'Q4 2026'],
            [
                'title' => 'Q4 2026 Strategy Review',
                'scheduled_on' => '2027-01-08',
                'status' => 'scheduled',
                'chair_id' => $owner,
                'summary' => 'Year-end checkpoint and 2027 target calibration.',
                'agenda' => array_slice($q4Agenda, 0, 8),
                'decisions' => [],
                'actions' => [],
            ],
        );
    }

    /** A stable UUID for natural keys so re-running the seeder updates rather than duplicates. */
    private function uuid(string $name): string
    {
        $hash = md5('elcomware-strategy-demo:'.$name);

        return substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-4'.substr($hash, 13, 3).'-a'.substr($hash, 17, 3).'-'.substr($hash, 20, 12);
    }
}
