import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import {
    LearningCompletionEvidence,
    type CompletionView,
} from '@/components/design-system/LearningCompletionEvidence';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';

export default function Completion({
    organization,
    grant,
    completion,
    record,
}: {
    organization: Organization;
    grant: { id: number; learner: string; offeringId: number; course: string };
    completion: CompletionView;
    record: {
        reference: string;
        recordedAt: string;
        evidence: CompletionView;
        reviewNeeded: boolean;
    } | null;
}) {
    const { t } = useT(),
        f = useFormat(),
        [confirm, setConfirm] = useState(false),
        [error, setError] = useState('');
    const base = '/work/' + organization.slug + '/learning/';
    return (
        <div className="learning-workspace">
            <Head title={t('Completion record')} />
            <div className="learning-toolbar">
                <Link
                    className="learning-link"
                    href={base + 'offerings?offering=' + grant.offeringId}
                >
                    <ArrowLeft size={15} />
                    {t('Offerings & cohorts')}
                </Link>
            </div>
            <Panel
                title={grant.course}
                description={grant.learner}
                actions={
                    !record && completion.eligible ? (
                        <Button
                            variant="primary"
                            size="sm"
                            onClick={() => setConfirm(true)}
                        >
                            {t('Record completion')}
                        </Button>
                    ) : undefined
                }
            >
                {error && <p role="alert">{error}</p>}
                {record && (
                    <div className="learning-toolbar">
                        <CheckCircle2 size={18} />
                        <strong>{t('Completion recorded')}</strong>
                        <span>
                            {record.reference} · {f.date(record.recordedAt)}
                        </span>
                        {record.reviewNeeded && (
                            <strong className="learning-evidence-warning">
                                {t('Evidence changed · review required')}
                            </strong>
                        )}
                    </div>
                )}
            </Panel>
            <div className="learning-evidence-comparison">
                {(!record || record.reviewNeeded) && (
                    <LearningCompletionEvidence
                        evidence={completion}
                        title={record ? t('Current evidence') : undefined}
                    />
                )}
                {record && (
                    <LearningCompletionEvidence
                        evidence={record.evidence}
                        title={t('Recorded evidence')}
                    />
                )}
            </div>
            {confirm && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t('Record completion')}
                    onRequestClose={() => setConfirm(false)}
                >
                    <h2>{t('Record completion')}</h2>
                    <p>
                        {t(
                            'Record the exact passing evidence. Later corrections will not overwrite this record.',
                        )}
                    </p>
                    <div className="learning-actions">
                        <Button onClick={() => setConfirm(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            variant="primary"
                            onClick={() =>
                                router.post(
                                    base + 'completions/' + grant.id,
                                    {},
                                    {
                                        onSuccess: () => setConfirm(false),
                                        onError: (errors) => {
                                            setConfirm(false);
                                            setError(
                                                String(
                                                    Object.values(errors)[0] ??
                                                        '',
                                                ),
                                            );
                                        },
                                    },
                                )
                            }
                        >
                            {t('Record completion')}
                        </Button>
                    </div>
                </NativeModalFrame>
            )}
        </div>
    );
}
