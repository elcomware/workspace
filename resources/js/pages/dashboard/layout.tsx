import {
    ChartNoAxesCombined,
    ClipboardList,
    type LucideIcon,
} from 'lucide-react';
import { useId, useState, type ReactNode } from 'react';
import '@/components/v11/charts.css';
import { DayPlan } from './day-plan';
import { StrategyPulse } from './strategy-pulse';
import type { Panel } from './types';

type Choice = { label: string; icon: LucideIcon; controls: string };

export function DashboardSwitch({
    label,
    choices,
    selected,
    change,
    mode,
}: {
    mode?: boolean;
    label: string;
    choices: [Choice, Choice];
    selected: boolean;
    change: (alt: boolean) => void;
}) {
    return (
        <div
            className={mode ? 'vz-seg dbx-mode' : 'vz-seg dbx-switch'}
            role="group"
            aria-label={label}
        >
            {choices.map(({ label, icon: Icon, controls }, i) => (
                <button
                    key={controls}
                    type="button"
                    aria-pressed={selected === !!i}
                    aria-controls={controls}
                    onClick={() => change(!!i)}
                >
                    <Icon size={15} aria-hidden="true" />
                    {label}
                </button>
            ))}
        </div>
    );
}

// Both columns remain mounted when switching on phones so that dashboard
// filters, selected project, and unsaved assignment edits stay intact.
export function DashboardGrid({
    panel,
    lead,
    work,
    insight,
}: {
    panel: Panel;
    /** Optional block at the top of the main column (e.g. KPI tiles). */
    lead?: ReactNode;
    work: ReactNode;
    insight: ReactNode;
}) {
    const [insights, setInsights] = useState(false);
    const id = useId();

    return (
        <div className="db-layout" data-show={insights ? 'insights' : 'work'}>
            <DashboardSwitch
                mode
                label="Dashboard view"
                choices={[
                    {
                        label: 'Priorities',
                        icon: ClipboardList,
                        controls: id + '-work',
                    },
                    {
                        label: 'Insights',
                        icon: ChartNoAxesCombined,
                        controls: id + '-insights',
                    },
                ]}
                selected={insights}
                change={setInsights}
            />
            <div id={id + '-work'} className="db-main">
                {lead}
                <DayPlan {...panel} />
                {work}
            </div>
            <aside
                id={id + '-insights'}
                className="db-aside"
                aria-label="Business performance"
            >
                <StrategyPulse {...panel} />
                {insight}
            </aside>
        </div>
    );
}
