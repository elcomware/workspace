import { Link } from '@inertiajs/react';
import { CircleAlert, FileText } from 'lucide-react';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { financeUrl } from './books';
import '@Modules/Finance/resources/css/currency-report-notice.css';

type LedgerRangeIssue = {
    code: 'invalid_ledger_range';
    entityId: number;
    accountId: number | null;
    from: string;
    through: string;
};

export type CurrencyReportIssue =
    | LedgerRangeIssue
    | {
          code: 'accounting_year_not_recorded';
          entityId: number;
          accountId: number | null;
          from: null;
          through: string;
      }
    | {
          code: 'posted_currency_mismatch';
          entityId: number;
          expectedCurrency: string;
          currencies: string[];
          from: string | null;
          through: string;
          accountId: number | null;
      };

export function CurrencyReportNotice({
    issue,
    base,
    entity,
    accountLabel,
}: {
    issue: CurrencyReportIssue;
    base: string;
    entity: { id: number; name: string };
    accountLabel?: string;
}) {
    const f = useFormat();
    const { t } = useT();
    if (issue.code === 'invalid_ledger_range')
        return (
            <Panel
                className="fw-currency-report"
                title={t('Check the ledger dates')}
            >
                <p role="alert">
                    {t(
                        'Choose a valid start and end date, with the start no later than the end.',
                    )}
                </p>
            </Panel>
        );

    if (issue.code === 'accounting_year_not_recorded')
        return (
            <Panel
                className="fw-currency-report"
                title={t('Accounting year not recorded')}
            >
                <p role="alert">
                    {t(
                        'No accounting year is recorded for this date. Choose a start date to run the report.',
                    )}
                </p>
            </Panel>
        );

    const account = issue.accountId ?? undefined;
    const sameEntity = entity.id === issue.entityId;
    return (
        <Panel
            className="fw-currency-report"
            title={
                <span className="fw-currency-report-title">
                    <CircleAlert size={18} aria-hidden="true" />
                    {t('Combined amounts unavailable')}
                </span>
            }
            actions={
                sameEntity && (
                    <Link
                        className="v-button v-secondary v-size-md fw-noprint"
                        href={financeUrl(base, entity.id, 'journals', {
                            account,
                        })}
                    >
                        <FileText size={15} aria-hidden="true" />
                        {t('Open original journal entries')}
                    </Link>
                )
            }
        >
            <p role="alert">
                {t(
                    'Posted entries use a different currency from this entity. No combined amounts were calculated or converted.',
                )}
            </p>
            {sameEntity && (
                <dl className="fw-currency-report-facts">
                    <div>
                        <dt>{t('Legal entity')}</dt>
                        <dd>{entity.name}</dd>
                    </div>
                    <div>
                        <dt>{t('Entity currency')}</dt>
                        <dd>{issue.expectedCurrency}</dd>
                    </div>
                    <div>
                        <dt>{t('Other posted currencies')}</dt>
                        <dd>{issue.currencies.join(', ')}</dd>
                    </div>
                    <div>
                        <dt>{t('Dates checked')}</dt>
                        <dd>
                            {issue.from
                                ? t(':from to :to', {
                                      from: f.date(issue.from),
                                      to: f.date(issue.through),
                                  })
                                : t('Opening history through :date', {
                                      date: f.date(issue.through),
                                  })}
                        </dd>
                    </div>
                    {account !== undefined && (
                        <div>
                            <dt>{t('Account')}</dt>
                            <dd>
                                {accountLabel ??
                                    t('Account :number', { number: account })}
                            </dd>
                        </div>
                    )}
                </dl>
            )}
            <p className="fw-empty">
                {t(
                    'Journal entries stay readable in their original currencies. Opening history can affect later balances.',
                )}
            </p>
        </Panel>
    );
}
