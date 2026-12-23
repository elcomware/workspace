import {
    FinanceFrame,
    financeBase,
    type FinancePageProps,
} from '../../Components/finance/FinanceFrame';
import { IncomeStatementSection } from '../../Components/finance/IncomeStatementSection';
import { ReportNavigation } from '../../Components/finance/ReportNavigation';

export default function FinanceIncomeReport(props: FinancePageProps) {
    const base = financeBase(props);

    return (
        <FinanceFrame props={props}>
            <div className="suite fin-desk fw-reports">
                <ReportNavigation base={base} view="income" />
                <IncomeStatementSection
                    key={props.entity.id}
                    entityId={props.entity.id}
                    base={base}
                    today={props.today}
                />
            </div>
        </FinanceFrame>
    );
}
