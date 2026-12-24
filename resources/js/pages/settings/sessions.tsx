import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, router, usePage } from '@inertiajs/react';
import { Laptop, LogOut } from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/design-system/DataTable';
import { HelpTip } from '@/components/design-system/HelpTip';
import { logout } from '@/routes';

type SessionRow = {
    id: string;
    ip_address: string;
    device: string;
    last_activity: string;
    is_current: boolean;
};

type Props = {
    sessions: SessionRow[];
    sessionManagementAvailable: boolean;
};

export default function Sessions({
    sessions,
    sessionManagementAvailable,
}: Props) {
    const formatter = useFormat();
    const { t } = useT();
    const { errors } = usePage().props;
    const [busy, setBusy] = useState(false);
    const [confirm, setConfirm] = useState<string>();
    const current = sessions.find((s) => s.is_current);
    const others = sessions.filter((s) => !s.is_current);
    const othersCount = others.length;
    const selected = others.find((s) => s.id === confirm);

    const signOutOthers = () => {
        if (!sessionManagementAvailable || busy || othersCount === 0) return;
        router.delete('/settings/sessions/others', {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    };

    const revoke = (sessionId: string) => {
        if (!sessionManagementAvailable || busy) return;
        router.delete('/settings/sessions/' + encodeURIComponent(sessionId), {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    };

    const signOutHere = () => {
        router.post(logout.url());
    };

    const signOutHereButton = (
        <button type="button" onClick={signOutHere}>
            <LogOut size={15} /> {t('Sign out here')}
        </button>
    );

    return (
        <>
            <Head title={t('Active sessions')} />

            <div>
                <h2>
                    {t('Sessions')}{' '}
                    <HelpTip
                        label={t('Sessions')}
                        ariaLabel={t('Session management help')}
                    >
                        {t(
                            'Remove a session to end its access. Already-running requests may finish; a remembered sign-in may open a new session. Change your password if you suspect unauthorized access.',
                        )}
                    </HelpTip>
                </h2>
                <p>{t('Review devices signed into your account.')}</p>
            </div>

            {errors.session && (
                <p className="ac-error" role="alert">
                    {errors.session}
                </p>
            )}

            {!sessionManagementAvailable ? (
                <div className="ac-note">
                    <p>
                        {t(
                            'Session management is unavailable. You can still sign out here.',
                        )}
                    </p>
                    {signOutHereButton}
                </div>
            ) : (
                <>
                    {current && (
                        <div className="ac-note account-devices">
                            <div>
                                <strong>
                                    {current.device} · {t('This device')}
                                </strong>
                                <p>
                                    {current.ip_address} · {t('Last active')}{' '}
                                    {formatter.dateTime(current.last_activity)}
                                </p>
                            </div>
                            {signOutHereButton}
                        </div>
                    )}
                    {confirm && (
                        <div className="ac-note account-confirm">
                            <strong>
                                {confirm === 'others'
                                    ? t('Remove all other active sessions?')
                                    : t(
                                          'Remove the session on :device (:ip)?',
                                          {
                                              device:
                                                  selected?.device ||
                                                  t('Device'),
                                              ip:
                                                  selected?.ip_address ||
                                                  t('Unknown IP'),
                                          },
                                      )}
                            </strong>
                            <button
                                type="button"
                                disabled={busy}
                                onClick={() => {
                                    if (confirm === 'others') signOutOthers();
                                    else revoke(confirm);
                                    setConfirm(undefined);
                                }}
                            >
                                {t('Confirm removal')}
                            </button>
                            <button
                                type="button"
                                onClick={() => setConfirm(undefined)}
                            >
                                {t('Cancel')}
                            </button>
                        </div>
                    )}
                    {othersCount > 0 ? (
                        <div className="account-session-list">
                            <DataTable
                                id="account-sessions"
                                title={t('Other sessions')}
                                rows={others}
                                pageSize={5}
                                columns={[
                                    {
                                        key: 'device',
                                        label: t('Device'),
                                        value: (s) => s.device,
                                        filter: true,
                                        render: (s) => (
                                            <span className="account-devices">
                                                <Laptop size={16} />
                                                {s.device}
                                            </span>
                                        ),
                                    },
                                    {
                                        key: 'ip',
                                        label: t('IP address'),
                                        value: (s) => s.ip_address,
                                        filter: true,
                                    },
                                    {
                                        key: 'active',
                                        label: t('Last active'),
                                        value: (s) => s.last_activity,
                                        render: (s) => (
                                            <time dateTime={s.last_activity}>
                                                {formatter.dateTime(
                                                    s.last_activity,
                                                )}
                                            </time>
                                        ),
                                    },
                                    {
                                        key: 'revoke',
                                        label: t('Access'),
                                        value: () => '',
                                        render: (s) => (
                                            <button
                                                type="button"
                                                disabled={busy}
                                                onClick={() => setConfirm(s.id)}
                                            >
                                                {t('Remove session')}
                                            </button>
                                        ),
                                    },
                                ]}
                            />
                        </div>
                    ) : (
                        <p>{t('No other active sessions.')}</p>
                    )}
                    <footer>
                        {othersCount > 0 && (
                            <button
                                type="button"
                                disabled={busy}
                                onClick={() => setConfirm('others')}
                            >
                                {t('Remove other sessions (:count)', {
                                    count: formatter.number(othersCount),
                                })}
                            </button>
                        )}
                        {!current && signOutHereButton}
                    </footer>
                </>
            )}
        </>
    );
}
