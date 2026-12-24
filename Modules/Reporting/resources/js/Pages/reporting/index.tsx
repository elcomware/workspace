import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, router } from '@inertiajs/react';
import {
    Download,
    FileText,
    HandCoins,
    ReceiptText,
    Users,
} from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { DataTable } from '@/components/design-system/DataTable';
import { HelpTip } from '@/components/design-system/HelpTip';
import { SegmentMeter } from '@/components/design-system/charts';
import { actionIcons } from '@/components/design-system/actionIcons';
import { ReportCharts } from '../../Components/reporting/ReportCharts';
import type { Overview, ProjectResult } from '../../Components/reporting/types';
import '@Modules/Reporting/resources/css/reports.css';

type Props = {
    organization: { id: number; name: string; slug: string };
    overview: Overview;
    links: {
        board: boolean;
        finance: boolean;
        documents: boolean;
    };
    today: string;
};

function csvCell(value: unknown): string {
    const raw =
        value === null || value === undefined
            ? ''
            : String(value as string | number | boolean);
    // Spreadsheet formula guard: leading control characters count too.
    // eslint-disable-next-line no-control-regex
    const safe = /^[\s\u0000-\u001f]*[=+@-]/.test(raw) ? "'" + raw : raw;

    return '"' + safe.replaceAll('"', '""') + '"';
}

function exportCSV(rows: (string | number | null | undefined)[][]) {
    const csv = rows.map((row) => row.map(csvCell).join(',')).join('\r\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(
        new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8' }),
    );
    a.download = 'project-results.csv';
    a.click();
    window.setTimeout(() => URL.revokeObjectURL(a.href), 8000);
}

