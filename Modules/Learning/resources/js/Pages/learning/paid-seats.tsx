import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    ArrowLeft,
    ArrowRight,
    BadgeCheck,
    Clock3,
    TicketCheck,
} from 'lucide-react';
import { Panel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { useT, msg } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';

type Seat = {
    id: number;
    reference: string;
    buyer: string;
    orderReference: string | null;
    state: string;
    expiresAt: string;
    createdAt: string;
    revision: number;
    latePaymentRecorded: boolean;
};
type Decision = 'promote' | 'waitlist' | 'refer_finance';
type Detail = Seat & {
    paymentVerified: boolean;
    history: {
        revision: number;
        decision: Decision;
        reason: string;
        created_at: string;
    }[];
};
const labels: Record<string, string> = {
    held: msg('Seat held'),
    paid: msg('Paid · awaiting participant'),
    expired: msg('Expired'),
    waitlisted: msg('Waitlisted'),
    review_required: msg('Review required'),
    finance_review: msg('Referred to Finance'),
};
const actions: Record<Decision, string> = {
    promote: msg('Allocate seat'),
    waitlist: msg('Move to waitlist'),
    refer_finance: msg('Refer to Finance'),
};
function ReviewDialog({
    base,
    selected,
    decision,
    onClose,
}: {
    base: string;
    selected: Detail;
    decision: Decision;
    onClose: () => void;
}) {
    const { t } = useT(),
        form = useForm({ revision: selected.revision, decision, reason: '' });
    return (
        <NativeModalFrame
            className="learning-modal"
            aria-label={t(actions[decision])}
            onRequestClose={onClose}
        >
            <h2>{t(actions[decision])}</h2>
            <p>
                {selected.orderReference ?? selected.reference} ·{' '}
                {selected.buyer}
            </p>
            {decision === 'refer_finance' && (
                <small>
                    {t(
                        'This records a referral only. Finance determines any refund.',
                    )}
                </small>
            )}
            <form
                className="learning-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(base + '/' + selected.id + '/decision', {
                        preserveScroll: true,
                        onSuccess: onClose,
                    });
                }}
            >
                <label>
                    {t('Reason')}
                    <textarea
                        required
                        maxLength={500}
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                    />
                </label>
                {Object.values(form.errors).map((e, i) => (
                    <p key={i} role="alert">
                        {e}
                    </p>
                ))}
                <div className="learning-actions">
                    <Button onClick={onClose}>{t('Cancel')}</Button>
                    <Button
                        variant="primary"
                        type="submit"
                        loading={form.processing}
                        disabled={!form.data.reason.trim()}
                    >
                        {t(actions[decision])}
                    </Button>
                </div>
            </form>
        </NativeModalFrame>
    );
}
export default function PaidSeats({
    organization,
    offering,
    seats,
    selected,
}: {
    organization: Organization;
    offering: { id: number; title: string; capacity: number | null };
    seats: { rows: Seat[]; total: number; page: number; lastPage: number };
    selected: Detail | null;
}) {
    const { t } = useT(),
        f = useFormat();
    const path = '/work/' + organization.slug + '/learning/offerings',
        base = path + '/' + offering.id + '/paid-seats';
    const [decision, setDecision] = useState<Decision | null>(null);
    return (
        <div className="learning-workspace">
            <Head title={t('Review paid seats')} />
            <div className="learning-toolbar">
                <Link
                    className="learning-link"
                    href={path + '?offering=' + offering.id}
                >
                    <ArrowLeft size={15} />
                    {t('Offerings & cohorts')}
                </Link>
            </div>
            <div className="learning-paid-review-grid">
                <Panel
                    title={t('Seat allocation queue')}
                    description={offering.title}
                >
                    {seats.rows.length === 0 && (
                        <p>{t('No seats awaiting allocation.')}</p>
                    )}
                    {seats.rows.map((row) => (
                        <Link
                            key={row.id}
                            className="learning-paid-seat-row"
                            data-selected={selected?.id === row.id}
                            href={
                                base + '?seat=' + row.id + '&page=' + seats.page
                            }
                        >
                            <div>
                                <strong>{row.buyer}</strong>
                                <small>
                                    {row.orderReference ?? row.reference}
                                </small>
                            </div>
                            <small>
                                {t(labels[row.state] ?? 'Review required')}
                            </small>
                            <ArrowRight size={14} />
                        </Link>
                    ))}
                    <div className="learning-actions">
                        <Button
                            size="sm"
                            disabled={seats.page <= 1}
                            onClick={() =>
                                router.get(base, { page: seats.page - 1 })
                            }
                        >
                            {t('Previous')}
                        </Button>
                        <small>
                            {seats.page}/{seats.lastPage} · {seats.total}
                        </small>
                        <Button
                            size="sm"
                            disabled={seats.page >= seats.lastPage}
                            onClick={() =>
                                router.get(base, { page: seats.page + 1 })
                            }
                        >
                            {t('Next')}
                        </Button>
                    </div>
                </Panel>
                <Panel
                    title={
                        selected
                            ? (selected.orderReference ?? selected.reference)
                            : t('Seat review')
                    }
                    description={selected?.buyer}
                >
                    {selected ? (
                        <div className="learning-form">
                            <div className="learning-question">
                                <div className="learning-toolbar">
                                    <TicketCheck size={18} />
                                    <strong>
                                        {t(
                                            labels[selected.state] ??
                                                'Review required',
                                        )}
                                    </strong>
                                </div>
                                <div className="learning-toolbar">
                                    <Clock3 size={15} />
                                    <span>
                                        {t(
                                            selected.state === 'held'
                                                ? 'Seat held until'
                                                : 'Requested on',
                                        )}
                                        :{' '}
                                        {f.dateTime(
                                            selected.state === 'held'
                                                ? selected.expiresAt
                                                : selected.createdAt,
                                        )}
                                    </span>
                                </div>
                            </div>
                            <div className="learning-question">
                                <div className="learning-toolbar">
                                    <BadgeCheck size={18} />
                                    <strong>
                                        {selected.paymentVerified
                                            ? t('Verified payment')
                                            : t('Payment not verified')}
                                    </strong>
                                </div>
                                <small>
                                    {t(
                                        'Only confirmed funds and an available seat can grant access.',
                                    )}
                                </small>
                            </div>
                            {!['held', 'paid'].includes(selected.state) && (
                                <div className="learning-actions">
                                    {(
                                        [
                                            'promote',
                                            'waitlist',
                                            'refer_finance',
                                        ] as const
                                    ).map((action) => (
                                        <Button
                                            size="sm"
                                            key={action}
                                            variant={
                                                action === 'promote'
                                                    ? 'primary'
                                                    : undefined
                                            }
                                            onClick={() => setDecision(action)}
                                        >
                                            {t(actions[action])}
                                        </Button>
                                    ))}
                                </div>
                            )}
                            {selected.history.length > 0 && (
                                <div className="learning-question">
                                    <strong>{t('Decision history')}</strong>
                                    {selected.history.map((event) => (
                                        <div
                                            className="learning-paid-seat-history"
                                            key={event.revision}
                                        >
                                            <strong>
                                                {t(actions[event.decision])}
                                            </strong>
                                            <small>
                                                {f.dateTime(event.created_at)} ·{' '}
                                                {t('Version')} {event.revision}
                                            </small>
                                            <p>{event.reason}</p>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    ) : (
                        <p>{t('Select a reservation to review.')}</p>
                    )}
                </Panel>
            </div>
            {selected && decision && (
                <ReviewDialog
                    selected={selected}
                    decision={decision}
                    base={base}
                    onClose={() => setDecision(null)}
                />
            )}
        </div>
    );
}
