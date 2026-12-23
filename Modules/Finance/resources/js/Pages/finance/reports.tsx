import {
    FinanceFrame,
    financeBase,
    financeContext,
    type FinancePageProps,
} from '../../Components/finance/FinanceFrame';
import { ReportsSection } from '../../Components/finance/ReportsSection';

export default function FinanceReports(props: FinancePageProps) {
    return (
        <FinanceFrame props={props}>
            <ReportsSection
                ctx={financeContext(props)}
                entity={props.entity}
                base={financeBase(props)}
                today={props.today}
                reportView={props.data?.reportView}
            />
        </FinanceFrame>
    );
}
