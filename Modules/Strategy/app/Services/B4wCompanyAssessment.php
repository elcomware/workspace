<?php

namespace Modules\Strategy\Services;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Composes a single company ruleset across explicitly selected annual anchors.
 * Evidence tokens must be emitted by the authoritative provenance adapter,
 * never by a caller's UI. Tags attribute a leaf, not additional credit.
 */
final class B4wCompanyAssessment
{
    public function __construct(private readonly B4wScorer $scorer) {}

    /**
     * @param  array<string,mixed>  $rules  Immutable server-pinned global rules.
     * @param  array<int,array{actual:string|null,provenance:list<string>}>  $evidence
     * @param  array<string,mixed>|null  $presentationPolicy
     * @return array<string,mixed>
     */
    public function evaluate(array $rules, array $evidence, ?array $presentationPolicy = null): array
    {
        $inputs = [];
        $basis = [];
        $credits = [];
        $duplicates = [];
        $known = 0;
        $anchors = [];
        $domains = ['strategic' => [], 'business' => [], 'operations' => []];
        $functions = ['governance' => [], 'direction' => [], 'management' => [], 'operations' => []];
        foreach ($rules as $pillar => $elements) {
            foreach ($elements as $element) {
                $leaves = [];
                foreach ($element['leaves'] as $leaf) {
                    $id = $leaf['indicator'];
                    if (! is_int($id) || $id < 1 || isset($basis[$id]) || count($basis) >= 300
                        || ! isset($domains[$leaf['domain']], $functions[$leaf['function']])
                        || ! is_int($leaf['annual_plan_id']) || $leaf['annual_plan_id'] < 1) {
                        throw new InvalidArgumentException('Choose distinct scoped indicators with one domain and function each.');
                    }
                    $entry = $evidence[$id] ?? ['actual' => null, 'provenance' => []];
                    $tokens = $entry['provenance'];
                    if ($entry['actual'] !== null && $tokens === []) {
                        // Unknown provenance is not evidence; cannot claim reproducibility.
                        $entry['actual'] = null;
                    }
                    foreach ($tokens as $token) {
                        if (strlen($token) > 160 || ! preg_match('/^(manual_measurement|key_result_checkin|contribution_checkin|key_result|contribution):[1-9][0-9]*$/D', $token)) {
                            throw new InvalidArgumentException('Invalid evidence identity.');
                        }
                        if (isset($credits[$token]) && $credits[$token] !== $id) {
                            $duplicates[$credits[$token]] = true;
                            $duplicates[$id] = true;
                        }
                        $credits[$token] = $id;
                    }
                    $basis[$id] = ['actual' => $entry['actual'], 'provenance' => array_values(array_unique($tokens)), 'annual_plan_id' => $leaf['annual_plan_id'],
                        'domain' => $leaf['domain'], 'function' => $leaf['function'], 'state' => $entry['actual'] === null ? 'unknown' : 'recorded'];
                    $domains[$leaf['domain']][] = $id;
                    $functions[$leaf['function']][] = $id;
                    $anchors[$leaf['annual_plan_id']] ??= ['configured' => 0, 'known' => 0];
                    $anchors[$leaf['annual_plan_id']]['configured']++;
                    $leaves[] = ['indicator' => $id, 'weight' => $leaf['weight'], 'direction' => $leaf['direction'],
                        'baseline' => $leaf['baseline'], 'target' => $leaf['target'], 'actual' => $entry['actual']];
                }
                $inputs[$pillar][] = ['weight' => $element['weight'], 'leaves' => $leaves];
            }
        }
        // A duplicate source invalidates both credits, not merely a later leaf.
        // Missing evidence on a peer cannot make that duplicate legitimate.
        foreach ($inputs as &$elements) {
            foreach ($elements as &$element) {
                foreach ($element['leaves'] as &$leaf) {
                    $id = $leaf['indicator'];
                    $record = $basis[$id] ?? throw new \LogicException('A scored indicator must have an attribution record.');
                    if (isset($duplicates[$id])) {
                        $leaf['actual'] = null;
                        $record['actual'] = null;
                        $record['state'] = 'duplicate_provenance';
                        $basis[$id] = $record;
                    }
                    if ($leaf['actual'] !== null) {
                        $known++;
                        $anchors[$record['annual_plan_id']]['known']++;
                    }
                }
                unset($leaf);
            }
            unset($element);
        }
        unset($elements);

        $scored = $this->scorer->detailed($inputs, $presentationPolicy);

        return ['score' => ['score' => $scored['score'], 'pillars' => $scored['pillars']], 'basis' => $basis,
            'lens_scores' => ['domains' => self::lens($domains, $scored['contributions']), 'functions' => self::lens($functions, $scored['contributions'])],
            'coverage' => ['configured_indicators' => count($basis), 'known_indicators' => $known, 'selected_anchors' => $anchors],
            'attribution' => ['domains' => $domains, 'functions' => $functions]] + (isset($scored['five_point']) ? ['five_point' => $scored['five_point']] : []);
    }

    /**
     * Attribution points sum into their original pillar. Each lens allocates
     * the same full score once; never add the two lenses together.
     *
     * @param  array<string,list<int>>  $groups
     * @param  array<int,array{pillar:string,weight:string,points:string|null}>  $credits
     * @return array<string,array<string,array{configured_weight:string,known_weight:string,known_points:string,points:string|null}>>
     */
    private static function lens(array $groups, array $credits): array
    {
        $result = [];
        foreach ($groups as $group => $ids) {
            foreach (['people', 'process', 'purpose'] as $pillar) {
                $configured = BigRational::zero();
                $known = BigRational::zero();
                $points = BigRational::zero();
                foreach ($ids as $id) {
                    $credit = $credits[$id];
                    if ($credit['pillar'] !== $pillar) {
                        continue;
                    }
                    $configured = $configured->plus($credit['weight']);
                    if ($credit['points'] !== null) {
                        $known = $known->plus($credit['weight']);
                        $points = $points->plus($credit['points']);
                    }
                }
                $result[$group][$pillar] = [
                    'configured_weight' => (string) $configured->toScale(2, RoundingMode::HalfUp),
                    'known_weight' => (string) $known->toScale(2, RoundingMode::HalfUp),
                    'known_points' => (string) $points->toScale(2, RoundingMode::HalfUp),
                    'points' => $configured->isZero() || ! $known->isEqualTo($configured) ? null : (string) $points->toScale(2, RoundingMode::HalfUp),
                ];
            }
        }

        return $result;
    }
}
