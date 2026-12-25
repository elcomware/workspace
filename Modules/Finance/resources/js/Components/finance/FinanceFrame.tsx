import { Head, router } from '@inertiajs/react';
import { ChartNoAxesCombined } from 'lucide-react';
import type { ReactNode } from 'react';
import { Combobox } from '@/components/design-system/Controls';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { financeUrl } from './books';
import type { Billing, Ctx, FinanceShared } from './types';
import type { CurrencyReportIssue } from './CurrencyReportNotice';
import '@Modules/Finance/resources/css/books.css';
import '@Modules/Finance/resources/css/finance.css';

export type FinancePageProps = FinanceShared & {
    data?: Record<string, unknown> | null;
    reportIssue?: CurrencyReportIssue | null;
};

export function financeBase(props: FinancePageProps) {
    return '/work/' + props.organization.slug + '/finance';
}

export function financeContext(props: FinancePageProps): Ctx | null {
    const billing = (props.data as { billing?: Billing } | null | undefined)
        ?.billing;
    return billing
        ? {
              organization: props.organization,
              canManage: props.canManage,
              billing,
              base: financeBase(props),
              work: '/work/' + props.organization.slug,
              entityId: props.entity.id,
          }
        : null;
}

export function FinanceFrame({
    props,
    children,
}: {
    props: FinancePageProps;
    children: ReactNode;
}) {
    const f = useFormat();
    const { t } = useT();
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
    const { entity, section } = props;
    const base = financeBase(props);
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
                <div className="fw-head" data-overview={section === 'overview'}>
                    <div className="fw-heading">
                        <span className="v-icon-tile fw-head-icon">
                            <ChartNoAxesCombined size={23} aria-hidden="true" />
                        </span>
                        <div className="fw-heading-text">
                            <h1
                                className={
                                    section === 'overview'
                                        ? 'ws-overview-title'
                                        : undefined
                                }
                            >
                                {titles[section] ?? titles.overview}
                            </h1>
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
                                                            props.data
                                                                ?.bankingView ===
                                                                'provider-clearing'
                                                                ? {
                                                                      view: 'provider-clearing',
                                                                  }
                                                                : props.data
                                                                        ?.invoiceView ===
                                                                    'order-income-policies'
                                                                  ? {
                                                                        view: 'order-income-policies',
                                                                    }
                                                                  : {},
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
                {children}
            </div>
        </div>
    );
}
