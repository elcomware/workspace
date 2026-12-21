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

const TITLES: Record<string, string> = {
    overview: 'Overview',
    banking: 'Bank and cash',
    invoices: 'Invoices',
    journals: 'Journals',
    ledger: 'General ledger',
    'trial-balance': 'Trial balance',
    chart: 'Chart of accounts',
    assets: 'Fixed assets',
    periods: 'Periods',
    reports: 'Reports',
};

export default function FinanceIndex(props: Props) {
    const f = useFormat();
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
        nav('Overview', 'overview', LayoutDashboard),
        nav('Bank and cash', 'banking', Landmark),
        nav('Invoices', 'invoices', ReceiptText),
        nav('Journals', 'journals', BookOpenCheck),
        nav('General ledger', 'ledger', NotebookTabs),
        nav('Trial balance', 'trial-balance', Scale),
        nav('Chart of accounts', 'chart', ListTree),
        nav('Fixed assets', 'assets', Wrench),
        nav('Periods', 'periods', CalendarDays),
        nav('Reports', 'reports', ChartNoAxesCombined),
    ];
    const footer: WorkspaceItem[] = [
        { label: 'Country rules', href: work + '/jurisdictions', icon: Globe2 },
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
            <Head title={`Finance · ${TITLES[section] ?? 'Overview'}`} />
            <WorkspaceNav
                storageKey={`fin-nav:${props.meId}:${organization.id}`}
                label="Finance navigation"
                items={items}
                footer={footer}
                switcher={
                    props.entities.length > 1
                        ? {
                              label: 'Switch legal entity',
                              current: String(entity.id),
                              all: {
                                  label: 'Country rules',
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
                            <h1>{TITLES[section] ?? 'Overview'}</h1>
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
                                        {period.status}
                                    </span>
                                ) : (
                                    <span className="fw-chip" data-tone="warn">
                                        No open period today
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
