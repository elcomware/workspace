import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Panel as SharedPanel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { PersonChip } from '@/components/design-system/PersonChip';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Chart, KpiTile } from '@/components/design-system/charts';
import { SectionAction } from '@/components/design-system/WorkspaceNav';
import { PhaseStrip } from '@/components/design-system/PhaseStrip';
import { StatusChip } from '@/components/design-system/Controls';
import { Editor } from '@/components/design-system/OperationsKit';
import { Milestones, type Milestone } from './Milestones';
import {
    Activity,
    AlertTriangle,
    ChartNoAxesCombined,
    CheckCheck,
    ClipboardList,
    Diamond,
    Flag,
    Gavel,
} from 'lucide-react';
import { segments } from '../gates/model';
import { type Selected, cash } from './model';
import { IndexBand } from './IndexBand';

function ActivityPerson({
    actor,
    members,
}: {
    actor?: string;
    members: Selected['members'];
}) {
    const member = members.find(
        (m) => m.name === actor || 'Member ' + m.id === actor,
    );
    return member ? (
        <PersonChip id={member.id} name={member.name} />
    ) : (
        <span>
            {actor?.startsWith('Legacy')
                ? 'Previous project records'
                : !actor || actor.startsWith('Member ')
                  ? 'Project team'
                  : actor}
        </span>
    );
}
export default function Overview(p: Selected) {
    const formatter = useFormat();
    const { t } = useT();
    const { project, metrics: m, registers, gates } = p;
    const link = p.base + '?project=' + project.id + '&tab=';
    const rows = registers.records.filter((r) => r.kind !== 'Process');
    const score = (r: (typeof rows)[number]) =>
        r.kind === 'Issue'
            ? 0
            : Number(r.data.impact) * Number(r.data.probability) || 0;
    const active = rows
        .filter(
            (r) =>
                ['Risk', 'Issue', 'Decision'].includes(r.kind) &&
                ![
                    'Closed',
                    'Done',
                    'Verified',
                    'Approved',
                    'Declined',
                ].includes(r.status),
        )
        .sort((a, b) => score(b) - score(a));
    const awaiting = [
        ...gates.phases.flatMap((ph) => {
            const g = ph.history[0];
            if (!g || g.decision) return [];
            return [
                {
                    title: ph.name,
                    who:
                        g.approval && g.response !== 'Approved'
                            ? g.response || 'Awaiting client'
                            : 'Gate decision',
                    href: link + 'gates&phase=' + ph.id,
                },
            ];
        }),
        ...rows
            .filter(
                (r) =>
                    r.status === 'Awaiting client' ||
                    (r.kind === 'Decision' && active.includes(r)),
            )
            .map((r) => ({
                title: r.title,
                who: r.status,
                href: link + 'registers&kind=' + r.kind + '&record=' + r.id,
            })),
    ];
    const tasks = p.tasks.filter((t) => t.projectId === project.id);
    const done = tasks.filter((t) => t.status === 'Done');
    const blocked = tasks.filter((t) => t.blocked && t.status !== 'Done');
    const milestones = (p.control as { milestones: Milestone[] }).milestones;
    const phases = segments(gates.phases);
    const last = m.series.at(-1);
    const [report, open] = useState(false);
    const activity = [
        ...rows.map((r) => ({
            title: r.title,
            at: r.history[0]?.at,
            by: r.history[0]?.actor,
            action:
                r.kind === 'Risk' && r.history.length === 1
                    ? 'raised a risk'
                    : 'updated ' +
                      (r.kind === 'Issue' ? 'an ' : 'a ') +
                      r.kind.toLowerCase(),
            href: link + 'registers&kind=' + r.kind + '&record=' + r.id,
        })),
        ...gates.phases.flatMap((ph) =>
            ph.history.map((g) => ({
                title: ph.name,
                at: g.responded_at ?? g.created_at,
                by:
                    g.client_name ??
                    p.members.find((a) => a.id === String(g.author_id))?.name,
                action:
                    g.response === 'Approved'
                        ? 'agreed to the phase'
                        : g.response
                          ? 'requested changes to'
                          : 'prepared the phase',
                href: link + 'gates&phase=' + ph.id,
            })),
        ),
        ...project.versions.map((v) => ({
            title: v.title,
            action: v.shared ? 'shared a file' : 'added a file',
            at: v.created,
            by: 'Project team',
            href: link + 'files',
        })),
    ]
        .filter((a) => Boolean(a.at))
        .sort((a, b) => Date.parse(b.at) - Date.parse(a.at))
        .slice(0, 4);
    return (
        <>
            {p.canManage && project.stage !== 'Complete' && (
                <SectionAction>
                    <Button variant="primary" onClick={() => open(true)}>
                        Weekly report
                    </Button>
                </SectionAction>
            )}
            <PhaseStrip
                compact
                phases={phases}
                today={p.today}
                onSelect={(id) => router.visit(link + 'gates&phase=' + id)}
            />
            <div className="dx-overview-head" data-workspace="delivery">
                <div className="dx-kpis dx-overview-kpis">
                    {(
                        [
                            [
                                t('Tasks done'),
                                CheckCheck,
                                done.length,
                                tasks.length,
                                link + 'work',
                            ],
                            [
                                t('Blocked'),
                                Flag,
                                blocked.length,
                                tasks.length,
                                link + 'work&layout=board',
                            ],
                            [
                                t('Milestones'),
                                Diamond,
                                milestones.filter((x) => x.done).length,
                                milestones.length,
                                '#milestones',
                            ],
                            [
                                t('Points earned'),
                                ClipboardList,
                                last?.done ?? 0,
                                last?.points ?? 0,
                                link + 'budget',
                            ],
                        ] as const
                    )
                        .filter(
                            ([, , , , href]) =>
                                last || href !== link + 'budget',
                        )
                        .map(([label, icon, value, total, href]) => (
                            <KpiTile
                                key={label}
                                {...{
                                    label,
                                    icon,
                                    value,
                                    total,
                                    href: href.startsWith('#')
                                        ? link + 'overview' + href
                                        : href,
                                }}
                                percent={Math.round(
                                    (value * 100) / Math.max(1, total),
                                )}
                                noun={label.toLowerCase()}
                                ringSize={36}
                            />
                        ))}
                </div>
                <SharedPanel className="dx-card dx-decisions">
                    <h2 className="dx-overview-title">
                        <span className="v-icon-tile is-sm tone-warning">
                            <Gavel size={18} aria-hidden="true" />
                        </span>
                        {t('Decisions waiting')}
                        <span className="dx-counter">
                            {formatter.number(awaiting.length)}
                        </span>
                    </h2>
                    {awaiting.map((a) => (
                        <Link key={a.href} href={a.href} className="dx-row">
                            <span className="dx-end">{a.title}</span>
                            <StatusChip value={a.who} />
                        </Link>
                    ))}
                    {!awaiting.length && <p>{t('No pending decisions.')}</p>}
                </SharedPanel>
            </div>
            <div
                className="dx-overview dx-premium-overview"
                data-workspace="delivery"
            >
                <SharedPanel className="dx-card dx-risks">
                    <h2 className="dx-overview-title">
                        <span className="v-icon-tile is-sm tone-warning">
                            <AlertTriangle size={18} aria-hidden="true" />
                        </span>
                        {t('Risks, issues & decisions')}
                        <span className="dx-counter">
                            {formatter.number(active.length)}
                        </span>
                    </h2>
                    {!active.length && <p>{t('No open items.')}</p>}
                    {active.slice(0, 6).map((r) => (
                        <Link
                            key={r.id}
                            className="dx-row"
                            href={
                                link +
                                'registers&kind=' +
                                r.kind +
                                '&record=' +
                                r.id
                            }
                        >
                            <StatusChip value={r.kind} />
                            <span className="dx-end">{r.title}</span>
                            <small>
                                {r.kind === 'Risk'
                                    ? score(r) + ' / 25'
                                    : r.status}
                            </small>
                        </Link>
                    ))}
                </SharedPanel>
                <SharedPanel className="dx-card dx-overview-burn">
                    <div className="dx-row">
                        <h2 className="dx-end dx-overview-title">
                            <span className="v-icon-tile is-sm">
                                <ChartNoAxesCombined
                                    size={18}
                                    aria-hidden="true"
                                />
                            </span>
                            {t('Burn-up · points')}
                        </h2>
                        <IndexBand value={m.spi} label="SPI" />
                        <IndexBand value={m.cpi} label="CPI" />
                    </div>
                    {last ? (
                        <Chart
                            fitLabels
                            labelPeak={false}
                            label={t('Completed and total points')}
                            kind="area"
                            unit="pts"
                            height={165}
                            categories={m.series.map((s) =>
                                formatter.date(s.iso),
                            )}
                            ticks={m.series.map((s) => formatter.date(s.iso))}
                            series={[
                                {
                                    name: t('Scope'),
                                    tone: 2,
                                    values: m.series.map((s) => s.points),
                                },
                                {
                                    name: t('Complete'),
                                    tone: 1,
                                    values: m.series.map((s) => s.done),
                                },
                            ]}
                        />
                    ) : (
                        <p>{t('No delivery history yet.')}</p>
                    )}
                    <Link href={link + 'budget'} className="dx-row">
                        <span className="dx-end">{t('Actual cost')}</span>
                        <strong>{cash(formatter, m.ac, m.currency)}</strong>
                        <small>
                            {t('Budget: :amount', {
                                amount: cash(formatter, m.budget, m.currency),
                            })}
                        </small>
                    </Link>
                </SharedPanel>
                <Milestones p={p} rows={milestones} />
                <SharedPanel className="dx-card dx-overview-activity">
                    <h2 className="dx-overview-title">
                        <span className="v-icon-tile is-sm">
                            <Activity size={18} aria-hidden="true" />
                        </span>
                        {t('Recent activity')}
                    </h2>
                    {activity.map((a) => (
                        <Link
                            key={a.href + a.at + a.title}
                            href={a.href}
                            className="dx-event"
                        >
                            <span>
                                <ActivityPerson
                                    actor={a.by}
                                    members={p.members}
                                />{' '}
                                {a.action}
                            </span>
                            <b>{a.title}</b>
                            <small>{formatter.date(a.at)}</small>
                        </Link>
                    ))}
                    {!activity.length && <p>{t('No updates yet.')}</p>}
                </SharedPanel>
                {project.description && (
                    <SharedPanel className="dx-card dx-overview-scope">
                        <h2>{t('Scope')}</h2>
                        <p>{project.description}</p>
                    </SharedPanel>
                )}
            </div>
            {report && (
                <Editor
                    title="Weekly status report"
                    button="Save report"
                    close={() => open(false)}
                    save={async (f) => {
                        const result = await p.send(
                            '/projects/' + project.id + '/records',
                            {
                                kind: 'Report',
                                title: f.get('title'),
                                summary: f.get('summary'),
                                status: 'Done',
                                shared: f.has('shared'),
                            },
                        );
                        if (typeof result === 'string') throw Error(result);
                        if (result) toast.success('Report saved');
                        return result;
                    }}
                >
                    <div className="v11-fields">
                        <label className="v11-field">
                            Title
                            <input
                                name="title"
                                required
                                defaultValue={
                                    'Week of ' + formatter.date(p.today)
                                }
                            />
                        </label>
                        <label className="v11-field">
                            Progress and next steps
                            <textarea
                                name="summary"
                                rows={8}
                                required
                                defaultValue={[
                                    project.name,
                                    done.length +
                                        ' of ' +
                                        tasks.length +
                                        ' tasks complete',
                                    ...active
                                        .filter((r) => r.shared)
                                        .map((r) => r.kind + ' · ' + r.title),
                                ].join('\n')}
                            />
                        </label>
                        <label className="dx-row">
                            <input type="checkbox" name="shared" /> Share with
                            client
                        </label>
                    </div>
                </Editor>
            )}
        </>
    );
}
