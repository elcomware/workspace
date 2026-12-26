import { Button } from '@/components/design-system/Button';
import { ElcomwareLogo } from '@/components/design-system/ElcomwareLogo';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Clock3,
    KeyRound,
    Mail,
    ShieldAlert,
    ShieldCheck,
} from 'lucide-react';
import { useRef, useState, type FormEvent } from 'react';
import './invitation.css';

type Props = {
    token: string;
    status: 'valid' | 'invalid' | 'expired' | 'accepted' | 'revoked';
    invitation: {
        organization_name: string;
        role_title: string;
        unit: string | null;
        team: string | null;
        email: string;
        expires_at: string;
    } | null;
    emailMatches: boolean;
};

export default function Invitation({
    token,
    status,
    invitation,
    emailMatches,
}: Props) {
    const { t } = useT();
    const format = useFormat();
    const form = useForm({});
    const submitting = useRef(false);
    const [failure, setFailure] = useState<'invitation' | 'connection'>();
    const title = t('Staff invitation');
    const offer =
        status === 'valid' && emailMatches && token ? invitation : null;
    const unavailable =
        status === 'expired'
            ? t('Invitation expired')
            : status === 'accepted'
              ? t('Invitation already accepted')
              : status === 'revoked'
                ? t('Invitation revoked')
                : t('Invitation unavailable');

    function accept(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!offer || submitting.current || form.processing) return;
        submitting.current = true;
        setFailure(undefined);
        form.post(`/invitations/${encodeURIComponent(token)}/accept`, {
            onError: () => setFailure('invitation'),
            onHttpException: (response) => {
                setFailure(
                    response.status >= 500 ? 'connection' : 'invitation',
                );
                return false;
            },
            onNetworkError: () => {
                setFailure('connection');
                return false;
            },
            onFinish: () => {
                submitting.current = false;
            },
        });
    }

    return (
        <main className="staff-invite">
            <Head title={title} />
            <Panel
                className="staff-invite-card"
                aria-labelledby="staff-invite-title"
            >
                <header className="staff-invite-mast">
                    <ElcomwareLogo adaptive />
                    {offer && (
                        <span className="staff-invite-verified">
                            <ShieldCheck size={16} aria-hidden="true" />
                            {t('Verified email')}
                        </span>
                    )}
                </header>

                <div className="staff-invite-heading">
                    <p>{title}</p>
                    <h1 id="staff-invite-title">
                        {!offer && <ShieldAlert size={22} aria-hidden="true" />}
                        {offer ? offer.organization_name : unavailable}
                    </h1>
                </div>

                {offer ? (
                    <>
                        <dl className="staff-invite-meta">
                            <div>
                                <dt>
                                    <KeyRound size={16} aria-hidden="true" />
                                    {t('Role')}
                                </dt>
                                <dd>{offer.role_title}</dd>
                            </div>
                            <div>
                                <dt>{t('Access scope')}</dt>
                                <dd>
                                    {offer.team
                                        ? t('Team') + ': ' + offer.team
                                        : offer.unit
                                          ? t('Business unit') +
                                            ': ' +
                                            offer.unit
                                          : t('Organisation-wide')}
                                </dd>
                            </div>
                            <div>
                                <dt>
                                    <Clock3 size={16} aria-hidden="true" />
                                    {t('Link expires')}
                                </dt>
                                <dd>
                                    <time dateTime={offer.expires_at}>
                                        {format.dateTime(offer.expires_at)}
                                    </time>
                                </dd>
                            </div>
                            <div className="staff-invite-recipient">
                                <dt>
                                    <Mail size={16} aria-hidden="true" />
                                    {t('Invited email address')}
                                </dt>
                                <dd>{offer.email}</dd>
                            </div>
                        </dl>

                        <form
                            className="staff-invite-action"
                            onSubmit={accept}
                            aria-busy={form.processing}
                        >
                            {failure && (
                                <p
                                    className="staff-invite-error"
                                    id="staff-invite-error"
                                    role="alert"
                                >
                                    {failure === 'connection'
                                        ? t(
                                              'We could not reach the workspace. Try again.',
                                          )
                                        : t(
                                              'This invitation could not be accepted. Ask an administrator for a new link.',
                                          )}
                                </p>
                            )}
                            <Button
                                type="submit"
                                variant="primary"
                                loading={form.processing}
                                aria-describedby={
                                    failure
                                        ? 'staff-invite-next staff-invite-error'
                                        : 'staff-invite-next'
                                }
                            >
                                {form.processing
                                    ? t('Accepting…')
                                    : t('Accept invitation')}
                                {!form.processing && (
                                    <ArrowRight size={17} aria-hidden="true" />
                                )}
                            </Button>
                            <p id="staff-invite-next">
                                {t(
                                    'Accepting opens this organisation’s workspace.',
                                )}
                            </p>
                        </form>
                    </>
                ) : (
                    <p className="staff-invite-recovery">
                        {status === 'expired' || status === 'accepted'
                            ? t(
                                  'If you still need access, ask an administrator for a new link.',
                              )
                            : t(
                                  'Check that you’re using the invited account, or ask an administrator for a new link.',
                              )}
                    </p>
                )}

                <Link
                    href="/work"
                    className={
                        offer
                            ? 'staff-invite-back'
                            : 'staff-invite-back v-button v-secondary v-size-md'
                    }
                >
                    <ArrowLeft size={15} aria-hidden="true" />
                    {t('Back to organisations')}
                </Link>
            </Panel>
        </main>
    );
}

Invitation.layout = [] as never[];
