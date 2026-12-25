import '@Modules/Finance/resources/css/finance-reviewed-read-totals.css';
import { Button } from '@/components/design-system/Button';
import { TabList } from '@/components/design-system/TabList';
import { useT } from '@/lib/i18n';
import {
    billingReadLabel,
    billingReadTotal,
    hasReviewedBilling,
} from './billing-read-totals';
import { InvoiceTaxEstimate } from './InvoiceTaxEstimate';
import { Combobox } from '@/components/design-system/Controls';
import { InvoiceDialogs } from './InvoiceDialogs';
import { InvoiceRegister } from './InvoiceRegister';
import { ProjectBalances } from './ProjectBalances';
import { ReceiptsTable } from './ReceiptsTable';
import type { Ctx, Invoice } from './types';
import type { BillingState } from './invoice-utils';
import {
    Action,
    Metrics,
    Strip,
    field,
    submit,
    sum,
} from '@/components/design-system/OperationsKit';
import {
    BookOpenCheck,
    CircleDollarSign,
    HandCoins,
    NotebookPen,
    Plus,
    SlidersHorizontal,
} from 'lucide-react';
import {
    invoiceNumber,
    received,
    balance,
    ageing,
    prepareDocument,
} from './invoice-utils';
import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useFormat } from '@/lib/format';
import { financeUrl } from './books';

