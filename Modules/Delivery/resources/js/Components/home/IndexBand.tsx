import { useFormat } from '@/lib/format';
import { ratio } from './model';
export function IndexBand({
    label,
    value,
}: {
    label: 'SPI' | 'CPI';
    value: number | null;
}) {
    const formatter = useFormat();
    const cost = label === 'CPI';
    const reason =
        value === null
            ? cost
                ? 'Earned value and actual costs must both reach 5% of the budget.'
                : 'Planned value is zero.'
            : cost
              ? value >= 1
                  ? 'Work completed is worth at least as much as it cost.'
                  : 'Work completed cost more than its budgeted value.'
              : value >= 1
                ? 'The team has completed at least as much work as planned.'
                : 'The team is behind the planned pace.';
    const band =
        value === null
            ? 'unrated'
            : value >= 1
              ? 'good'
              : value < 0.8
                ? 'bad'
                : 'watch';
    return (
        <span
            className="dx-index"
            tabIndex={0}
            data-band={band}
            title={label + ' · ' + reason}
            aria-label={label + ' ' + ratio(formatter, value) + '. ' + reason}
        >
            {cost ? 'Cost' : 'Schedule'}{' '}
            {value === null ? '· Not enough data' : ratio(formatter, value)}
        </span>
    );
}
