import { usePage } from '@inertiajs/react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    Building2,
    CalendarDays,
    MapPin,
    Network,
    UserRound,
    UsersRound,
} from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { DataTable } from '@/components/design-system/DataTable';
import { field } from '@/lib/form';
import { Hiring } from './Hiring';
import { Onboarding, OnboardingSummary } from './Onboarding';
import { OrgChart } from './OrgChart';
import {
    ancestry,
    money,
    today,
    type Absence,
    type Ctx,
    type Employee,
} from './people-model';
import { actionIcons } from '@/components/design-system/actionIcons';

export function PeopleDesk({ c, view }: { c: Ctx; view: string }) {
    const person =
        view === 'people'
            ? c.staff.find((m) => String(m.id) === c.open)
            : undefined;
    const select = (id: number | string) => c.go('people', id);

    return (
        <div className="suite people-desk">
            {(view === 'hiring' && c.hr) || view === 'roles' ? (
                <Hiring key={view} c={c} board={view === 'roles'} />
            ) : view === 'organisation' ? (
                <OrgChart
                    c={c}
                    select={select}
                    initial={Number(c.open) || null}
                />
            ) : view === 'onboarding' ? (
                <Onboarding c={c} employee={Number(c.open) || null} />
            ) : view === 'leave' ? (
                <Leave c={c} />
            ) : person ? (
                <EmployeeCard
                    key={person.id}
                    c={c}
                    e={person}
                    select={select}
                />
            ) : (
                <Directory c={c} select={select} />
            )}
        </div>
    );
}

type Browse = { c: Ctx; select: (id: number | string) => void };

