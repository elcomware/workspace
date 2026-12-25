import { Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    ArrowLeft,
    GraduationCap,
    Award,
    ClipboardCheck,
    FileText,
} from 'lucide-react';
import { ClientShell } from '../../Components/ClientShell';
import { TabList } from '@/components/design-system/TabList';
import { Panel } from '@/components/design-system/Panel';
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
import '@Modules/Portal/resources/css/learning-player.css';
export default function LearningRecord({
    record,
    projects,
    commerceOrdersUrl,
}: {
    record: {
        id: number;
        grantId: number;
        reference: string;
        issuer: string;
        learner: string;
        course: string;
        locale: string;
        recordedAt: string;
        evidence: CompletionView;
        reviewNeeded: boolean;
        credentials: Credential[];
    };
    projects: { url: string; name: string }[];
    commerceOrdersUrl: string | null;
}) {
    const { t } = useT(),
        f = useFormat();
    const [view, setView] = useState<'results' | 'certificates'>('results');
    const certs = (
        <LearningCredentialCards
            credentials={record.credentials}
            base={'/portal/learning/records/' + record.id + '/certificate'}
        />
    );
    const pending = record.credentials.some((item) => item.state === 'pending');
    useEffect(() => {
        if (!pending) return;
        let count = 0;
        const timer = window.setInterval(() => {
            router.reload({ only: ['record'] });
            if (++count >= 10) window.clearInterval(timer);
        }, 3000);
        return () => window.clearInterval(timer);
    }, [pending]);
    return (
        <ClientShell
            title={t('Completion record')}
            projects={projects}
            commerceOrdersUrl={commerceOrdersUrl}
            learningUrl="/portal/learning"
        >
            <div className="client-learning-workspace">
                <div className="client-learning-title">
                    <Link
                        className="client-learning-link"
                        href="/portal/learning"
                    >
                        <ArrowLeft size={15} />
                        {t('My learning')}
                    </Link>
                    <h1>{t('Completion record')}</h1>
                </div>
                <Panel
                    className="learning-record-summary"
                    title={
                        <span className="learning-review-title">
                            <span data-tone="green">
                                <GraduationCap size={20} />
                            </span>
                            {record.course}
                        </span>
                    }
                    description={record.learner}
                    actions={
                        <Link
                            className="client-learning-link"
                            href={
                                '/portal/learning/' +
                                record.grantId +
                                '/transcript'
                            }
                        >
                            <FileText size={17} />
                            {t('Learning transcript')}
                        </Link>
                    }
                >
                    <div className="learning-record-facts">
                        <span>{record.issuer}</span>
                        <span>{record.reference}</span>
                        <span>{f.date(record.recordedAt)}</span>
                        {record.reviewNeeded && (
                            <strong className="learning-evidence-warning">
                                {t('Evidence changed · review required')}
                            </strong>
                        )}
                    </div>
                </Panel>
                <div className="ew-tab-frame">
                    <TabList
                        id="learning-record"
                        attached
                        label={t('Completion record')}
                        items={[
                            {
                                id: 'results',
                                label: t('Results'),
                                icon: ClipboardCheck,
                                panelId: 'learning-record-panel',
                            },
                            {
                                id: 'certificates',
                                label: t('Certificates'),
                                icon: Award,
                                panelId: 'learning-record-panel',
                            },
                        ]}
                        value={view}
                        onChange={setView}
                    />
                    <div
                        className={
                            'ew-tab-panel learning-record-desk ' +
                            (view === 'certificates'
                                ? 'learning-record-certificates'
                                : '')
                        }
                        role="tabpanel"
                        id="learning-record-panel"
                        aria-labelledby={'learning-record-tab-' + view}
                    >
                        {view === 'results' ? (
                            <>
                                <LearningCompletionEvidence
                                    evidence={record.evidence}
                                    title={t('Recorded evidence')}
                                />
                                {certs}
                            </>
                        ) : (
                            certs
                        )}
                    </div>
                </div>
            </div>
        </ClientShell>
    );
}
