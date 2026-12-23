import {
    FinanceFrame,
    financeBase,
    type FinancePageProps,
} from '../../Components/finance/FinanceFrame';
import { CurrencyReportNotice } from '../../Components/finance/CurrencyReportNotice';
import { OverviewSection } from '../../Components/finance/OverviewSection';

export default function FinanceIndex(props: FinancePageProps) {
    const base = financeBase(props);
    const { data, reportIssue, entity } = props;
    return (
        <FinanceFrame props={props}>
            {reportIssue && (
                <CurrencyReportNotice
                    issue={reportIssue}
                    base={base}
                    entity={entity}
                />
            )}
            {data && !reportIssue && (
                <OverviewSection
                    shared={props}
                    base={base}
                    data={data as never}
                />
            )}
        </FinanceFrame>
    );
}
