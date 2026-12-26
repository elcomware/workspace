import {
    CalendarDays,
    CheckCircle2,
    GraduationCap,
    UsersRound,
    ListChecks,
    Languages,
    X,
    ShieldCheck,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { Button } from '@/components/design-system/Button';
import { HelpTip } from '@/components/design-system/HelpTip';
import { LearningArtwork } from '@/components/design-system/LearningArtwork';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';

export type RegistrationCourse = {
    title: string;
    locale: string;
    mode: 'self_paced' | 'cohort';
    startsAt: string | null;
    endsAt: string | null;
    remainingSeats: number | null;
    lessonCount: number | null;
};
export type RegistrationBuyer = {
    name: string;
    email: string;
    verifiedAt: string | null;
};

export function TrainingCourseFacts({
    course,
}: {
    course: RegistrationCourse;
}) {
    const { t } = useT(),
        f = useFormat();
    return (
        <section className="training-course-facts">
            <div className="training-course-banner">
                <LearningArtwork
                    className="training-course-artwork"
                    icon={GraduationCap}
                />
                <div>
                    <h3>{course.title}</h3>
                    <small>
                        {t(
                            course.mode === 'cohort'
                                ? 'Cohort learning'
                                : 'Self-paced learning',
                        )}
                    </small>
                </div>
            </div>
            <dl>
                <div>
                    <dt>
                        <CalendarDays size={16} />
                        {t('Access period')}
                    </dt>
                    <dd>
                        {course.startsAt
                            ? f.dateTime(course.startsAt)
                            : t('Flexible access')}
                        {course.endsAt ? ' – ' + f.dateTime(course.endsAt) : ''}
                    </dd>
                </div>
                {course.remainingSeats !== null && (
                    <div>
                        <dt>
                            <UsersRound size={16} />
                            {t('Places remaining')}
                            <HelpTip label={t('Places remaining')}>
                                {t('Places remaining at last check')}
                            </HelpTip>
                        </dt>
                        <dd>{f.number(course.remainingSeats)}</dd>
                    </div>
                )}
                <div>
                    <dt>
                        <Languages size={16} />
                        {t('Course language')}
                    </dt>
                    <dd>{course.locale.toUpperCase()}</dd>
                </div>
                {course.lessonCount !== null && (
                    <div>
                        <dt>
                            <ListChecks size={16} />
                            {t('Lessons')}
                        </dt>
                        <dd>{f.number(course.lessonCount)}</dd>
                    </div>
                )}
            </dl>
        </section>
    );
}
export function RegistrationParticipant({
    buyer,
    participantEmail,
    self,
}: {
    buyer: RegistrationBuyer;
    participantEmail: string;
    self: boolean;
}) {
    const { t } = useT(),
        f = useFormat();
    return (
        <section className="training-review-participant">
            <h3>
                <UsersRound size={16} />
                {t('Participant')}
            </h3>
            <div>
                <strong>{self ? buyer.name : t('Another learner')}</strong>
                <small>{participantEmail}</small>
            </div>
            {self && buyer.verifiedAt && (
                <div className="training-verified">
                    <ShieldCheck size={18} />
                    <span>
                        <strong>{t('Identity verified')}</strong>
                        <small>{f.date(buyer.verifiedAt)}</small>
                    </span>
                </div>
            )}
            {!self && (
                <p>
                    {t(
                        'The named learner must claim access after verified payment.',
                    )}
                </p>
            )}
        </section>
    );
}
export function TrainingRegistrationReview({
    course,
    buyer,
    participantEmail,
    self,
    busy,
    onClose,
    children,
}: {
    course: RegistrationCourse;
    buyer: RegistrationBuyer;
    participantEmail: string;
    self: boolean;
    busy: boolean;
    onClose: () => void;
    children: ReactNode;
}) {
    const { t } = useT();
    return (
        <NativeModalFrame
            className="training-review-modal"
            aria-label={t('Review course registration')}
            onRequestClose={() => {
                if (!busy) onClose();
            }}
        >
            <header className="training-review-heading">
                <span>
                    <CalendarDays size={24} />
                </span>
                <div>
                    <h2>{t('Review course registration')}</h2>
                    <p>
                        {t(
                            'Check the course and participant before confirming.',
                        )}
                    </p>
                </div>
                <Button
                    size="sm"
                    variant="icon"
                    disabled={busy}
                    aria-label={t('Close')}
                    onClick={onClose}
                >
                    <X size={17} />
                </Button>
            </header>
            <ol
                className="training-review-steps"
                aria-label={t('Registration steps')}
            >
                <li>
                    <CheckCircle2 size={17} />
                    {t('Choose course')}
                </li>
                <li>
                    <CheckCircle2 size={17} />
                    {t('Participant')}
                </li>
                <li aria-current="step">
                    <span>3</span>
                    {t('Review')}
                </li>
            </ol>
            <div className="training-review-grid">
                <TrainingCourseFacts course={course} />
                <div className="training-review-right">
                    <RegistrationParticipant
                        buyer={buyer}
                        participantEmail={participantEmail}
                        self={self}
                    />
                    {children}
                </div>
            </div>
        </NativeModalFrame>
    );
}
