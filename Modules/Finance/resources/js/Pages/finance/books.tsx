import {
    FinanceFrame,
    financeBase,
    type FinancePageProps,
} from '../../Components/finance/FinanceFrame';
import { AssetsSection } from '../../Components/finance/AssetsSection';
import { ChartSection } from '../../Components/finance/ChartSection';
import { CurrencyReportNotice } from '../../Components/finance/CurrencyReportNotice';
import {
    JournalsSection,
    type JournalsData,
} from '../../Components/finance/JournalsSection';
import {
    LedgerSection,
    type LedgerData,
} from '../../Components/finance/LedgerSection';
import { PeriodsSection } from '../../Components/finance/PeriodsSection';
import {
    TrialBalanceSection,
    type TrialBalanceData,
} from '../../Components/finance/TrialBalanceSection';

export default function FinanceBooks(props: FinancePageProps) {
    const base = financeBase(props);
    const { entity, section, data, reportIssue } = props;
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
        (section === 'chart' ||
            (section === 'ledger' && !ledgerControls) ||
            (section === 'trial-balance' && !trialControls));
    return (
        <FinanceFrame props={props}>
            {blockedAggregate && (
                <CurrencyReportNotice
                    issue={reportIssue}
                    base={base}
                    entity={entity}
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
                <ChartSection shared={props} base={base} data={data as never} />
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
        </FinanceFrame>
    );
}
