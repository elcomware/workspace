<?php

namespace Modules\Performance\Support;

use Brick\Math\BigRational;

/** Descriptive placement only. Never used to enact an employment decision. */
final class QuestionnaireNineBox
{
    /**
     * @param  array<string,string|null>  $scores  Exact rational strings, not display values.
     * @param  array<string,array{middle:string,high:string}>  $thresholds  Frozen policy only.
     * @return array{performance:string,development:string}|null
     */
    public function describe(string $subjectKind, array $scores, array $thresholds): ?array
    {
        if ($subjectKind !== 'employee') {
            return null;
        }
        $bands = [];
        foreach (['performance', 'development'] as $axis) {
            if (! isset($scores[$axis], $thresholds[$axis]['middle'], $thresholds[$axis]['high'])) {
                return null;
            }
            $score = BigRational::of($scores[$axis]);
            $middle = BigRational::of($thresholds[$axis]['middle']);
            $high = BigRational::of($thresholds[$axis]['high']);
            if ($score->isNegative() || $score->isGreaterThan(100) || ! $middle->isPositive() || ! $high->isGreaterThan($middle) || $high->isGreaterThan(100)) {
                return null;
            }
            $bands[$axis] = $score->isGreaterThanOrEqualTo($high) ? 'high' : ($score->isGreaterThanOrEqualTo($middle) ? 'middle' : 'low');
        }

        return ['performance' => $bands['performance'], 'development' => $bands['development']];
    }
}
