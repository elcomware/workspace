import { ClipboardCheck, BookOpen } from 'lucide-react';
import { Panel } from '@/components/design-system/Panel';
import { useT, msg } from '@/lib/i18n';
import '@styles/design-system/learning-evidence.css';
import { useFormat } from '@/lib/format';

export type CompletionView = {
    eligible: boolean;
    rule: 'none' | 'lessons' | 'summative';
    lessons: { completed: number; required: number };
    assessments: {
        version: number;
        title: string;
        threshold: number;
        score: number | null;
        state: 'passed' | 'pending' | 'missing' | 'not_passed';
        pending: boolean;
    }[];
};
const states = {
    passed: msg('Passed'),
    pending: msg('Awaiting marking'),
    missing: msg('Not attempted'),
    not_passed: msg('Not passed'),
};
export function LearningCompletionEvidence({
    evidence,
    title,
}: {
    evidence: CompletionView;
    title?: string;
}) {
    const { t } = useT(),
        f = useFormat();
    if (evidence.rule === 'none')
        return (
            <Panel title={t('Completion rules')}>
                <p>
                    {t('No completion record is configured for this offering.')}
                </p>
            </Panel>
        );
    return (
        <Panel
            title={
                <span className="learning-evidence-row">
                    <ClipboardCheck size={17} />
                    {title ?? t('Completion evidence')}
                </span>
            }
            description={t(
                evidence.eligible
                    ? 'Requirements met'
                    : 'Requirements outstanding',
            )}
        >
            <div className="learning-evidence-facts">
                <span>
                    <BookOpen size={16} />
                    <strong>
                        {evidence.lessons.completed} /{' '}
                        {evidence.lessons.required}
                    </strong>{' '}
                    {t('Lessons completed')}
                </span>
            </div>
            {evidence.assessments.map((row) => (
                <div className="learning-evidence-item" key={row.version}>
                    <strong>{row.title}</strong>
                    <div className="learning-evidence-row">
                        <small>{t(states[row.state])}</small>
                        <span className="learning-evidence-spacer" />
                        {row.score !== null && (
                            <strong>{f.number(row.score / 100)}%</strong>
                        )}
                        <small>
                            {t('Pass threshold')}:{' '}
                            {f.number(row.threshold / 100)}%
                        </small>
                    </div>
                </div>
            ))}
        </Panel>
    );
}
