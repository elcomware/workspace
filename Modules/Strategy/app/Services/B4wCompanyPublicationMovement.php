<?php

namespace Modules\Strategy\Services;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use Modules\Strategy\Models\B4wCompanyPublication;

/** Same-period evidence revisions, never a year-over-year or causal comparison. */
final class B4wCompanyPublicationMovement
{
    /**
     * The caller must load both immutable rows through the manager-scoped publications query.
     *
     * @return array<string,mixed>
     */
    public function compare(B4wCompanyPublication $current, ?B4wCompanyPublication $prior): array
    {
        if ($prior === null) {
            return ['state' => $current->getAttribute('previous_id') === null ? 'no_prior' : 'unavailable'];
        }
        if ($current->organization_id !== $prior->organization_id || $current->plan_id !== $prior->plan_id || $current->year !== $prior->year
            || (int) $current->getAttribute('previous_id') !== $prior->id) {
            return ['state' => 'unavailable'];
        }
        $new = $current->snapshot;
        $old = $prior->snapshot;
        if ((int) $current->getAttribute('version_id') !== (int) $prior->getAttribute('version_id')
            || ($new['rules'] ?? null) !== ($old['rules'] ?? null)
            || ($new['five_point']['method'] ?? null) !== ($old['five_point']['method'] ?? null)
            || ($new['five_point']['thresholds'] ?? null) !== ($old['five_point']['thresholds'] ?? null)) {
            return ['state' => 'methodology_changed'];
        }
        $period = [$current->year.'-01-01', $current->year.'-12-31'];
        if ([$new['period_start'] ?? null, $new['period_end'] ?? null] !== $period
            || [$old['period_start'] ?? null, $old['period_end'] ?? null] !== $period
            || ($new['anchor_coverage']['available'] ?? null) !== ($old['anchor_coverage']['available'] ?? null)
            || ($new['anchor_coverage']['selected'] ?? null) !== ($old['anchor_coverage']['selected'] ?? null)
            || ($new['anchor_coverage']['recorded_available'] ?? null) !== ($old['anchor_coverage']['recorded_available'] ?? null)) {
            return ['state' => 'coverage_changed'];
        }
        if (! $this->complete($new) || ! $this->complete($old)) {
            return ['state' => 'incomplete'];
        }
        if (($new['five_point']['method'] ?? null) !== B4wFivePointPresentation::METHOD) {
            return ['state' => 'unavailable'];
        }

        $rules = $new['rules'] ?? null;
        if (! is_array($rules) || count($rules) !== 3 || array_diff(['people', 'process', 'purpose'], array_keys($rules)) !== []) {
            return ['state' => 'unavailable'];
        }
        $metrics = [];
        $sections = [];
        $pillars = [];
        $seen = [];
        foreach (['people', 'process', 'purpose'] as $pillar) {
            $priorPillar = $currentPillar = BigRational::zero();
            $elements = $rules[$pillar];
            if (! is_array($elements) || $elements === [] || count($elements) > 100) {
                return ['state' => 'unavailable'];
            }
            $pillarWeight = 0;
            foreach ($elements as $element) {
                if (! is_array($element) || ! is_int($element['weight'] ?? null) || $element['weight'] < 1 || $element['weight'] > 1000000
                    || ! is_string($element['key'] ?? null) || ! is_array($element['label'] ?? null)
                    || ! is_string($element['label']['en'] ?? null) || ! is_string($element['label']['fr'] ?? null)
                    || ! is_array($element['leaves'] ?? null) || $element['leaves'] === [] || count($element['leaves']) > 100) {
                    return ['state' => 'unavailable'];
                }
                $pillarWeight += $element['weight'];
                $sectionWeight = 0;
                $beforeSection = $afterSection = BigRational::zero();
                foreach ($element['leaves'] as $leaf) {
                    if (! is_array($leaf) || ! is_int($leaf['indicator'] ?? null) || $leaf['indicator'] < 1 || isset($seen[$leaf['indicator']]) || count($seen) >= 300
                        || ! is_int($leaf['weight'] ?? null) || $leaf['weight'] < 1 || $leaf['weight'] > 1000000
                        || ! is_string($leaf['direction'] ?? null) || ! is_string($leaf['baseline'] ?? null) || ! is_string($leaf['target'] ?? null)
                        || ! is_string($leaf['label'] ?? null) || ! is_string($leaf['unit'] ?? null)) {
                        return ['state' => 'unavailable'];
                    }
                    $id = $leaf['indicator'];
                    $seen[$id] = true;
                    $sectionWeight += $leaf['weight'];
                    $before = $old['basis'][$id] ?? [];
                    $after = $new['basis'][$id] ?? [];
                    if (($before['state'] ?? null) !== 'recorded' || ($after['state'] ?? null) !== 'recorded'
                        || ! is_string($before['actual'] ?? null) || ! is_string($after['actual'] ?? null)) {
                        return ['state' => 'incomplete'];
                    }
                    $beforeWindows = $this->windows($before['windows'] ?? null);
                    $afterWindows = $this->windows($after['windows'] ?? null);
                    if ($beforeWindows === null || $afterWindows === null || $beforeWindows !== $afterWindows) {
                        return ['state' => 'coverage_changed'];
                    }
                    $definition = ['indicator' => $id, 'weight' => $leaf['weight'], 'direction' => $leaf['direction'], 'baseline' => $leaf['baseline'], 'target' => $leaf['target']];
                    try {
                        $a = B4wScorer::normalizedMetric(['actual' => $before['actual']] + $definition);
                        $b = B4wScorer::normalizedMetric(['actual' => $after['actual']] + $definition);
                    } catch (InvalidArgumentException) {
                        return ['state' => 'unavailable'];
                    }
                    if ($a === null || $b === null) {
                        return ['state' => 'incomplete'];
                    }
                    $beforeSection = $beforeSection->plus($a->multipliedBy($leaf['weight'])->dividedBy(1000000));
                    $afterSection = $afterSection->plus($b->multipliedBy($leaf['weight'])->dividedBy(1000000));
                    $delta = $b->minus($a);
                    $pillarDelta = $delta->multipliedBy($leaf['weight'])->multipliedBy($element['weight'])->dividedBy(1000000000000);
                    $actualDelta = BigRational::of($after['actual'])->minus($before['actual']);
                    if (! $delta->isZero() || ! $actualDelta->isZero()) {
                        $metrics[] = ['rank' => $pillarDelta->abs(), 'tie' => $pillar.':'.$element['key'].':'.$id, 'row' => [
                            'pillar' => $pillar, 'label' => (string) $leaf['label'], 'unit' => (string) $leaf['unit'],
                            'baseline' => $leaf['baseline'], 'target' => $leaf['target'],
                            'beforeActual' => $before['actual'], 'afterActual' => $after['actual'], 'actualDelta' => (string) $actualDelta->toBigDecimal(),
                            'pillarDelta' => (string) $pillarDelta->toScale(6, RoundingMode::HalfUp),
                        ] + $this->pair($a, $b)];
                    }
                }
                if ($sectionWeight !== 1000000) {
                    return ['state' => 'unavailable'];
                }
                $priorPillar = $priorPillar->plus($beforeSection->multipliedBy($element['weight'])->dividedBy(1000000));
                $currentPillar = $currentPillar->plus($afterSection->multipliedBy($element['weight'])->dividedBy(1000000));
                if (! $afterSection->isEqualTo($beforeSection)) {
                    $pillarDelta = $afterSection->minus($beforeSection)->multipliedBy($element['weight'])->dividedBy(1000000);
                    $sections[] = ['rank' => $pillarDelta->abs(), 'tie' => $pillar.':'.$element['key'], 'row' => [
                        'pillar' => $pillar, 'label' => ['en' => $element['label']['en'], 'fr' => $element['label']['fr']],
                        'pillarDelta' => (string) $pillarDelta->toScale(6, RoundingMode::HalfUp),
                    ] + $this->pair($beforeSection, $afterSection)];
                }
            }
            if ($pillarWeight !== 1000000) {
                return ['state' => 'unavailable'];
            }
            $pillars[$pillar] = $this->pair($priorPillar, $currentPillar);
        }

        if (count($seen) !== $new['coverage']['known_indicators'] || count($seen) !== $old['coverage']['known_indicators']) {
            return ['state' => 'unavailable'];
        }

        return [
            'state' => 'comparable', 'priorRevision' => $prior->revision, 'currentRevision' => $current->revision,
            'coverage' => $new['coverage']['known_indicators'],
            'overallBefore' => $old['five_point']['score'], 'overallAfter' => $new['five_point']['score'],
            'pillars' => $pillars, 'sections' => $this->strongest($sections), 'metrics' => $this->strongest($metrics),
        ];
    }

