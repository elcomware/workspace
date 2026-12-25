import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { ArrowRight, Copy, ShieldCheck } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { CheckboxField } from '@/components/design-system/Controls';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Quote = {
    review: string;
    self: boolean;
    titleEn: string;
    titleFr: string;
    total: string;
    tax: string;
    net: string;
    currency: string;
    minorUnits: number;
    scopeEn: string;
    scopeFr: string;
    termsEn: string;
    termsFr: string;
    termsVersion: string;
    expiresAt: string;
};
type Reservation = {
    state: string;
    reference: string;
    claimCode: string | null;
    expiresAt: string | null;
    next: string;
};

export function InstantTrainingPurchase({
    base,
    buyerEmail,
}: {
    base: string;
    buyerEmail: string;
}) {
    const { t, locale } = useT();
    const f = useFormat();
    const [email, setEmail] = useState(buyerEmail);
    const [quote, setQuote] = useState<Quote | null>(null);
    const [accepted, setAccepted] = useState(false);
    const [reservation, setReservation] = useState<Reservation | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(false);
    const [copied, setCopied] = useState(false);
    const fr = locale.startsWith('fr');

    async function review() {
        setBusy(true);
        setError(false);
        try {
            setQuote(
                await request<Quote>(base + '/quote', {
                    participantEmail: email,
                }),
            );
            setAccepted(false);
        } catch {
            setError(true);
        } finally {
            setBusy(false);
        }
    }

    async function purchase() {
        if (!quote || !accepted || busy) return;
        setBusy(true);
        setError(false);
        try {
            const result = await request<Reservation>(base + '/purchase', {
                review: quote.review,
                accepted: true,
            });
            if (
                !result.next.startsWith('/portal/commerce/orders/') ||
                !result.next.endsWith('/payment')
            )
                throw new Error();
            setReservation(result);
            if (quote.self) router.visit(result.next);
        } catch {
            setError(true);
        } finally {
            setBusy(false);
        }
    }

    if (reservation) {
        return (
            <div className="learning-paid-code">
                <strong>{t('Seat reserved')}</strong>
                <small>{t('Payment must be verified before access.')}</small>
                {reservation.claimCode && (
                    <>
                        <small>{t('Reference')}</small>
                        <code>{reservation.reference}</code>
                        <small>{t('Claim code')}</small>
                        <code>{reservation.claimCode}</code>
                        <Button
                            size="sm"
                            onClick={() =>
                                void navigator.clipboard
                                    .writeText(
                                        window.location.origin +
                                            base +
                                            '\n' +
                                            reservation.reference +
                                            '\n' +
                                            reservation.claimCode,
                                    )
                                    .then(() => setCopied(true))
                                    .catch(() => setCopied(false))
                            }
                        >
                            <Copy size={15} />{' '}
                            {t(copied ? 'Copied' : 'Copy claim details')}
                        </Button>
                    </>
                )}
                <Link
                    className="learning-register-course-link"
                    href={reservation.next}
                >
                    {t('Continue to payment')} <ArrowRight size={15} />
                </Link>
            </div>
        );
    }

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                void (quote ? purchase() : review());
            }}
        >
            {!quote ? (
                <>
                    <label>
                        {t('Participant email')}
                        <input
                            type="email"
                            value={email}
                            required
                            maxLength={254}
                            onChange={(event) => setEmail(event.target.value)}
                            autoComplete="email"
                        />
                        <small>
                            {t(
                                'Use your email to learn yourself, or the learner’s email to buy for someone else.',
                            )}
                        </small>
                    </label>
                    <Button variant="primary" type="submit" loading={busy}>
                        {t('Review purchase terms')} <ArrowRight size={15} />
                    </Button>
                </>
            ) : (
                <>
                    <div className="learning-purchase-summary">
                        <strong>{fr ? quote.titleFr : quote.titleEn}</strong>
                        <small>{email}</small>
                        <dl>
                            <div>
                                <dt>{t('Net')}</dt>
                                <dd>
                                    {f.money(
                                        quote.net,
                                        quote.currency,
                                        quote.minorUnits,
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Tax')}</dt>
                                <dd>
                                    {f.money(
                                        quote.tax,
                                        quote.currency,
                                        quote.minorUnits,
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Total')}</dt>
                                <dd>
                                    <strong>
                                        {f.money(
                                            quote.total,
                                            quote.currency,
                                            quote.minorUnits,
                                        )}
                                    </strong>
                                </dd>
                            </div>
                        </dl>
                        <strong>{t('Scope')}</strong>
                        <p>{fr ? quote.scopeFr : quote.scopeEn}</p>
                        <strong>{t('Terms')}</strong>
                        <p>{fr ? quote.termsFr : quote.termsEn}</p>
                        <small>
                            {t('Terms version')}: {quote.termsVersion}
                        </small>
                    </div>
                    <CheckboxField
                        checked={accepted}
                        onChange={setAccepted}
                        label={t(
                            'I accept these purchase terms and the total shown.',
                        )}
                        disabled={busy}
                    />
                    <div className="learning-purchase-actions">
                        <Button
                            size="sm"
                            disabled={busy}
                            onClick={() => {
                                setQuote(null);
                                setAccepted(false);
                                setError(false);
                            }}
                        >
                            {t('Back')}
                        </Button>
                        <Button
                            variant="primary"
                            type="submit"
                            loading={busy}
                            disabled={!accepted}
                        >
                            <ShieldCheck size={15} />
                            {t('Continue to payment')}
                        </Button>
                    </div>
                </>
            )}
            {error && (
                <small role="alert">
                    {t('This training purchase is not available.')}
                </small>
            )}
        </form>
    );
}

async function request<T>(url: string, body: object): Promise<T> {
    const cookie = document.cookie
        .split('; ')
        .find((value) => value.startsWith('XSRF-TOKEN='));
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
        },
        body: JSON.stringify(body),
    });
    if (!response.ok) throw new Error();
    return response.json();
}
