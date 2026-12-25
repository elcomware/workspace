import {
    PaidLearningRegistration,
    type PaidRegistration,
} from '../../Components/PaidLearningRegistration';
import { ClientShell } from '../../Components/ClientShell';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { Link, useForm } from '@inertiajs/react';
import {
    GraduationCap,
    ArrowLeft,
    CalendarDays,
    CircleCheck,
} from 'lucide-react';
import '@Modules/Portal/resources/css/commerce-buyer.css';
import '@Modules/Portal/resources/css/learning-registration.css';

type Offering = {
    key: string;
    paid: PaidRegistration | null;
    instantCheckout: boolean;
    grantId?: number | null;
    title: string;
    locale: string;
    mode: 'self_paced' | 'cohort';
    startsAt: string | null;
    endsAt: string | null;
    registrationState: 'requested' | 'approved' | 'rejected' | null;
};
export default function LearningRegistration({
    offering,
    projects,
    commerceOrdersUrl,
    buyerEmail,
}: {
    offering: Offering;
    projects: { url: string; name: string }[];
    commerceOrdersUrl: string | null;
    buyerEmail: string;
}) {
    const { t } = useT(),
        f = useFormat();
    const form = useForm({});
    return (
        <ClientShell
            title={t('Learning registration')}
            projects={projects}
            commerceOrdersUrl={commerceOrdersUrl}
        >
            <div className="buyer-orders">
                <Panel
                    title={
                        <>
                            <GraduationCap size={20} />{' '}
                            {t('Learning registration')}
                        </>
                    }
                    actions={
                        <Link href="/portal" className="buyer-link">
                            <ArrowLeft size={15} />
                            {t('Dashboard')}
                        </Link>
                    }
                >
                    <div className="learning-register-grid">
                        <section className="learning-register-course">
                            <div className="learning-register-emblem">
                                <GraduationCap size={34} />
                            </div>
                            <div>
                                <small>{t('Learning')}</small>
                                <h2>{offering.title}</h2>
                                <p>
                                    {t(
                                        offering.mode === 'cohort'
                                            ? 'Cohort learning'
                                            : 'Self-paced learning',
                                    )}{' '}
                                    · {offering.locale.toUpperCase()}
                                </p>
                            </div>
                            <div className="learning-register-facts">
                                <CalendarDays size={19} />
                                <div>
                                    <strong>{t('Access period')}</strong>
                                    <p>
                                        {offering.startsAt
                                            ? f.dateTime(offering.startsAt)
                                            : t('Flexible access')}
                                        {offering.endsAt
                                            ? ' – ' +
                                              f.dateTime(offering.endsAt)
                                            : ''}
                                    </p>
                                </div>
                            </div>
                        </section>
                        <section className="learning-register-action">
                            <h3>{t('Course registration')}</h3>
                            {offering.registrationState === 'requested' ? (
                                <p>
                                    {t(
                                        'Your registration is awaiting approval.',
                                    )}
                                </p>
                            ) : offering.registrationState === 'approved' ? (
                                <p>
                                    <CircleCheck size={17} />{' '}
                                    {t('Your registration is approved.')}
                                </p>
                            ) : offering.registrationState === 'rejected' ? (
                                <p>
                                    {t('Your registration was not approved.')}
                                </p>
                            ) : offering.paid ? (
                                <PaidLearningRegistration
                                    offeringKey={offering.key}
                                    paid={offering.paid}
                                    instantCheckout={offering.instantCheckout}
                                    buyerEmail={buyerEmail}
                                />
                            ) : (
                                <>
                                    <p>
                                        {t(
                                            'Request a free place. Access begins after approval.',
                                        )}
                                    </p>
                                    <Button
                                        variant="primary"
                                        loading={form.processing}
                                        onClick={() =>
                                            form.post(
                                                '/portal/learning/register/' +
                                                    offering.key,
                                            )
                                        }
                                    >
                                        {t('Request registration')}
                                    </Button>
                                </>
                            )}
                            {offering.grantId && (
                                <Link
                                    className="learning-register-course-link"
                                    href={
                                        '/portal/learning/' + offering.grantId
                                    }
                                >
                                    {t('Continue learning')}
                                </Link>
                            )}
                            {Object.values(form.errors).map((error, i) => (
                                <p role="alert" key={i}>
                                    {typeof error === 'string' ? error : ''}
                                </p>
                            ))}
                        </section>
                    </div>
                </Panel>
            </div>
        </ClientShell>
    );
}
