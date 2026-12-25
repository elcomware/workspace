import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import {
    LearningCompletionEvidence,
    type CompletionView,
} from '@/components/design-system/LearningCompletionEvidence';
import {
    LearningCredentialCards,
    type Credential,
} from '@/components/design-system/LearningCredentialCards';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';

export default function Completion({
    organization,
    grant,
    completion,
    record,
    credentials,
}: {
    organization: Organization;
    grant: { id: number; learner: string; offeringId: number; course: string };
    completion: CompletionView;
    credentials: Credential[];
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
        [issue, setIssue] = useState(false),
        [decision, setDecision] = useState<{
            kind: 'reissue' | 'withdraw';
            credential: Credential;
        } | null>(null),
        [reason, setReason] = useState(''),
        [error, setError] = useState('');
    const base = '/work/' + organization.slug + '/learning/';
    const pending = credentials.some((item) => item.state === 'pending');
    useEffect(() => {
        if (!pending) return;
        let count = 0;
        const timer = window.setInterval(() => {
            router.reload({ only: ['credentials'] });
            if (++count >= 10) window.clearInterval(timer);
        }, 3000);
        return () => window.clearInterval(timer);
    }, [pending]);
    return (
        <div className="learning-workspace">
            <Head title={t('Completion record')} />
            <div className="learning-toolbar">
                <Link className="learning-link" href={base + 'records'}>
                    <ArrowLeft size={15} />
                    {t('Learner records')}
                </Link>
                <Link
                    className="learning-link"
                    href={base + 'offerings?offering=' + grant.offeringId}
                >
                    {t('Offerings & cohorts')}
                </Link>
                <Link
                    className="learning-link"
                    href={base + 'completions/' + grant.id + '/transcript'}
                >
                    {t('Learning transcript')}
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
            <div
                className={
                    record ? 'learning-record-desk' : 'learning-record-single'
                }
            >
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
                {record && (
                    <LearningCredentialCards
                        credentials={credentials}
                        base={base + 'completions/' + grant.id + '/certificate'}
                        issue={() => setIssue(true)}
                        issueDisabled={
                            record.reviewNeeded && credentials.length === 0
                        }
                        reissue={(credential) => {
                            setReason('');
                            setDecision({ kind: 'reissue', credential });
                        }}
                        withdraw={(credential) => {
                            setReason('');
                            setDecision({ kind: 'withdraw', credential });
                        }}
                        canReissue={completion.eligible}
                        refresh={() => router.reload({ only: ['credentials'] })}
                    />
                )}
            </div>
            {decision && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t(
                        decision.kind === 'reissue'
                            ? 'Reissue certificate'
                            : 'Withdraw certificate',
                    )}
                    onRequestClose={() => setDecision(null)}
                >
                    <h2>
                        {t(
                            decision.kind === 'reissue'
                                ? 'Reissue certificate'
                                : 'Withdraw certificate',
                        )}
                    </h2>
                    <p>
                        {t(
                            decision.kind === 'reissue'
                                ? 'Reissue uses new qualifying evidence. The previous PDF remains in the record.'
                                : 'Withdrawal changes public verification status. The original PDF remains in the record.',
                        )}
                    </p>
                    <form
                        className="learning-form"
                        onSubmit={(event) => {
                            event.preventDefault();
                            router.post(
                                base +
                                    'completions/' +
                                    grant.id +
                                    '/certificate/' +
                                    decision.kind,
                                { credential: decision.credential.id, reason },
                                {
                                    onSuccess: () => setDecision(null),
                                    onError: (errors) => {
                                        setDecision(null);
                                        setError(
                                            String(
                                                Object.values(errors)[0] ?? '',
                                            ),
                                        );
                                    },
                                },
                            );
                        }}
                    >
                        <label>
                            {t('Reason for reissue or withdrawal')}
                            <textarea
                                required
                                rows={3}
                                maxLength={1000}
                                value={reason}
                                onChange={(event) =>
                                    setReason(event.target.value)
                                }
                            />
                        </label>
                        <div className="learning-actions">
                            <Button onClick={() => setDecision(null)}>
                                {t('Cancel')}
                            </Button>
                            <Button
                                type="submit"
                                variant={
                                    decision.kind === 'withdraw'
                                        ? 'danger'
                                        : 'primary'
                                }
                            >
                                {t(
                                    decision.kind === 'reissue'
                                        ? 'Reissue certificate'
                                        : 'Withdraw certificate',
                                )}
                            </Button>
                        </div>
                    </form>
                </NativeModalFrame>
            )}
            {issue && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t('Issue certificate')}
                    onRequestClose={() => setIssue(false)}
                >
                    <h2>{t('Issue certificate')}</h2>
                    <p>
                        {t(
                            'Issue a certificate from the recorded evidence. The PDF is generated privately.',
                        )}
                    </p>
                    <div className="learning-actions">
                        <Button onClick={() => setIssue(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            variant="primary"
                            onClick={() =>
                                router.post(
                                    base +
                                        'completions/' +
                                        grant.id +
                                        '/certificate',
                                    {},
                                    {
                                        onSuccess: () => setIssue(false),
                                        onError: (errors) => {
                                            setIssue(false);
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
                            {t('Issue certificate')}
                        </Button>
                    </div>
                </NativeModalFrame>
            )}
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