export function InvoicesSection({
    ctx,
    entity,
}: {
    ctx: Ctx;
    entity: {
        id: number;
        name: string;
        fiscalYearStartMonth: number;
        currency: string;
    };
}) {
    const { t } = useT();
    const [tax, setTax] = useState<{ entityId: number; invoice?: Invoice }>();
    const formatter = useFormat();
    const { billing, work } = ctx;
    const base = ctx.base;
    const q = '?entity=' + ctx.entityId;
    const today = billing.today;
    const invoices = billing.invoices;
    const projects = billing.projects;
    const initialScope =
        new URL(usePage().url, 'http://localhost').searchParams.get(
            'project',
        ) ?? '';
    const [edit, setEdit] = useState<Invoice | 'new'>();
    const [scope, setScope] = useState(
        projects.some((p) => p.id === initialScope) ? initialScope : '',
    );
    const [project, setProject] = useState(scope || projects[0]?.id || '');
    const [printed, setPrinted] = useState<Invoice>();
    const [payment, setPayment] = useState<Invoice>();
    const [issuing, setIssuing] = useState<Invoice[]>([]);
    const [issueNote, setIssueNote] = useState('');
    const [bucket, setBucket] = useState('');
    const [page, setPage] = useState('Invoices');
    const recordTabs = [
        ['invoices', 'Invoices'],
        ['project-balances', 'Project balances'],
        ['receipts', 'Receipts'],
    ] as const;
    const recordPage =
        recordTabs.find(([, label]) => label === page) ?? recordTabs[0];
    const changeRecordTab = (id: (typeof recordTabs)[number][0]) => {
        const next = recordTabs.find(([key]) => key === id);
        if (next) setPage(next[1]);
    };
    const current = edit === 'new' ? undefined : edit;
    const selected = projects.find((p) => p.id === project);
    const invoiced = (projectId: string, except = '') =>
        sum(
            invoices
                .filter((i) => i.projectId === projectId && i.id !== except)
                .map((i) => i.amount),
        );
    const unbilled = selected?.accepted
        ? selected.accepted - invoiced(project, current?.id)
        : 0;
    const scoped = invoices.filter((i) => !scope || i.projectId === scope);
    const outstanding = (items: Invoice[]) =>
        sum(items.filter((i) => i.status === 'Issued').map(balance));
    const readOutstanding = (items: Invoice[], forceExact?: boolean) =>
        billingReadTotal(
            items.filter((i) => i.status === 'Issued'),
            'balance',
            entity.currency,
            () => outstanding(items),
            forceExact,
        );
    const rows = scoped.filter((i) => !bucket || ageing(i, today) === bucket);
    const client = (i: Invoice) => projects.find((p) => p.id === i.projectId);
    const payments = scoped
        .flatMap((i) => [
            ...i.payments.map((p) => ({
                ...p,
                id: i.id + '-' + p.id,
                invoice: i,
            })),
            ...(i.status === 'Paid' &&
            !i.payments.length &&
            !hasReviewedBilling([i])
                ? [
                      {
                          id: 'historical-' + i.id,
                          invoice: i,
                          amount: i.amount,
                          date: '',
                          reference: 'Opening balance',
                          author: 'Imported',
                      },
                  ]
                : []),
        ])
        .sort((a, b) => b.date.localeCompare(a.date));
    const accounts = projects
        .filter((p) => !scope || p.id === scope)
        .map((p) => {
            const list = invoices.filter((i) => i.projectId === p.id);
            const contract = p.accepted ?? 0;

            return {
                ...p,
                agreed: p.accepted !== null,
                contract,
                remaining: contract - invoiced(p.id),
                open: outstanding(list),
                billed: invoiced(p.id),
                paid: sum(list.map(received)),
                ...(hasReviewedBilling(list)
                    ? {
                          readTotals: {
                              billed: billingReadTotal(
                                  list,
                                  'gross',
                                  entity.currency,
                                  () => invoiced(p.id),
                              ),
                              open: readOutstanding(list, true),
                              paid: billingReadTotal(
                                  list,
                                  'received',
                                  entity.currency,
                                  () => sum(list.map(received)),
                              ),
                          },
                      }
                    : {}),
            };
        });
    const goProject = (id: string) =>
        router.visit(work + '/delivery?open=' + encodeURIComponent(id));

    function open(i?: Invoice, pid?: string) {
        setProject(i?.projectId || pid || scope || projects[0]?.id || '');
        setEdit(i || 'new');
    }

    const save = async (d: FormData) => {
        const title = field(d, 'title');

        if (!title) {
            throw Error('Describe the work you are billing for.');
        }

        const data = {
            projectId: Number(field(d, 'projectId')),
            title,
            amount: Number(field(d, 'amount')),
            due: field(d, 'due'),
        };
        const ok = current
            ? await submit('put', base + '/invoices/' + current.id + q, data)
            : await submit('post', base + '/invoices' + q, data);

        if (ok) {
            if (scope && scope !== String(data.projectId)) {
                setScope(String(data.projectId));
            }

            setPage('Invoices');
            setBucket('');
        }

        return ok;
    };
    const issue = () =>
        submit('post', base + '/invoices/issue' + q, {
            ids: issuing.map((i) => Number(i.id)),
        });
    const collect = async (data: FormData) => {
        if (!payment) {
            return false;
        }

        const amount = Number(field(data, 'amount'));
        const ref = field(data, 'reference');

        if (
            !Number.isSafeInteger(amount) ||
            amount < 1 ||
            amount > balance(payment)
        ) {
            throw Error('Enter a whole amount up to the outstanding balance.');
        }

        return submit(
            'post',
            base + '/invoices/' + payment.id + '/payments' + q,
            {
                amount,
                date: field(data, 'date'),
                reference: ref || null,
            },
        );
    };
    const remind = (i: Invoice) =>
        prepareDocument(work, {
            kind: 'Email',
            title: 'Follow-up on ' + invoiceNumber(i.reference),
            recipient: i.client,
            reference: i.reference,
            body: [
                'Hello ' + (i.client || 'team') + ',',
                'Our records show an outstanding balance of ' +
                    formatter.money(balance(i)) +
                    ' on ' +
                    invoiceNumber(i.reference) +
                    ' for ' +
                    i.title +
                    '.',
                'The due date is ' +
                    formatter.date(i.due) +
                    '. If payment is already on its way, please share the reference so we can reconcile it.',
                'Thank you.',
            ].join('\n\n'),
        });

    useEffect(() => {
        if (printed) {
            window.print();
            setPrinted(undefined);
        }
    }, [printed]);
    const b: BillingState = {
        ctx,
        formatter,
        today,
        base,
        work,
        billing,
        invoices,
        projects,
        scoped,
        rows,
        payments,
        accounts,
        scope,
        setScope,
        project,
        setProject,
        bucket,
        setBucket,
        edit,
        setEdit,
        current,
        selected,
        unbilled,
        issuing,
        setIssuing,
        issueNote,
        setIssueNote,
        payment,
        setPayment,
        printed,
        setPrinted,
        outstanding,
        readOutstanding,
        client,
        goProject,
        open,
        remind,
        save,
        issue,
        collect,
        setPage,
    };

    return (
        <div
            className={
                hasReviewedBilling(scoped)
                    ? 'op finance-reviewed-read-totals'
                    : 'op'
            }
        >
            <Strip
                title={t('Sales invoices')}
                caption={t(
                    'Bill in stages and reconcile receipts against each invoice. No bills or funds are sent.',
                )}
            >
                <div className="op-actions op-account">
                    <Combobox
                        label={t('Project account')}
                        value={scope}
                        options={[
                            { value: '', label: t('All project accounts') },
                            ...projects.map((p) => ({
                                value: p.id,
                                label: p.client + ' · ' + p.name,
                            })),
                        ]}
                        onChange={(v) => {
                            setScope(v);
                            setBucket('');
                        }}
                    />
                    {scope && (
                        <button
                            className="op-link"
                            onClick={() => goProject(scope)}
                        >
                            {t('Open project')}
                        </button>
                    )}
                </div>
                <div className="op-actions">
                    {billing.canPayroll && (
                        <button
                            className="op-btn"
                            onClick={() => router.visit(work + '/payroll')}
                        >
                            {t('Payroll approvals · :count', {
                                count: formatter.number(
                                    billing.payrollAwaiting,
                                ),
                            })}
                        </button>
                    )}
                    {ctx.canManage && (
                        <Button
                            size="sm"
                            onClick={() =>
                                router.visit(
                                    financeUrl(base, entity.id, 'invoices', {
                                        view: 'order-income-policies',
                                    }),
                                )
                            }
                        >
                            <BookOpenCheck size={15} aria-hidden="true" />
                            {t('Order income mappings')}
                        </Button>
                    )}
                    {ctx.canManage && (
                        <Button
                            size="sm"
                            onClick={() => setTax({ entityId: entity.id })}
                        >
                            <SlidersHorizontal size={15} aria-hidden="true" />
                            {t('Tax estimate settings')}
                        </Button>
                    )}
                    {ctx.canManage &&
                        (projects.length ? (
                            <Action icon={Plus} onClick={() => open()}>
                                {t('New invoice')}
                            </Action>
                        ) : (
                            <Action
                                icon={Plus}
                                onClick={() => router.visit(work + '/delivery')}
                            >
                                {t('View projects')}
                            </Action>
                        ))}
                </div>
            </Strip>
            <Metrics
                items={[
                    [
                        t('Drafts'),
                        billingReadLabel(
                            formatter,
                            billingReadTotal(
                                scoped.filter((i) => i.status === 'Draft'),
                                'gross',
                                entity.currency,
                                () =>
                                    sum(
                                        scoped
                                            .filter((i) => i.status === 'Draft')
                                            .map((i) => i.amount),
                                    ),
                            ),
                            t,
                        ),
                        NotebookPen,
                    ],
                    [
                        t('Outstanding'),
                        billingReadLabel(formatter, readOutstanding(scoped), t),
                        CircleDollarSign,
                    ],
                    [
                        t('Received'),
                        billingReadLabel(
                            formatter,
                            billingReadTotal(
                                scoped,
                                'received',
                                entity.currency,
                                () => sum(scoped.map(received)),
                            ),
                            t,
                        ),
                        HandCoins,
                    ],
                ]}
            />
            <div className="ew-tab-frame">
                <TabList
                    id="finance-records"
                    label={t('Financial records')}
                    attached
                    items={recordTabs.map(([id, label]) => ({
                        id,
                        label: t(label),
                        panelId: 'finance-records-panel',
                    }))}
                    value={recordPage[0]}
                    onChange={changeRecordTab}
                />
                <div
                    className="ew-tab-panel"
                    id="finance-records-panel"
                    role="tabpanel"
                    aria-labelledby={'finance-records-tab-' + recordPage[0]}
                >
                    {page === 'Invoices' && (
                        <InvoiceRegister
                            b={b}
                            openTax={(invoice) =>
                                setTax({ entityId: entity.id, invoice })
                            }
                        />
                    )}
                    {page === 'Project balances' && <ProjectBalances b={b} />}
                    {page === 'Receipts' && <ReceiptsTable b={b} />}
                </div>
            </div>
            <InvoiceDialogs b={b} />
            {ctx.canManage && tax?.entityId === entity.id && (
                <InvoiceTaxEstimate
                    key={`${entity.id}:${tax.invoice?.id ?? 'settings'}`}
                    base={base}
                    entity={entity}
                    today={today}
                    invoice={tax.invoice}
                    close={() => setTax(undefined)}
                />
            )}
        </div>
    );
}
