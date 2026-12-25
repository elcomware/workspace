import { Head } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    BadgeCheck,
    KeyRound,
    LockKeyhole,
    Mail,
    UserRound,
} from 'lucide-react';
import { useState } from 'react';
import { ElcomwareLogo } from '@/components/design-system/ElcomwareLogo';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { CheckboxField } from '@/components/design-system/Controls';
import { Input } from '@/components/ui/input';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import '@Modules/Portal/resources/css/commerce-buyer.css';

type Step = 'email' | 'code' | 'credentials';
type Props = {
    step: Step;
    product: {
        titleEn: string;
        titleFr: string;
        scopeEn: string;
        scopeFr: string;
        currency: string;
        minorUnits: number;
        total: string;
    };
    consent: { version: string; textEn: string; textFr: string };
    offerUrl: string;
    requestUrl: string;
    verifyUrl: string;
    registrationUrl: string;
    loginUrl: string;
};

export default function CommerceGuest({
    step,
    product,
    consent,
    offerUrl,
    requestUrl,
    verifyUrl,
    registrationUrl,
    loginUrl,
}: Props) {
    const { t, locale } = useT();
    const fr = locale.startsWith('fr');
    const f = useFormat(fr ? 'fr-TG' : 'en-GB');
    const [email, setEmail] = useState('');
    const [code, setCode] = useState('');
    const [name, setName] = useState('');
    const [password, setPassword] = useState('');
    const [confirmation, setConfirmation] = useState('');
    const [accepted, setAccepted] = useState(false);
    const [resend, setResend] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const emailStep = step === 'email' || (step === 'code' && resend);
    const heading = emailStep
        ? t('Confirm your email')
        : step === 'code'
          ? t('Enter email proof')
          : t('Set up your customer account');

    async function submit() {
        if (busy) return;
        setBusy(true);
        setError('');
        try {
            const cookie = document.cookie
                .split('; ')
                .find((value) => value.startsWith('XSRF-TOKEN='));
            const url = emailStep
                ? requestUrl
                : step === 'code'
                  ? verifyUrl
                  : registrationUrl;
            const data = emailStep
                ? { email }
                : step === 'code'
                  ? { code }
                  : {
                        name,
                        password,
                        password_confirmation: confirmation,
                        accepted,
                    };
            const response = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
                },
                body: JSON.stringify(data),
            });
            const result: { next?: string; step?: Step; message?: string } =
                await response.json();
            if (!response.ok) {
                setError(
                    result.message ??
                        t('Review unavailable. Please reopen the offer.'),
                );
                return;
            }
            if (result.next === loginUrl) {
                window.location.assign(loginUrl);
                return;
            }
            if (result.step === 'code' || result.step === 'credentials') {
                window.location.reload();
                return;
            }
            setError(t('Review unavailable. Please reopen the offer.'));
        } catch {
            setError(t('Review unavailable. Please reopen the offer.'));
        } finally {
            setBusy(false);
            setCode('');
            setPassword('');
            setConfirmation('');
        }
    }

    return (
        <div className="buyer-checkout">
            <Head title={t('Secure customer access')} />
            <header className="buyer-checkout-header">
                <a href={offerUrl} aria-label={t('Back to offer')}>
                    <ElcomwareLogo adaptive />
                </a>
                <a className="buyer-link" href={loginUrl}>
                    <KeyRound size={17} /> {t('Sign in')}
                </a>
            </header>
            <main className="buyer-checkout-content">
                <a className="buyer-link" href={offerUrl}>
                    <ArrowLeft size={16} /> {t('Back to offer')}
                </a>
                <div className="buyer-checkout-grid buyer-guest-grid">
                    <section className="buyer-product">
                        <span className="buyer-kicker">
                            <span className="v-icon-tile is-sm">
                                <LockKeyhole size={17} />
                            </span>
                            {t('Secure customer access')}
                        </span>
                        <h1>{fr ? product.titleFr : product.titleEn}</h1>
                        <p className="buyer-product-scope">
                            {fr ? product.scopeFr : product.scopeEn}
                        </p>
                        <div className="buyer-summary-total">
                            <span>{t('Total')}</span>
                            <strong>
                                {f.money(
                                    product.total,
                                    product.currency,
                                    product.minorUnits,
                                )}
                            </strong>
                        </div>
                        <ol className="buyer-guest-steps">
                            {(
                                [
                                    ['email', Mail, t('Confirm your email')],
                                    ['code', KeyRound, t('Enter email proof')],
                                    [
                                        'credentials',
                                        UserRound,
                                        t('Set up your customer account'),
                                    ],
                                ] as const
                            ).map(([key, Icon, label], i) => (
                                <li
                                    key={key}
                                    aria-current={
                                        step === key ? 'step' : undefined
                                    }
                                >
                                    {['email', 'code', 'credentials'].indexOf(
                                        step,
                                    ) > i ? (
                                        <BadgeCheck size={19} />
                                    ) : (
                                        <Icon size={19} />
                                    )}
                                    <span>{label}</span>
                                </li>
                            ))}
                        </ol>
                    </section>
                    <Panel
                        className="buyer-summary buyer-guest"
                        title={<>{heading}</>}
                    >
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                void submit();
                            }}
                        >
                            {emailStep ? (
                                <>
                                    <p>
                                        {t(
                                            'Existing customer? Sign in using your normal account, or verify your email to continue.',
                                        )}
                                    </p>
                                    <label htmlFor="guest-email">
                                        {t('Email address')}
                                    </label>
                                    <Input
                                        id="guest-email"
                                        type="email"
                                        autoComplete="email"
                                        value={email}
                                        onChange={(event) =>
                                            setEmail(event.target.value)
                                        }
                                        maxLength={255}
                                        required
                                        disabled={busy}
                                    />
                                </>
                            ) : step === 'code' ? (
                                <>
                                    <p role="status">
                                        {t(
                                            'If the address can receive the message, check your inbox for the one-time proof code.',
                                        )}
                                    </p>
                                    <label htmlFor="guest-code">
                                        {t('Email proof code')}
                                    </label>
                                    <Input
                                        id="guest-code"
                                        type="text"
                                        autoComplete="one-time-code"
                                        value={code}
                                        onChange={(event) =>
                                            setCode(event.target.value)
                                        }
                                        maxLength={105}
                                        required
                                        disabled={busy}
                                        spellCheck={false}
                                    />
                                    <Button
                                        variant="ghost"
                                        type="button"
                                        disabled={busy}
                                        onClick={() => setResend(true)}
                                    >
                                        {t('Request another code')}
                                    </Button>
                                </>
                            ) : (
                                <>
                                    <div className="buyer-identity">
                                        <BadgeCheck size={20} />{' '}
                                        {t('Email proof confirmed')}
                                    </div>
                                    <label htmlFor="guest-name">
                                        {t('Full name')}
                                    </label>
                                    <Input
                                        id="guest-name"
                                        autoComplete="name"
                                        value={name}
                                        onChange={(event) =>
                                            setName(event.target.value)
                                        }
                                        maxLength={255}
                                        required
                                        disabled={busy}
                                    />
                                    <label htmlFor="guest-password">
                                        {t('Password')}
                                    </label>
                                    <Input
                                        id="guest-password"
                                        type="password"
                                        autoComplete="new-password"
                                        value={password}
                                        onChange={(event) =>
                                            setPassword(event.target.value)
                                        }
                                        minLength={12}
                                        maxLength={128}
                                        required
                                        disabled={busy}
                                    />
                                    <label htmlFor="guest-confirmation">
                                        {t('Confirm password')}
                                    </label>
                                    <Input
                                        id="guest-confirmation"
                                        type="password"
                                        autoComplete="new-password"
                                        value={confirmation}
                                        onChange={(event) =>
                                            setConfirmation(event.target.value)
                                        }
                                        minLength={12}
                                        maxLength={128}
                                        required
                                        disabled={busy}
                                    />
                                    <section
                                        className="buyer-terms"
                                        aria-labelledby="guest-consent-title"
                                    >
                                        <div className="buyer-terms-heading">
                                            <h2 id="guest-consent-title">
                                                {t('Customer account consent')}
                                            </h2>
                                            <small>{consent.version}</small>
                                        </div>
                                        <p tabIndex={0}>
                                            {fr
                                                ? consent.textFr
                                                : consent.textEn}
                                        </p>
                                    </section>
                                    <CheckboxField
                                        checked={accepted}
                                        onChange={setAccepted}
                                        label={t(
                                            'I accept the customer account consent shown.',
                                        )}
                                        disabled={busy}
                                    />
                                </>
                            )}
                            {error && (
                                <p role="alert" className="buyer-error">
                                    {error}
                                </p>
                            )}
                            <Button
                                type="submit"
                                variant="primary"
                                loading={busy}
                                disabled={
                                    busy ||
                                    (step === 'credentials' && !accepted)
                                }
                            >
                                {emailStep
                                    ? t('Send email proof')
                                    : step === 'code'
                                      ? t('Verify email proof')
                                      : t('Continue to sign in')}
                                <ArrowRight size={17} />
                            </Button>
                            <a className="buyer-link" href={loginUrl}>
                                {t('Sign in using an existing account')}
                            </a>
                        </form>
                        <div className="buyer-payment-notice">
                            <LockKeyhole size={17} />{' '}
                            {t('No payment was processed.')}
                        </div>
                    </Panel>
                </div>
            </main>
        </div>
    );
}
