import { Panel } from '@/components/design-system/Panel';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, Link, router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { Button } from '@/components/design-system/Button';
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
        current: boolean;
        canAcknowledge: boolean;
        acknowledged: boolean;
        history: { version: number; publishedAt: string }[];
        historyNext: number | null;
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
    const results =
        '/work/' + organization.slug + '/performance/questionnaires/results';
    const href = results + '/' + result.target;
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const lock = useRef(false);
    async function acknowledge() {
        if (!result.canAcknowledge || lock.current) return;
        lock.current = true;
        setBusy(true);
        setError('');
        try {
            const token = document.cookie
                .split('; ')
                .find((part) => part.startsWith('XSRF-TOKEN='));
            const response = await fetch(href + '/acknowledge', {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(token?.slice(11) ?? ''),
                },
                body: JSON.stringify({
                    confirmed: true,
                    version: result.version,
                }),
            });
            if (response.status === 422) {
                const body = (await response.json()) as {
                    errors?: { version?: string[] };
                };
                setError(
                    body.errors?.version?.[0] ??
                        t('Unable to save. Try again.'),
                );
                return;
            }
            if (!response.ok) throw new Error();
            router.reload();
        } catch {
            setError(t('Unable to save. Try again.'));
        } finally {
            lock.current = false;
            setBusy(false);
        }
    }

    return (
        <div className="qw-stack qm-workbench">
            <Head title={title} />
            <Link className="qw-link" href={results}>
                {t('Back to my review results')}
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
            {(result.canAcknowledge || result.acknowledged) && (
                <Panel
                    title={
                        <span className="qw-label">
                            {t('Receipt acknowledgement')}
                            <HelpTip label={t('Receipt acknowledgement')}>
                                {t(
                                    'Acknowledging confirms that you received this version. It does not mean agreement.',
                                )}
                            </HelpTip>
                        </span>
                    }
                >
                    {result.acknowledged && (
                        <span role="status">{t('Receipt acknowledged')}</span>
                    )}
                    {error && (
                        <p role="alert">
                            {error}{' '}
                            <Link href={href}>{t('View latest result')}</Link>
                        </p>
                    )}
                    {result.canAcknowledge && (
                        <Button
                            type="button"
                            variant="primary"
                            disabled={busy}
                            onClick={() => void acknowledge()}
                        >
                            {t('Acknowledge receipt')}
                        </Button>
                    )}
                </Panel>
            )}
            <Panel title={t('Published versions')}>
                {!result.current && (
                    <Link className="qw-link" href={href}>
                        {t('View latest result')}
                    </Link>
                )}
                <ul className="qw-rows">
                    {result.history.map((row) => (
                        <li key={row.version}>
                            <Link
                                className="qw-link"
                                aria-current={
                                    row.version === result.version
                                        ? 'page'
                                        : undefined
                                }
                                href={href + '?version=' + row.version}
                            >
                                {t('Result version :version', {
                                    version: f.number(row.version),
                                })}
                            </Link>
                            <small>{f.dateTime(row.publishedAt)}</small>
                        </li>
                    ))}
                </ul>
                {result.historyNext !== null && (
                    <Link
                        className="qw-link"
                        href={
                            href +
                            '?version=' +
                            result.version +
                            '&before=' +
                            result.historyNext
                        }
                    >
                        {t('Earlier versions')}
                    </Link>
                )}
            </Panel>
        </div>
    );
}