export default function ReportingIndex({
    organization,
    overview,
    links,
    today,
}: Props) {
    const formatter = useFormat();
    const { t } = useT();
    const work = `/work/${organization.slug}`;
    const go = (sub: string) => router.visit(`${work}/${sub}`);

    const download = () =>
        exportCSV([
            [
                'Project',
                'Client',
                'Stage',
                'Due',
                'Tasks',
                'Completed',
                'Open tickets',
                ...(links.finance ? ['Received FCFA'] : []),
            ],
            ...overview.projects.map((p) => [
                p.name,
                p.client,
                p.stage,
                p.due ?? '',
                p.all,
                p.done,
                p.tickets,
                ...(links.finance ? [p.paid] : []),
            ]),
        ]);

    return (
        <>
            <Head title={`${t('Reporting')} — ${organization.name}`} />
            <div className="rep-page" data-workspace="direction">
                <div className="rep-heading">
                    <div className="rep-heading-copy">
                        <div className="rep-breadcrumb">
                            {t('Direction')} / {t('Reporting')}
                        </div>
                        <h1 className="sr-only">{t('Reporting')}</h1>
                        <p>
                            <HelpTip label={t('Portfolio overview')}>
                                {links.finance
                                    ? t(
                                          'Totals cover the portfolio. Filters apply only to invoices and receipts.',
                                      )
                                    : t(
                                          'Export the project breakdown for review.',
                                      )}
                            </HelpTip>
                        </p>
                    </div>
                    <div className="rep-actions">
                        <Button size="sm" onClick={download}>
                            <Download size={16} aria-hidden="true" />
                            {t('Export projects CSV')}
                        </Button>
                        {links.documents && (
                            <Button
                                variant="primary"
                                size="sm"
                                onClick={() => go('documents')}
                            >
                                <FileText size={16} aria-hidden="true" />
                                {t('Create branded report')}
                            </Button>
                        )}
                    </div>
                </div>
                <ReportCharts
                    overview={overview}
                    metrics={
                        <Panel
                            className="rep-metrics"
                            aria-label={t('Portfolio metrics')}
                        >
                            <dl>
                                {[
                                    [
                                        t('Enquiries won'),
                                        formatter.number(overview.won) +
                                            ' / ' +
                                            formatter.number(overview.leads),
                                        Users,
                                        'tone-info',
                                    ] as const,
                                    [
                                        t('Accepted proposals'),
                                        formatter.money(overview.accepted),
                                        ReceiptText,
                                        '',
                                    ] as const,
                                    ...(overview.received === null
                                        ? []
                                        : [
                                              [
                                                  t('Payments recorded'),
                                                  formatter.money(
                                                      overview.received,
                                                  ),
                                                  HandCoins,
                                                  'tone-success',
                                              ] as const,
                                          ]),
                                ].map(([label, value, Icon, tone]) => (
                                    <div key={label}>
                                        <dt>
                                            <span
                                                className={
                                                    'v-icon-tile ' + tone
                                                }
                                            >
                                                <Icon
                                                    size={18}
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            {label}
                                        </dt>
                                        <dd>{value}</dd>
                                    </div>
                                ))}
                            </dl>
                        </Panel>
                    }
                    today={today}
                    hasBoard={links.board}
                    hasFinance={links.finance}
                    go={go}
                />
                <DataTable
                    title={t('Project results')}
                    heading={
                        <h2 className="rep-table-title">
                            {t('Project performance')}
                        </h2>
                    }
                    rows={overview.projects}
                    empty={t('Start a project to view reports.')}
                    columns={[
                        {
                            key: 'name',
                            label: t('Project'),
                            value: (r) => r.name,
                            render: (r) => (
                                <button
                                    type="button"
                                    className="rep-link"
                                    onClick={() => go(`delivery?open=${r.id}`)}
                                >
                                    {r.name}
                                </button>
                            ),
                        },
                        {
                            key: 'client',
                            label: t('Client'),
                            filter: true,
                            value: (r) => r.client,
                            render: (r) => (
                                <span className="rep-client">
                                    {r.client && (
                                        <span
                                            className="v-avatar"
                                            aria-hidden="true"
                                        >
                                            {r.client
                                                .trim()
                                                .split(/\s+/)
                                                .slice(0, 2)
                                                .map((word) => word[0])
                                                .join('')
                                                .toUpperCase()}
                                        </span>
                                    )}
                                    {r.client}
                                </span>
                            ),
                        },
                        {
                            key: 'stage',
                            label: t('Phase'),
                            filter: true,
                            value: (r) => r.stage,
                            render: (r) => (
                                <span className="rep-phase">
                                    {t(
                                        r.stage === 'Active'
                                            ? 'Active project'
                                            : r.stage,
                                    )}
                                </span>
                            ),
                        },
                        {
                            key: 'tasks',
                            label: t('Completion'),
                            value: (r) =>
                                r.all ? Math.round((r.done * 100) / r.all) : 0,
                            align: 'right',
                            render: (r) => (
                                <span className="rep-completion">
                                    <strong>
                                        {r.all
                                            ? formatter.percent(r.done / r.all)
                                            : '—'}
                                    </strong>
                                    <span className="rep-completion-detail">
                                        {t(':done / :all tasks', {
                                            done: formatter.number(r.done),
                                            all: formatter.number(r.all),
                                        })}
                                    </span>
                                    <SegmentMeter
                                        continuous
                                        value={
                                            r.all ? (r.done / r.all) * 100 : 0
                                        }
                                        color="var(--ws-delivery)"
                                    />
                                </span>
                            ),
                        },
                        {
                            key: 'support',
                            label: t('Open tickets'),
                            value: (r) => r.tickets,
                            align: 'right',
                        },
                        ...(links.finance
                            ? [
                                  {
                                      key: 'received',
                                      label: t('Received'),
                                      align: 'right' as const,
                                      value: (r: ProjectResult) => r.paid ?? '',
                                      render: (r: ProjectResult) =>
                                          r.paid === null
                                              ? '—'
                                              : formatter.money(r.paid),
                                  },
                              ]
                            : []),
                    ]}
                    actions={(r) => [
                        {
                            icon: actionIcons.project,
                            label: t('Open project'),
                            run: () => go(`delivery?open=${r.id}`),
                        },
                        ...(links.board
                            ? [
                                  {
                                      icon: actionIcons.board,
                                      label: t('Sprint board'),
                                      run: () =>
                                          go(
                                              `delivery?view=board&open=${r.id}`,
                                          ),
                                  },
                              ]
                            : []),
                        ...(links.finance
                            ? [
                                  {
                                      icon: actionIcons.invoice,
                                      label: t('View invoices'),
                                      run: () => go(`finance?open=${r.id}`),
                                  },
                              ]
                            : []),
                        ...(links.documents
                            ? [
                                  {
                                      icon: actionIcons.draft,
                                      label: t('Draft progress report'),
                                      run: () =>
                                          go(
                                              `documents?title=${encodeURIComponent(r.name + ' · Progress report')}&kind=report&body=${encodeURIComponent('Due · ' + formatter.date(r.due) + '\n\nCompleted tasks · ' + r.done + ' of ' + r.all + '\n\nOpen tickets · ' + r.tickets)}`,
                                          ),
                                  },
                              ]
                            : []),
                    ]}
                />
            </div>
        </>
    );
}
