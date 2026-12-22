import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { useView } from '@/hooks/use-view';
import { Button } from '@/components/v11/Button';
import { Calculator } from 'lucide-react';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { DataTable } from '@/components/v11/DataTable';
import { HelpTip } from '@/components/v11/HelpTip';
import { field, submit } from '@/components/v11/OperationsKit';
import { actionIcons } from '@/components/v11/actionIcons';
import { EstimateDesk } from '../../Components/payroll/EstimateDesk';

type TrailRow = {
    by: string;
    at: string;
    status: string;
    note: string;
};

type PayLine = [string, number, string];

type Voucher = {
    id: string;
    period: string;
    contract: number;
    employeeMember: number | null;
    name: string;
    role: string;
    category: string;
    bonus: number;
    notes: string;
    net: number;
    cost: number;
    status: string;
    createdBy: number | null;
    createdByName: string;
    paidOn: string;
    reference: string;
    comment: string;
    trail: TrailRow[];
    lines: PayLine[];
};

type ContractPreview = {
    gross: number;
    deductions: [string, number][];
    net: number;
    employer: [string, number][];
    cost: number;
};

type ContractRow = {
    id: number;
    name: string;
    role: string;
    member: number | null;
    category: string;
    starts: string;
    ends: string | null;
    base: number;
    preview: ContractPreview;
};

type Props = {
    organization: { id: number; name: string; slug: string; currency: string };
    vouchers: Voucher[];
    contracts: ContractRow[];
    me: number;
    canManage: boolean;
    isFinance: boolean;
    today: string;
};

function inPeriod(c: ContractRow, period: string): boolean {
    return (
        c.starts.slice(0, 7) <= period &&
        (!c.ends || c.ends.slice(0, 7) >= period)
    );
}

function PayLines({ lines, full }: { lines: PayLine[]; full: boolean }) {
    const formatter = useFormat();
    const shown = full ? lines : lines.filter(([, , kind]) => kind === 'cash');

    return (
        <dl className="hr-breakdown">
            {shown.map(([name, n]) => (
                <div key={name}>
                    <dt>{name}</dt>
                    <dd>{formatter.money(n)}</dd>
                </div>
            ))}
        </dl>
    );
}

function PayEditor({
    base,
    contract,
    period,
    initialBonus,
    initialNotes,
    comment,
    onDone,
}: {
    base: string;
    contract: ContractRow;
    period: string;
    initialBonus: number;
    initialNotes: string;
    comment: string;
    onDone: () => void;
}) {
    const formatter = useFormat();
    const [bonus, setBonus] = useState(initialBonus);
    const [notes, setNotes] = useState(initialNotes);
    const [error, setError] = useState('');
    const [pending, setPending] = useState(false);

    const delta = bonus - 0;
    const gross = Math.round(contract.preview.gross + delta);
    const net = Math.round(contract.preview.net + delta);
    const cost = Math.round(contract.preview.cost + delta);
    const warnings =
        net < 0 || !Number.isSafeInteger(bonus) || bonus < 0 || bonus > 1e10;

    const previewLines: PayLine[] = [
        ['Monthly base', contract.base, 'cash'],
        ['Bonus', bonus, 'cash'],
        ['Gross cash', gross, 'cash'],
        ...contract.preview.deductions.map(([label, amount]): PayLine => [
            label,
            -amount,
            'cash',
        ]),
        ['Net pay', net, 'cash'],
        ...contract.preview.employer.map(([label, amount]): PayLine => [
            label,
            amount,
            'employer',
        ]),
        ['Employer cost', cost, 'employer'],
    ];

    async function send(submitToFinance: boolean) {
        if (pending || warnings) {
            return;
        }
        setPending(true);
        setError('');
        try {
            const ok = await submit('post', `${base}/vouchers`, {
                contract: contract.id,
                period,
                bonus,
                notes,
                submit: submitToFinance,
            });
            if (ok) {
                onDone();
            }
        } catch (err) {
            setError(
                err instanceof Error ? err.message : 'Check your entries.',
            );
        } finally {
            setPending(false);
        }
    }

    return (
        <div className="suite-grid">
            <section className="suite-card">
                <div className="suite-row">
                    <h3>Contract and adjustments</h3>
                    <HelpTip label="Contract and adjustments">
                        Employee and employer contributions are computed from
                        the active pay rules for this organisation. Values must
                        be whole currency units and net pay cannot be negative.
                    </HelpTip>
                </div>
                <p>
                    {formatter.money(contract.base)} monthly base ·{' '}
                    {contract.category}
                </p>

                <label>
                    One-time bonus in FCFA
                    <input
                        type="number"
                        min={0}
                        step={1}
                        max={1e10}
                        value={String(bonus)}
                        onChange={(e) => setBonus(Number(e.target.value))}
                    />
                </label>

                <label>
                    Notes for Finance
                    <textarea
                        rows={3}
                        value={notes}
                        onChange={(e) => setNotes(e.target.value)}
                    />
                </label>
                {comment && <p>Finance feedback · {comment}</p>}
                {error && <p role="alert">{error}</p>}
                <div className="suite-row">
                    <button
                        type="button"
                        className="suite-btn"
                        disabled={warnings || pending}
                        onClick={() => void send(false)}
                    >
                        Save voucher
                    </button>
                    <button
                        type="button"
                        className="suite-btn primary"
                        disabled={warnings || pending}
                        onClick={() => void send(true)}
                    >
                        Submit to Finance
                    </button>
                </div>
                {warnings && (
                    <p role="alert">
                        Review the bonus and deductions. Values must be whole
                        FCFA and net pay cannot be negative.
                    </p>
                )}
            </section>
            <section className="suite-card">
                <h3>Live calculation</h3>
                <PayLines lines={previewLines} full />
            </section>
        </div>
    );
}