function Directory({ c, select }: Browse) {
    const { t } = useT();
    const { staff } = c;
    const [selectedId, setSelectedId] = useState<number>();
    const selected =
        staff.find((person) => person.id === selectedId) ?? staff[0];
    const detail = useRef<HTMLElement>(null);
    const main = useRef<HTMLDivElement>(null);
    const back = useRef<HTMLButtonElement>(null);
    const detailId = useId();
    const nameId = useId();
    const manager =
        selected && staff.find((person) => person.id === selected.manager);

    function showSummary(person: Employee, trigger: HTMLButtonElement) {
        setSelectedId(person.id);
        back.current = trigger;
        // At compact widths the summary follows the table, not beside it.
        requestAnimationFrame(() => {
            if (
                detail.current &&
                main.current &&
                detail.current.getBoundingClientRect().top >
                    main.current.getBoundingClientRect().top + 12
            ) {
                detail.current.focus();
            }
        });
    }

    return (
        <div className="people-directory" data-workspace="people">
            <div className="people-directory-workspace">
                <div
                    className="suite-stats people-directory-stats"
                    role="group"
                    aria-label={t('People directory')}
                >
                    {(
                        [
                            [t('People'), staff.length, UsersRound],
                            [
                                t('Departments'),
                                new Set(
                                    staff.map((o) => o.unit).filter(Boolean),
                                ).size,
                                Building2,
                            ],
                            [
                                t('Locations'),
                                new Set(
                                    staff
                                        .map((o) => o.location)
                                        .filter(Boolean),
                                ).size,
                                MapPin,
                            ],
                            [
                                t('Leave requests'),
                                c.leave.filter((l) => l.status === 'Requested')
                                    .length,
                                CalendarDays,
                            ],
                        ] as const
                    ).map(([name, n, Icon]) => (
                        <div key={name}>
                            <span
                                className={
                                    'v-icon-tile is-sm' +
                                    (Icon === CalendarDays && n > 0
                                        ? ' tone-warning'
                                        : '')
                                }
                            >
                                <Icon size={17} aria-hidden="true" />
                            </span>
                            <strong>{n}</strong>
                            <small>{name}</small>
                        </div>
                    ))}
                </div>
                <div
                    ref={main}
                    className="people-directory-table"
                    tabIndex={-1}
                >
                    <DataTable
                        title={t('Team members and employees')}
                        heading={<h2>{t('Team members and employees')}</h2>}
                        help={t(
                            'Open a name to see the team and reporting line. An accepted offer creates an employee profile and a named onboarding owner. Workspace access is managed separately.',
                        )}
                        tools={
                            c.currentEmployeeId !== null && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        select(c.currentEmployeeId ?? '')
                                    }
                                >
                                    {t('My profile')}
                                </button>
                            )
                        }
                        rows={staff}
                        columns={[
                            {
                                key: 'name',
                                label: t('Name'),
                                value: (e) => e.name,
                                render: (e) => (
                                    <button
                                        type="button"
                                        className="hr-link people-directory-name"
                                        aria-controls={detailId}
                                        aria-pressed={selected?.id === e.id}
                                        onClick={(event) =>
                                            showSummary(e, event.currentTarget)
                                        }
                                    >
                                        <span aria-hidden="true">
                                            <PersonAvatar
                                                id={e.member_id ?? undefined}
                                                name={e.name}
                                                size={28}
                                            />
                                        </span>
                                        <span>{e.name}</span>
                                    </button>
                                ),
                            },
                            {
                                key: 'role',
                                label: t('Position'),
                                value: (e) => e.role,
                            },
                            {
                                key: 'unit',
                                label: t('Department'),
                                value: (e) => e.unit,
                                filter: true,
                            },
                            {
                                key: 'team',
                                hidden: true,
                                label: t('Team'),
                                value: (e) => e.team,
                                filter: true,
                            },
                            {
                                key: 'manager',
                                hidden: true,
                                label: t('Manager'),
                                value: (e) =>
                                    e.manager ? c.person(e.manager) : '—',
                                filter: true,
                            },
                            {
                                key: 'location',
                                label: t('Location'),
                                value: (e) => e.location,
                                filter: true,
                            },
                        ]}
                        actions={(e) => [
                            {
                                icon: actionIcons.profile,
                                label: t('Open profile'),
                                run: () => select(e.id),
                            },
                            ...(c.hr ||
                            e.id === c.currentEmployeeId ||
                            (c.currentEmployeeId !== null &&
                                e.manager === c.currentEmployeeId)
                                ? [
                                      {
                                          icon: actionIcons.review,
                                          label: t('Performance reviews'),
                                          run: () => c.go('reviews', e.id),
                                      },
                                  ]
                                : []),
                            ...(c.hr ||
                            c.onboarding.some((plan) => plan.employee === e.id)
                                ? [
                                      {
                                          icon: actionIcons.review,
                                          label: t('Onboarding'),
                                          run: () => c.go('onboarding', e.id),
                                      },
                                  ]
                                : []),
                            ...(c.hr
                                ? [
                                      {
                                          icon: actionIcons.proposal,
                                          label: t('Employment terms'),
                                          run: () => select(e.id),
                                      },
                                  ]
                                : []),
                        ]}
                    />
                </div>
                {selected && (
                    <Panel
                        className="people-directory-detail"
                        id={detailId}
                        ref={detail}
                        tabIndex={-1}
                        aria-labelledby={nameId}
                    >
                        <header className="people-directory-identity">
                            <span aria-hidden="true">
                                <PersonAvatar
                                    id={selected.member_id ?? undefined}
                                    name={selected.name}
                                    size={54}
                                />
                            </span>
                            <div>
                                <h2 id={nameId}>{selected.name}</h2>
                                {selected.role && <p>{selected.role}</p>}
                            </div>
                        </header>
                        <Button
                            variant="primary"
                            onClick={() => select(selected.id)}
                        >
                            <UserRound size={16} aria-hidden="true" />{' '}
                            {t('Open profile')}
                        </Button>
                        <dl className="people-directory-facts">
                            <div>
                                <dt>
                                    <Building2 size={15} aria-hidden="true" />
                                    {t('Department')}
                                </dt>
                                <dd>{selected.unit || '—'}</dd>
                            </div>
                            <div>
                                <dt>
                                    <UsersRound size={15} aria-hidden="true" />
                                    {t('Team')}
                                </dt>
                                <dd>{selected.team || '—'}</dd>
                            </div>
                            <div>
                                <dt>
                                    <MapPin size={15} aria-hidden="true" />
                                    {t('Location')}
                                </dt>
                                <dd>{selected.location || '—'}</dd>
                            </div>
                            <div>
                                <dt>
                                    <Network size={15} aria-hidden="true" />
                                    {t('Manager')}
                                </dt>
                                <dd>{manager?.name || '—'}</dd>
                            </div>
                        </dl>
                        <Button
                            className="people-directory-return"
                            variant="ghost"
                            onClick={() =>
                                (back.current?.isConnected
                                    ? back.current
                                    : main.current
                                )?.focus()
                            }
                        >
                            {t('Back to directory')}
                        </Button>
                    </Panel>
                )}
            </div>
        </div>
    );
}

