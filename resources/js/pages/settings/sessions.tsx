import { useFormat } from '@/lib/format';
import { Head, router } from '@inertiajs/react';
import { Laptop, LogOut } from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/v11/DataTable';
import { logout } from '@/routes';

type SessionRow = {
    id: string;
    ip_address: string;
    device: string;
    user_agent: string;
    last_active: string;
    last_activity: string;
    is_current: boolean;
};

type Props = {
    sessions: SessionRow[];
};

export default function Sessions({ sessions }: Props) {
    const formatter = useFormat();
    const [busy, setBusy] = useState(false);
    const [confirm, setConfirm] = useState<string>();
    const current = sessions.find((s) => s.is_current);
    const others = sessions.filter((s) => !s.is_current);
    const othersCount = others.length;
    const signOutOthers = () => {
        if (busy || othersCount === 0) return;
        router.delete('/settings/sessions/others', {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    };

    const revoke = (sessionId: string) => {
        if (busy) return;
        router.delete(`/settings/sessions/${encodeURIComponent(sessionId)}`, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    };

    const signOutHere = () => {
        router.post(logout.url());
    };

    return (
        <>
            <Head title="Active sessions" />

            <div>
                <h2>Sessions</h2>
                <p>
                    Review devices signed into your account and revoke any
                    sessions you no longer recognise.
                </p>
            </div>

            {current && (
                <div className="ac-note account-devices">
                    <div>
                        <strong>{current.device} · This device</strong>
                        <p>
                            {current.ip_address} · Active {current.last_active}
                        </p>
                    </div>
                    <button type="button" onClick={signOutHere}>
                        <LogOut size={15} /> Sign out here
                    </button>
                </div>
            )}
            {confirm && (
                <div className="ac-note account-confirm">
                    <strong>
                        {confirm === 'others'
                            ? 'Sign out every other device?'
                            : 'Sign out ' +
                              (others.find((s) => s.id === confirm)?.device ??
                                  'device') +
                              ' (' +
                              (others.find((s) => s.id === confirm)
                                  ?.ip_address ?? 'unknown IP') +
                              ')?'}
                    </strong>
                    <button
                        type="button"
                        onClick={() => {
                            if (confirm === 'others') signOutOthers();
                            else revoke(confirm);
                            setConfirm(undefined);
                        }}
                    >
                        Confirm sign out
                    </button>
                    <button type="button" onClick={() => setConfirm(undefined)}>
                        Cancel
                    </button>
                </div>
            )}
            {othersCount > 0 ? (
                <div className="account-session-list">
                    <DataTable
                        id="account-sessions"
                        title="Other sessions"
                        rows={others}
                        pageSize={5}
                        columns={[
                            {
                                key: 'device',
                                label: 'Device',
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
                                label: 'IP address',
                                value: (s) => s.ip_address,
                                filter: true,
                            },
                            {
                                key: 'active',
                                label: 'Last active',
                                value: (s) => s.last_activity,
                                render: (s) => (
                                    <time
                                        dateTime={s.last_activity}
                                        title={formatter.dateTime(
                                            s.last_activity,
                                        )}
                                    >
                                        {s.last_active}
                                    </time>
                                ),
                            },
                            {
                                key: 'revoke',
                                label: 'Access',
                                value: () => '',
                                render: (s) => (
                                    <button
                                        type="button"
                                        disabled={busy}
                                        onClick={() => setConfirm(s.id)}
                                    >
                                        Revoke
                                    </button>
                                ),
                            },
                        ]}
                    />
                </div>
            ) : (
                <p>No other active sessions.</p>
            )}
            <footer>
                {othersCount > 0 && (
                    <button
                        type="button"
                        disabled={busy}
                        onClick={() => setConfirm('others')}
                    >
                        Sign out other sessions ({othersCount})
                    </button>
                )}
                {!current && (
                    <button type="button" onClick={signOutHere}>
                        <LogOut size={15} />
                        Sign out here
                    </button>
                )}
            </footer>
        </>
    );
}
