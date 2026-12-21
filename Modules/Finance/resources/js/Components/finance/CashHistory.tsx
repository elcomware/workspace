import type { FinanceSummary } from '../../lib/finance-summary';
import { ArrowDownRight, ArrowUpRight } from 'lucide-react';
import { shortMoney } from './report-lines';
import { useFormat } from '@/lib/format';
import { useState } from 'react';

export function History({ s }: { s: FinanceSummary }) {
    const formatter = useFormat();
    const series = s.months.slice(-6);
    const [pin, select] = useState('');
    const current = series.find((m) => m.id === pin) ?? series.at(-1);
    const peak = Math.max(
        1,
        ...series.map((m) => Math.max(m.inflow, m.outflow)),
    );
    const month = (iso: string) => formatter.monthYear(iso + '-01');

    return (
        <section className="suite-card fin-history">
            <div className="suite-head">
                <h3>Cash movements</h3>
                <small>Last six active months · FCFA</small>
            </div>
            {current ? (
                <>
                    <div className="fin-legend">
                        <span>Cash in</span>
                        <span>Cash out</span>
                    </div>
                    <div className="fin-spark">
                        {series.map((m) => (
                            <button
                                type="button"
                                key={m.id}
                                aria-pressed={current.id === m.id}
                                onClick={() => select(m.id)}
                                onFocus={() => select(m.id)}
                                aria-label={
                                    month(m.id) +
                                    ' · cash in ' +
                                    formatter.money(m.inflow) +
                                    ' · cash out ' +
                                    formatter.money(m.outflow)
                                }
                            >
                                <span className="fin-bars">
                                    <i
                                        style={{
                                            height:
                                                (m.inflow / peak) * 100 + '%',
                                        }}
                                    />
                                    <i
                                        style={{
                                            height:
                                                (m.outflow / peak) * 100 + '%',
                                        }}
                                    />
                                </span>
                                <small>{month(m.id)}</small>
                            </button>
                        ))}
                    </div>
                    <div className="fin-reading" aria-live="polite">
                        <span>{month(current.id)}</span>
                        <span>
                            <ArrowUpRight size={15} />
                            {shortMoney(formatter, current.inflow)} in
                        </span>
                        <span>
                            <ArrowDownRight size={15} />
                            {shortMoney(formatter, current.outflow)} out
                        </span>
                        <span>
                            Closing{' '}
                            <strong>
                                {shortMoney(formatter, current.close)}
                            </strong>
                        </span>
                    </div>
                </>
            ) : (
                <p>No activity recorded during this period.</p>
            )}
        </section>
    );
}
