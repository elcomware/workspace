import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { useMoney, useSend } from './books';
import type { ChartAccount, FinanceShared } from './types';

type Props = {
    account: ChartAccount;
    shared: FinanceShared;
    base: string;
    ledgerHref: string;
    addSub: () => void;
};

export function AccountPanel({
    account,
    shared,
    base,
    ledgerHref,
    addSub,
}: Props) {
    const money = useMoney(shared.entity.currency);
    const { send, busy, error } = useSend(base, shared.entity.id);
    const [name, setName] = useState(account.name);
    const changed = name.trim() !== account.name && name.trim() !== '';

    return (
        <Panel
            title={account.code}
            description={
                account.officialName !== account.name
                    ? 'Official name: ' + account.officialName
                    : undefined
            }
        >
            <div className="fw-detail">
                <label className="fw-field">
                    <span>Name shown in your books</span>
                    <input
                        value={name}
                        maxLength={200}
                        disabled={!shared.canManage}
                        onChange={(e) => setName(e.target.value)}
                    />
                </label>
                <p>
                    {account.postable
                        ? 'Detailed account'
                        : 'Heading, you cannot post to it'}{' '}
                    · normal balance {account.side} · balance{' '}
                    {money(account.balance)}
                </p>
                {!account.inChart && (
                    <p className="fw-notice" data-tone="warn">
                        This account is not part of the country chart. It was
                        added by you or came from older books.
                    </p>
                )}
                {error && (
                    <p className="fw-error" role="alert">
                        {error}
                    </p>
                )}
                <div className="fw-actions">
                    <Link href={ledgerHref}>See ledger</Link>
                    {shared.canManage && (
                        <>
                            {changed && (
                                <Button
                                    variant="primary"
                                    loading={busy}
                                    onClick={() =>
                                        send('put', '/accounts/' + account.id, {
                                            display_name:
                                                name.trim() ===
                                                account.officialName
                                                    ? null
                                                    : name.trim(),
                                        })
                                    }
                                >
                                    Save name
                                </Button>
                            )}
                            {account.active && (
                                <Button onClick={addSub}>
                                    <Plus size={14} aria-hidden="true" /> Add a
                                    sub-account
                                </Button>
                            )}
                            <Button
                                variant={
                                    account.active ? 'danger' : 'secondary'
                                }
                                disabled={
                                    account.active && account.blocker !== null
                                }
                                loading={busy}
                                onClick={() =>
                                    send(
                                        'post',
                                        '/accounts/' + account.id + '/active',
                                        { active: !account.active },
                                    )
                                }
                            >
                                {account.active ? 'Deactivate' : 'Activate'}
                            </Button>
                        </>
                    )}
                </div>
                {account.active && account.blocker && (
                    <p className="fw-notice" data-tone="warn">
                        You cannot deactivate this account yet.{' '}
                        {account.blocker}
                    </p>
                )}
            </div>
        </Panel>
    );
}
