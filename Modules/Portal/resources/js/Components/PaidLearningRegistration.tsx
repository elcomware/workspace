import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { Button } from '@/components/design-system/Button';
import { TabList } from '@/components/design-system/TabList';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Copy, ShoppingBag, TicketCheck, UserRoundCheck } from 'lucide-react';

import { InstantTrainingPurchase } from './InstantTrainingPurchase';
import type {
    RegistrationCourse,
    RegistrationBuyer,
} from './TrainingRegistrationReview';

export type PaidRegistration = {
    offerCode: string;
    total: string;
    currency: string;
    minorUnits: number;
    holdMinutes: number;
    accessDays: number | null;
};
type Seat = {
    reference: string;
    token: string | null;
    expiresAt: string | null;
    state: string;
};

export function PaidLearningRegistration({
    offeringKey,
    paid,
    instantCheckout,
    buyerEmail,
    buyer,
    course,
}: {
    offeringKey: string;
    paid: PaidRegistration;
    instantCheckout: boolean;
    buyerEmail: string;
    buyer: RegistrationBuyer;
    course: RegistrationCourse;
}) {
    const { t } = useT(),
        f = useFormat();
    const [tab, setTab] = useState<'buy' | 'reserve' | 'claim'>(
            instantCheckout ? 'buy' : 'reserve',
        ),
        [order, setOrder] = useState(''),
        [email, setEmail] = useState(''),
        [ref, setRef] = useState(''),
        [token, setToken] = useState(''),
        [hold, setHold] = useState<Seat | null>(null),
        [state, setState] = useState(''),
        [busy, setBusy] = useState(false),
        [error, setError] = useState(false),
        [copied, setCopied] = useState(false);
    const base = '/portal/learning/register/' + offeringKey;
    async function submit(action: 'reserve' | 'claim') {
        setBusy(true);
        setError(false);
        setState('');
        try {
            const xsrf = document.cookie
                .split('; ')
                .find((x) => x.startsWith('XSRF-TOKEN='))
                ?.slice('XSRF-TOKEN='.length);
            if (!xsrf) throw new Error();
            const response = await fetch(base + '/' + action, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(xsrf),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(
                    action === 'reserve'
                        ? { orderReference: order, participantEmail: email }
                        : { reference: ref, token },
                ),
            });
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (action === 'reserve') {
                setHold(data);
                setRef(data.reference);
                setToken(data.token ?? '');
                setCopied(false);
            } else {
                setState(data.state);
                if (data.state === 'claimed') setToken('');
            }
        } catch {
            setError(true);
        } finally {
            setBusy(false);
        }
    }
    const labels: Record<string, string> = {
        awaiting_payment: t('Awaiting verified payment'),
        paid: t('Paid · awaiting participant'),
        expired: t('Seat hold expired'),
        review_required: t('Payment requires allocation review'),
        claimed: t('Your registration is approved.'),
        waitlisted: t('Waitlisted · do not pay until a seat is held.'),
        finance_review: t('Referred to Finance'),
    };
    return (
        <div className="learning-paid-registration">
            <div className="learning-register-price">
                <strong>
                    {f.money(paid.total, paid.currency, paid.minorUnits)}
                </strong>
                <small>
                    {paid.holdMinutes} {t('Hold minutes')}
                    {paid.accessDays === null
                        ? ''
                        : ' · ' + paid.accessDays + ' ' + t('Access days')}
                </small>
            </div>
            <TabList
                id="paid-seat"
                label={t('Course registration')}
                attached
                value={tab}
                onChange={setTab}
                items={[
                    ...(instantCheckout
                        ? [
                              {
                                  id: 'buy' as const,
                                  label: t('Buy course'),
                                  icon: ShoppingBag,
                                  panelId: 'paid-seat-panel',
                              },
                          ]
                        : []),
                    {
                        id: 'reserve',
                        label: t('Reserve seat'),
                        icon: TicketCheck,
                        panelId: 'paid-seat-panel',
                    },
                    {
                        id: 'claim',
                        label: t('Claim seat'),
                        icon: UserRoundCheck,
                        panelId: 'paid-seat-panel',
                    },
                ]}
            />
            <div
                className="learning-paid-panel"
                id="paid-seat-panel"
                role="tabpanel"
                aria-labelledby={'paid-seat-tab-' + tab}
            >
                {tab === 'buy' && instantCheckout ? (
                    <InstantTrainingPurchase
                        base={base}
                        buyerEmail={buyerEmail}
                        buyer={buyer}
                        course={course}
                    />
                ) : tab === 'reserve' ? (
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            void submit('reserve');
                        }}
                    >
                        <small>
                            {t(
                                'Use your accepted training order before payment. The participant can be another person.',
                            )}
                        </small>
                        <a
                            className="learning-register-course-link"
                            href={
                                '/' +
                                (f.locale.startsWith('fr') ? 'fr' : 'en') +
                                '/offers/' +
                                encodeURIComponent(
                                    paid.offerCode.replaceAll('_', '-'),
                                )
                            }
                        >
                            {t('View training offer')}
                        </a>
                        <label>
                            {t('Order reference')}
                            <input
                                required
                                value={order}
                                maxLength={80}
                                onChange={(e) => setOrder(e.target.value)}
                            />
                        </label>
                        <label>
                            {t('Participant email')}
                            <input
                                required
                                type="email"
                                autoComplete="off"
                                value={email}
                                onChange={(e) => setEmail(e.target.value)}
                            />
                        </label>
                        <Button type="submit" variant="primary" loading={busy}>
                            {t('Reserve seat')}
                        </Button>
                        {hold &&
                        ['held', 'paid'].includes(hold.state) &&
                        hold.token !== null ? (
                            <section className="learning-paid-code">
                                <strong>
                                    {hold.state === 'paid'
                                        ? t('Paid · awaiting participant')
                                        : t('Seat held until') +
                                          ' ' +
                                          f.dateTime(hold.expiresAt)}
                                </strong>
                                <small>
                                    {t(
                                        'Share these two codes privately with the named participant. Payment must be verified before access.',
                                    )}
                                </small>
                                <div>
                                    <small>{t('Reference')}</small>
                                    <code>{hold.reference}</code>
                                </div>
                                <div>
                                    <small>{t('Claim code')}</small>
                                    <code>{hold.token}</code>
                                </div>
                                <Button
                                    size="sm"
                                    onClick={() =>
                                        void navigator.clipboard
                                            .writeText(
                                                window.location.origin +
                                                    base +
                                                    '\n' +
                                                    hold.reference +
                                                    '\n' +
                                                    hold.token,
                                            )
                                            .then(() => setCopied(true))
                                            .catch(() => setCopied(false))
                                    }
                                >
                                    <Copy size={15} />
                                    {t(
                                        copied
                                            ? 'Copied'
                                            : 'Copy claim details',
                                    )}
                                </Button>
                            </section>
                        ) : hold ? (
                            <p role="status">
                                {hold.state === 'claimed'
                                    ? t('Seat claimed')
                                    : (labels[hold.state] ??
                                      t('Review required'))}
                            </p>
                        ) : null}
                    </form>
                ) : (
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            void submit('claim');
                        }}
                    >
                        <small>
                            {t(
                                'Sign in using the participant email and enter the two codes. No card details are collected here.',
                            )}
                        </small>
                        <label>
                            {t('Reference')}
                            <input
                                required
                                maxLength={26}
                                autoComplete="off"
                                value={ref}
                                onChange={(e) => setRef(e.target.value)}
                            />
                        </label>
                        <label>
                            {t('Claim code')}
                            <input
                                required
                                type="password"
                                maxLength={64}
                                autoComplete="off"
                                value={token}
                                onChange={(e) => setToken(e.target.value)}
                            />
                        </label>
                        <Button type="submit" variant="primary" loading={busy}>
                            {t('Claim seat')}
                        </Button>
                        {state && (
                            <p role="status">
                                {labels[state] ?? t('Review required')}
                            </p>
                        )}
                        {state === 'claimed' && (
                            <Link
                                href="/portal/learning"
                                className="learning-register-course-link"
                            >
                                {t('My learning')}
                            </Link>
                        )}
                    </form>
                )}
                {error && (
                    <p role="alert">
                        {t('This training purchase is not available.')}
                    </p>
                )}
            </div>
        </div>
    );
}
