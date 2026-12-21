import { useLayoutEffect, useRef } from 'react';
import { useFormat } from '@/lib/format';
import './phase-strip.css';

export type PhaseSegment = {
    id: string | number;
    name: string;
    starts: string;
    ends: string | null;
    agreed?: string | null;
    accepted: number;
    total: number;
    state: string;
};

const day = (value: string) =>
    Math.floor(Date.parse(value.slice(0, 10)) / 86400000);
function tone(status: string) {
    if (/^(approved|go|accepted|complete|verified)$/i.test(status))
        return 'good';
    if (/^(stop|rejected|changes requested)$/i.test(status)) return 'bad';
    if (/await|pending|hold|condition/i.test(status)) return 'pending';
    return 'draft';
}

export function PhaseStrip({
    phases,
    selected,
    onSelect,
    compact = false,
    today,
}: {
    phases: readonly PhaseSegment[];
    selected?: string | number;
    onSelect?: (id: number) => void;
    compact?: boolean;
    today?: string;
}) {
    const formatter = useFormat();
    const strip = useRef<HTMLDivElement>(null);
    const now = new Date();
    const current = today
        ? day(today)
        : Date.UTC(now.getFullYear(), now.getMonth(), now.getDate()) / 86400000;
    const spans = phases.map(
        (p) => Math.max(1, day(p.ends || p.starts) - day(p.starts) + 1) || 1,
    );
    const dayLabel =
        today ||
        [
            now.getFullYear(),
            String(now.getMonth() + 1).padStart(2, '0'),
            String(now.getDate()).padStart(2, '0'),
        ].join('-');
    const active = phases.findIndex(
        (p, i) =>
            day(p.starts) <= current && day(p.starts) + spans[i] > current,
    );
    useLayoutEffect(() => {
        const container = strip.current;
        const target = container?.querySelector<HTMLElement>(
            '[aria-pressed=true]',
        );
        if (!container || !target) return;
        function reveal() {
            if (!container || !target) return;
            if (
                target.offsetLeft < container.scrollLeft ||
                target.offsetLeft + target.offsetWidth >
                    container.scrollLeft + container.clientWidth
            ) {
                container.scrollLeft =
                    target.offsetLeft -
                    (container.clientWidth - target.offsetWidth) / 2;
            }
        }
        reveal();
        const observer = new ResizeObserver(reveal);
        observer.observe(container);
        return () => observer.disconnect();
    }, [selected, phases.length]);
    if (!phases.length) return null;
    return (
        <div
            ref={strip}
            className="v11-phases"
            data-compact={compact}
            role="group"
            aria-label="Project phases"
        >
            {phases.map((p, i) => {
                const agreed = p.agreed && p.state.startsWith('Go');
                const pct = agreed
                    ? 100
                    : p.total
                      ? Math.round((p.accepted * 100) / p.total)
                      : 0;
                const range =
                    formatter.date(p.starts) +
                    (p.ends ? ' – ' + formatter.date(p.ends) : '');
                const summary = agreed
                    ? 'Agreed with the client on ' + formatter.date(p.agreed)
                    : p.total
                      ? p.accepted + ' of ' + p.total + ' accepted'
                      : 'No deliverables';
                const label =
                    p.name + ' · ' + range + ' · ' + p.state + ' · ' + summary;
                return (
                    <button
                        type="button"
                        key={p.id}
                        className="v11-phase"
                        title={label}
                        aria-label={label}
                        style={{ flexGrow: spans[i] }}
                        data-tone={tone(p.state)}
                        disabled={!onSelect}
                        aria-pressed={
                            selected === undefined
                                ? undefined
                                : String(p.id) === String(selected)
                        }
                        onClick={() => onSelect?.(Number(p.id))}
                    >
                        <span className="v11-phase-name">
                            <strong>{p.name}</strong>
                            <i aria-hidden />
                        </span>
                        <span className="v11-phase-dates">{range}</span>
                        <span className="v11-phase-track">
                            <span style={{ width: pct + '%' }} />
                            {active === i && (
                                <i
                                    title={
                                        'Today · ' + formatter.date(dayLabel)
                                    }
                                    aria-label="Today"
                                    style={{
                                        left:
                                            ((current - day(p.starts) + 0.5) /
                                                spans[i]) *
                                                100 +
                                            '%',
                                    }}
                                />
                            )}
                        </span>
                        <span className="v11-phase-meta">
                            <span>
                                {agreed
                                    ? 'Agreed ' + formatter.date(p.agreed)
                                    : p.total
                                      ? pct + '% accepted'
                                      : 'No deliverables'}
                            </span>
                            <b>{p.state}</b>
                        </span>
                    </button>
                );
            })}
        </div>
    );
}