    /** @return list<string>|null */
    private function windows(mixed $rows): ?array
    {
        if (! is_array($rows) || $rows === []) {
            return null;
        }
        $normalized = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['source'] ?? null) || ! is_string($row['reducer'] ?? null) || ! is_string($row['start'] ?? null) || ! is_string($row['end'] ?? null) || ! is_string($row['id'] ?? null) || ! is_int($row['expected'] ?? null) || $row['expected'] < 1 || ($row['received'] ?? null) !== $row['expected'] || ! is_int($row['scalar_count'] ?? null) || $row['scalar_count'] < 0) {
                return null;
            }
            // Manual reading IDs can change when evidence is corrected. A
            // configured source window ID identifies a rule and must match.
            $normalized[] = json_encode([
                str_starts_with($row['id'], 'manual-') ? null : $row['id'], $row['source'], $row['reducer'],
                $row['start'], $row['end'], $row['expected'], $row['received'], $row['scalar_count'],
            ], JSON_THROW_ON_ERROR);
        }
        sort($normalized, SORT_STRING);

        return $normalized;
    }

    /** @param array<string,mixed> $snapshot */
    private function complete(array $snapshot): bool
    {
        $configured = $snapshot['coverage']['configured_indicators'] ?? null;
        $anchors = $snapshot['anchor_coverage']['selected'] ?? null;

        return is_string($snapshot['score']['score'] ?? null) && is_string($snapshot['five_point']['score'] ?? null) && is_int($configured) && $configured > 0 && $configured <= 300
            && ($snapshot['coverage']['known_indicators'] ?? null) === $configured
            && is_array($snapshot['basis'] ?? null) && count($snapshot['basis']) === $configured
            && is_array($anchors) && $anchors !== [] && ($snapshot['anchor_coverage']['available'] ?? null) === $anchors
            && ($snapshot['anchor_coverage']['recorded_available'] ?? null) === $anchors && ($snapshot['anchor_coverage']['complete'] ?? false) === true;
    }

    /** @return array{before:string,after:string,delta:string} */
    private function pair(BigRational $before, BigRational $after): array
    {
        return [
            'before' => (string) $before->toScale(6, RoundingMode::HalfUp),
            'after' => (string) $after->toScale(6, RoundingMode::HalfUp),
            'delta' => (string) $after->minus($before)->toScale(6, RoundingMode::HalfUp),
        ];
    }

    /** @param list<array{rank:BigRational,tie:string,row:array<string,mixed>}> $rows
     * @return list<array<string,mixed>>
     */
    private function strongest(array $rows): array
    {
        usort($rows, static fn (array $a, array $b): int => $b['rank']->compareTo($a['rank']) ?: strcmp($a['tie'], $b['tie']));

        return array_column(array_slice($rows, 0, 3), 'row');
    }
}