function EmployeeCard({ c, e, select }: Browse & { e: Employee }) {
    const formatter = useFormat();
    const { hr, staff } = c;
    const [edit, setEdit] = useState(false);
    const [error, setError] = useState('');
    const mine = e.id === c.currentEmployeeId;
    const seat = e.member_id !== null ? c.member(e.member_id) : null;
    const source = c.contracts.find((x) => x.employee === e.id);
    return (
        <>
            <section className="suite-card">
                <div className="suite-head">
                    <div>
                        <h2>{e.name}</h2>
                        <p>
                            {e.role} · {e.unit} · {e.location}
                        </p>
                    </div>
                    <div className="suite-row hr-actions">
                        <button
                            className="suite-btn"
                            onClick={() => c.go('people')}
                        >
                            Back to directory
                        </button>
                        <button
                            className="suite-btn"
                            onClick={() => c.go('organisation', e.id)}
                        >
                            <Network size={16} /> Reporting line
                        </button>
                        {(hr || mine || e.manager === c.currentEmployeeId) && (
                            <button
                                className="suite-btn"
                                onClick={() => c.go('reviews', e.id)}
                            >
                                Performance reviews
                            </button>
                        )}
                        {hr && (
                            <button
                                className="suite-btn"
                                onClick={() => setEdit(!edit)}
                            >
                                {edit ? 'Cancel' : 'Edit assignment'}
                            </button>
                        )}
                    </div>
                </div>
                {edit && hr ? (
                    <form
                        className="suite-form"
                        onSubmit={(event) => {
                            event.preventDefault();
                            const f = new FormData(event.currentTarget);
                            const manager = field(f, 'manager');
                            if (
                                manager &&
                                ancestry(staff, Number(manager)).has(e.id)
                            )
                                return setError(
                                    'A manager cannot report to someone in their own reporting line.',
                                );
                            c.post(
                                '/employees/' + e.id + '/assignment',
                                {
                                    position_id: f.get('position'),
                                    location_id: f.get('location'),
                                    manager_id: manager || null,
                                },
                                (ok, message) =>
                                    ok ? setEdit(false) : setError(message),
                            );
                        }}
                    >
                        <label>
                            Position
                            <select
                                name="position"
                                required
                                defaultValue={e.position_id ?? ''}
                            >
                                <option value="">Choose a position</option>
                                {c.positions.map((x) => (
                                    <option key={x.id} value={x.id}>
                                        {x.title} · {x.unit}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Location
                            <select
                                name="location"
                                required
                                defaultValue={e.location_id}
                            >
                                {c.locations.map((x) => (
                                    <option key={x.id} value={x.id}>
                                        {x.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Reports to
                            <select
                                name="manager"
                                defaultValue={e.manager ?? ''}
                            >
                                <option value="">No manager</option>
                                {staff
                                    .filter(
                                        (x) => !ancestry(staff, x.id).has(e.id),
                                    )
                                    .map((x) => (
                                        <option key={x.id} value={x.id}>
                                            {x.name}
                                        </option>
                                    ))}
                            </select>
                        </label>
                        <p className="suite-muted wide">
                            Changing a position does not grant workspace access
                            or permissions.
                        </p>
                        {error && <p role="alert">{error}</p>}
                        <div className="wide">
                            <button className="suite-btn primary">
                                Save assignment
                            </button>
                        </div>
                    </form>
                ) : (
                    <div className="suite-row">
                        <span>
                            {e.team} · {e.branch}
                        </span>
                        {e.manager && (
                            <button
                                className="hr-link"
                                onClick={() => select(e.manager ?? '')}
                            >
                                Reports to {c.person(e.manager)}
                            </button>
                        )}
                        {staff
                            .filter((x) => x.manager === e.id)
                            .map((x) => (
                                <button
                                    key={x.id}
                                    className="suite-btn"
                                    onClick={() => select(x.id)}
                                >
                                    {x.name}
                                </button>
                            ))}
                    </div>
                )}
            </section>
            <OnboardingSummary c={c} employee={e.id} />
            {(hr || mine) && (
                <section className="suite-card">
                    <div className="suite-head">
                        <h3>Employment contract</h3>
                    </div>
                    {source ? (
                        <>
                            <p>
                                {source.category} · {source.starts} to{' '}
                                {source.expires || 'open-ended'} ·{' '}
                                {source.status}
                            </p>
                            <dl className="hr-breakdown">
                                <div>
                                    <dt>Monthly base</dt>
                                    <dd>
                                        {money(
                                            formatter,
                                            source.base,
                                            source.currency,
                                        )}
                                    </dd>
                                </div>
                                <div>
                                    <dt>Pay frequency</dt>
                                    <dd>{source.frequency}</dd>
                                </div>
                                <div>
                                    <dt>Staff number</dt>
                                    <dd>{e.staff_no}</dd>
                                </div>
                                <div>
                                    <dt>Hired on</dt>
                                    <dd>{e.hired_on}</dd>
                                </div>
                            </dl>
                            {source.status === 'Signed' && (
                                <div className="suite-row">
                                    <button
                                        className="suite-btn primary"
                                        onClick={() => c.go('payroll', e.id)}
                                    >
                                        {hr ? 'Prepare payroll' : 'My payslips'}
                                    </button>
                                </div>
                            )}
                        </>
                    ) : hr ? (
                        <p>Enter employment terms before preparing payroll.</p>
                    ) : (
                        <p className="suite-muted">
                            Your contract will appear here once signed.
                        </p>
                    )}
                </section>
            )}
            {hr && (
                <section className="suite-card">
                    <div className="suite-head">
                        <h3>Team sign-in</h3>
                        <span className="suite-pill">
                            {seat ? 'Enabled · ' + seat : 'No account'}
                        </span>
                    </div>
                    {seat ? (
                        <p className="suite-muted">
                            This profile shares one employee record with tasks,
                            reviews, leave and approved payslips.
                        </p>
                    ) : (
                        <>
                            <p>
                                Invite this employee from Settings to give them
                                a workspace sign-in. Assign additional
                                permissions there if needed.
                            </p>
                            <button
                                className="suite-btn"
                                onClick={() => c.go('settings')}
                            >
                                Open team access
                            </button>
                        </>
                    )}
                </section>
            )}
        </>
    );
}

function Leave({ c }: { c: Ctx }) {
    const { hr, staff, person } = c;
    const { t } = useT();
    const leaveStatus = (status: string) =>
        status === 'Requested'
            ? t('Leave request: Pending')
            : status === 'Approved'
              ? t('Leave request: Approved')
              : status === 'Declined'
                ? t('Leave request: Declined')
                : status;
    const { permissions } = usePage().props.workspace;
    const [employee, setEmployee] = useState<number>(
        c.currentEmployeeId ?? (hr ? staff[0]?.id : undefined) ?? 0,
    );
    const [selected, setSelected] = useState<number | null>(null);
    const [year, setYear] = useState(today().slice(0, 4));
    const [error, setError] = useState('');
    const [showAll, setShowAll] = useState(hr);
    const all = c.leave.filter(
        (l) => l.employee === employee && l.from.startsWith(year + '-'),
    );
    const days = (status: string) =>
        all.filter((l) => l.status === status).reduce((n, l) => n + l.days, 0);
    const allowance =
        c.balances.find(
            (b) => b.employee === employee && String(b.year) === year,
        )?.days ?? 0;
    const approved = days('Approved');
    const remaining = allowance - approved;
    const current = c.leave.find((l) => l.id === selected);
    const rows = showAll && hr ? c.leave : all;
    const canRequest =
        permissions.includes('people.manage') ||
        (c.currentEmployeeId === employee &&
            permissions.includes('approvals.request'));
    const open = (l: Absence) => {
        setSelected(l.id);
        setEmployee(l.employee);
        setYear(l.from.slice(0, 4));
        setError('');
    };
    if (!employee)
        return (
            <Panel title={t('Annual leave')}>
                <p>
                    {hr
                        ? t('Add an employee profile first.')
                        : t(
                              'Ask the People team to link your employee record.',
                          )}
                </p>
            </Panel>
        );

    return (
        <>
            <div className="suite-head">
                <h2>{t('Annual leave')}</h2>
                <div className="suite-row hr-leave-scope">
                    {hr && (
                        <label>
                            {t('Employee')}
                            <select
                                value={employee}
                                onChange={(e) => {
                                    setEmployee(Number(e.target.value));
                                    setSelected(null);
                                    setShowAll(false);
                                }}
                            >
                                {staff.map((x) => (
                                    <option key={x.id} value={x.id}>
                                        {x.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    <label>
                        {t('Leave year')}
                        <input
                            type="number"
                            min={2000}
                            max={2200}
                            value={year}
                            onChange={(e) => setYear(e.target.value)}
                        />
                    </label>
                </div>
            </div>
            <div className="suite-stats">
                {(
                    [
                        [t('Annual entitlement'), allowance],
                        [t('Approved leave days'), approved],
                        [t('Pending'), days('Requested')],
                        [t('Balance'), remaining],
                    ] as const
                ).map(([name, n]) => (
                    <div key={name}>
                        <small>{name}</small>
                        <strong>{n}</strong>
                    </div>
                ))}
            </div>
            {error && <p role="alert">{error}</p>}
            {current ? (
                <section className="suite-card">
                    <div className="suite-head">
                        <h3>
                            {person(current.employee)} ·{' '}
                            {leaveStatus(current.status)}
                        </h3>
                        <button
                            className="suite-btn"
                            onClick={() => setSelected(null)}
                        >
                            {t('Close details')}
                        </button>
                    </div>
                    <p>
                        {current.from} – {current.to} ·{' '}
                        {t(':count days', { count: current.days })}
                    </p>
                    <p>{current.reason}</p>
                    {current.status === 'Requested' && hr && (
                        <form
                            className="suite-form"
                            onSubmit={(e) => {
                                e.preventDefault();
                                const f = new FormData(e.currentTarget);
                                c.post(
                                    '/leave/' + current.id + '/decision',
                                    {
                                        status: f.get('status'),
                                        note: f.get('note'),
                                    },
                                    (ok, message) =>
                                        setError(ok ? '' : message),
                                );
                            }}
                        >
                            <label>
                                {t('Decision')}
                                <select required name="status" defaultValue="">
                                    <option value="">{t('Choose')}</option>
                                    <option value="Approved">
                                        {leaveStatus('Approved')}
                                    </option>
                                    <option value="Declined">
                                        {leaveStatus('Declined')}
                                    </option>
                                </select>
                            </label>
                            <label>
                                {t('Message to employee')}
                                <input name="note" required />
                            </label>
                            <div className="wide">
                                <button className="suite-btn primary">
                                    {t('Save leave decision')}
                                </button>
                            </div>
                        </form>
                    )}
                </section>
            ) : canRequest && c.leaveTypes.length > 0 ? (
                <section className="suite-card">
                    <h3>
                        {t('Request leave')} · {person(employee)}
                    </h3>
                    <form
                        key={employee + year}
                        className="suite-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const form = e.currentTarget;
                            const f = new FormData(form);
                            const from = field(f, 'from'),
                                to = field(f, 'to'),
                                count = Number(f.get('days'));
                            if (
                                !from.startsWith(year + '-') ||
                                !to.startsWith(year + '-') ||
                                from > to ||
                                count >
                                    1 +
                                        (Date.parse(to) - Date.parse(from)) /
                                            86400000
                            )
                                return setError(
                                    'Check the leave year and the number of days between these dates.',
                                );
                            if (
                                all.some(
                                    (l) =>
                                        l.status !== 'Declined' &&
                                        l.from <= to &&
                                        l.to >= from,
                                )
                            )
                                return setError(
                                    'There is already a leave request for these dates.',
                                );
                            const annual =
                                c.leaveTypes.find((t) =>
                                    /annual/i.test(t.name),
                                ) ?? c.leaveTypes[0];
                            c.post(
                                '/leave',
                                {
                                    employee_id: employee,
                                    leave_type_id: annual?.id,
                                    starts: from,
                                    ends: to,
                                    days: count,
                                    reason: f.get('reason'),
                                },
                                (ok, message) => {
                                    setError(ok ? '' : message);
                                    if (ok) form.reset();
                                },
                            );
                        }}
                    >
                        <label>
                            {t('From')}
                            <input
                                name="from"
                                type="date"
                                min={year + '-01-01'}
                                max={year + '-12-31'}
                                required
                            />
                        </label>
                        <label>
                            {t('Through')}
                            <input
                                name="to"
                                type="date"
                                required
                                min={year + '-01-01'}
                                max={year + '-12-31'}
                            />
                        </label>
                        <label>
                            {t('Working days')}
                            <input
                                type="number"
                                name="days"
                                required
                                min={1}
                                max={366}
                            />
                        </label>
                        <label>
                            {t('Handover plan')}
                            <input required name="reason" />
                        </label>
                        <div className="wide">
                            <button className="suite-btn primary">
                                {t('Request leave')}
                            </button>
                        </div>
                    </form>
                </section>
            ) : (
                <Panel title={t('Leave requests')}>
                    <p>
                        {canRequest
                            ? t('Ask the People team to set up leave types.')
                            : t(
                                  'You can view your leave. Ask the People team to submit a request.',
                              )}
                    </p>
                </Panel>
            )}
            {hr && (
                <div className="suite-tabs">
                    <button
                        aria-pressed={showAll}
                        onClick={() => setShowAll(true)}
                    >
                        {t('All requests')}
                    </button>
                    <button
                        aria-pressed={!showAll}
                        onClick={() => setShowAll(false)}
                    >
                        {t('Selected employee and year')}
                    </button>
                </div>
            )}
            <DataTable
                title={t('Leave register')}
                rows={rows}
                columns={[
                    {
                        key: 'employee',
                        label: t('Employee'),
                        value: (l) => person(l.employee),
                        render: (l) => (
                            <button className="hr-link" onClick={() => open(l)}>
                                {person(l.employee)}
                            </button>
                        ),
                    },
                    { key: 'from', label: t('From'), value: (l) => l.from },
                    { key: 'to', label: t('Through'), value: (l) => l.to },
                    { key: 'days', label: t('Days'), value: (l) => l.days },
                    {
                        key: 'status',
                        label: t('Status'),
                        value: (l) => l.status,
                        filter: true,
                        facetLabel: leaveStatus,
                        render: (l) => leaveStatus(l.status),
                    },
                ]}
                actions={(l) => [
                    {
                        icon: actionIcons.open,
                        label: t('View request'),
                        run: () => open(l),
                    },
                ]}
            />
        </>
    );
}
