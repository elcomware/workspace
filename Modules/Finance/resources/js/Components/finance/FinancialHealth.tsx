import type { FinanceSummary } from '../../lib/finance-summary';
import { ChevronRight, Landmark, Layers3, Scale, Wallet } from 'lucide-react';
import { HelpTip } from '@/components/design-system/HelpTip';
import {
    percent,
    shortMoney,
    classes,
    Statement,
    type Line,
} from './report-lines';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';

export function Health({
    s,
    jump,
}: {
    s: FinanceSummary;
    jump: (key: string) => void;
}) {
    const formatter = useFormat();
    const { t } = useT();
    const categories: [string, number][] = [
        ['Operating revenue', s.revenue],
        ['Direct costs', s.movement.direct],
        [
            'Operating expenses',
            s.movement.overhead + s.movement.payroll + s.movement.wear,
        ],
        ['Interest and tax', s.movement.interest + s.movement.tax],
        ['Net profit', s.profit],
    ];
    const max = Math.max(1, ...categories.map(([, n]) => Math.abs(n)));

    return (
        <>
            <div className="suite-stats fin-stats">
                <button
                    type="button"
                    className="fin-stat"
                    onClick={() => jump('Posted cash movements')}
                >
                    <span>
                        <Wallet size={17} aria-hidden="true" />
                        {t('Posted cash movements')}
                        <ChevronRight size={15} aria-hidden="true" />
                    </span>
                    <small>{t('Open posted report')}</small>
                </button>
                {(
                    [
                        ['Working capital', s.working, Scale, 'Balance sheet'],
                        ['Closing equity', s.equity, Landmark, 'Balance sheet'],
                        ['Net profit', s.profit, Layers3, 'Income statement'],
                    ] as const
                ).map(([label, n, Icon, page]) => (
                    <button
                        key={label}
                        onClick={() => jump(page)}
                        className="fin-stat"
                    >
                        <span>
                            <Icon size={17} />
                            {label}
                            <ChevronRight size={15} />
                        </span>
                        <strong className={classes(n)}>
                            {shortMoney(formatter, n)}
                        </strong>
                        <small>FCFA · {page}</small>
                    </button>
                ))}
            </div>
            <div className="suite-grid">
                <Statement
                    title="Near-term position"
                    items={[
                        ['Trade receivables', s.receivable],
                        ...(s.providerClearing
                            ? [
                                  [
                                      'Funds with payment providers',
                                      s.providerClearing,
                                  ] as Line,
                              ]
                            : []),
                        ['Current assets', s.currentAssets],
                        ['Current liabilities', s.currentLiabilities],
                        ['Working capital', s.working, true],
                    ]}
                />
                <section className="suite-card">
                    <div className="suite-head">
                        <h3>Where revenue goes</h3>
                        <small>FCFA</small>
                    </div>
                    {categories.map(([label, n], i) => (
                        <div key={label} className="fin-bar">
                            <div>
                                {label}
                                <strong className={classes(n)}>
                                    {shortMoney(formatter, n)}
                                </strong>
                            </div>
                            <span>
                                <i
                                    className={
                                        n < 0
                                            ? 'loss'
                                            : i === 0 || i === 4
                                              ? 'primary'
                                              : ''
                                    }
                                    style={{
                                        width: (Math.abs(n) * 100) / max + '%',
                                    }}
                                />
                            </span>
                        </div>
                    ))}
                </section>
            </div>
            <div>
                <section className="suite-card">
                    <div className="suite-head">
                        <div className="suite-row">
                            <h3>Key ratios</h3>
                            <HelpTip label="Key ratios">
                                The current ratio compares current assets with
                                current liabilities. Net margin shows profit as
                                a share of revenue. Debt to equity compares
                                borrowing with equity. A dash means the
                                denominator is zero or negative.
                            </HelpTip>
                        </div>
                        <button
                            className="suite-btn"
                            onClick={() => jump('Ratios')}
                        >
                            All ratios <ChevronRight size={14} />
                        </button>
                    </div>
                    {s.ratios
                        .filter((v) =>
                            [
                                'Current ratio',
                                'Net margin',
                                'Debt to equity',
                            ].includes(v.id),
                        )
                        .map((v) => (
                            <div className="fin-pair" key={v.id}>
                                {v.id}
                                <strong>
                                    {percent(formatter, v.value, v.unit)}
                                </strong>
                            </div>
                        ))}
                </section>
            </div>
        </>
    );
}
