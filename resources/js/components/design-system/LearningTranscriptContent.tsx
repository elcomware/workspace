import { Link } from '@inertiajs/react';
import { FileText, Printer } from 'lucide-react';
import { Panel } from '@/components/design-system/Panel';
import { useT, msg } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import '@styles/design-system/learning-evidence.css';

export type Transcript = {
    grantId: number;
    learner: string;
    issuer: string;
    course: string;
    generatedAt: string;
    rows: {
        id: number;
        title: string;
        kind: string;
        locale: string;
        attempt: number;
        version: number;
        status: string;
        score: number | null;
        revision: number | null;
        releasedAt: string | null;
    }[];
    total: number;
    page: number;
    lastPage: number;
};
const states: Record<string, string> = {
    passed: msg('Passed'),
    not_passed: msg('Not passed'),
    pending: msg('Pending'),
    expired: msg('Expired'),
    recorded: msg('Recorded'),
};
const kinds: Record<string, string> = {
    diagnostic: msg('Diagnostic assessment'),
    formative: msg('Formative assessment'),
    summative: msg('Summative assessment'),
    competency: msg('Competency assessment'),
};
export function LearningTranscriptContent({
    transcript,
    base,
}: {
    transcript: Transcript;
    base: string;
}) {
    const { t } = useT(),
        f = useFormat();
    return (
        <div className="learning-transcript-body">
            <Panel title={transcript.course} description={transcript.learner}>
                <div className="learning-transcript-facts">
                    <span>{transcript.issuer}</span>
                    <span>{f.date(transcript.generatedAt)}</span>
                </div>
                <div className="learning-transcript-actions">
                    <a
                        className="learning-transcript-link"
                        href={base + '?page=' + transcript.page + '&print=1'}
                        target="_blank"
                        rel="noreferrer"
                    >
                        <Printer size={16} />
                        {t('Print transcript page')}
                    </a>
                </div>
            </Panel>
            <Panel
                title={
                    <span className="learning-transcript-title">
                        <FileText size={18} />
                        {t('Assessment results')}
                    </span>
                }
            >
                {transcript.rows.length === 0 && (
                    <p>{t('No assessment attempts yet.')}</p>
                )}
                {transcript.rows.map((row) => (
                    <div key={row.id} className="learning-transcript-row">
                        <div>
                            <strong>{row.title}</strong>
                            <small>
                                {t(kinds[row.kind] ?? 'Assessment results')} ·{' '}
                                {row.locale.toUpperCase()} ·{' '}
                                {t('Attempt number')} {row.attempt} ·{' '}
                                {t('Version')} {row.version}
                            </small>
                        </div>
                        <div>
                            <strong>
                                {row.score === null
                                    ? '—'
                                    : f.percent(row.score / 10000, 2)}
                            </strong>
                            <small>{t(states[row.status] ?? 'Pending')}</small>
                        </div>
                        <div>
                            <small>
                                {row.releasedAt === null
                                    ? '—'
                                    : f.date(row.releasedAt)}
                            </small>
                            {row.revision !== null && row.revision > 0 && (
                                <small>
                                    {t('Grade revision')} {row.revision}
                                </small>
                            )}
                        </div>
                    </div>
                ))}
                <div className="learning-transcript-actions">
                    {transcript.page > 1 && (
                        <Link
                            className="learning-transcript-link"
                            href={base + '?page=' + (transcript.page - 1)}
                        >
                            {t('Previous')}
                        </Link>
                    )}
                    <small>
                        {t('Page')} {transcript.page} / {transcript.lastPage} ·{' '}
                        {transcript.total} {t('Assessment attempts')}
                    </small>
                    {transcript.page < transcript.lastPage && (
                        <Link
                            className="learning-transcript-link"
                            href={base + '?page=' + (transcript.page + 1)}
                        >
                            {t('Next')}
                        </Link>
                    )}
                </div>
                <small>
                    {t(
                        'Only released grades appear. Pending results are not zero.',
                    )}
                </small>
            </Panel>
        </div>
    );
}
