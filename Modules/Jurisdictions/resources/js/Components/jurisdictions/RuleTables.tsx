import { useT } from '@/lib/i18n';
import { CalendarClock, ReceiptText } from 'lucide-react';
import { useFormat } from '@/lib/format';
import { frequencyName, packChip, taxKindName } from './presentation';
import type { ObligationRow, Pack, TaxRateRow } from './types';

export function TaxRatesSection({
    taxRates,
    pack,
}: {
    taxRates: TaxRateRow[];
    pack: Pack;
}) {
    const { t } = useT();
    const f = useFormat();
    return (
        <section className="jpk-section">
            <div className="jpk-section-head">
                <span className="v-icon-tile is-sm">
                    <ReceiptText size={14} />
                </span>
                <h3>{t('Tax rates')}</h3>
            </div>
            {taxRates.length === 0 ? (
                <p className="jpk-muted">{t('No tax rates set up yet.')}</p>
            ) : (
                <ul className="jpk-rules">
                    {taxRates.map((row) => (
                        <li key={row.code} className="jpk-rule">
                            <div className="jpk-rule-main">
                                <strong className="jpk-rule-rate">
                                    {row.rate === null ? (
                                        <span className="jpk-muted">
                                            {t('Needs setup')}
                                        </span>
                                    ) : (
                                        f.percent(Number(row.rate) / 100)
                                    )}
                                </strong>
                                {packChip(t, pack)}
                            </div>
                            <div className="jpk-rule-body">
                                <strong>{row.name}</strong>
                                <p className="jpk-rule-meta">
                                    {taxKindName(t, row.kind)} ·{' '}
                                    {row.effective_from
                                        ? t('Valid from :date', {
                                              date: f.date(row.effective_from),
                                          })
                                        : t('Start date needs setup')}
                                </p>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

export function FilingObligationsSection({
    obligations,
}: {
    obligations: ObligationRow[];
}) {
    const { t } = useT();
    return (
        <section className="jpk-section">
            <div className="jpk-section-head">
                <span className="v-icon-tile is-sm">
                    <CalendarClock size={14} />
                </span>
                <h3>{t('Filing obligations')}</h3>
            </div>
            {obligations.length === 0 ? (
                <p className="jpk-muted">
                    {t('No filing obligations set up yet.')}
                </p>
            ) : (
                <ul className="jpk-rules">
                    {obligations.map((row) => (
                        <li
                            key={`${row.pack_code}:${row.code}`}
                            className="jpk-rule"
                        >
                            <div className="jpk-rule-body">
                                <strong>{row.name}</strong>
                                <p className="jpk-rule-meta">
                                    {row.frequency
                                        ? frequencyName(t, row.frequency)
                                        : t('Frequency needs setup')}{' '}
                                    ·{' '}
                                    {t('Authority: :name · Due: :date', {
                                        name: row.authority ?? t('needs setup'),
                                        date: row.due_rule ?? t('needs setup'),
                                    })}
                                </p>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