export default function PayrollIndex({
    organization,
    vouchers,
    contracts,
    me,
    canManage: hr,
    isFinance: finance,
    today,
}: Props) {
    const formatter = useFormat();
    const work = `/work/${organization.slug}`;
    const base = `${work}/payroll`;
    const currentMonth = today.slice(0, 7);
    const { t } = useT();
    const [view, setView] = useView(
        ['vouchers', 'estimates'] as const,
        'vouchers',
    );

    const [period, setPeriod] = useState(currentMonth);
    const [selectedId, setSelectedId] = useState('');
    const [newContractId, setNewContractId] = useState<number | null>(null);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    const open = (id = '') => {
        setError('');
        setNewContractId(null);
        setSelectedId(id);
    };

    const current = vouchers.find((v) => v.id === selectedId) ?? null;
    const newContract =
        newContractId !== null
            ? (contracts.find((c) => c.id === newContractId) ?? null)
            : null;
    const activePeriod = current?.period ?? period;
    const signed = contracts.filter((c) => inPeriod(c, activePeriod));
    const filtered = vouchers.filter((v) => !period || v.period === period);

    const draftContract = current
        ? (contracts.find((c) => c.id === current.contract) ?? null)
        : newContract;

    const canDecide =
        finance &&
        current !== null &&
        current.createdBy !== me &&
        current.employeeMember !== me;

    const editing =
        hr &&
        draftContract !== null &&
        (current === null ||
            current.status === 'Draft' ||
            current.status === 'Returned');

    const openBranded = (v: Voucher, slip: boolean) => {
        const title =
            (slip ? 'Payslip' : 'Payroll voucher') +
            ' · ' +
            formatter.monthYear(v.period + '-01');
        const kind = slip ? 'payslip' : 'report';
        const body = [
            v.name + ' · ' + v.role + ' · ' + v.category,
            v.status +
                (v.reference
                    ? ' · ' + v.reference + ' · ' + formatter.date(v.paidOn)
                    : ''),
            ...v.lines
                .filter(([, , g]) => !slip || g === 'cash')
                .map(([label, n]) => label + ' · ' + formatter.money(n)),
        ].join('\n\n');
        router.visit(
            `${work}/documents?title=${encodeURIComponent(title)}&kind=${kind}&body=${encodeURIComponent(body)}`,
        );
    };

    if (hr && view === 'estimates') {
        return (
            <>
                <Head title={t('Draft payroll estimates')} />
                <EstimateDesk
                    base={base}
                    today={today}
                    back={() => setView('vouchers')}
                />
            </>
        );
    }

    if (current || newContract) {
        const headerName = current ? current.name : (newContract?.name ?? '');
        const headerRole = current ? current.role : (newContract?.role ?? '');
        const headerStatus = current ? current.status : 'Draft';
        const headerCategory = current
            ? current.category
            : (newContract?.category ?? '');

        return (
            <>
                <Head title={`Payroll — ${organization.name}`} />
                <div className="suite people-desk hr-pay">
                    <div className="suite-head">
                        <div>
                            <p className="suite-muted">
                                {headerRole} ·{' '}
                                {formatter.monthYear(activePeriod + '-01')}
                            </p>
                            <h2>{headerName}</h2>
                        </div>
                        <button
                            type="button"
                            className="suite-btn"
                            onClick={() => open()}
                        >
                            All vouchers
                        </button>
                    </div>
                    <div className="suite-row">
                        <span className="suite-pill">{headerStatus}</span>
                        <span>Contract · {headerCategory}</span>
                        {current && (hr || finance) && (
                            <button
                                type="button"
                                className="suite-btn"
                                onClick={() => openBranded(current, false)}
                            >
                                Open branded voucher
                            </button>
                        )}
                        {current &&
                            ['Approved', 'Paid'].includes(current.status) && (
                                <button
                                    type="button"
                                    className="suite-btn primary"
                                    onClick={() => openBranded(current, true)}
                                >
                                    Open payslip
                                </button>
                            )}
                    </div>
                    {error && <p role="alert">{error}</p>}

                    {editing && draftContract ? (
                        <PayEditor
                            key={`${draftContract.id}-${activePeriod}-${headerStatus}`}
                            base={base}
                            contract={draftContract}
                            period={activePeriod}
                            initialBonus={current?.bonus ?? 0}
                            initialNotes={current?.notes ?? ''}
                            comment={current?.comment ?? ''}
                            onDone={() => open()}
                        />
                    ) : (
                        current && (
                            <>
                                <section className="suite-card">
                                    <h3>Pay breakdown</h3>
                                    <PayLines
                                        lines={current.lines}
                                        full={hr || finance}
                                    />
                                </section>
                                {finance &&
                                    !canDecide &&
                                    ['Submitted', 'Approved'].includes(
                                        current.status,
                                    ) && (
                                        <p className="suite-card">
                                            Another authorised reviewer must
                                            handle this voucher. Switch to an
                                            independent Finance Officer or
                                            Executive Director.
                                        </p>
                                    )}
                                {canDecide &&
                                    current.status === 'Submitted' && (
                                        <section className="suite-card">
                                            <h3>Finance review</h3>
                                            <p>
                                                Submitted by{' '}
                                                {current.createdByName || 'HR'}{' '}
                                                ·{' '}
                                                {current.notes ||
                                                    'No additional comments'}
                                            </p>
                                            <form
                                                className="suite-form"
                                                onSubmit={(e) => {
                                                    e.preventDefault();
                                                    if (busy) {
                                                        return;
                                                    }
                                                    const fields = new FormData(
                                                        e.currentTarget,
                                                    );
                                                    setBusy(true);
                                                    setError('');
                                                    void submit(
                                                        'post',
                                                        `${base}/vouchers/${current.id}/decision`,
                                                        {
                                                            action: field(
                                                                fields,
                                                                'action',
                                                            ),
                                                            comment: field(
                                                                fields,
                                                                'comment',
                                                            ),
                                                        },
                                                    )
                                                        .then((ok) => {
                                                            if (ok) {
                                                                open();
                                                            }
                                                        })
                                                        .catch((err) =>
                                                            setError(
                                                                err instanceof
                                                                    Error
                                                                    ? err.message
                                                                    : 'Check your entries.',
                                                            ),
                                                        )
                                                        .finally(() =>
                                                            setBusy(false),
                                                        );
                                                }}
                                            >
                                                <label>
                                                    Decision
                                                    <select
                                                        name="action"
                                                        required
                                                        defaultValue=""
                                                    >
                                                        <option value="">
                                                            Choose a decision
                                                        </option>
                                                        <option value="approve">
                                                            Approve payment
                                                        </option>
                                                        <option value="return">
                                                            Return for revision
                                                        </option>
                                                    </select>
                                                </label>
                                                <label>
                                                    Finance note
                                                    <input
                                                        required
                                                        name="comment"
                                                        pattern=".*\S.*"
                                                    />
                                                </label>
                                                <div className="wide">
                                                    <button
                                                        type="submit"
                                                        disabled={busy}
                                                        className="suite-btn primary"
                                                    >
                                                        Confirm decision
                                                    </button>
                                                </div>
                                            </form>
                                        </section>
                                    )}
                                {canDecide && current.status === 'Approved' && (
                                    <section className="suite-card">
                                        <h3>Payment record</h3>
                                        <p>
                                            Record the payment reference to
                                            settle this voucher.
                                        </p>
                                        <form
                                            className="suite-form"
                                            onSubmit={(e) => {
                                                e.preventDefault();
                                                if (busy) {
                                                    return;
                                                }
                                                const f = new FormData(
                                                    e.currentTarget,
                                                );
                                                setBusy(true);
                                                setError('');
                                                void submit(
                                                    'post',
                                                    `${base}/vouchers/${current.id}/payment`,
                                                    {
                                                        paidOn: field(
                                                            f,
                                                            'paidOn',
                                                        ),
                                                        reference: field(
                                                            f,
                                                            'reference',
                                                        ),
                                                    },
                                                )
                                                    .then((ok) => {
                                                        if (ok) {
                                                            open();
                                                        }
                                                    })
                                                    .catch((err) =>
                                                        setError(
                                                            err instanceof Error
                                                                ? err.message
                                                                : 'Check your entries.',
                                                        ),
                                                    )
                                                    .finally(() =>
                                                        setBusy(false),
                                                    );
                                            }}
                                        >
                                            <label>
                                                Payment date
                                                <input
                                                    type="date"
                                                    name="paidOn"
                                                    required
                                                    defaultValue={today}
                                                    max={today}
                                                />
                                            </label>
                                            <label>
                                                Payment reference
                                                <input
                                                    name="reference"
                                                    required
                                                />
                                            </label>
                                            <div className="wide">
                                                <button
                                                    type="submit"
                                                    disabled={busy}
                                                    className="suite-btn primary"
                                                >
                                                    Mark paid
                                                </button>
                                            </div>
                                        </form>
                                    </section>
                                )}
                            </>
                        )
                    )}

                    {current && (hr || finance) && current.trail.length > 0 && (
                        <section className="suite-card">
                            <h3>Approval history</h3>
                            {current.trail
                                .slice()
                                .reverse()
                                .map((a, i) => (
                                    <div className="hr-rule" key={i}>
                                        <strong>{a.status}</strong> · {a.by} ·{' '}
                                        {formatter.date(a.at.slice(0, 10))}
                                        <p>{a.note}</p>
                                    </div>
                                ))}
                        </section>
                    )}
                </div>
            </>
        );
    }

    return (
        <>
            <Head title={`Payroll — ${organization.name}`} />
            <div className="suite people-desk hr-pay">
                <div className="suite-head">
                    <div>
                        <div className="suite-row">
                            <h2>
                                {hr || finance
                                    ? 'Payroll and approvals'
                                    : 'My payslips'}
                            </h2>
                            <HelpTip label="Pay period">
                                {hr
                                    ? 'Prepare one voucher per signed contract each month.'
                                    : finance
                                      ? 'Review submitted vouchers before recording a payment.'
                                      : 'Your payslips are available after approval.'}
                            </HelpTip>
                        </div>
                    </div>
                    <label>
                        Pay period
                        <input
                            type="month"
                            value={period}
                            onChange={(e) => setPeriod(e.target.value)}
                        />
                    </label>
                </div>
                <div className="suite-row">
                    {hr && (
                        <Button
                            variant="secondary"
                            onClick={() => setView('estimates')}
                        >
                            <Calculator size={15} aria-hidden="true" />
                            {t('Draft estimates')}
                        </Button>
                    )}
                    <button
                        type="button"
                        className="suite-btn"
                        aria-pressed={period === ''}
                        onClick={() => setPeriod('')}
                    >
                        All periods
                    </button>
                    <button
                        type="button"
                        className="suite-btn"
                        aria-pressed={period === currentMonth}
                        onClick={() => setPeriod(currentMonth)}
                    >
                        Current month
                    </button>
                    {hr && (
                        <button
                            type="button"
                            className="suite-btn"
                            onClick={() => router.visit(`${work}/people`)}
                        >
                            Manage contracts
                        </button>
                    )}
                    {finance && (
                        <button
                            type="button"
                            className="suite-btn"
                            onClick={() => router.visit(`${work}/finance`)}
                        >
                            Finance
                        </button>
                    )}
                </div>
                <div className="suite-stats">
                    <div>
                        <small>Vouchers</small>
                        <strong>{filtered.length}</strong>
                    </div>
                    {(hr || finance) && (
                        <>
                            <div>
                                <small>Awaiting approval</small>
                                <strong>
                                    {
                                        filtered.filter(
                                            (v) => v.status === 'Submitted',
                                        ).length
                                    }
                                </strong>
                            </div>
                            <div>
                                <small>Employer cost</small>
                                <strong>
                                    {formatter.money(
                                        filtered.reduce(
                                            (n, v) => n + v.cost,
                                            0,
                                        ),
                                    )}
                                </strong>
                            </div>
                        </>
                    )}
                    <div>
                        <small>Net pay</small>
                        <strong>
                            {formatter.money(
                                filtered.reduce((n, v) => n + v.net, 0),
                            )}
                        </strong>
                    </div>
                </div>
                {hr && period && (
                    <section className="suite-card">
                        <h3>
                            Prepare payroll ·{' '}
                            {formatter.monthYear(period + '-01')}
                        </h3>
                        {signed.length === 0 ? (
                            <p>
                                Add a signed employment contract covering this
                                month in the People directory.
                            </p>
                        ) : (
                            <div className="suite-row">
                                {signed.map((c) => {
                                    const existing = filtered.find(
                                        (v) => v.contract === c.id,
                                    );

                                    return (
                                        <button
                                            type="button"
                                            className="suite-btn"
                                            key={c.id}
                                            onClick={() =>
                                                existing
                                                    ? open(existing.id)
                                                    : setNewContractId(c.id)
                                            }
                                        >
                                            {c.name} ·{' '}
                                            {existing?.status ?? 'Prepare'}
                                        </button>
                                    );
                                })}
                            </div>
                        )}
                    </section>
                )}
                <DataTable
                    title="Payment register"
                    rows={filtered}
                    columns={[
                        {
                            key: 'name',
                            label: 'Employee',
                            value: (v) => v.name,
                            render: (v) => (
                                <button
                                    type="button"
                                    className="hr-link"
                                    onClick={() => open(v.id)}
                                >
                                    {v.name}
                                </button>
                            ),
                        },
                        {
                            key: 'period',
                            label: 'Period',
                            value: (v) => v.period,
                            render: (v) =>
                                formatter.monthYear(v.period + '-01'),
                            filter: true,
                        },
                        {
                            key: 'net',
                            label: 'Net',
                            value: (v) => v.net,
                            render: (v) => formatter.money(v.net),
                        },
                        {
                            key: 'status',
                            label: 'Status',
                            value: (v) => v.status,
                            filter: true,
                        },
                        {
                            key: 'paid',
                            label: 'Payment',
                            value: (v) => v.paidOn || '—',
                            render: (v) => formatter.date(v.paidOn),
                        },
                    ]}
                    actions={(v) => [
                        {
                            icon: actionIcons.open,
                            label:
                                finance &&
                                v.createdBy !== me &&
                                v.employeeMember !== me &&
                                v.status === 'Submitted'
                                    ? 'Review voucher'
                                    : 'Open voucher',
                            run: () => open(v.id),
                        },
                        ...(['Approved', 'Paid'].includes(v.status)
                            ? [
                                  {
                                      icon: actionIcons.payslip,
                                      label: 'Prepare payslip',
                                      run: () => openBranded(v, true),
                                  },
                              ]
                            : []),
                    ]}
                    empty="No vouchers in this period. Switch to all periods to see earlier records."
                />
            </div>
        </>
    );
}
