import { Panel } from '@/components/v11/Panel';
import { HelpTip } from '@/components/v11/HelpTip';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import './questionnaire-workbench.css';
import './questionnaire-moderation.css';

type Band = 'low' | 'middle' | 'high';
type Props = {
    organization: { slug: string };
    result: {
        target: number;
        version: number;
        publishedAt: string;
        axes: { performance: string | null; development: string | null };
        grade: string | null;
        nineBox: { performance: Band; development: Band } | null;
        policyVersion: number;
    };
};

const bands = ['low', 'middle', 'high'] as const;
const bandLabels = {
    low: 'Low band',
    middle: 'Middle band',
    high: 'High band',
} as const;

export default function QuestionnaireResult({ organization, result }: Props) {
    const { t } = useT();
    const f = useFormat();
    const title = t('Published review result');
    const score = (v: string | null) =>
        v === null ? t('Not scored') : f.decimal(Number(v).toFixed(2));
    const back =
        '/work/' +
        organization.slug +
        '/performance/questionnaires/assignments';

    return (
        <div className="qw-stack">
            <Head title={title} />
            <Link className="qw-link" href={back}>
                {t('Back to questionnaires')}
            </Link>
            <div
                className="qm-result-grid"
                data-profile={result.nineBox !== null}
            >
                <Panel
                    title={title}
                    description={t('Result version :version', {
                        version: f.number(result.version),
                    })}
                >
                    <dl className="qm-policy-facts">
                        <div className="qm-result-score">
                            <dt>{t('Performance')}</dt>
                            <dd title={result.axes.performance ?? undefined}>
                                {score(result.axes.performance)}
                                {result.axes.performance !== null && (
                                    <small> / 100</small>
                                )}
                            </dd>
                        </div>
                        <div className="qm-result-score">
                            <dt>{t('Development')}</dt>
                            <dd title={result.axes.development ?? undefined}>
                                {score(result.axes.development)}
                                {result.axes.development !== null && (
                                    <small> / 100</small>
                                )}
                            </dd>
                        </div>
                        {result.grade !== null && (
                            <div>
                                <dt>{t('Grade code')}</dt>
                                <dd>{result.grade}</dd>
                            </div>
                        )}
                        <div>
                            <dt>{t('Published on')}</dt>
                            <dd>{f.dateTime(result.publishedAt)}</dd>
                        </div>
                        <div>
                            <dt>{t('Scoring policy version')}</dt>
                            <dd>{f.number(result.policyVersion)}</dd>
                        </div>
                    </dl>
                </Panel>
                {result.nineBox !== null && (
                    <Panel
                        title={t('Development profile')}
                        actions={
                            <HelpTip
                                label={t('Development profile')}
                                ariaLabel={t('Development profile help')}
                            >
                                {t(
                                    'Bands use unrounded scores. The displayed scores are rounded to two decimals. This profile does not determine employment or pay.',
                                )}
                            </HelpTip>
                        }
                    >
                        <div className="qm-nine-box">
                            <p>
                                {t('Performance')}:{' '}
                                <strong>
                                    {t(bandLabels[result.nineBox.performance])}
                                </strong>{' '}
                                · {t('Development')}:{' '}
                                <strong>
                                    {t(bandLabels[result.nineBox.development])}
                                </strong>
                            </p>
                            <table aria-label={t('Nine-box profile')}>
                                <caption>
                                    {t('Performance')} → · {t('Development')} ↑
                                </caption>
                                <thead>
                                    <tr>
                                        <th scope="col">
                                            <span aria-hidden="true">↗</span>
                                        </th>
                                        {bands.map((b) => (
                                            <th key={b} scope="col">
                                                {t(bandLabels[b])}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {[...bands].reverse().map((d) => (
                                        <tr key={d}>
                                            <th scope="row">
                                                {t(bandLabels[d])}
                                            </th>
                                            {bands.map((p) => {
                                                const selected =
                                                    result.nineBox
                                                        ?.performance === p &&
                                                    result.nineBox
                                                        .development === d;
                                                return (
                                                    <td
                                                        key={p}
                                                        data-selected={selected}
                                                    >
                                                        {selected ? (
                                                            <span>
                                                                {t(
                                                                    'Current result',
                                                                )}
                                                            </span>
                                                        ) : (
                                                            <span aria-hidden="true">
                                                                ·
                                                            </span>
                                                        )}
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Panel>
                )}
            </div>
        </div>
    );
}
