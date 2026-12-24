import { useFormat } from '@/lib/format';
import { msg, useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { useState } from 'react';
import {
    Activity,
    AlertTriangle,
    CheckCircle2,
    Clock,
    Compass,
    Gavel,
    FileText,
    Rocket,
    Target,
} from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { KpiTile, SegmentMeter } from '@/components/design-system/charts';
import { StatusPill } from './StatusPill';
import {
    perspectiveLabel,
    perspectiveQuestion,
    fmtConfidence,
    fmtDate,
    fmtNum,
    type DecisionItem,
    type DirectionData,
    type DirectionSection,
    type PlanInfo,
} from './types';

export function OverviewSection({
    data,
    plan,
    base,
    onOpenRecord,
}: {
    data: DirectionData;
    plan: PlanInfo | null;
    base: string;
    onOpenRecord: (section: DirectionSection, recordId: number) => void;
}) {
    const formatter = useFormat();
    const { t, tc } = useT();
    const decisionKinds: Record<string, string> = {
        'Objective recovery': msg('Objective recovery'),
        'Initiative decision': msg('Initiative decision'),
        'Quarterly review': msg('Quarterly review'),
    };
    const decisionPercent = (value: number) =>
        formatter.percent(value / 100, Number.isInteger(value) ? 0 : 1);
    const decisionReason = (reason: DecisionItem['reason']) => {
        switch (reason.type) {
            case 'objective':
                return t('Off track at :progress (confidence :confidence).', {
                    progress: decisionPercent(reason.progress),
                    confidence: decisionPercent(reason.confidence),
                });
            case 'paused':
                return t('Paused — confirm resume date or reallocate budget.');
            case 'behind':
                return t('Behind plan (:progress).', {
                    progress: decisionPercent(reason.progress),
                });
            case 'agenda':
                return tc(
                    ':count agenda item ready for review.|:count agenda items ready for review.',
                    reason.count,
                );
        }
    };
    const [watchExpanded, setWatchExpanded] = useState(false);
    const [recentExpanded, setRecentExpanded] = useState(false);
    const decisionLabels: Partial<Record<DirectionSection, string>> = {
        okrs: t('Review objective'),
        initiatives: t('Review initiative'),
        reviews: t('Open review'),
    };
    const planParam = plan ? `plan=${plan.id}&` : '';
    const linkTo = (sec: DirectionSection) =>
        `${base}?${planParam}section=${sec}`;

    const objs = data.objectives;
    const onTrackObjectives = objs.filter(
        (o) => o.status === 'on_track' || o.status === 'achieved',
    );
    const allKrs = objs.flatMap((o) => o.keyResults);
    const avgKrProgress = allKrs.length
        ? Math.round(
              allKrs.reduce((sum, kr) => sum + kr.progress, 0) / allKrs.length,
          )
        : 0;
    const atRiskInits = data.initiatives.filter(
        (i) => i.health === 'at_risk' || i.health === 'off_track',
    ).length;

    const atRiskObjectives = objs
        .filter((o) => o.status === 'off_track' || o.status === 'at_risk')
        .sort(
            (a, b) =>
                (a.status === 'off_track' ? -1 : 1) -
                (b.status === 'off_track' ? -1 : 1),
        );
    const atRiskKpis = data.kpis
        .filter((k) => k.status === 'off_track' || k.status === 'at_risk')
        .sort(
            (a, b) =>
                (a.status === 'off_track' ? -1 : 1) -
                (b.status === 'off_track' ? -1 : 1),
        );

    const watchKpiLimit = Math.max(1, 3 - Math.min(atRiskObjectives.length, 2));
    const activeYear = data.activeYear ?? plan?.start ?? 0;
    const totalYears = plan ? Math.max(1, plan.end - plan.start + 1) : 1;
    const yearNumber = plan
        ? Math.min(totalYears, Math.max(1, activeYear - plan.start + 1))
        : 1;
    const elapsed = plan?.elapsedPercent ?? 0;

    return (
        <div className="dir-stack dir-overview" data-workspace="direction">
            <div className="dir-overview-columns">
                <div className="dir-overview-main">
                    <div className="dir-kpis">
                        <KpiTile
                            label={t('Objectives on track')}
                            icon={Target}
                            value={onTrackObjectives.length}
                            total={objs.length}
                            noun={t('objectives')}
                            href={linkTo('okrs')}
                            percent={
                                objs.length
                                    ? Math.round(
                                          (onTrackObjectives.length /
                                              objs.length) *
                                              100,
                                      )
                                    : 0
                            }
                            display="meter"
                            tone="success"
                        />
                        {allKrs.length > 0 && (
                            <Link
                                href={linkTo('okrs')}
                                className="dir-kpi-period"
                            >
                                <span className="dir-eyebrow">
                                    <span className="v-icon-tile is-sm">
                                        <Compass size={15} aria-hidden="true" />
                                    </span>{' '}
                                    {t('Average key result progress')}
                                </span>
                                <strong className="dir-num">
                                    {formatter.percent(avgKrProgress / 100)}
                                </strong>
                                <SegmentMeter
                                    value={avgKrProgress}
                                    color="var(--ws)"
                                />
                            </Link>
                        )}
                        <KpiTile
                            label={t('Initiatives needing attention')}
                            icon={Rocket}
                            value={atRiskInits}
                            total={data.initiatives.length}
                            noun={t('initiatives')}
                            href={linkTo('initiatives')}
                            percent={
                                data.initiatives.length
                                    ? Math.round(
                                          (atRiskInits /
                                              data.initiatives.length) *
                                              100,
                                      )
                                    : 0
                            }
                            display="meter"
                            tone="warning"
                        />
                        {plan && (
                            <Link
                                href={linkTo('annual')}
                                className="dir-kpi-period"
                            >
                                <span className="dir-eyebrow">
                                    <span className="v-icon-tile is-sm">
                                        <Clock size={15} aria-hidden="true" />
                                    </span>{' '}
                                    {t('Plan period')}
                                </span>
                                <strong className="dir-num">
                                    {t('Year :year of :total', {
                                        year: yearNumber,
                                        total: totalYears,
                                    })}
                                </strong>
                                <small className="dir-num">
                                    {t(':progress of the plan period passed', {
                                        progress: formatter.percent(
                                            elapsed / 100,
                                        ),
                                    })}
                                </small>
                                <SegmentMeter
                                    value={elapsed}
                                    color="var(--accent)"
                                />
                            </Link>
                        )}
                    </div>

                    {/* 2. Off track & at risk watchlist */}
                    <Panel
                        className="dir-overview-watch"
                        title={
                            <span className="dir-title-with-tip">
                                <span className="v-icon-tile is-sm tone-warning">
                                    <AlertTriangle
                                        size={17}
                                        aria-hidden="true"
                                    />
                                </span>
                                {t('Off track and at risk')}
                            </span>
                        }
                    >
                        {atRiskObjectives.length === 0 &&
                        atRiskKpis.length === 0 ? (
                            <p className="dir-muted">
                                {t('No objectives or indicators flagged.')}
                            </p>
                        ) : (
                            <div className="dir-feed">
                                {atRiskObjectives
                                    .slice(0, watchExpanded ? undefined : 2)
                                    .map((obj) => (
                                        <button
                                            key={`o-${obj.id}`}
                                            type="button"
                                            className="dir-feed-row"
                                            onClick={() =>
                                                onOpenRecord('okrs', obj.id)
                                            }
                                        >
                                            <PersonAvatar
                                                id={obj.ownerId}
                                                name={obj.ownerName}
                                                size={24}
                                            />
                                            <div className="dir-feed-main">
                                                <strong>{obj.title}</strong>
                                                <small>
                                                    {perspectiveLabel(
                                                        obj.perspectiveCode,
                                                        obj.perspectiveName,
                                                        t,
                                                    )}{' '}
                                                    · {obj.unitName}
                                                </small>
                                            </div>
                                            <span className="dir-watch-progress">
                                                <strong className="dir-num">
                                                    {formatter.percent(
                                                        obj.progress / 100,
                                                    )}
                                                </strong>
                                                <SegmentMeter
                                                    value={obj.progress}
                                                    color={
                                                        obj.status ===
                                                        'off_track'
                                                            ? 'var(--danger)'
                                                            : 'var(--warning)'
                                                    }
                                                />
                                            </span>
                                            <StatusPill status={obj.status} />
                                        </button>
                                    ))}
                                {atRiskKpis
                                    .slice(
                                        0,
                                        watchExpanded
                                            ? undefined
                                            : watchKpiLimit,
                                    )
                                    .map((kpi) => (
                                        <button
                                            key={`k-${kpi.id}`}
                                            type="button"
                                            className="dir-feed-row"
                                            onClick={() =>
                                                onOpenRecord('kpis', kpi.id)
                                            }
                                        >
                                            <div className="dir-feed-main">
                                                <strong>{kpi.name}</strong>
                                                <small>
                                                    {t(
                                                        'Indicator · :actual of :target',
                                                        {
                                                            actual: fmtNum(
                                                                formatter,
                                                                kpi.actual,
                                                                kpi.unit,
                                                            ),
                                                            target: fmtNum(
                                                                formatter,
                                                                kpi.target,
                                                                kpi.unit,
                                                            ),
                                                        },
                                                    )}
                                                </small>
                                            </div>
                                            <StatusPill status={kpi.status} />
                                        </button>
                                    ))}
                                {(atRiskObjectives.length > 2 ||
                                    atRiskKpis.length > watchKpiLimit) && (
                                    <div className="dir-row-actions">
                                        <Button
                                            size="sm"
                                            aria-expanded={watchExpanded}
                                            onClick={() =>
                                                setWatchExpanded(!watchExpanded)
                                            }
                                        >
                                            {watchExpanded
                                                ? t('Show less')
                                                : t('Show all :count', {
                                                      count:
                                                          atRiskObjectives.length +
                                                          atRiskKpis.length,
                                                  })}
                                        </Button>
                                    </div>
                                )}
                            </div>
                        )}
                    </Panel>

                    {/* 3. Single clear Balanced Scorecard perspective summary (no duplicate bar chart) */}
                    <Panel
                        className="dir-overview-perspectives"
                        title={
                            <span className="dir-title-with-tip">
                                <span className="v-icon-tile is-sm">
                                    <CheckCircle2
                                        size={17}
                                        aria-hidden="true"
                                    />
                                </span>
                                {t('Progress by perspective')}
                                <HelpTip
                                    label={t('Balanced Scorecard perspectives')}
                                >
                                    {t(
                                        'We view the strategy from four connected angles: Financial (sustainability), Customer (value to partners), Internal process (speed and quality), and Learning and growth (team capability).',
                                    )}
                                </HelpTip>
                            </span>
                        }
                        description={t(
                            'Average progress across active objectives.',
                        )}
                    >
                        <div className="dir-persp-list">
                            {data.perspectives.map((p) => (
                                <div key={p.id} className="dir-persp-row">
                                    <span className="dir-persp-name">
                                        <strong>
                                            {perspectiveLabel(
                                                p.code,
                                                p.name,
                                                t,
                                            )}
                                        </strong>
                                        <small>
                                            {[
                                                perspectiveQuestion(
                                                    p.code,
                                                    p.name,
                                                    p.description,
                                                    t,
                                                ),
                                                tc(
                                                    ':count objective|:count objectives',
                                                    p.objectiveCount,
                                                ),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </small>
                                    </span>
                                    <SegmentMeter
                                        value={p.averageProgress}
                                        color={`var(${p.colorToken})`}
                                    />
                                    <b className="dir-num">
                                        {formatter.percent(
                                            p.averageProgress / 100,
                                        )}
                                    </b>
                                </div>
                            ))}
                        </div>

                        {onTrackObjectives.length > 0 && (
                            <>
                                <div
                                    className="dir-divider"
                                    role="presentation"
                                />
                                <h3 className="dir-subhead">
                                    {t('On track objectives')}
                                </h3>
                                <div className="dir-feed">
                                    {onTrackObjectives
                                        .slice(0, 4)
                                        .map((obj) => (
                                            <button
                                                key={obj.id}
                                                type="button"
                                                className="dir-feed-row"
                                                onClick={() =>
                                                    onOpenRecord('okrs', obj.id)
                                                }
                                            >
                                                <PersonAvatar
                                                    id={obj.ownerId}
                                                    name={obj.ownerName}
                                                    size={24}
                                                />
                                                <div className="dir-feed-main">
                                                    <strong>{obj.title}</strong>
                                                    <small className="dir-num">
                                                        {t(
                                                            ':progress complete',
                                                            {
                                                                progress:
                                                                    formatter.percent(
                                                                        obj.progress /
                                                                            100,
                                                                    ),
                                                            },
                                                        )}
                                                    </small>
                                                </div>
                                                <StatusPill
                                                    status={obj.status}
                                                />
                                            </button>
                                        ))}
                                </div>
                            </>
                        )}
                    </Panel>
                </div>
                <div className="dir-overview-side">
                    {/* 1. Decisions needed this week */}
                    <Panel
                        className="dir-overview-decisions"
                        title={
                            <span className="dir-title-with-tip">
                                <span className="v-icon-tile is-sm tone-warning">
                                    <Gavel size={17} aria-hidden="true" />
                                </span>
                                {t('Needs a decision this week')}
                                <HelpTip label={t('Decisions needed')}>
                                    {t(
                                        'Items that are off track, paused, or scheduled for review.',
                                    )}
                                </HelpTip>
                            </span>
                        }
                    >
                        {data.decisionsNeeded.length === 0 ? (
                            <p className="dir-muted">
                                {t('No decisions waiting this week.')}
                            </p>
                        ) : (
                            <div className="dir-feed">
                                {data.decisionsNeeded.map((d) => (
                                    <div
                                        key={d.id}
                                        className="dir-decision-row"
                                    >
                                        <span className="v-icon-tile is-sm tone-warning">
                                            <Gavel size={15} aria-hidden />
                                        </span>
                                        <div className="dir-feed-main">
                                            <strong>{d.title}</strong>
                                            <small>
                                                {decisionKinds[d.kind]
                                                    ? t(decisionKinds[d.kind])
                                                    : d.kind}
                                                {d.scheduledOn
                                                    ? ` · ${fmtDate(formatter, d.scheduledOn)}`
                                                    : ''}{' '}
                                                · {decisionReason(d.reason)}
                                            </small>
                                        </div>
                                        <div className="dir-row-actions">
                                            <StatusPill status={d.status} />
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    onOpenRecord(
                                                        d.section,
                                                        d.recordId,
                                                    )
                                                }
                                            >
                                                {decisionLabels[d.section] ??
                                                    t('Open')}
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </Panel>
                    {/* 4. Recent check-ins */}
                    <Panel
                        className="dir-overview-checkins"
                        title={
                            <span className="dir-title-with-tip">
                                <span className="v-icon-tile is-sm">
                                    <Activity size={17} aria-hidden="true" />
                                </span>
                                {t('Recent check-ins')}
                            </span>
                        }
                    >
                        {data.recentCheckins.length === 0 ? (
                            <p className="dir-muted">
                                {t(
                                    'Record a key result check-in to start the activity feed.',
                                )}
                            </p>
                        ) : (
                            <div className="dir-feed">
                                {data.recentCheckins
                                    .slice(0, recentExpanded ? undefined : 3)
                                    .map((ci) => (
                                        <button
                                            key={ci.id}
                                            type="button"
                                            className="dir-feed-row"
                                            onClick={() => {
                                                if (ci.objectiveId) {
                                                    onOpenRecord(
                                                        'okrs',
                                                        ci.objectiveId,
                                                    );
                                                }
                                            }}
                                        >
                                            <PersonAvatar
                                                id={ci.byId ?? undefined}
                                                name={ci.by}
                                                size={24}
                                            />
                                            <div className="dir-feed-main">
                                                <strong>
                                                    {ci.keyResultTitle}
                                                </strong>
                                                <small>
                                                    {fmtDate(
                                                        formatter,
                                                        ci.date,
                                                    )}{' '}
                                                    ·{' '}
                                                    {fmtConfidence(
                                                        formatter,
                                                        ci.confidence,
                                                        t,
                                                    )}
                                                </small>
                                            </div>
                                            <span className="dir-badge is-accent dir-num">
                                                {fmtNum(formatter, ci.value)}
                                            </span>
                                        </button>
                                    ))}
                                {data.recentCheckins.length > 3 && (
                                    <div className="dir-row-actions">
                                        <Button
                                            size="sm"
                                            aria-expanded={recentExpanded}
                                            onClick={() =>
                                                setRecentExpanded(
                                                    !recentExpanded,
                                                )
                                            }
                                        >
                                            {recentExpanded
                                                ? t('Show less')
                                                : t('Show all :count', {
                                                      count: data.recentCheckins
                                                          .length,
                                                  })}
                                        </Button>
                                    </div>
                                )}
                            </div>
                        )}
                    </Panel>
                    {data.companyQuotedWork && (
                        <Panel
                            className="dir-company-quotes"
                            title={
                                <span className="dir-title-with-tip">
                                    <span className="v-icon-tile is-sm">
                                        <FileText
                                            size={17}
                                            aria-hidden="true"
                                        />
                                    </span>
                                    {t(
                                        'Company reporting period · Quoted work',
                                    )}
                                    <HelpTip label={t('Quoted work')}>
                                        {t(
                                            'Includes non-draft proposals with quoted lines created in these dates. Values exclude tax.',
                                        )}
                                    </HelpTip>
                                </span>
                            }
                            description={
                                data.companyQuotedWork.period
                                    ? `${formatter.date(data.companyQuotedWork.period.start)} – ${formatter.date(data.companyQuotedWork.period.end)}`
                                    : t('Reporting year not set')
                            }
                            actions={
                                !data.companyQuotedWork.period &&
                                data.companyQuotedWork.setupHref ? (
                                    <Link
                                        className="dir-link"
                                        href={data.companyQuotedWork.setupHref}
                                    >
                                        {t('Set reporting year')}
                                    </Link>
                                ) : undefined
                            }
                        >
                            {data.companyQuotedWork.period &&
                                (data.companyQuotedWork.totals === null ? (
                                    <p className="dir-muted">
                                        {t('Quoted work unavailable')}
                                    </p>
                                ) : data.companyQuotedWork.totals.length ===
                                  0 ? (
                                    <p className="dir-muted">
                                        {t(
                                            'No qualifying proposals in this period.',
                                        )}
                                    </p>
                                ) : (
                                    <div className="dir-feed">
                                        {data.companyQuotedWork.totals.map(
                                            (row) => (
                                                <div
                                                    className="dir-feed-row"
                                                    key={row.currency}
                                                >
                                                    <div className="dir-feed-main">
                                                        <strong>
                                                            {row.currency}
                                                        </strong>
                                                        <small>
                                                            {t(
                                                                ':count proposals',
                                                                {
                                                                    count: formatter.number(
                                                                        row.proposals,
                                                                    ),
                                                                },
                                                            )}
                                                        </small>
                                                    </div>
                                                    <span className="dir-num">
                                                        {row.quotedValue ===
                                                        null
                                                            ? t(
                                                                  'Quoted value unavailable',
                                                              )
                                                            : `${formatter.decimal(row.quotedValue)} ${row.currency}`}
                                                    </span>
                                                </div>
                                            ),
                                        )}
                                    </div>
                                ))}
                        </Panel>
                    )}
                </div>
            </div>
            {plan && (plan.mission || plan.vision) && (
                <Panel aria-label={t('Mission and vision')}>
                    <div className="dir-mvv-strip">
                        <div className="dir-mvv-col">
                            <span className="dir-eyebrow">
                                <Compass size={13} aria-hidden="true" />{' '}
                                {t('Mission')}
                                <HelpTip label={t('Mission')}>
                                    {t(
                                        'Why this organisation exists and who it serves.',
                                    )}
                                </HelpTip>
                            </span>
                            <p>{plan.mission || plan.intent}</p>
                        </div>
                        {plan.vision && (
                            <div className="dir-mvv-col">
                                <span className="dir-eyebrow">
                                    {t('Vision')}
                                    <HelpTip label={t('Vision')}>
                                        {t(
                                            'What success looks like at the end of this multi-year plan.',
                                        )}
                                    </HelpTip>
                                </span>
                                <p>{plan.vision}</p>
                            </div>
                        )}
                        {plan.values.length > 0 && (
                            <div className="dir-mvv-col">
                                <span className="dir-eyebrow">
                                    {t('Values')}
                                </span>
                                <div className="dir-pills">
                                    {plan.values.map((v) => (
                                        <span key={v} className="dir-badge">
                                            {v}
                                        </span>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                </Panel>
            )}
        </div>
    );
}
