import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Pillar = 'people' | 'process' | 'purpose';
type Pair = { before: string; after: string; delta: string };
type Metric = Pair & {
    pillarDelta: string;
    pillar: Pillar;
    label: string;
    unit: string;
    baseline: string;
    target: string;
    beforeActual: string;
    afterActual: string;
    actualDelta: string;
};
type Section = Pair & {
    pillarDelta: string;
    pillar: Pillar;
    label: { en: string; fr: string };
};
export type Movement =
    | {
          state:
              | 'no_prior'
              | 'unavailable'
              | 'methodology_changed'
              | 'coverage_changed'
              | 'incomplete';
      }
    | {
          state: 'comparable';
          priorRevision: number;
          currentRevision: number;
          coverage: number;
          overallBefore: string;
          overallAfter: string;
          pillars: Record<Pillar, Pair>;
          sections: Section[];
          metrics: Metric[];
      };

const names: Record<Pillar, string> = {
    people: 'B4W People',
    process: 'Process',
    purpose: 'Purpose',
};
const unavailable = {
    no_prior: 'This is the first published revision.',
    unavailable: 'No comparable published revision is available.',
    methodology_changed: 'The scoring rules changed. No movement is shown.',
    coverage_changed: 'The evidence coverage changed. No movement is shown.',
    incomplete: 'Complete evidence is required in both revisions.',
} as const;

export function B4wPublicationMovement({ movement }: { movement: Movement }) {
    const { t, locale } = useT();
    const f = useFormat();
    const trim = (value: string) =>
        value.replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '');
    const format = (value: string) => f.decimal(trim(value));
    const pair = ({ before, after, delta }: Pair) =>
        t(':before to :after; change :delta', {
            before: format(before),
            after: format(after),
            delta: f.decimal(trim(delta), true),
        });

    return (
        <Panel
            title={t('Change since prior publication')}
            actions={
                <HelpTip
                    label={t('Change since prior publication')}
                    ariaLabel={t('Publication comparison help')}
                >
                    {t(
                        'These are two published revisions of the same reporting year, not a trend or a cause. The overall score is out of 5; component changes are on the 100-point scale. The largest changes are ranked by their weighted contribution to a pillar, not to the overall score.',
                    )}
                </HelpTip>
            }
        >
            {movement.state !== 'comparable' ? (
                <p>{t(unavailable[movement.state])}</p>
            ) : (
                <div className="dir-stack">
                    <p>
                        {t('Revision :before to :after · :total measures', {
                            before: f.number(movement.priorRevision),
                            after: f.number(movement.currentRevision),
                            total: f.number(movement.coverage),
                        })}
                    </p>
                    <dl className="b4w-movement-grid">
                        <div data-pillar="b4w">
                            <dt>{t('B4W score')}</dt>
                            <dd>
                                {format(movement.overallBefore)} →{' '}
                                {format(movement.overallAfter)} / 5
                            </dd>
                        </div>
                        {(['people', 'process', 'purpose'] as const).map(
                            (p) => (
                                <div key={p} data-pillar={p}>
                                    <dt>{t(names[p])} / 100</dt>
                                    <dd>{pair(movement.pillars[p])}</dd>
                                </div>
                            ),
                        )}
                    </dl>
                    {movement.sections.length > 0 && (
                        <details className="b4w-detail">
                            <summary>
                                {t('Largest weighted sub-element changes')}
                            </summary>
                            <ul>
                                {movement.sections.map((row, i) => (
                                    <li key={i}>
                                        {t(names[row.pillar])} ·{' '}
                                        {locale.startsWith('fr')
                                            ? row.label.fr
                                            : row.label.en}
                                        : {pair(row)} ·{' '}
                                        {t('Pillar points: :delta', {
                                            delta: f.decimal(
                                                trim(row.pillarDelta),
                                                true,
                                            ),
                                        })}
                                    </li>
                                ))}
                            </ul>
                        </details>
                    )}
                    {movement.metrics.length > 0 && (
                        <details className="b4w-detail">
                            <summary>
                                {t('Largest weighted measure changes')}
                            </summary>
                            <ul>
                                {movement.metrics.map((row, i) => (
                                    <li key={i}>
                                        {t(names[row.pillar])} ·{' '}
                                        <b>{row.label}</b> · {pair(row)} ·{' '}
                                        {t('Pillar points: :delta', {
                                            delta: f.decimal(
                                                trim(row.pillarDelta),
                                                true,
                                            ),
                                        })}
                                        <br />
                                        {t(
                                            'Actual: :before to :after · change :delta',
                                            {
                                                before: format(
                                                    row.beforeActual,
                                                ),
                                                after: format(row.afterActual),
                                                delta: f.decimal(
                                                    trim(row.actualDelta),
                                                    true,
                                                ),
                                            },
                                        )}
                                        {row.unit && ' ' + row.unit}
                                        <br />
                                        {t(
                                            'Baseline :baseline · target :target',
                                            {
                                                baseline: format(row.baseline),
                                                target: format(row.target),
                                            },
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </details>
                    )}
                    {movement.metrics.length === 0 && (
                        <p>{t('No measured values changed.')}</p>
                    )}
                </div>
            )}
        </Panel>
    );
}
