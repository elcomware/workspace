import { Link } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, Video, MapPin, Download } from 'lucide-react';
import { ClientShell } from '../../Components/ClientShell';
import { Panel } from '@/components/design-system/Panel';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import '@Modules/Portal/resources/css/learning-player.css';

type Session = {
    id: number;
    grantId: number;
    title: string;
    state: string;
    mode: string;
    timezone: string;
    startsAt: string;
    endsAt: string;
    location: string | null;
    joinUrl: string | null;
};
export default function LearningSession({
    session,
    projects,
    commerceOrdersUrl,
}: {
    session: Session;
    projects: { url: string; name: string }[];
    commerceOrdersUrl: string | null;
}) {
    const { t } = useT(),
        f = useFormat();
    const dt = new Intl.DateTimeFormat(f.locale, {
        timeZone: session.timezone,
        dateStyle: 'medium',
        timeStyle: 'short',
    });
    return (
        <ClientShell
            title={t('Learning session')}
            projects={projects}
            commerceOrdersUrl={commerceOrdersUrl}
            learningUrl="/portal/learning"
        >
            <div className="client-learning-workspace">
                <Link
                    className="client-learning-link"
                    href="/portal/learning/calendar"
                >
                    <ArrowLeft size={16} />
                    {t('Calendar')}
                </Link>
                <Panel
                    title={
                        <span className="client-learning-title">
                            <span className="v-icon-tile tone-success">
                                <CalendarDays size={20} />
                            </span>
                            {session.title}
                        </span>
                    }
                    description={
                        session.state === 'cancelled'
                            ? t('Cancelled')
                            : t('Scheduled')
                    }
                >
                    <div className="client-learning-facts">
                        <span>
                            {dt.format(new Date(session.startsAt))} –{' '}
                            {dt.format(new Date(session.endsAt))} ·{' '}
                            {session.timezone}
                        </span>
                    </div>
                    {session.state === 'scheduled' && (
                        <div className="client-learning-actions">
                            {session.joinUrl && (
                                <a
                                    className="client-learning-link"
                                    href={session.joinUrl}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Video size={16} />
                                    {t('Join session')}
                                </a>
                            )}
                            {session.location && (
                                <span>
                                    <MapPin size={16} />
                                    {session.location}
                                </span>
                            )}
                            <a
                                className="client-learning-link"
                                href={
                                    '/portal/learning/' +
                                    session.grantId +
                                    '/sessions/' +
                                    session.id +
                                    '/ics'
                                }
                                title={t(
                                    'Downloaded calendar events do not update automatically.',
                                )}
                            >
                                <Download size={16} />
                                {t('Add to calendar')}
                            </a>
                        </div>
                    )}
                </Panel>
            </div>
        </ClientShell>
    );
}
