import { msg, useT } from '@/lib/i18n';

const LABELS: Record<string, string> = {
    on_track: msg('On track'),
    at_risk: msg('At risk'),
    off_track: msg('Off track'),
    achieved: msg('Achieved'),
    completed: msg('Strategy status: completed'),
    missing: msg('No data'),
    active: msg('Strategy status: active'),
    proposed: msg('Proposed'),
    on_hold: msg('On hold'),
    cancelled: msg('Cancelled'),
    scheduled: msg('Strategy status: scheduled'),
    in_progress: msg('In progress'),
    done: msg('Done'),
    open: msg('Strategy status: open'),
    met: msg('Strategy status: met'),
    shortfall: msg('Strategy status: shortfall'),
};

export function StatusPill({ status }: { status: string }) {
    const { t } = useT();
    const key = status.toLowerCase();
    const tone =
        key === 'on_track' ||
        key === 'achieved' ||
        key === 'completed' ||
        key === 'done'
            ? 'is-ok'
            : key === 'at_risk' || key === 'on_hold' || key === 'in_progress'
              ? 'is-warn'
              : key === 'off_track' || key === 'shortfall'
                ? 'is-bad'
                : '';

    return (
        <span className={`dir-badge ${tone}`}>
            <i className="dir-dot" aria-hidden="true" />
            {LABELS[key] ? t(LABELS[key]) : status.replace(/_/g, ' ')}
        </span>
    );
}
