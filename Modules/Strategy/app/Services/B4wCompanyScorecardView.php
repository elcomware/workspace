<?php

namespace Modules\Strategy\Services;

use Brick\Math\BigDecimal;

/** Browser boundary: never spread an internal capture or publication model. */
final class B4wCompanyScorecardView
{
    /**
     * @param  array<string,mixed>  $source  A manager-authorized capture or stored snapshot.
     * @return array<string,mixed>
     */
    public function project(array $source): array
    {
        $pillars = [];
        foreach (['people', 'process', 'purpose'] as $pillar) {
            $elements = [];
            foreach ($source['score']['pillars'][$pillar]['elements'] as $index => $result) {
                $label = $source['rules'][$pillar][$index]['label'];
                $rule = $source['rules'][$pillar][$index];
                $metrics = [];
                foreach ($result['leaves'] as $leafIndex => $leafScore) {
                    $pin = $rule['leaves'][$leafIndex];
                    $basis = $source['basis'][$pin['indicator']] ?? [];
                    $metrics[] = [
                        'label' => $pin['label'] ?? null,
                        'unit' => $pin['unit'] ?? null,
                        'baseline' => $pin['baseline'] ?? null,
                        'target' => $pin['target'] ?? null,
                        'weight' => isset($pin['weight']) ? (string) BigDecimal::of($pin['weight'])->dividedBy(10000, 4) : null,
                        'actual' => $basis['actual'] ?? null,
                        'score' => $leafScore['score'],
                    ];
                }
                $elements[] = [
                    'weight' => isset($rule['weight']) ? (string) BigDecimal::of($rule['weight'])->dividedBy(10000, 4) : null,
                    'metrics' => $metrics,
                    'label' => ['en' => $label['en'], 'fr' => $label['fr']],
                    'score' => $result['score'],
                    'configured' => count($result['leaves']),
                    'known' => count(array_filter($result['leaves'], static fn (array $leaf): bool => $leaf['score'] !== null)),
                ];
            }
            $pillars[$pillar] = ['score' => $source['score']['pillars'][$pillar]['score'], 'elements' => $elements];
        }
        $lenses = [];
        foreach (['domains' => ['strategic', 'business', 'operations'], 'functions' => ['governance', 'direction', 'management', 'operations']] as $lens => $groups) {
            foreach ($groups as $group) {
                foreach (['people', 'process', 'purpose'] as $pillar) {
                    $row = $source['lens_scores'][$lens][$group][$pillar];
                    $lenses[$lens][$group][$pillar] = ['configured' => $row['configured_weight'], 'known' => $row['known_weight'], 'knownPoints' => $row['known_points'], 'points' => $row['points']];
                }
            }
        }
        $gaps = array_fill_keys(['unknown', 'unavailable', 'scope_changed', 'duplicate_provenance'], 0);
        foreach ($source['basis'] as $row) {
            if (isset($gaps[$row['state']])) {
                $gaps[$row['state']]++;
            }
        }

        $five = $source['five_point'] ?? null;
        $fivePoint = null;
        if ($five !== null) {
            $levels = [];
            foreach (['people', 'process', 'purpose'] as $pillar) {
                $levels[$pillar] = ['score' => $five['pillars'][$pillar]['score'], 'level' => $five['pillars'][$pillar]['level']];
            }
            $fivePoint = ['method' => $five['method'], 'thresholds' => $five['thresholds'], 'score' => $five['score'],
                'attainmentLevel' => $five['attainment_level'], 'pillars' => $levels, 'limitingPillars' => $five['limiting_pillars']];
        }

        return [
            'fivePoint' => $fivePoint,
            'revision' => $source['revision'],
            'period' => ['start' => $source['period_start'], 'end' => $source['period_end'], 'asOf' => $source['as_of']],
            'score' => $source['score']['score'], 'pillars' => $pillars, 'lenses' => $lenses, 'gaps' => $gaps,
            'coverage' => [
                'known' => $source['coverage']['known_indicators'], 'configured' => $source['coverage']['configured_indicators'],
                'selectedAnchors' => count($source['anchor_coverage']['selected']), 'availableAnchors' => count($source['anchor_coverage']['available']),
                'complete' => $source['anchor_coverage']['complete'],
            ],
        ];
    }
}
