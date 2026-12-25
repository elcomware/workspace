import { Link, router } from '@inertiajs/react';
import {
    GraduationCap,
    ArrowRight,
    CalendarDays,
    BookOpen,
    Clock3,
} from 'lucide-react';
import { ClientShell } from '../../Components/ClientShell';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { LearningArtwork } from '@/components/design-system/LearningArtwork';
import { useT, msg } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import '@Modules/Portal/resources/css/learning-player.css';

type LearningRow = {
    id: number;
    title: string;
    locale: string;
    mode: 'self_paced' | 'cohort';
    state: string;
    grantId: number | null;
    coverUrl: string | null;
    transcriptGrantId: number | null;
    registrationKey: string;
    lessonCount: number | null;
    completedLessons: number | null;
    startsAt: string | null;
    endsAt: string | null;
    completionRecordId: number | null;
};
type Props = {
    learning: {
        rows: LearningRow[];
        total: number;
        page: number;
        lastPage: number;
    };
    projects: { url: string; name: string }[];
    commerceOrdersUrl: string | null;
};
const states: Record<string, string> = {
    requested: msg('Awaiting approval'),
    approved: msg('Approved'),
    rejected: msg('Rejected'),
    active: msg('Active'),
    suspended: msg('Suspended'),
    revoked: msg('Revoked'),
    expired: msg('Expired'),
    not_started: msg('Not started'),
    payment_check: msg('Access checked on opening'),
};
export default function LearningHome({
    learning,
    projects,
    commerceOrdersUrl,
}: Props) {
    const { t } = useT(),
        f = useFormat();
    return (
        <ClientShell
            title={t('My learning')}
            projects={projects}
            commerceOrdersUrl={commerceOrdersUrl}
            learningUrl="/portal/learning"
        >
            <div className="client-learning-workspace">
                <div className="client-learning-title">
                    <h1>{t('My learning')}</h1>
                    <small>
                        {learning.total} {t('Registrations')}
                    </small>
                </div>
                <div className="client-learning-grid">
                    {learning.rows.map((row) => (
                        <Panel
                            key={row.id}
                            className="client-learning-card"
                            title={
                                <span className="client-learning-title">
                                    <span className="v-icon-tile">
                                        <GraduationCap size={21} />
                                    </span>
                                    {row.title}
                                </span>
                            }
                        >
                            <LearningArtwork
                                className="client-learning-cover"
                                url={row.coverUrl}
                            />
                            <div className="client-learning-facts">
                                <span>
                                    <BookOpen size={15} />
                                    {t(
                                        row.mode === 'cohort'
                                            ? 'Cohort learning'
                                            : 'Self-paced learning',
                                    )}{' '}
                                    · {row.locale.toUpperCase()}
                                </span>
                                <span>
                                    <Clock3 size={15} />
                                    {t(states[row.state] ?? 'Registration')}
                                </span>
                                {row.endsAt && (
                                    <span>
                                        <CalendarDays size={15} />
                                        {f.dateTime(row.endsAt)}
                                    </span>
                                )}
                            </div>
                            {row.completedLessons !== null &&
                                row.lessonCount !== null && (
                                    <div className="client-learning-facts">
                                        <strong>
                                            {row.completedLessons} /{' '}
                                            {row.lessonCount}{' '}
                                            {t('Lessons completed')}
                                        </strong>
                                        <progress
                                            aria-label={t('Lessons completed')}
                                            max={row.lessonCount}
                                            value={row.completedLessons}
                                        />
                                    </div>
                                )}
                            <div className="client-learning-actions">
                                {row.transcriptGrantId !== null && (
                                    <Link
                                        className="client-learning-link"
                                        href={
                                            '/portal/learning/' +
                                            row.transcriptGrantId +
                                            '/transcript'
                                        }
                                    >
                                        {t('Learning transcript')}
                                    </Link>
                                )}
                                {row.completionRecordId !== null && (
                                    <Link
                                        className="client-learning-link"
                                        href={
                                            '/portal/learning/records/' +
                                            row.completionRecordId
                                        }
                                    >
                                        {t('Completion record')}
                                    </Link>
                                )}
                                <Link
                                    href={
                                        row.grantId
                                            ? '/portal/learning/' + row.grantId
                                            : '/portal/learning/register/' +
                                              row.registrationKey
                                    }
                                    className="client-learning-link"
                                >
                                    {t(
                                        row.grantId
                                            ? 'Continue learning'
                                            : 'Registration details',
                                    )}{' '}
                                    <ArrowRight size={16} />
                                </Link>
                            </div>
                        </Panel>
                    ))}
                </div>
                <div className="client-learning-actions">
                    <Button
                        size="sm"
                        disabled={learning.page <= 1}
                        onClick={() =>
                            router.get('/portal/learning', {
                                page: learning.page - 1,
                            })
                        }
                    >
                        {t('Previous')}
                    </Button>
                    <small>
                        {learning.page} / {learning.lastPage}
                    </small>
                    <Button
                        size="sm"
                        disabled={learning.page >= learning.lastPage}
                        onClick={() =>
                            router.get('/portal/learning', {
                                page: learning.page + 1,
                            })
                        }
                    >
                        {t('Next')}
                    </Button>
                </div>
            </div>
        </ClientShell>
    );
}
