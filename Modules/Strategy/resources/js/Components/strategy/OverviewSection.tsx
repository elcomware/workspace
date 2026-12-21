import { useFormat } from '@/lib/format';
import { Link } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Clock,
    Compass,
    Gavel,
    Rocket,
    Target,
} from 'lucide-react';
import { Button } from '@/components/v11/Button';
import { HelpTip } from '@/components/v11/HelpTip';
import { Panel } from '@/components/v11/Panel';
import { PersonAvatar } from '@/components/v11/PersonAvatar';
import { KpiTile, SegmentMeter } from '@/components/v11/charts';
import { StatusPill } from './StatusPill';
import {
    PERSPECTIVE_QUESTIONS,
    fmtConfidence,
    fmtDate,
    fmtNum,
    pluralize,
    type DirectionData,
    type DirectionSection,
    type PlanInfo,
} from './types';

function decisionButtonLabel(section: DirectionSection): string {
    if (section === 'okrs') return 'Review objective';
    if (section === 'initiatives') return 'Review initiative';
    if (section === 'reviews') return 'Open review';
    return 'Open';
}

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
        )
        .slice(0, 4);

    const activeYear = data.activeYear ?? plan?.start ?? 2026;
    const totalYears = plan ? Math.max(1, plan.end - plan.start + 1) : 1;
    const yearNumber = plan
        ? Math.min(totalYears, Math.max(1, activeYear - plan.start + 1))
        : 1;
    const elapsed = plan?.elapsedPercent ?? 0;

    return (
        <div className="dir-stack">
            {plan && (plan.mission || plan.vision) && (
                <Panel aria-label="Mission and vision">
                    <div className="dir-mvv-strip">
                        <div className="dir-mvv-col">
                            <span className="dir-eyebrow">
                                <Compass size={13} aria-hidden="true" /> Mission
                                <HelpTip label="Mission">
                                    Why this organisation exists and who it
                                    serves every day.
                                </HelpTip>
                            </span>
                            <p>{plan.mission || plan.intent}</p>
                        </div>
                        {plan.vision && (
                            <div className="dir-mvv-col">
                                <span className="dir-eyebrow">
                                    Vision
                                    <HelpTip label="Vision">
                                        What success looks like at the end of
                                        this multi-year plan.
                                    </HelpTip>
                                </span>
                                <p>{plan.vision}</p>
                            </div>
                        )}
                        {plan.values.length > 0 && (
                            <div className="dir-mvv-col">
                                <span className="dir-eyebrow">Values</span>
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

            <div className="dir-kpis">
                <KpiTile
                    label="Objectives on track"
                    icon={Target}
                    value={onTrackObjectives.length}
                    total={objs.length}
                    noun="objectives"
                    href={linkTo('okrs')}
                    percent={
                        objs.length
                            ? Math.round(
                                  (onTrackObjectives.length / objs.length) *
                                      100,
                              )
                            : 0
                    }
                    ringSize={44}
                />
                <KpiTile
                    label="Average key result progress"
                    icon={Compass}
                    value={avgKrProgress}
                    total={100}
                    noun="percent"
                    href={linkTo('okrs')}
                    percent={avgKrProgress}
                    ringSize={44}
                />
                <KpiTile
                    label="Initiatives needing attention"
                    icon={Rocket}
                    value={atRiskInits}
                    total={data.initiatives.length}
                    noun="initiatives"
                    href={linkTo('initiatives')}
                    percent={
                        data.initiatives.length
                            ? Math.round(
                                  (atRiskInits / data.initiatives.length) * 100,
                              )
                            : 0
                    }
                    ringSize={44}
                />
                <Link href={linkTo('annual')} className="dir-kpi-period">
                    <span className="dir-eyebrow">
                        <Clock size={14} aria-hidden="true" /> Plan period
                    </span>
                    <strong className="dir-num">
                        Year {yearNumber} of {totalYears}
                    </strong>
                    <small className="dir-num">
                        {elapsed}% of the plan period passed
                    </small>
                    <SegmentMeter value={elapsed} color="var(--accent)" />
                </Link>
            </div>

            <div className="dir-bento">
                {/* 1. Decisions needed this week */}
                <Panel
                    className="dir-span-6"
                    title={
                        <span className="dir-title-with-tip">
                            Needs a decision this week
                            <HelpTip label="Decisions needed">
                                Items that are off track, paused, or scheduled
                                for review so leadership knows what to address
                                next.
                            </HelpTip>
                        </span>
                    }
                    description="Start here: choose an item to review its details and agree the next step."
                    actions={
                        <Gavel
                            size={16}
                            aria-hidden="true"
                            className="dir-icon-warn"
                        />
                    }
                >
                    {data.decisionsNeeded.length === 0 ? (
                        <p className="dir-muted">
                            Nothing requires escalation or a decision this week.
                        </p>
                    ) : (
                        <div className="dir-feed">
                            {data.decisionsNeeded.map((d) => (
                                <div key={d.id} className="dir-decision-row">
                                    <div className="dir-feed-main">
                                        <strong>{d.title}</strong>
                                        <small>
                                            {d.kind}
                                            {d.scheduledOn
                                                ? ` · ${fmtDate(formatter, d.scheduledOn)}`
                                                : ''}{' '}
                                            · {d.reason}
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
                                            {decisionButtonLabel(d.section)}
                                        </Button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </Panel>

                {/* 2. Off track & at risk watchlist */}
                <Panel
                    className="dir-span-6"
                    title="Off track and at risk"
                    description="Objectives and performance indicators currently behind their expected path."
                    actions={
                        <AlertTriangle
                            size={16}
                            aria-hidden="true"
                            className="dir-icon-warn"
                        />
                    }
                >
                    {atRiskObjectives.length === 0 &&
                    atRiskKpis.length === 0 ? (
                        <p className="dir-muted">
                            Every tracked objective and indicator is on track.
                        </p>
                    ) : (
                        <div className="dir-feed">
                            {atRiskObjectives.slice(0, 4).map((obj) => (
                                <button
                                    key={`o-${obj.id}`}
                                    type="button"
                                    className="dir-feed-row"
                                    onClick={() => onOpenRecord('okrs', obj.id)}
                                >
                                    <PersonAvatar
                                        id={obj.ownerId}
                                        name={obj.ownerName}
                                        size={24}
                                    />
                                    <div className="dir-feed-main">
                                        <strong>{obj.title}</strong>
                                        <small>
                                            {obj.perspectiveName} ·{' '}
                                            {obj.unitName} ·{' '}
                                            {Math.round(obj.progress)}%
                                        </small>
                                    </div>
                                    <StatusPill status={obj.status} />
                                </button>
                            ))}
                            {atRiskKpis.slice(0, 3).map((kpi) => (
                                <button
                                    key={`k-${kpi.id}`}
                                    type="button"
                                    className="dir-feed-row"
                                    onClick={() => onOpenRecord('kpis', kpi.id)}
                                >
                                    <div className="dir-feed-main">
                                        <strong>{kpi.name}</strong>
                                        <small>
                                            Indicator ·{' '}
                                            {fmtNum(
                                                formatter,
                                                kpi.actual,
                                                kpi.unit,
                                            )}{' '}
                                            of{' '}
                                            {fmtNum(
                                                formatter,
                                                kpi.target,
                                                kpi.unit,
                                            )}
                                        </small>
                                    </div>
                                    <StatusPill status={kpi.status} />
                                </button>
                            ))}
                        </div>
                    )}
                </Panel>

                {/* 3. Single clear Balanced Scorecard perspective summary (no duplicate bar chart) */}
                <Panel
                    className="dir-span-7"
                    title={
                        <span className="dir-title-with-tip">
                            Progress by perspective
                            <HelpTip label="Balanced Scorecard perspectives">
                                We view the strategy from four connected angles:
                                Financial (sustainability), Customer (value to
                                partners), Internal process (speed and quality),
                                and Learning and growth (team capability).
                            </HelpTip>
                        </span>
                    }
                    description="Average progress across active objectives in each perspective."
                    actions={
                        <CheckCircle2
                            size={16}
                            aria-hidden="true"
                            style={{ color: 'var(--success)' }}
                        />
                    }
                >
                    <div className="dir-persp-list">
                        {data.perspectives.map((p) => (
                            <div key={p.id} className="dir-persp-row">
                                <span className="dir-persp-name">
                                    <strong>{p.name}</strong>
                                    <small>
                                        {PERSPECTIVE_QUESTIONS[p.code] ??
                                            pluralize(
                                                p.objectiveCount,
                                                'objective',
                                            )}{' '}
                                        ·{' '}
                                        {pluralize(
                                            p.objectiveCount,
                                            'objective',
                                        )}
                                    </small>
                                </span>
                                <SegmentMeter
                                    value={p.averageProgress}
                                    color={`var(${p.colorToken})`}
                                />
                                <b className="dir-num">
                                    {Math.round(p.averageProgress)}%
                                </b>
                            </div>
                        ))}
                    </div>

                    {onTrackObjectives.length > 0 && (
                        <>
                            <div className="dir-divider" role="presentation" />
                            <h3 className="dir-subhead">On track objectives</h3>
                            <div className="dir-feed">
                                {onTrackObjectives.slice(0, 4).map((obj) => (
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
                                                {Math.round(obj.progress)}%
                                                complete
                                            </small>
                                        </div>
                                        <StatusPill status={obj.status} />
                                    </button>
                                ))}
                            </div>
                        </>
                    )}
                </Panel>

                {/* 4. Recent check-ins */}
                <Panel
                    className="dir-span-5"
                    title="Recent check-ins"
                    description="Latest progress updates recorded against key results."
                >
                    {data.recentCheckins.length === 0 ? (
                        <p className="dir-muted">
                            Record a key result check-in to start the activity
                            feed.
                        </p>
                    ) : (
                        <div className="dir-feed">
                            {data.recentCheckins.slice(0, 6).map((ci) => (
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
                                        <strong>{ci.keyResultTitle}</strong>
                                        <small>
                                            {fmtDate(formatter, ci.date)} ·{' '}
                                            {fmtConfidence(
                                                formatter,
                                                ci.confidence,
                                            )}
                                        </small>
                                    </div>
                                    <span className="dir-badge is-accent dir-num">
                                        {fmtNum(formatter, ci.value)}
                                    </span>
                                </button>
                            ))}
                        </div>
                    )}
                </Panel>
            </div>
        </div>
    );
}
