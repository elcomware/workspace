import { Head, router, usePage } from '@inertiajs/react';
import { FinancialConfigurationReview } from '@/components/v11/FinancialConfigurationReview';
import {
    closeReviewTarget,
    reviewTarget,
} from '@/lib/configuration-review-target';
import { ChartNoAxesCombined } from 'lucide-react';
import { Combobox } from '@/components/v11/Controls';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { AssetsSection } from '../../Components/finance/AssetsSection';
import {
    BankComparisonOnly,
    type ComparisonBank,
} from '../../Components/finance/BankStatementComparison';
import { BankingSection } from '../../Components/finance/BankingSection';
import { ChartSection } from '../../Components/finance/ChartSection';
import {
    CurrencyReportNotice,
    type CurrencyReportIssue,
} from '../../Components/finance/CurrencyReportNotice';
import { InvoicesSection } from '../../Components/finance/InvoicesSection';
import { JournalsSection } from '../../Components/finance/JournalsSection';
import type { JournalsData } from '../../Components/finance/JournalsSection';
import {
    LedgerSection,
    type LedgerData,
} from '../../Components/finance/LedgerSection';
import { OverviewSection } from '../../Components/finance/OverviewSection';
import { PeriodsSection } from '../../Components/finance/PeriodsSection';
import { ReportsSection } from '../../Components/finance/ReportsSection';
import {
    TrialBalanceSection,
    type TrialBalanceData,
} from '../../Components/finance/TrialBalanceSection';
import { financeUrl } from '../../Components/finance/books';
import type {
    Billing,
    Ctx,
    FinanceShared,
} from '../../Components/finance/types';
import '../../../css/books.css';
import '../../../css/finance.css';

type Props = FinanceShared & {
    data?: Record<string, unknown> | null;
    reportIssue?: CurrencyReportIssue | null;
};

export default function FinanceIndex(props: Props) {
    const f = useFormat();
    const { t } = useT();
    const { url } = usePage();
    const linkedReview = reviewTarget(url);
    const titles: Record<string, string> = {
        overview: t('Finance overview'),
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
    const { organization, entity, section, data, reportIssue } = props;
    const work = '/work/' + organization.slug;
    const base = work + '/finance';
    const billing = (data as { billing?: Billing } | null | undefined)?.billing;
    const ledgerControls =
        data &&
        Array.isArray(data.accountChoices) &&
        typeof data.from === 'string' &&
        typeof data.to === 'string'
            ? (data as LedgerData)
            : null;
    const trialControls =
        data &&
        typeof data.asAt === 'string' &&
        typeof data.yearStart === 'string' &&
        typeof data.hideEmpty === 'boolean'
            ? (data as TrialBalanceData)
            : null;
    const blockedAggregate =
        reportIssue &&
        (['overview', 'banking', 'chart'].includes(section) ||
            (section === 'ledger' && !ledgerControls) ||
            (section === 'trial-balance' && !trialControls));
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
    const showPostingPeriod = !['ledger', 'trial-balance', 'reports'].includes(
        section,
    );

    return (
        <div className="op fw-root" data-workspace="finance">
            <Head
                title={`${t('Finance')} · ${titles[section] ?? titles.overview}`}
            />
            <div className="fw-page">
                <div className="fw-head">
                    <div className="fw-heading">
                        <span className="v-icon-tile fw-head-icon">
                            <ChartNoAxesCombined size={23} aria-hidden="true" />
                        </span>
                        <div className="fw-heading-text">
                            <h1>{titles[section] ?? titles.overview}</h1>
                            <div className="fw-facts">
                                {props.entities.length > 1 ? (
                                    <>
                                        <span className="fw-noprint">
                                            <Combobox
                                                label={t('Switch legal entity')}
                                                value={entity.id}
                                                options={props.entities.map(
                                                    (e) => ({
                                                        value: e.id,
                                                        label: e.name,
                                                    }),
                                                )}
                                                onChange={(next) =>
                                                    router.get(
                                                        financeUrl(
                                                            base,
                                                            Number(next),
                                                            section,
                                                        ),
                                                    )
                                                }
                                            />
                                        </span>
                                        <span className="fw-print-only">
                                            {entity.name}
                                        </span>
                                    </>
                                ) : (
                                    <span>{entity.name}</span>
                                )}
                                <span>{entity.country}</span>
                                <span>{entity.currency}</span>
                                <span>{props.rules.name}</span>
                                {showPostingPeriod &&
                                    (period ? (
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
                                        <span
                                            className="fw-chip"
                                            data-tone="warn"
                                        >
                                            {t('No open period today')}
                                        </span>
                                    ))}
                            </div>
                        </div>
                    </div>
                    <div id="workspace-section-action" className="fw-actions" />
                </div>
                {blockedAggregate && (
                    <CurrencyReportNotice
                        issue={reportIssue}
                        base={base}
                        entity={entity}
                    />
                )}
                {section === 'overview' && data && !reportIssue && (
                    <OverviewSection
                        shared={props}
                        base={base}
                        data={data as never}
                    />
                )}
                {section === 'banking' &&
                    reportIssue &&
                    props.canManage &&
                    Array.isArray(data?.comparisonAccounts) && (
                        <BankComparisonOnly
                            key={entity.id}
                            base={base}
                            entity={entity.id}
                            banks={data.comparisonAccounts as ComparisonBank[]}
                            availability={
                                data.comparisonAvailability === 'available'
                                    ? 'available'
                                    : 'requires_postgresql'
                            }
                        />
                    )}
                {section === 'banking' && data && !reportIssue && (
                    <BankingSection
                        shared={props}
                        base={base}
                        data={data as never}
                    />
                )}
                {section === 'invoices' && ctx && (
                    <InvoicesSection ctx={ctx} entity={entity} />
                )}
                {section === 'invoices' &&
                    ctx?.canManage &&
                    linkedReview?.entityId === entity.id && (
                        <FinancialConfigurationReview
                            key={`${entity.id}:${linkedReview.versionId}`}
                            endpoint={`${base}/tax-estimate-policies/${linkedReview.versionId}/review`}
                            entity={entity}
                            versionId={linkedReview.versionId}
                            today={props.today}
                            close={() => closeReviewTarget(url)}
                        />
                    )}
                {section === 'journals' && data && (
                    <JournalsSection
                        shared={props}
                        base={base}
                        data={data as unknown as JournalsData}
                    />
                )}
                {section === 'ledger' && ledgerControls && (
                    <LedgerSection
                        shared={props}
                        base={base}
                        data={ledgerControls}
                        reportIssue={reportIssue}
                    />
                )}
                {section === 'trial-balance' && trialControls && (
                    <TrialBalanceSection
                        shared={props}
                        base={base}
                        data={trialControls}
                        reportIssue={reportIssue}
                    />
                )}
                {section === 'chart' && data && !reportIssue && (
                    <ChartSection
                        shared={props}
                        base={base}
                        data={data as never}
                    />
                )}
                {section === 'assets' && data && (
                    <AssetsSection shared={props} data={data as never} />
                )}
                {section === 'periods' && data && (
                    <PeriodsSection
                        shared={props}
                        base={base}
                        data={data as never}
                    />
                )}
                {section === 'reports' && (
                    <ReportsSection
                        ctx={ctx}
                        entity={entity}
                        base={base}
                        today={props.today}
                        reportView={data?.reportView}
                    />
                )}
            </div>
        </div>
    );
}
