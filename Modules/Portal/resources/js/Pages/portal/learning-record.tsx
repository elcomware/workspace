import { Link, router } from '@inertiajs/react';
import { useEffect } from 'react';
import { ArrowLeft, GraduationCap } from 'lucide-react';
import { ClientShell } from '../../Components/ClientShell';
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
                    title={
                        <span className="client-learning-title">
                            <GraduationCap size={20} />
                            {record.course}
                        </span>
                    }
                    description={record.learner}
                >
                    <div className="client-learning-facts">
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
                <LearningCredentialCards
                    credentials={record.credentials}
                    base={
                        '/portal/learning/records/' + record.id + '/certificate'
                    }
                />
                <LearningCompletionEvidence evidence={record.evidence} />
            </div>
        </ClientShell>
    );
}
