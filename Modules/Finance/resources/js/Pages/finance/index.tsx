import { Head } from '@inertiajs/react';
import {
    BookOpenCheck,
    CalendarDays,
    ChartNoAxesCombined,
    Globe2,
    Landmark,
    LayoutDashboard,
    ListTree,
    NotebookTabs,
    ReceiptText,
    Scale,
    Wrench,
} from 'lucide-react';
import { WorkspaceNav } from '@/components/v11/WorkspaceNav';
import type { WorkspaceItem } from '@/components/v11/WorkspaceNav';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { AssetsSection } from '../../Components/finance/AssetsSection';
import { BankingSection } from '../../Components/finance/BankingSection';
import { ChartSection } from '../../Components/finance/ChartSection';
import { InvoicesSection } from '../../Components/finance/InvoicesSection';
import { JournalsSection } from '../../Components/finance/JournalsSection';
import type { JournalsData } from '../../Components/finance/JournalsSection';
import { LedgerSection } from '../../Components/finance/LedgerSection';
import { OverviewSection } from '../../Components/finance/OverviewSection';
import { PeriodsSection } from '../../Components/finance/PeriodsSection';
import { ReportsSection } from '../../Components/finance/ReportsSection';
import { TrialBalanceSection } from '../../Components/finance/TrialBalanceSection';
import { financeUrl } from '../../Components/finance/books';
import type {
    Billing,
    Ctx,
    FinanceShared,
} from '../../Components/finance/types';
import '../../../css/books.css';
import '../../../css/finance.css';

type Props = FinanceShared & { data: Record<string, unknown> };

export default function FinanceIndex(props: Props) {
    const f = useFormat();
    const { t } = useT();
    const titles: Record<string, string> = {
        overview: t('Overview'),
        banking: t('Bank and cash'),
        invoices: t('Invoices'),
        journals: t('Journals'),
        ledger: t('General ledger'),
        'trial-balance': t('Trial balance'),
        chart: t('Chart of accounts'),
        assets: t('Fixed assets'),
        periods: t('Periods'),
        reports: t('Reports'),
    };
    const { organization, entity, section, data } = props;
    const work = '/work/' + organization.slug;
    const base = work + '/finance';
    const href = (s: string) => financeUrl(base, entity.id, s);
    const nav = (
        label: string,
        s: string,
        icon: WorkspaceItem['icon'],
    ): WorkspaceItem => ({ label, href: href(s), icon, active: section === s });
    const items: WorkspaceItem[] = [
        nav(titles['overview'], 'overview', LayoutDashboard),
        nav(titles['banking'], 'banking', Landmark),
        nav(titles['invoices'], 'invoices', ReceiptText),
        nav(titles['journals'], 'journals', BookOpenCheck),
        nav(titles['ledger'], 'ledger', NotebookTabs),
        nav(titles['trial-balance'], 'trial-balance', Scale),
        nav(titles['chart'], 'chart', ListTree),
        nav(titles['assets'], 'assets', Wrench),
        nav(titles['periods'], 'periods', CalendarDays),
        nav(titles['reports'], 'reports', ChartNoAxesCombined),
    ];
    const footer: WorkspaceItem[] = [
        {
            label: t('Country rules'),
            href: work + '/jurisdictions',
            icon: Globe2,
        },
    ];
    const billing = (data as { billing?: Billing }).billing;
    const ctx: Ctx | null = billing
        ? {
              organization,
              canManage: props.canManage,
              billing,
              base,
              work,
              entityId: entity.id,
          }
        : null;
    const period = props.period;

    return (
        <div className="op fw-root" data-workspace="finance">
            <Head
                title={`${t('Finance')} · ${titles[section] ?? titles.overview}`}
            />
            <WorkspaceNav
                storageKey={`fin-nav:${props.meId}:${organization.id}`}
                label={t('Finance navigation')}
                items={items}
                footer={footer}
                switcher={
                    props.entities.length > 1
                        ? {
                              label: t('Switch legal entity'),
                              current: String(entity.id),
                              all: {
                                  label: t('Country rules'),
                                  href: work + '/jurisdictions',
                              },
                              choices: props.entities.map((e) => ({
                                  id: String(e.id),
                                  code: e.country,
                                  name: e.name,
                                  stage: e.isPrimary ? 'primary' : 'other',
                                  href: financeUrl(base, e.id, section),
                              })),
                          }
                        : undefined
                }
            >
                <div className="fw-page">
                    <div className="fw-head">
                        <div>
                            <h1>{titles[section] ?? titles.overview}</h1>
                            <div className="fw-facts">
                                <span>{entity.name}</span>
                                <span>·</span>
                                <span>{entity.country}</span>
                                <span>·</span>
                                <span>{entity.currency}</span>
                                <span>·</span>
                                <span>{props.rules.name}</span>
                                {period ? (
                                    <span
                                        className="fw-chip"
                                        data-tone={
                                            period.status === 'open'
                                                ? 'good'
                                                : 'warn'
                                        }
                                    >
                                        {f.monthYear(period.starts)} ·{' '}
                                        {period.status === 'open'
                                            ? t('Period open')
                                            : t('Period closed')}
                                    </span>
                                ) : (
                                    <span className="fw-chip" data-tone="warn">
                                        {t('No open period today')}
                                    </span>
                                )}
                            </div>
                        </div>
                        <div
                            id="workspace-section-action"
                            className="fw-actions"
                        />
                    </div>
                    {section === 'overview' && (
                        <OverviewSection
                            shared={props}
                            base={base}
                            data={data as never}
                        />
                    )}
                    {section === 'banking' && (
                        <BankingSection
                            shared={props}
                            base={base}
                            data={data as never}
                        />
                    )}
                    {section === 'invoices' && ctx && (
                        <InvoicesSection ctx={ctx} />
                    )}
                    {section === 'journals' && (
                        <JournalsSection
                            shared={props}
                            base={base}
                            data={data as unknown as JournalsData}
                        />
                    )}
                    {section === 'ledger' && (
                        <LedgerSection
                            shared={props}
                            base={base}
                            data={data as never}
                        />
                    )}
                    {section === 'trial-balance' && (
                        <TrialBalanceSection
                            shared={props}
                            base={base}
                            data={data as never}
                        />
                    )}
                    {section === 'chart' && (
                        <ChartSection
                            shared={props}
                            base={base}
                            data={data as never}
                        />
                    )}
                    {section === 'assets' && (
                        <AssetsSection shared={props} data={data as never} />
                    )}
                    {section === 'periods' && (
                        <PeriodsSection
                            shared={props}
                            base={base}
                            data={data as never}
                        />
                    )}
                    {section === 'reports' && ctx && (
                        <ReportsSection ctx={ctx} />
                    )}
                </div>
            </WorkspaceNav>
        </div>
    );
}
