const LABELS: Record<string, string> = {
    on_track: 'On track',
    at_risk: 'At risk',
    off_track: 'Off track',
    achieved: 'Achieved',
    completed: 'Completed',
    missing: 'No data',
    active: 'Active',
    proposed: 'Proposed',
    on_hold: 'On hold',
    cancelled: 'Cancelled',
    scheduled: 'Scheduled',
    in_progress: 'In progress',
    done: 'Done',
    open: 'Open',
    met: 'Met',
    shortfall: 'Shortfall',
};

export function StatusPill({ status }: { status: string }) {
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
            {LABELS[key] ?? status.replace(/_/g, ' ')}
        </span>
    );
}
