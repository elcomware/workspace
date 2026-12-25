import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { ClientShell } from '../../Components/ClientShell';
import {
    LearningTranscriptContent,
    type Transcript,
} from '@/components/design-system/LearningTranscriptContent';
import { useT } from '@/lib/i18n';
import '@Modules/Portal/resources/css/learning-player.css';

export default function LearningTranscript({
    transcript,
    projects,
    commerceOrdersUrl,
}: {
    transcript: Transcript;
    projects: { url: string; name: string }[];
    commerceOrdersUrl: string | null;
}) {
    const { t } = useT();
    return (
        <ClientShell
            title={t('Learning transcript')}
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
                    <h1>{t('Learning transcript')}</h1>
                </div>
                <LearningTranscriptContent
                    transcript={transcript}
                    base={
                        '/portal/learning/' + transcript.grantId + '/transcript'
                    }
                />
            </div>
        </ClientShell>
    );
}
