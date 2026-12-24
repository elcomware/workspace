import { router } from '@inertiajs/react';
import { ArrowUpRight, ClipboardList, Plus, Target } from 'lucide-react';
import { useState } from 'react';
import type {
    AccessMember,
    AccessPageProps,
    AccessUnit,
    UnitActionRow,
    UnitObjective,
} from '../types';
import { DataTable } from '@/components/design-system/DataTable';
import { actionIcons } from '@/components/design-system/actionIcons';

// Port of the prototype's office Business units screen (src/office/Units.tsx):
// one desk per business unit and plan year, with the action register,
// planning form, review decisions and the annual objectives it serves.

const today = () => new Date().toISOString().slice(0, 10);
const number = (n: number) =>
    new Intl.NumberFormat('en', { maximumFractionDigits: 1 }).format(n);

const tools: [RegExp, [string, string][]][] = [
    [
        /executive|direction/i,
        [
            ['strategy', 'Strategic plan'],
            ['reporting', 'Management reporting'],
            ['access', 'Access and delegation'],
        ],
    ],
    [
        /people|culture/i,
        [
            ['people', 'Recruitment & staff'],
            ['payroll', 'Payroll register'],
            ['performance', 'Review cycles'],
        ],
    ],
    [
        /operations|delivery|product/i,
        [
            ['delivery?view=control', 'Project controls'],
            ['delivery?view=board', 'Sprint planning'],
            ['support', 'Service requests'],
        ],
    ],
    [
        /finance/i,
        [
            ['finance', 'Invoices & receipts'],
            ['payroll', 'Voucher approvals'],
            ['delivery', 'Projects'],
        ],
    ],
    [
        /technology|engineering/i,
        [
            ['delivery?view=control', 'Delivery controls'],
            ['support', 'Support queue'],
            ['integrations', 'Integrations'],
        ],
    ],
    [
        /communications/i,
        [
            ['documents', 'Brand & templates'],
            ['publishing', 'Publishing'],
            ['publishing?view=menus', 'Site navigation'],
        ],
    ],
    [
        /marketing/i,
        [
            ['marketing', 'Campaigns'],
            ['publishing', 'Website content'],
            ['publishing?view=pages', 'Page builder'],
        ],
    ],
    [
        /revenue/i,
        [
            ['catalogue', 'Service portfolio'],
            ['finance', 'Receipts'],
            ['reporting', 'Reporting'],
        ],
    ],
    [
        /sales/i,
        [
            ['sales', 'Prospects'],
            ['sales?view=contacts', 'Contacts'],
            ['sales?view=proposals', 'Proposals'],
        ],
    ],
    [
        /strategy/i,
        [
            ['strategy', 'Plan & scorecards'],
            ['performance', 'My objectives'],
        ],
    ],
];

type Draft = {
    id: number | null;
    unit_id: number;
    year: number;
    indicator_id: number | '';
    project_id: number | '';
    kind: string;
    title: string;
    owner_id: number;
    reviewer_id: number | '';
    due_on: string;
    metric: string;
    target: number;
    actual: number;
    budget: number;
    note: string;
    evidence: string;
    trail: UnitActionRow['trail'];
};

type Props = Pick<
    AccessPageProps,
    'organization' | 'units' | 'members' | 'myMembershipId' | 'unitDesk'
>;

