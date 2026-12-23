<?php

namespace Modules\Finance\Services;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * A user-entered, temporary cash planning scenario. This does not infer revenue,
 * expenses, collection dates, supplier terms, tax, or future ledger postings.
 *
 * @phpstan-type Assumption array{date:string,direction:'inflow'|'outflow',amount:string,label:string}
 * @phpstan-type Day array{date:string,inflow:string,outflow:string,closing:string}
 * @phpstan-type Projection array{assumptions:list<Assumption>,days:list<Day>,inflow:string,outflow:string,net:string,closing:string,lowestDayEnd:string,firstNegativeDay:?string}
 */
final class CashScenarioProjection
{
    public const int MAX_DAYS = 90;

    public const int MAX_ASSUMPTIONS = 100;

    /** @var list<Assumption> */
    private readonly array $assumptions;

    /** @param array<mixed> $assumptions */
    public function __construct(public readonly string $asAt, public readonly string $through, array $assumptions)
    {
        if (! InvalidLedgerRange::validDate($asAt) || ! InvalidLedgerRange::validDate($through)
            || $asAt < '0002-01-01' || $through <= $asAt
            || ! array_is_list($assumptions) || count($assumptions) > self::MAX_ASSUMPTIONS) {
            throw new InvalidArgumentException('Invalid cash scenario bounds.');
        }
        $first = new DateTimeImmutable($asAt.'T00:00:00Z');
        $last = new DateTimeImmutable($through.'T00:00:00Z');
        if ($last > $first->modify('+'.self::MAX_DAYS.' days')) {
            throw new InvalidArgumentException('Invalid cash scenario bounds.');
        }
        $normalized = [];
        foreach ($assumptions as $line) {
            if (! is_array($line) || array_diff_key($line, array_fill_keys(['date', 'direction', 'amount', 'label'], true)) !== []) {
                throw new InvalidArgumentException('Invalid cash scenario assumption.');
            }
            $date = $line['date'] ?? null;
            $direction = $line['direction'] ?? null;
            $amount = $line['amount'] ?? null;
            $label = $line['label'] ?? '';
            if (! is_string($date) || ! InvalidLedgerRange::validDate($date) || $date <= $asAt || $date > $through
                || ! in_array($direction, ['inflow', 'outflow'], true)
                || ! is_string($amount) || preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/D', $amount) !== 1
                || ! Money::isPositive($amount)
                || ! is_string($label) || mb_strlen($label) > 120) {
                throw new InvalidArgumentException('Invalid cash scenario assumption.');
            }
            $normalized[] = [
                'date' => $date, 'direction' => $direction, 'amount' => Money::of($amount), 'label' => trim($label),
            ];
        }
        $this->assumptions = $normalized;
    }

    /** @return Projection */
    public function project(string $opening): array
    {
        if (preg_match('/^-?[0-9]+\.[0-9]{4}$/D', $opening) !== 1) {
            throw new InvalidArgumentException('An exact posted opening balance is required.');
        }
        $byDate = [];
        foreach ($this->assumptions as $line) {
            $date = $line['date'];
            $direction = $line['direction'];
            $byDate[$date][$direction] = Money::add($byDate[$date][$direction] ?? '0.0000', $line['amount']);
        }

        $closing = $opening;
        $inflow = $outflow = '0.0000';
        $lowest = $firstNegativeDay = null;
        $days = [];
        $cursor = (new DateTimeImmutable($this->asAt.'T00:00:00Z'))->modify('+1 day');
        $end = new DateTimeImmutable($this->through.'T00:00:00Z');
        while ($cursor <= $end) {
            $day = $cursor->format('Y-m-d');
            $received = $byDate[$day]['inflow'] ?? '0.0000';
            $spent = $byDate[$day]['outflow'] ?? '0.0000';
            $inflow = Money::add($inflow, $received);
            $outflow = Money::add($outflow, $spent);
            $closing = Money::add($closing, Money::sub($received, $spent));
            if ($lowest === null || Money::cmp($closing, $lowest) < 0) {
                $lowest = $closing;
            }
            if ($firstNegativeDay === null && Money::cmp($closing, '0.0000') < 0) {
                $firstNegativeDay = $day;
            }
            $days[] = ['date' => $day, 'inflow' => $received, 'outflow' => $spent, 'closing' => $closing];
            $cursor = $cursor->modify('+1 day');
        }

        return [
            'assumptions' => $this->assumptions, 'days' => $days, 'inflow' => $inflow, 'outflow' => $outflow,
            'net' => Money::sub($inflow, $outflow), 'closing' => $closing,
            'lowestDayEnd' => $lowest ?? $opening, 'firstNegativeDay' => $firstNegativeDay,
        ];
    }
}
