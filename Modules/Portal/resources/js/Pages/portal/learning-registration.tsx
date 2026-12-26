import {
    PaidLearningRegistration,
    type PaidRegistration,
} from '../../Components/PaidLearningRegistration';
import { ClientShell } from '../../Components/ClientShell';
import { useT } from '@/lib/i18n';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    TrainingCourseFacts,
    TrainingRegistrationReview,
    type RegistrationCourse,
} from '../../Components/TrainingRegistrationReview';
import { GraduationCap, ArrowLeft, CircleCheck } from 'lucide-react';
import '@Modules/Portal/resources/css/commerce-buyer.css';
import '@Modules/Portal/resources/css/learning-registration.css';

type Offering = RegistrationCourse & {
    key: string;
    paid: PaidRegistration | null;
    instantCheckout: boolean;
    grantId?: number | null;
    registrationState: 'requested' | 'approved' | 'rejected' | null;
};
export default function LearningRegistration({
    offering,
    projects,
    commerceOrdersUrl,
    buyerEmail,
    buyerName,
    buyerVerifiedAt,
}: {
    offering: Offering;
    projects: { url: string; name: string }[];
    commerceOrdersUrl: string | null;
    buyerEmail: string;
    buyerName: string;
    buyerVerifiedAt: string | null;
}) {
    const { t } = useT();
    const form = useForm({});
    const [review, setReview] = useState(false);
    const buyer = {
        name: buyerName,
        email: buyerEmail,
        verifiedAt: buyerVerifiedAt,
    };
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
                        <TrainingCourseFacts course={offering} />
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
                                    buyer={buyer}
                                    course={offering}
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
                                        onClick={() => setReview(true)}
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
                {review && (
                    <TrainingRegistrationReview
                        course={offering}
                        buyer={buyer}
                        participantEmail={buyerEmail}
                        self
                        busy={form.processing}
                        onClose={() => setReview(false)}
                    >
                        <section className="training-review-summary">
                            <h3>{t('Course registration')}</h3>
                            <p>
                                {t(
                                    'Request a free place. Access begins after approval.',
                                )}
                            </p>
                            <div className="learning-purchase-actions">
                                <Button
                                    size="sm"
                                    variant="secondary"
                                    disabled={form.processing}
                                    onClick={() => setReview(false)}
                                >
                                    {t('Cancel')}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="primary"
                                    loading={form.processing}
                                    onClick={() =>
                                        form.post(
                                            '/portal/learning/register/' +
                                                offering.key,
                                            {
                                                onSuccess: () =>
                                                    setReview(false),
                                            },
                                        )
                                    }
                                >
                                    {t('Confirm registration')}
                                </Button>
                            </div>
                            {Object.values(form.errors).map((error, i) => (
                                <p role="alert" key={i}>
                                    {String(error)}
                                </p>
                            ))}
                        </section>
                    </TrainingRegistrationReview>
                )}
            </div>
        </ClientShell>
    );
}
