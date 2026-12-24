import { Button } from '@/components/design-system/Button';
import { ElcomwareLogo } from '@/components/design-system/ElcomwareLogo';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';
import { ArrowRight, Clock3, KeyRound, ShieldCheck } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import './invitation.css';

type Props = {
    invitation: {
        id: number;
        project: string;
        canApprove: boolean;
        expiresAt: string;
    };
};

export default function ClientInvitation({ invitation }: Props) {
    const { locale, t } = useT();
    const format = useFormat();
    const form = useForm({ invitation_id: invitation.id });
    const [failure, setFailure] = useState<'invitation' | 'connection'>();
    const title = t('Client invitation');

    function accept(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;
        setFailure(undefined);
        form.post('/portal/invitation', {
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
        });
    }

    return (
        <main className="client-invite">
            <Head title={title} />
            <Panel
                className="client-invite-card"
                aria-labelledby="client-invite-project"
            >
                <header className="client-invite-mast">
                    <ElcomwareLogo
                        lang={locale === 'fr' ? 'fr' : 'en'}
                        adaptive
                    />
                    <span className="client-invite-verified">
                        <ShieldCheck size={16} aria-hidden="true" />
                        {t('Verified email')}
                    </span>
                </header>

                <div className="client-invite-heading">
                    <p>{title}</p>
                    <h1 id="client-invite-project">{invitation.project}</h1>
                </div>

                <dl className="client-invite-meta">
                    <div>
                        <dt>
                            <KeyRound size={16} aria-hidden="true" />
                            {t('Access level')}
                        </dt>
                        <dd>
                            {invitation.canApprove
                                ? t('Read updates and approve work')
                                : t('Read project updates')}
                        </dd>
                    </div>
                    <div>
                        <dt>
                            <Clock3 size={16} aria-hidden="true" />
                            {t('Link expires')}
                        </dt>
                        <dd>
                            <time dateTime={invitation.expiresAt}>
                                {format.dateTime(invitation.expiresAt)}
                            </time>
                        </dd>
                    </div>
                </dl>

                <form
                    className="client-invite-action"
                    onSubmit={accept}
                    aria-busy={form.processing}
                >
                    {failure && (
                        <p
                            className="client-invite-error"
                            id="client-invite-error"
                            role="alert"
                        >
                            {failure === 'connection'
                                ? t(
                                      'We could not reach the client space. Try again.',
                                  )
                                : t(
                                      'This invitation could not be accepted. Ask your project contact for a new link.',
                                  )}
                        </p>
                    )}
                    <Button
                        type="submit"
                        variant="primary"
                        loading={form.processing}
                        aria-describedby={
                            failure
                                ? 'client-invite-error client-invite-next'
                                : 'client-invite-next'
                        }
                    >
                        {form.processing
                            ? t('Accepting…')
                            : t('Accept invitation')}
                        {!form.processing && (
                            <ArrowRight size={17} aria-hidden="true" />
                        )}
                    </Button>
                    <p id="client-invite-next">
                        {t(
                            'Accepting opens the client space for this project.',
                        )}
                    </p>
                </form>
            </Panel>
        </main>
    );
}
