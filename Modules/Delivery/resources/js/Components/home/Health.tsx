import { useFormat } from '@/lib/format';
import { health, ratio, type Performance } from './model';
export function Health({
    metrics,
    late,
}: {
    metrics: Performance;
    late: boolean;
}) {
    const formatter = useFormat();
    const reasons: Record<string, string> = {
        Schedule: late
            ? 'Work is past its due date'
            : 'Schedule performance index ' + ratio(formatter, metrics.spi),
        Cost:
            metrics.budget && metrics.ac > metrics.budget
                ? 'Actual cost exceeds the budget'
                : 'Cost performance index ' + ratio(formatter, metrics.cpi),
        Scope: metrics.changes + ' open change requests',
        Risk: metrics.risk
            ? 'Highest open risk score ' + metrics.risk + ' / 25'
            : 'No scored open risks',
    };
    return (
        <span className="dx-health">
            {Object.entries(health(metrics, late)).map(([label, state]) => (
                <span
                    key={label}
                    title={label + ' · ' + state + ' · ' + reasons[label]}
                    aria-label={label + ' · ' + state + ' · ' + reasons[label]}
                >
                    <i data-state={state} />
                    {label}
                </span>
            ))}
        </span>
    );
}
