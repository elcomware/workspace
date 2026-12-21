import { useFormat, type Formatter } from '@/lib/format';
import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { Ring, StackBar } from '@/components/v11/charts';
import { HelpTip } from '@/components/v11/HelpTip';
import { work, type Panel } from './types';

const captions = [
    'Capability and wellbeing',
    'Reliability and delivery',
    'Outcomes for stakeholders',
];
const number = (formatter: Formatter, n: number) => formatter.number(n, 1);

export function StrategyPulse(panel: Panel) {
    const formatter = useFormat();
    const { scorecard, organization } = panel;
    const met = scorecard.commitmentsMet;
    const short = scorecard.commitmentsShortfall;
    const none = scorecard.commitmentsUnreported;

    return (
        <section
            className="vz-card dbx-strategy"
            aria-label={'Strategy ' + scorecard.year}
        >
            <header className="vz-head">
                <h3>
                    Strategy · {scorecard.year}
                    <HelpTip label="Strategy progress">
                        Each ring averages reported objectives in that area.
                        Progress runs from 0% at the baseline to 100% at the
                        annual target. Each objective contributes at most 100%.
                    </HelpTip>
                </h3>
                <Link
                    className="vz-link"
                    href={work(organization.slug, 'strategy')}
                >
                    Scorecard <ArrowRight size={14} aria-hidden="true" />
                </Link>
            </header>
            <ul className="dbx-pillars">
                {scorecard.areas.map((area, i) => (
                    <li key={area.name}>
                        <Ring
                            value={area.progress}
                            size={72}
                            stroke={7}
                            color={
                                i === 1 ? 'var(--chart-2)' : 'var(--chart-1)'
                            }
                            label={
                                area.name +
                                ': ' +
                                (area.progress === null
                                    ? 'no data'
                                    : number(formatter, area.progress) +
                                      '% of annual target')
                            }
                        >
                            {area.progress === null
                                ? '–'
                                : Math.round(area.progress) + '%'}
                        </Ring>
                        <strong>{area.name}</strong>
                        <small>{captions[i]}</small>
                        <small>
                            {area.reported}/{area.total} reported
                            {area.commitmentsTotal > 0 &&
                                ' · ' +
                                    area.commitmentsMet +
                                    '/' +
                                    area.commitmentsTotal +
                                    ' met'}
                        </small>
                    </li>
                ))}
            </ul>
            <div className="dbx-well">
                <div className="vz-head">
                    <strong className="dbx-sub">Stakeholder commitments</strong>
                    <Link
                        className="vz-link"
                        href={work(
                            organization.slug,
                            'strategy',
                            'stakeholders',
                        )}
                    >
                        Review <ArrowRight size={14} aria-hidden="true" />
                    </Link>
                </div>
                <StackBar
                    label="Stakeholder commitments"
                    parts={[
                        { label: 'Met', value: met, color: 'var(--success)' },
                        {
                            label: 'Shortfall',
                            value: short,
                            color: 'var(--danger)',
                        },
                        {
                            label: 'Unreported',
                            value: none,
                            color: 'var(--quiet)',
                            tone: 'muted',
                        },
                    ]}
                />
            </div>
        </section>
    );
}
