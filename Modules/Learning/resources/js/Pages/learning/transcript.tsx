import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import {
    LearningTranscriptContent,
    type Transcript,
} from '@/components/design-system/LearningTranscriptContent';
import { useT } from '@/lib/i18n';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';

export default function LearningTranscript({
    organization,
    transcript,
}: {
    organization: Organization;
    transcript: Transcript;
}) {
    const { t } = useT();
    const base =
        '/work/' +
        organization.slug +
        '/learning/completions/' +
        transcript.grantId;
    return (
        <div className="learning-workspace">
            <Head title={t('Learning transcript')} />
            <div className="learning-toolbar">
                <Link className="learning-link" href={base}>
                    <ArrowLeft size={15} />
                    {t('Completion record')}
                </Link>
            </div>
            <LearningTranscriptContent
                transcript={transcript}
                base={base + '/transcript'}
            />
        </div>
    );
}
