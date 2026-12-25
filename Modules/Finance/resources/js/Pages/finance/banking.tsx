import {
    FinanceFrame,
    financeBase,
    type FinancePageProps,
} from '../../Components/finance/FinanceFrame';
import { CurrencyReportNotice } from '../../Components/finance/CurrencyReportNotice';
import {
    BankComparisonOnly,
    type ComparisonBank,
} from '../../Components/finance/BankStatementComparison';
import { BankingSection } from '../../Components/finance/BankingSection';
import { ProviderClearingPanel } from '../../Components/finance/ProviderClearingPanel';
import { financeUrl } from '../../Components/finance/books';
import { TabList } from '@/components/design-system/TabList';
import { useT } from '@/lib/i18n';

export default function FinanceBanking(props: FinancePageProps) {
    const base = financeBase(props);
    const { entity, data, reportIssue } = props;
    const { t } = useT();
    const clearing = data?.bankingView === 'provider-clearing';
    return (
        <FinanceFrame props={props}>
            <div className="ew-tab-frame">
                <TabList
                    id="banking-settings"
                    label={t('Bank and cash')}
                    attached
                    currentPage
                    value={clearing ? 'clearing' : 'banking'}
                    items={[
                        {
                            id: 'banking',
                            label: t('Bank and cash'),
                            href: financeUrl(base, entity.id, 'banking'),
                            panelId: 'banking-settings-panel',
                        },
                        {
                            id: 'clearing',
                            label: t('Provider clearing'),
                            href: financeUrl(base, entity.id, 'banking', {
                                view: 'provider-clearing',
                            }),
                            panelId: 'banking-settings-panel',
                        },
                    ]}
                />
                <div
                    className="ew-tab-panel"
                    id="banking-settings-panel"
                    role="tabpanel"
                    aria-labelledby={
                        'banking-settings-tab-' +
                        (clearing ? 'clearing' : 'banking')
                    }
                >
                    {clearing && (
                        <ProviderClearingPanel
                            key={entity.id}
                            base={base}
                            entity={entity.id}
                            today={props.today}
                        />
                    )}
                    {!clearing && reportIssue && (
                        <CurrencyReportNotice
                            issue={reportIssue}
                            base={base}
                            entity={entity}
                        />
                    )}
                    {!clearing &&
                        reportIssue &&
                        props.canManage &&
                        Array.isArray(data?.comparisonAccounts) && (
                            <BankComparisonOnly
                                key={entity.id}
                                base={base}
                                entity={entity.id}
                                banks={
                                    data.comparisonAccounts as ComparisonBank[]
                                }
                                availability={
                                    data.comparisonAvailability === 'available'
                                        ? 'available'
                                        : 'requires_postgresql'
                                }
                            />
                        )}
                    {!clearing && data && !reportIssue && (
                        <BankingSection
                            shared={props}
                            base={base}
                            data={data as never}
                        />
                    )}
                </div>
            </div>
        </FinanceFrame>
    );
}
