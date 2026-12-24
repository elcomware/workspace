import { useT } from '@/lib/i18n';
import {
    ChartNoAxesCombined,
    ClipboardList,
    type LucideIcon,
} from 'lucide-react';
import { useId, useState, type ReactNode } from 'react';
import '@/components/design-system/charts.css';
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

// The director desk stacks its existing panels on narrow screens. The role
// desk retains its work/insights switch and keeps both branches mounted.
export function DashboardGrid({
    panel,
    lead,
    work,
    insight,
}: {
    panel: Panel;
    /** Desktop left column opener; first in the narrow reading order. */
    lead?: ReactNode;
    work: ReactNode;
    insight: ReactNode;
}) {
    const { t } = useT();
    const [insights, setInsights] = useState(false);
    const id = useId();

    return (
        <div
            className={lead ? 'db-layout db-layout-compact' : 'db-layout'}
            data-show={lead ? undefined : insights ? 'insights' : 'work'}
        >
            {!lead && (
                <DashboardSwitch
                    mode
                    label={t('Dashboard view')}
                    choices={[
                        {
                            label: t('Priorities'),
                            icon: ClipboardList,
                            controls: id + '-work',
                        },
                        {
                            label: t('Insights'),
                            icon: ChartNoAxesCombined,
                            controls: id + '-insights',
                        },
                    ]}
                    selected={insights}
                    change={setInsights}
                />
            )}
            {lead && <div className="dbx-summary">{lead}</div>}
            <div id={id + '-work'} className="db-main">
                <DayPlan {...panel} />
                {work}
            </div>
            <aside
                id={id + '-insights'}
                className="db-aside"
                aria-label={t('Business performance')}
            >
                <StrategyPulse {...panel} />
                {insight}
            </aside>
        </div>
    );
}
