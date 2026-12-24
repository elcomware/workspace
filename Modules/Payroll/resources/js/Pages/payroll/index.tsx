import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { useView } from '@/hooks/use-view';
import { Button } from '@/components/design-system/Button';
import { Calculator } from 'lucide-react';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { DataTable } from '@/components/design-system/DataTable';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { field, submit } from '@/components/design-system/OperationsKit';
import { actionIcons } from '@/components/design-system/actionIcons';
import { EstimateDesk } from '../../Components/payroll/EstimateDesk';
import '@Modules/Payroll/resources/css/official-payroll.css';

type TrailRow = {
    by: string;
    at: string;
    status: string;
    note: string;
};

type PayrollLineKey =
    | 'monthly_base'
    | 'bonus'
    | 'gross_cash'
    | 'net_pay'
    | 'employer_cost';
type PayLine = [string, number, string, PayrollLineKey?];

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
    const { t } = useT();
    const lineLabels: Record<PayrollLineKey, string> = {
        monthly_base: t('Monthly base'),
        bonus: t('Bonus'),
        gross_cash: t('Gross cash'),
        net_pay: t('Net pay'),
        employer_cost: t('Employer cost'),
    };
    const shown = full ? lines : lines.filter(([, , kind]) => kind === 'cash');

    return (
        <dl className="hr-breakdown">
            {shown.map(([name, n, , lineKey], index) => (
                <div key={lineKey ?? index}>
                    <dt>{lineKey ? lineLabels[lineKey] : name}</dt>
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
    const { t } = useT();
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
        ['Monthly base', contract.base, 'cash', 'monthly_base'],
        ['Bonus', bonus, 'cash', 'bonus'],
        ['Gross cash', gross, 'cash', 'gross_cash'],
        ...contract.preview.deductions.map(([label, amount]): PayLine => [
            label,
            -amount,
            'cash',
        ]),
        ['Net pay', net, 'cash', 'net_pay'],
        ...contract.preview.employer.map(([label, amount]): PayLine => [
            label,
            amount,
            'employer',
        ]),
        ['Employer cost', cost, 'employer', 'employer_cost'],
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
                err instanceof Error ? err.message : t('Check your entries.'),
            );
        } finally {
            setPending(false);
        }
    }

    return (
        <div className="suite-grid">
            <section className="suite-card">
                <div className="suite-row">
                    <h3>{t('Contract and adjustments')}</h3>
                    <HelpTip label={t('Contract and adjustments')}>
                        {t(
                            'Employee and employer contributions are computed from the active pay rules for this organisation. Values must be whole currency units and net pay cannot be negative.',
                        )}
                    </HelpTip>
                </div>
                <p>
                    {formatter.money(contract.base)} {t('Monthly base') + ' · '}{' '}
                    {contract.category}
                </p>

                <label>
                    {t('One-time bonus in FCFA')}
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
                    {t('Notes for Finance')}
                    <textarea
                        rows={3}
                        value={notes}
                        onChange={(e) => setNotes(e.target.value)}
                    />
                </label>
                {comment && (
                    <p>
                        {t('Finance feedback') + ' · '}
                        {comment}
                    </p>
                )}
                {error && <p role="alert">{error}</p>}
                <div className="suite-row">
                    <button
                        type="button"
                        className="suite-btn"
                        disabled={warnings || pending}
                        onClick={() => void send(false)}
                    >
                        {t('Save voucher')}
                    </button>
                    <button
                        type="button"
                        className="suite-btn primary"
                        disabled={warnings || pending}
                        onClick={() => void send(true)}
                    >
                        {t('Submit to Finance')}
                    </button>
                </div>
                {warnings && (
                    <p role="alert">
                        {t(
                            'Review the bonus and deductions. Values must be whole FCFA and net pay cannot be negative.',
                        )}
                    </p>
                )}
            </section>
            <section className="suite-card">
                <h3>{t('Live calculation')}</h3>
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
    const statusLabel = (status: string): string => {
        switch (status) {
            case 'Draft':
                return t('Draft');
            case 'Submitted':
                return t('Submitted');
            case 'Returned':
                return t('Returned');
            case 'Approved':
                return t('Approved');
            case 'Paid':
                return t('Paid');
            default:
                return status;
        }
    };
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
                <Head title={t('Payroll') + ' · ' + organization.name} />
                <div className="suite people-desk hr-pay">
                    <div className="suite-head">
                        <div>
                            <p className="suite-muted">
                                {headerRole} ·{' '}
                                {formatter.monthYear(activePeriod + '-01')}
                            </p>
                            <h2>{headerName}</h2>
                            {(hr || finance) && (
                                <p className="suite-muted">
                                    {t('Statutory payroll unavailable')}
                                </p>
                            )}
                        </div>
                        <button
                            type="button"
                            className="suite-btn"
                            onClick={() => open()}
                        >
                            {t('All vouchers')}
                        </button>
                    </div>
                    <div className="suite-row">
                        <span className="suite-pill">
                            {statusLabel(headerStatus)}
                        </span>
                        <span>
                            {t('Contract') + ' · '}
                            {headerCategory}
                        </span>
                        {current && (hr || finance) && (
                            <button
                                type="button"
                                className="suite-btn"
                                onClick={() => openBranded(current, false)}
                            >
                                {t('Open branded voucher')}
                            </button>
                        )}
                        {current &&
                            ['Approved', 'Paid'].includes(current.status) && (
                                <button
                                    type="button"
                                    className="suite-btn primary"
                                    onClick={() => openBranded(current, true)}
                                >
                                    {t('Open payslip')}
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
                                    <h3>{t('Pay breakdown')}</h3>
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
                                            {t(
                                                'Another authorised reviewer must handle this voucher. Switch to an independent Finance Officer or Executive Director.',
                                            )}
                                        </p>
                                    )}
                                {canDecide &&
                                    current.status === 'Submitted' && (
                                        <section className="suite-card">
                                            <h3>{t('Finance review')}</h3>
                                            <p>
                                                {t('Submitted by')}{' '}
                                                {current.createdByName ||
                                                    t('HR')}{' '}
                                                ·{' '}
                                                {current.notes ||
                                                    t('No additional comments')}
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
                                                                    : t(
                                                                          'Check your entries.',
                                                                      ),
                                                            ),
                                                        )
                                                        .finally(() =>
                                                            setBusy(false),
                                                        );
                                                }}
                                            >
                                                <label>
                                                    {t('Decision')}
                                                    <select
                                                        name="action"
                                                        required
                                                        defaultValue=""
                                                    >
                                                        <option value="">
                                                            {t(
                                                                'Choose a decision',
                                                            )}
                                                        </option>
                                                        <option value="approve">
                                                            {t(
                                                                'Approve payment',
                                                            )}
                                                        </option>
                                                        <option value="return">
                                                            {t(
                                                                'Return for revision',
                                                            )}
                                                        </option>
                                                    </select>
                                                </label>
                                                <label>
                                                    {t('Finance note')}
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
                                                        {t('Confirm decision')}
                                                    </button>
                                                </div>
                                            </form>
                                        </section>
                                    )}
                                {canDecide && current.status === 'Approved' && (
                                    <section className="suite-card">
                                        <h3>{t('Payment record')}</h3>
                                        <p>
                                            {t(
                                                'Record the payment reference to settle this voucher.',
                                            )}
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
                                                                : t(
                                                                      'Check your entries.',
                                                                  ),
                                                        ),
                                                    )
                                                    .finally(() =>
                                                        setBusy(false),
                                                    );
                                            }}
                                        >
                                            <label>
                                                {t('Payment date')}
                                                <input
                                                    type="date"
                                                    name="paidOn"
                                                    required
                                                    defaultValue={today}
                                                    max={today}
                                                />
                                            </label>
                                            <label>
                                                {t('Payment reference')}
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
                                                    {t('Mark paid')}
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
                            <h3>{t('Approval history')}</h3>
                            {current.trail
                                .slice()
                                .reverse()
                                .map((a, i) => (
                                    <div className="hr-rule" key={i}>
                                        <strong>{statusLabel(a.status)}</strong>{' '}
                                        · {a.by} ·{' '}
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

    const showsPreparation = hr && period !== '';

    return (
        <>
            <Head title={t('Payroll') + ' · ' + organization.name} />
            <div className="suite people-desk hr-pay">
                <div className="suite-head">
                    <div>
                        <div className="suite-row">
                            <h2>
                                {hr || finance
                                    ? t('Payroll and approvals')
                                    : t('My payslips')}
                            </h2>
                            <HelpTip label={t('Pay period')}>
                                {hr
                                    ? t(
                                          'Prepare one voucher per signed contract each month.',
                                      )
                                    : finance
                                      ? t(
                                            'Review submitted vouchers before recording a payment.',
                                        )
                                      : t(
                                            'Your payslips are available after approval.',
                                        )}
                            </HelpTip>
                        </div>
                        {(hr || finance) && (
                            <p className="suite-muted">
                                {t('Statutory payroll unavailable')}{' '}
                                <HelpTip
                                    label={t('Payroll scope')}
                                    ariaLabel={t('Payroll scope')}
                                >
                                    {t(
                                        'Vouchers and estimates are internal. Statutory payroll and official filings must be prepared separately.',
                                    )}
                                </HelpTip>
                            </p>
                        )}
                    </div>
                    <label>
                        {t('Pay period')}
                        <DateField
                            mode="month"
                            label={t('Pay period')}
                            emptyLabel={t('All periods')}
                            value={period}
                            onChange={setPeriod}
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
                        {t('All periods')}
                    </button>
                    <button
                        type="button"
                        className="suite-btn"
                        aria-pressed={period === currentMonth}
                        onClick={() => setPeriod(currentMonth)}
                    >
                        {t('Current month')}
                    </button>
                    {hr && (
                        <button
                            type="button"
                            className="suite-btn"
                            onClick={() => router.visit(`${work}/people`)}
                        >
                            {t('Manage contracts')}
                        </button>
                    )}
                    {finance && (
                        <button
                            type="button"
                            className="suite-btn"
                            onClick={() => router.visit(`${work}/finance`)}
                        >
                            {t('Finance')}
                        </button>
                    )}
                </div>
                <div
                    className={
                        showsPreparation
                            ? 'official-payroll-summary has-preparation'
                            : 'official-payroll-summary'
                    }
                >
                    <div className="suite-stats official-payroll-metrics">
                        <div>
                            <small>{t('Vouchers')}</small>
                            <strong>{formatter.number(filtered.length)}</strong>
                        </div>
                        {(hr || finance) && (
                            <>
                                <div>
                                    <small>{t('Awaiting approval')}</small>
                                    <strong>
                                        {formatter.number(
                                            filtered.filter(
                                                (v) => v.status === 'Submitted',
                                            ).length,
                                        )}
                                    </strong>
                                </div>
                                <div className="official-payroll-money">
                                    <small>{t('Employer cost')}</small>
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
                        <div className="official-payroll-money">
                            <small>{t('Net pay')}</small>
                            <strong>
                                {formatter.money(
                                    filtered.reduce((n, v) => n + v.net, 0),
                                )}
                            </strong>
                        </div>
                    </div>
                    {showsPreparation && (
                        <section className="suite-card">
                            <h3>
                                {t('Prepare payroll') + ' · '}{' '}
                                {formatter.monthYear(period + '-01')}
                            </h3>
                            {signed.length === 0 ? (
                                <p>
                                    {t(
                                        'Add a signed employment contract covering this month in the People directory.',
                                    )}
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
                                                {existing
                                                    ? statusLabel(
                                                          existing.status,
                                                      )
                                                    : t('Prepare')}
                                            </button>
                                        );
                                    })}
                                </div>
                            )}
                        </section>
                    )}
                </div>
                <DataTable
                    title={t('Payment register')}
                    rows={filtered}
                    columns={[
                        {
                            key: 'name',
                            label: t('Employee'),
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
                            label: t('Period'),
                            value: (v) => v.period,
                            render: (v) =>
                                formatter.monthYear(v.period + '-01'),
                            filter: true,
                        },
                        {
                            key: 'net',
                            label: t('Net pay'),
                            value: (v) => v.net,
                            render: (v) => formatter.money(v.net),
                        },
                        {
                            key: 'status',
                            label: t('Status'),
                            value: (v) => v.status,
                            render: (v) => statusLabel(v.status),
                            facetLabel: (value) => statusLabel(value),
                            filter: true,
                        },
                        {
                            key: 'paid',
                            label: t('Payment'),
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
                                    ? t('Review voucher')
                                    : t('Open voucher'),
                            run: () => open(v.id),
                        },
                        ...(['Approved', 'Paid'].includes(v.status)
                            ? [
                                  {
                                      icon: actionIcons.payslip,
                                      label: t('Prepare payslip'),
                                      run: () => openBranded(v, true),
                                  },
                              ]
                            : []),
                    ]}
                    empty={t(
                        'No vouchers in this period. Switch to all periods to see earlier records.',
                    )}
                />
            </div>
        </>
    );
}
