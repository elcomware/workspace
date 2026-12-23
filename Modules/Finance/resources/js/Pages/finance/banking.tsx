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

export default function FinanceBanking(props: FinancePageProps) {
    const base = financeBase(props);
    const { entity, data, reportIssue } = props;
    return (
        <FinanceFrame props={props}>
            {reportIssue && (
                <CurrencyReportNotice
                    issue={reportIssue}
                    base={base}
                    entity={entity}
                />
            )}
            {reportIssue &&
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
            {data && !reportIssue && (
                <BankingSection
                    shared={props}
                    base={base}
                    data={data as never}
                />
            )}
        </FinanceFrame>
    );
}
