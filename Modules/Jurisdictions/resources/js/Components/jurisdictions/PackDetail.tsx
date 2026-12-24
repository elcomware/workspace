import { useT } from '@/lib/i18n';
import { BookOpen, CircleAlert, Scale, ShieldCheck } from 'lucide-react';
import { Fragment } from 'react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { AccountTree } from './AccountTree';
import { packChip, kindName } from './presentation';
import { FilingObligationsSection, TaxRatesSection } from './RuleTables';
import type { Pack, ReviewEntity, SelectedPack } from './types';

export function PackDetail({
    selected,
    packs,
    canRecordReview,
    entity,
    onVerify,
}: {
    selected: SelectedPack;
    packs: Pack[];
    canRecordReview: boolean;
    entity: ReviewEntity | null;
    onVerify: () => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const packName = (code: string | null) =>
        code ? (packs.find((p) => p.code === code)?.name ?? code) : t('None');

    const review = selected.review;
    const matchesEntity =
        entity?.packCode === selected.summary.code &&
        entity.country === selected.summary.country &&
        selected.summary.kind === 'country';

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
                    {canRecordReview && (
                        <Button variant="primary" size="sm" onClick={onVerify}>
                            <ShieldCheck size={14} />
                            {t('Record a review')}
                        </Button>
                    )}
                </div>
            </div>

            <div className="jpk-notice" role="note">
                <CircleAlert size={16} aria-hidden="true" />
                <span>
                    {t('Recorded review does not establish legal compliance.')}
                </span>
            </div>

            {matchesEntity && entity && (
                <section
                    className="jpk-section"
                    aria-labelledby="jpk-entity-review"
                >
                    <div className="jpk-section-head">
                        <h3 id="jpk-entity-review">
                            {t('Latest entity review')}
                        </h3>
                        <span className="jpk-muted">{entity.name}</span>
                    </div>
                    {review ? (
                        <>
                            <dl className="jpk-summary">
                                <div className="jpk-fact">
                                    <dt>{t('Recorded on')}</dt>
                                    <dd>{f.dateTime(review.recordedAt)}</dd>
                                </div>
                                <div className="jpk-fact">
                                    <dt>{t('Effective from')}</dt>
                                    <dd>{f.date(review.effectiveFrom)}</dd>
                                </div>
                                <div className="jpk-fact">
                                    <dt>{t('Effective to')}</dt>
                                    <dd>
                                        {review.effectiveTo
                                            ? f.date(review.effectiveTo)
                                            : t('No end recorded')}
                                    </dd>
                                </div>
                                <div className="jpk-fact">
                                    <dt>{t('Review dates')}</dt>
                                    <dd>
                                        {review.intervalState === 'current'
                                            ? t('Within recorded dates')
                                            : review.intervalState === 'future'
                                              ? t('Not yet effective')
                                              : t('Recorded period ended')}
                                    </dd>
                                </div>
                                <div className="jpk-fact jpk-review-source">
                                    <dt>{t('Source citation')}</dt>
                                    <dd>{review.sourceReference}</dd>
                                </div>
                            </dl>
                            {review.referenceChanged && (
                                <p className="jpk-muted">
                                    {t(
                                        'The reference rules changed after this review.',
                                    )}
                                </p>
                            )}
                        </>
                    ) : (
                        <p className="jpk-muted">
                            {t('No review recorded for this entity.')}
                        </p>
                    )}
                </section>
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
