import { CalendarClock, ReceiptText } from 'lucide-react';
import { useFormat } from '@/lib/format';
import { frequencyName, packChip, taxKindName } from './presentation';
import type { ObligationRow, Pack, TaxRateRow } from './types';

const NEEDS_SETUP = <span className="jpk-muted">Needs setup</span>;

export function TaxRatesSection({
    taxRates,
    pack,
}: {
    taxRates: TaxRateRow[];
    pack: Pack;
}) {
    const f = useFormat();
    return (
        <section className="jpk-section">
            <div className="jpk-section-head">
                <span className="v-icon-tile is-sm">
                    <ReceiptText size={14} />
                </span>
                <h3>Tax rates</h3>
            </div>
            {taxRates.length === 0 ? (
                <p className="jpk-muted">No tax rates set up yet.</p>
            ) : (
                <ul className="jpk-rules">
                    {taxRates.map((row) => (
                        <li key={row.code} className="jpk-rule">
                            <div className="jpk-rule-main">
                                <strong className="jpk-rule-rate">
                                    {row.rate === null
                                        ? NEEDS_SETUP
                                        : f.percent(Number(row.rate) / 100)}
                                </strong>
                                {packChip(pack)}
                            </div>
                            <div className="jpk-rule-body">
                                <strong>{row.name}</strong>
                                <p className="jpk-rule-meta">
                                    {taxKindName(row.kind)} ·{' '}
                                    {row.effective_from
                                        ? `Valid from ${f.date(row.effective_from)}`
                                        : 'Start date needs setup'}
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
    return (
        <section className="jpk-section">
            <div className="jpk-section-head">
                <span className="v-icon-tile is-sm">
                    <CalendarClock size={14} />
                </span>
                <h3>Filing obligations</h3>
            </div>
            {obligations.length === 0 ? (
                <p className="jpk-muted">No filing obligations set up yet.</p>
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
                                        ? frequencyName(row.frequency)
                                        : 'Frequency needs setup'}{' '}
                                    · Authority:{' '}
                                    {row.authority ?? 'needs setup'} · Due:{' '}
                                    {row.due_rule ?? 'needs setup'}
                                </p>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
