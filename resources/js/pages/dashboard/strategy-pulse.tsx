import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { ArrowRight, Flag, Settings2, Target, UsersRound } from 'lucide-react';
import { StackBar } from '@/components/design-system/charts';
import { HelpTip } from '@/components/design-system/HelpTip';
import { work, type Panel } from './types';

const pillars = {
    People: { Icon: UsersRound, color: 'people' },
    Process: { Icon: Settings2, color: 'process' },
    Purpose: { Icon: Flag, color: 'purpose' },
};

export function StrategyPulse(panel: Panel) {
    const formatter = useFormat();
    const { t } = useT();
    const { scorecard, organization } = panel;
    const met = scorecard.commitmentsMet;
    const short = scorecard.commitmentsShortfall;
    const none = scorecard.commitmentsUnreported;
    const title = t('Strategy · :year', { year: scorecard.year });
    const commitments = t('Stakeholder commitments');

    return (
        <section
            className="vz-card dbx-strategy"
            data-workspace="direction"
            aria-label={title}
        >
            <header className="vz-head">
                <div className="db-caption">
                    <span className="v-icon-tile is-sm">
                        <Target size={17} aria-hidden="true" />
                    </span>
                    <h2>{title}</h2>
                    <HelpTip label={t('Strategy progress')}>
                        {t(
                            'Progress averages reported objectives between baseline and annual target.',
                        )}
                    </HelpTip>
                </div>
                <Link
                    className="vz-link"
                    href={work(organization.slug, 'strategy')}
                >
                    {t('Scorecard')} <ArrowRight size={14} aria-hidden="true" />
                </Link>
            </header>
            <ul className="dbx-pillars">
                {scorecard.areas.map((area) => {
                    const pillar = Object.hasOwn(pillars, area.name)
                        ? pillars[area.name as keyof typeof pillars]
                        : { Icon: Target, color: 'other' };
                    const { Icon, color } = pillar;
                    const progress =
                        area.progress === null
                            ? null
                            : Math.max(0, Math.min(100, area.progress));

                    return (
                        <li key={area.name} data-pillar={color}>
                            <span className="dbx-pillar-icon">
                                <Icon size={17} aria-hidden="true" />
                            </span>
                            <div className="dbx-pillar-name">
                                <strong>{t(area.name)}</strong>
                                <small>
                                    {t(':reported/:total reported', {
                                        reported: formatter.number(
                                            area.reported,
                                        ),
                                        total: formatter.number(area.total),
                                    })}
                                    {area.commitmentsTotal > 0 &&
                                        ' · ' +
                                            t(':met/:total met', {
                                                met: formatter.number(
                                                    area.commitmentsMet,
                                                ),
                                                total: formatter.number(
                                                    area.commitmentsTotal,
                                                ),
                                            })}
                                </small>
                            </div>
                            <div className="dbx-pillar-progress">
                                {progress !== null ? (
                                    <>
                                        <span
                                            className="dbx-pillar-track"
                                            aria-hidden="true"
                                        >
                                            <span
                                                style={{
                                                    width: progress + '%',
                                                }}
                                            />
                                        </span>
                                        <strong>
                                            {formatter.percent(progress / 100)}
                                        </strong>
                                    </>
                                ) : (
                                    <small>{t('Not reported')}</small>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ul>
            <div className="dbx-well dbx-commitments">
                <div className="vz-head">
                    <strong className="dbx-sub">{commitments}</strong>
                    <Link
                        className="vz-link"
                        href={work(
                            organization.slug,
                            'strategy',
                            'stakeholders',
                        )}
                    >
                        {t('Review')}{' '}
                        <ArrowRight size={14} aria-hidden="true" />
                    </Link>
                </div>
                {met + short + none > 0 ? (
                    <StackBar
                        label={commitments}
                        parts={[
                            {
                                label: t('Met'),
                                value: met,
                                color: 'var(--success)',
                            },
                            {
                                label: t('Shortfall'),
                                value: short,
                                color: 'var(--danger)',
                            },
                            {
                                label: t('Unreported'),
                                value: none,
                                color: 'var(--quiet)',
                                tone: 'muted',
                            },
                        ]}
                    />
                ) : (
                    <p className="vz-note">{t('No commitments to report.')}</p>
                )}
            </div>
        </section>
    );
}