export function UnitsDesk({
    organization,
    units,
    members,
    myMembershipId,
    unitDesk,
}: Props) {
    const base = `/work/${organization.slug}`;
    const name = (id: number | null) =>
        members.find((m: AccessMember) => m.id === id)?.name ?? 'Unassigned';
    const money = (n: number) =>
        new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(n) +
        (organization.currency === 'XOF'
            ? ' FCFA'
            : ' ' + organization.currency);
    const query = new URLSearchParams(
        typeof window === 'undefined' ? '' : window.location.search,
    );
    const linked = unitDesk.actions.find(
        (a) => String(a.id) === query.get('open'),
    );
    const [unitId, setUnit] = useState<number>(
        linked?.unit_id ?? unitDesk.myUnitId ?? units[0]?.id ?? 0,
    );
    const years = [
        ...new Set([
            +today().slice(0, 4),
            ...unitDesk.objectives.map((o) => o.year),
            ...unitDesk.actions.map((a) => a.year),
        ]),
    ].sort((a, b) => a - b);
    const [year, chooseYear] = useState(linked?.year ?? +today().slice(0, 4));
    const [edit, setEdit] = useState<Draft | null>(null);
    const [detail, setDetail] = useState(linked?.id ?? 0);
    const [reason, remark] = useState('');
    const [pending, waiting] = useState(false);
    const [warning, setWarning] = useState('');

    const unit: AccessUnit | undefined = units.find((u) => u.id === unitId);
    const canCreate = unitDesk.canCreate.includes(unitId);
    const available = unitDesk.objectives.filter((o) => o.year === year);
    const goals = available.filter((o) => o.unit_id === unitId);
    const list = unitDesk.actions.filter(
        (a) => a.year === year && a.unit_id === unitId,
    );
    const inbox = unitDesk.actions.filter(
        (a) => a.status === 'For review' && a.can_review,
    );
    const current = unitDesk.actions.find((a) => a.id === detail);
    const reviewers = members.filter((m) => unitDesk.officers.includes(m.id));

    if (!unit) {
        return (
            <div className="suite unit-desk">
                <p className="suite-card">No business units yet.</p>
            </div>
        );
    }

    const kind = unit.action_kind || 'Unit action';
    const owner = unit.lead_id ?? myMembershipId;
    const toolLinks = tools.find(([re]) => re.test(unit.name))?.[1] ?? [];

    function create(goal?: UnitObjective) {
        const obj = goal ?? goals[0];

        setEdit({
            id: null,
            unit_id: unitId,
            year,
            indicator_id: obj?.id ?? '',
            project_id: '',
            kind,
            title: obj?.task ?? '',
            owner_id: owner,
            reviewer_id: reviewers.find((m) => m.id !== owner)?.id ?? '',
            due_on: year + '-12-31',
            metric: obj?.measure || 'Completed items',
            target: obj?.target ?? 1,
            actual: 0,
            budget: 0,
            note: '',
            evidence: '',
            trail: [],
        });
        setDetail(0);
        setWarning('');
    }

    function send(
        method: 'post' | 'put',
        url: string,
        data: Record<string, unknown>,
        after: () => void,
    ) {
        waiting(true);
        router[method](url, data as never, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                setWarning('');
                after();
            },
            onError: (errors) =>
                setWarning(Object.values(errors)[0] ?? 'Not saved.'),
            onFinish: () => waiting(false),
        });
    }

    function save(row: Draft) {
        const data = {
            unit_id: row.unit_id,
            year: row.year,
            indicator_id: row.indicator_id,
            project_id: row.project_id === '' ? null : row.project_id,
            title: row.title,
            owner_id: row.owner_id,
            reviewer_id: row.reviewer_id,
            due_on: row.due_on,
            metric: row.metric,
            target: row.target,
            actual: row.actual,
            budget: row.budget,
            note: row.note,
            evidence: row.evidence,
        };

        send(
            row.id === null ? 'post' : 'put',
            row.id === null
                ? `${base}/access/unit-actions`
                : `${base}/access/unit-actions/${row.id}`,
            data,
            () => {
                setEdit(null);
                setDetail(row.id ?? 0);
            },
        );
    }

    function decide(row: UnitActionRow, status: string, note: string) {
        send(
            'post',
            `${base}/access/unit-actions/${row.id}/status`,
            { status, note },
            () => {
                remark('');
                setDetail(row.id);
            },
        );
    }

    function patch(delta: Partial<Draft>) {
        if (edit) {
            setEdit({ ...edit, ...delta });
        }
    }

    const show = (row: UnitActionRow) => {
        setEdit(null);
        setDetail(row.id);
        remark('');
    };
    const draftOf = (r: UnitActionRow): Draft => ({
        id: r.id,
        unit_id: r.unit_id,
        year: r.year,
        indicator_id: r.indicator_id ?? '',
        project_id: r.project_id ?? '',
        kind: r.kind,
        title: r.title,
        owner_id: r.owner_id,
        reviewer_id: r.reviewer_id,
        due_on: r.due_on,
        metric: r.metric,
        target: r.target,
        actual: r.actual,
        budget: r.budget,
        note: r.note,
        evidence: r.evidence,
        trail: r.trail,
    });
    const canEditRow = (r: UnitActionRow) =>
        r.can_edit &&
        !['For review', 'Complete', 'Approved'].includes(r.status);
    const go = (path: string) => router.visit(`${base}/${path}`);

    return (
        <div className="suite unit-desk">
            <div className="suite-head">
                <div className="suite-row">
                    <label>
                        Business unit
                        <select
                            value={unitId}
                            onChange={(e) => {
                                setUnit(+e.target.value);
                                setEdit(null);
                                setDetail(0);
                            }}
                        >
                            {units.map((d) => (
                                <option value={d.id} key={d.id}>
                                    {d.name}
                                    {d.officer_title
                                        ? ' · ' + d.officer_title
                                        : ''}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Plan year
                        <select
                            value={year}
                            onChange={(e) => {
                                chooseYear(+e.target.value);
                                setEdit(null);
                                setDetail(0);
                            }}
                        >
                            {years.map((y) => (
                                <option key={y}>{y}</option>
                            ))}
                        </select>
                    </label>
                </div>
                {canCreate && (
                    <button
                        className="suite-btn primary"
                        onClick={() => create()}
                    >
                        <Plus size={16} />
                        {kind}
                    </button>
                )}
            </div>
            <section className="suite-card">
                <div className="suite-head">
                    <div>
                        <small>
                            {unit.officer_title ?? 'Unit lead'} · {name(owner)}
                        </small>
                        <h2>{unit.name}</h2>
                    </div>
                    <span className="suite-pill">{year}</span>
                </div>
                <p>{unit.charter}</p>
                <div className="suite-row" style={{ marginTop: 15 }}>
                    {toolLinks.map(([path, label]) => (
                        <button
                            className="suite-btn"
                            key={path}
                            onClick={() => go(path)}
                        >
                            {label}
                            <ArrowUpRight size={15} />
                        </button>
                    ))}
                    <button
                        className="suite-btn"
                        onClick={() => go('strategy')}
                    >
                        <Target size={15} /> Scorecard
                    </button>
                </div>
            </section>
            <div className="suite-stats">
                {[
                    ['Unit actions', list.length],
                    [
                        'Complete',
                        list.filter((r) => r.status === 'Complete').length,
                    ],
                    [
                        'Late',
                        list.filter(
                            (r) =>
                                r.status !== 'Complete' && r.due_on < today(),
                        ).length,
                    ],
                    [
                        'Planned spend',
                        money(list.reduce((n, r) => n + r.budget, 0)),
                    ],
                ].map(([k, n]) => (
                    <div key={k}>
                        <small>{k}</small>
                        <strong>{n}</strong>
                    </div>
                ))}
            </div>
            {inbox.length > 0 && (
                <section className="suite-card">
                    <h3>Awaiting your decision</h3>
                    <div className="suite-row">
                        {inbox.map((r) => (
                            <button
                                className="suite-btn"
                                key={r.id}
                                onClick={() => {
                                    setUnit(r.unit_id);
                                    chooseYear(r.year);
                                    show(r);
                                }}
                            >
                                {units.find((u) => u.id === r.unit_id)?.name} ·{' '}
                                {r.title}
                            </button>
                        ))}
                    </div>
                </section>
            )}
            {edit && (
                <form
                    className="suite-card suite-form"
                    onSubmit={(e) => {
                        e.preventDefault();
                        save(edit);
                    }}
                >
                    <h3 className="wide">{edit.kind}</h3>
                    <label className="wide">
                        Action title
                        <input
                            required
                            value={edit.title}
                            onChange={(e) => patch({ title: e.target.value })}
                        />
                    </label>
                    <label>
                        Strategic objective
                        <select
                            required
                            value={edit.indicator_id}
                            onChange={(e) => {
                                const goal = available.find(
                                    (g) => g.id === +e.target.value,
                                );

                                patch({
                                    indicator_id:
                                        e.target.value === ''
                                            ? ''
                                            : +e.target.value,
                                    ...(goal
                                        ? {
                                              metric: goal.measure,
                                              target: goal.target,
                                          }
                                        : {}),
                                });
                            }}
                        >
                            <option value="">Choose an annual objective</option>
                            {available.map((g) => (
                                <option key={g.id} value={g.id}>
                                    {g.unit} · {g.title}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Project link
                        <select
                            value={edit.project_id}
                            onChange={(e) =>
                                patch({
                                    project_id:
                                        e.target.value === ''
                                            ? ''
                                            : +e.target.value,
                                })
                            }
                        >
                            <option value="">Internal work</option>
                            {unitDesk.projects.map((q) => (
                                <option value={q.id} key={q.id}>
                                    {q.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Action owner
                        <select
                            value={edit.owner_id}
                            required
                            onChange={(e) =>
                                patch({
                                    owner_id: +e.target.value,
                                    reviewer_id:
                                        edit.reviewer_id === +e.target.value
                                            ? ''
                                            : edit.reviewer_id,
                                })
                            }
                        >
                            {members.map((m) => (
                                <option key={m.id} value={m.id}>
                                    {m.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Approver
                        <select
                            value={edit.reviewer_id}
                            required
                            onChange={(e) =>
                                patch({
                                    reviewer_id:
                                        e.target.value === ''
                                            ? ''
                                            : +e.target.value,
                                })
                            }
                        >
                            <option value="">
                                Choose a different reviewer
                            </option>
                            {reviewers
                                .filter((m) => m.id !== edit.owner_id)
                                .map((m) => (
                                    <option key={m.id} value={m.id}>
                                        {m.name}
                                    </option>
                                ))}
                        </select>
                    </label>
                    <label>
                        Due date
                        <input
                            required
                            type="date"
                            min={year + '-01-01'}
                            max={year + '-12-31'}
                            value={edit.due_on}
                            onChange={(e) => patch({ due_on: e.target.value })}
                        />
                    </label>
                    <label>
                        Budget (
                        {organization.currency === 'XOF'
                            ? 'FCFA'
                            : organization.currency}
                        )
                        <input
                            type="number"
                            min="0"
                            value={edit.budget}
                            onChange={(e) => patch({ budget: +e.target.value })}
                        />
                    </label>
                    <label className="wide">
                        Measure
                        <input
                            required
                            value={edit.metric}
                            onChange={(e) => patch({ metric: e.target.value })}
                        />
                    </label>
                    <label>
                        Target
                        <input
                            type="number"
                            min="0"
                            step="any"
                            value={edit.target}
                            onChange={(e) => patch({ target: +e.target.value })}
                        />
                    </label>
                    <label>
                        Actual
                        <input
                            type="number"
                            min="0"
                            step="any"
                            value={edit.actual}
                            onChange={(e) => patch({ actual: +e.target.value })}
                        />
                    </label>
                    <label>
                        Work and next step
                        <textarea
                            required
                            value={edit.note}
                            onChange={(e) => patch({ note: e.target.value })}
                        />
                    </label>
                    <label>
                        Evidence or record reference
                        <textarea
                            value={edit.evidence}
                            onChange={(e) =>
                                patch({ evidence: e.target.value })
                            }
                        />
                    </label>
                    <div className="suite-row wide">
                        {warning && (
                            <p className="str-warning" role="alert">
                                {warning}
                            </p>
                        )}
                        <button
                            disabled={pending || !edit.title.trim()}
                            className="suite-btn primary"
                        >
                            Save action
                        </button>
                        <button
                            type="button"
                            className="suite-btn"
                            onClick={() => setEdit(null)}
                        >
                            Cancel
                        </button>
                    </div>
                </form>
            )}
            {current && !edit && (
                <section className="suite-card">
                    <div className="suite-head">
                        <h2>{current.title}</h2>
                        <span className="suite-pill">{current.status}</span>
                        <button
                            className="suite-btn"
                            onClick={() => setDetail(0)}
                        >
                            Close details
                        </button>
                    </div>
                    <p>{current.note}</p>
                    <p className="suite-muted">
                        Owner · {name(current.owner_id)} · Due {current.due_on}{' '}
                        · Reviewer · {name(current.reviewer_id)}
                    </p>
                    <p>
                        {current.metric} · {current.actual} / {current.target} ·{' '}
                        {money(current.budget)}
                    </p>
                    <p>
                        Evidence ·{' '}
                        {current.evidence ||
                            'Add a record before submitting for review.'}
                    </p>
                    {current.review_note && (
                        <p>Review · {current.review_note}</p>
                    )}
                    {warning && (
                        <p className="str-warning" role="alert">
                            {warning}
                        </p>
                    )}
                    {current.can_review && current.status === 'For review' && (
                        <label>
                            Decision rationale
                            <textarea
                                value={reason}
                                onChange={(e) => remark(e.target.value)}
                            />
                        </label>
                    )}
                    <div className="suite-row" style={{ marginBlock: 14 }}>
                        {canEditRow(current) && (
                            <>
                                <button
                                    className="suite-btn"
                                    onClick={() => setEdit(draftOf(current))}
                                >
                                    Update action
                                </button>
                                <button
                                    className="suite-btn primary"
                                    disabled={
                                        pending || !current.evidence.trim()
                                    }
                                    onClick={() =>
                                        decide(
                                            current,
                                            'For review',
                                            current.note,
                                        )
                                    }
                                >
                                    Submit for review
                                </button>
                            </>
                        )}
                        {current.can_review &&
                            current.status === 'For review' &&
                            ['Approved', 'Changes needed'].map((status) => (
                                <button
                                    key={status}
                                    className="suite-btn"
                                    disabled={pending || !reason.trim()}
                                    onClick={() =>
                                        decide(current, status, reason)
                                    }
                                >
                                    {status === 'Approved'
                                        ? 'Approve'
                                        : 'Request changes'}
                                </button>
                            ))}
                        {current.can_edit && current.status === 'Approved' && (
                            <button
                                disabled={pending}
                                className="suite-btn primary"
                                onClick={() =>
                                    decide(current, 'Complete', current.note)
                                }
                            >
                                Mark complete
                            </button>
                        )}
                        <button
                            className="suite-btn"
                            onClick={() => go('strategy')}
                        >
                            View objective
                        </button>
                        {current.project_id && (
                            <button
                                className="suite-btn"
                                onClick={() => go('delivery')}
                            >
                                Open project
                            </button>
                        )}
                    </div>
                    <details>
                        <summary>Decision history</summary>
                        {current.trail.map((t, i) => (
                            <p key={i}>
                                {t.at.slice(0, 10)} · {name(t.by)} · {t.status}{' '}
                                · {t.note}
                            </p>
                        ))}
                    </details>
                </section>
            )}
            {goals.length > 0 && (
                <div className="suite-grid">
                    {goals.map((g) => (
                        <div key={g.id} className="suite-card">
                            <h3>{g.title}</h3>
                            <p>{g.task}</p>
                            <p className="suite-muted">
                                {g.measure} ·{' '}
                                {g.actual === null ? '—' : number(g.actual)} /{' '}
                                {number(g.target)} {g.symbol}
                            </p>
                            <div
                                className="suite-row"
                                style={{ marginTop: 13 }}
                            >
                                <button
                                    className="suite-btn"
                                    onClick={() => go('strategy')}
                                >
                                    Review results
                                </button>
                                {canCreate && (
                                    <button
                                        className="suite-btn"
                                        onClick={() => create(g)}
                                    >
                                        <ClipboardList size={14} />
                                        Plan work
                                    </button>
                                )}
                            </div>
                        </div>
                    ))}
                </div>
            )}
            <DataTable
                key={unitId + '-' + year}
                rows={list}
                title="Action register"
                help="Open a row’s actions to review the owner, due date and supporting evidence. The register follows the selected business unit and plan year."
                empty="No actions in this unit for the selected year."
                columns={[
                    { key: 'title', label: 'Action', value: (r) => r.title },
                    {
                        key: 'owner',
                        label: 'Owner',
                        value: (r) => name(r.owner_id),
                        filter: true,
                    },
                    { key: 'due', label: 'Due', value: (r) => r.due_on },
                    {
                        key: 'status',
                        label: 'Status',
                        value: (r) => r.status,
                        filter: true,
                        render: (r) => (
                            <span className="suite-pill">{r.status}</span>
                        ),
                    },
                    { key: 'metric', label: 'Measure', value: (r) => r.metric },
                    { key: 'actual', label: 'Actual', value: (r) => r.actual },
                ]}
                actions={(r) => [
                    {
                        icon: actionIcons.open,
                        label: 'View & follow up',
                        run: () => show(r),
                    },
                    {
                        icon: actionIcons.open,
                        label: 'Open objective',
                        run: () => go('strategy'),
                    },
                    ...(canEditRow(r)
                        ? [
                              {
                                  icon: actionIcons.edit,
                                  label: 'Edit action',
                                  run: () => {
                                      setDetail(0);
                                      setEdit(draftOf(r));
                                  },
                              },
                          ]
                        : []),
                ]}
            />
        </div>
    );
}
