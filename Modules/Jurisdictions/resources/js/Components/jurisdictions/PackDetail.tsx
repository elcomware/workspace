import { useT } from '@/lib/i18n';
import { BookOpen, CircleAlert, Scale, ShieldCheck } from 'lucide-react';
import { Fragment } from 'react';
import { Button } from '@/components/v11/Button';
import { Panel } from '@/components/v11/Panel';
import { useFormat } from '@/lib/format';
import { AccountTree } from './AccountTree';
import { packChip, kindName } from './presentation';
import { FilingObligationsSection, TaxRatesSection } from './RuleTables';
import type { Pack, SelectedPack } from './types';

export function PackDetail({
    selected,
    packs,
    canVerify,
    onVerify,
}: {
    selected: SelectedPack;
    packs: Pack[];
    canVerify: boolean;
    onVerify: () => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const packName = (code: string | null) =>
        code ? (packs.find((p) => p.code === code)?.name ?? code) : t('None');

    return (
        <Panel className="jpk-stack">
            <div className="jpk-detail-head">
                <div className="jpk-detail-title">
                    <span className="v-icon-tile">
                        <Scale size={18} />
                    </span>
                    <div>
                        <h2>{selected.summary.name}</h2>
                        <p>
                            {kindName(t, selected.summary.kind)} ·{' '}
                            {selected.summary.code}
                        </p>
                    </div>
                </div>
                <div className="jpk-chips">
                    {packChip(t, selected.summary)}
                    {canVerify && (
                        <Button variant="primary" size="sm" onClick={onVerify}>
                            <ShieldCheck size={14} />
                            {t('Mark as checked')}
                        </Button>
                    )}
                </div>
            </div>

            {!selected.summary.verified && (
                <div className="jpk-notice" role="note">
                    <CircleAlert size={16} aria-hidden="true" />
                    <span>
                        {t(
                            'These rules have not been checked by an accountant yet. Check them before using them for real filings.',
                        )}
                    </span>
                </div>
            )}

            {selected.chain.length > 0 && (
                <div className="jpk-path" aria-label={t('Rules path')}>
                    {[...selected.chain].reverse().map((pack, index) => (
                        <Fragment key={pack.code}>
                            {index > 0 && <span aria-hidden="true">→</span>}
                            <strong>{pack.name}</strong>
                        </Fragment>
                    ))}
                </div>
            )}

            <dl className="jpk-summary">
                <div className="jpk-fact">
                    <dt>{t('Framework')}</dt>
                    <dd>
                        {selected.chain.find((p) => p.kind === 'framework')
                            ?.name ?? selected.summary.framework}
                    </dd>
                </div>
                <div className="jpk-fact">
                    <dt>{t('Parent')}</dt>
                    <dd>{packName(selected.summary.parent_code)}</dd>
                </div>
                <div className="jpk-fact">
                    <dt>{t('Currency')}</dt>
                    <dd>
                        {selected.summary.currency ?? (
                            <span className="jpk-muted">
                                {t('Needs setup')}
                            </span>
                        )}
                    </dd>
                </div>
                <div className="jpk-fact">
                    <dt>{t('Source')}</dt>
                    <dd>
                        {selected.summary.source ?? (
                            <span className="jpk-muted">
                                {t('Needs setup')}
                            </span>
                        )}
                    </dd>
                </div>
                <div className="jpk-fact">
                    <dt>{t('Checked by')}</dt>
                    <dd>
                        {selected.summary.verified ? (
                            <>
                                {selected.summary.verified_by ??
                                    t('An accountant')}
                                {selected.summary.verified_at
                                    ? ` · ${f.date(selected.summary.verified_at)}`
                                    : ''}
                            </>
                        ) : (
                            <span className="jpk-muted">
                                {t('Not yet checked')}
                            </span>
                        )}
                    </dd>
                </div>
            </dl>

            <TaxRatesSection
                taxRates={selected.taxRates}
                pack={selected.summary}
            />
            <FilingObligationsSection obligations={selected.obligations} />

            <section className="jpk-section">
                <div className="jpk-section-head">
                    <span className="v-icon-tile is-sm">
                        <BookOpen size={14} />
                    </span>
                    <h3>{t('Chart of accounts')}</h3>
                </div>
                <AccountTree
                    key={selected.summary.code}
                    accounts={selected.accounts}
                />
            </section>
        </Panel>
    );
}
