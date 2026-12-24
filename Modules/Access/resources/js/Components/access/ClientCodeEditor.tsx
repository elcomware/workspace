import { useEffect, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { useT } from '@/lib/i18n';

type Account = {
    id: number;
    name: string;
    short_code: string | null;
    locked: boolean;
};
type AccountPage = { accounts: Account[]; page: number; lastPage: number };
function csrf() {
    return decodeURIComponent(
        document.cookie
            .split('; ')
            .find((value) => value.startsWith('XSRF-TOKEN='))
            ?.slice(11) ?? '',
    );
}

export function ClientCodeEditor({
    organizationSlug,
}: {
    organizationSlug: string;
}) {
    const { t } = useT();
    const base = `/work/${encodeURIComponent(organizationSlug)}/sales`;
    const [open, setOpen] = useState(false),
        [search, setSearch] = useState(''),
        [page, setPage] = useState(1),
        [data, setData] = useState<AccountPage>(),
        [selected, setSelected] = useState<Account>(),
        [code, setCode] = useState(''),
        [busy, setBusy] = useState(false),
        [notice, setNotice] = useState('');
    useEffect(() => {
        if (!open) return;
        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            setData(undefined);
            setNotice('');
            const q = new URLSearchParams({ search, page: String(page) });
            void fetch(`${base}/account-short-codes?${q}`, {
                cache: 'no-store',
                signal: controller.signal,
                headers: { Accept: 'application/json' },
            })
                .then(async (reply) => {
                    if (!reply.ok) throw new Error();
                    const result: AccountPage = await reply.json();
                    if (!controller.signal.aborted) setData(result);
                })
                .catch(() => {
                    if (!controller.signal.aborted)
                        setNotice(t('Client codes could not load.'));
                });
        }, 200);
        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [open, base, search, page]);
    const save = async () => {
        if (!selected || selected.locked || busy || !/^[A-Z]{3,4}$/.test(code))
            return;
        setBusy(true);
        setNotice('');
        try {
            const reply = await fetch(
                `${base}/accounts/${selected.id}/short-code`,
                {
                    method: 'PATCH',
                    cache: 'no-store',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': csrf(),
                    },
                    body: JSON.stringify({ short_code: code }),
                },
            );
            if (!reply.ok) {
                if (reply.status === 409) {
                    setSelected({ ...selected, locked: true });
                    setData((current) =>
                        current
                            ? {
                                  ...current,
                                  accounts: current.accounts.map((account) =>
                                      account.id === selected.id
                                          ? { ...account, locked: true }
                                          : account,
                                  ),
                              }
                            : current,
                    );
                    setNotice(
                        t('The client code is locked after the first project.'),
                    );
                } else
                    setNotice(
                        t(
                            'This client code could not be saved. Check that it is unique.',
                        ),
                    );
                return;
            }
            const value: Pick<Account, 'short_code' | 'locked'> =
                await reply.json();
            const updated = { ...selected, ...value };
            setSelected(undefined);
            setData((current) =>
                current
                    ? {
                          ...current,
                          accounts: current.accounts.map((account) =>
                              account.id === updated.id ? updated : account,
                          ),
                      }
                    : current,
            );
            setNotice(t('Client code saved.'));
        } catch {
            setNotice(
                t(
                    'This client code could not be saved. Check that it is unique.',
                ),
            );
        } finally {
            setBusy(false);
        }
    };
    return (
        <div className="nm-client-code-editor">
            <Button
                size="sm"
                aria-expanded={open}
                disabled={busy}
                onClick={() => {
                    setOpen(!open);
                    setSelected(undefined);
                    setNotice('');
                }}
            >
                {t('Manage client codes')}
            </Button>
            {open && (
                <div className="v11-fields">
                    <label className="v11-field">
                        {t('Find clients')}
                        <input
                            type="search"
                            value={search}
                            maxLength={100}
                            disabled={busy}
                            onChange={(e) => {
                                setData(undefined);
                                setSearch(e.target.value);
                                setPage(1);
                                setSelected(undefined);
                            }}
                        />
                    </label>
                    {notice && <p role="status">{notice}</p>}
                    {data?.accounts.map((account) => (
                        <div className="v-line" key={account.id}>
                            <span>{account.name}</span>
                            <strong>
                                {account.short_code ?? t('Needs setup')}
                            </strong>
                            {account.locked ? (
                                <small>{t('Locked')}</small>
                            ) : (
                                <Button
                                    size="sm"
                                    disabled={busy}
                                    onClick={() => {
                                        setSelected(account);
                                        setCode(account.short_code ?? '');
                                        setNotice('');
                                    }}
                                >
                                    {t('Edit code')}
                                </Button>
                            )}
                        </div>
                    ))}
                    {data && !data.accounts.length && (
                        <p>{t('No clients found.')}</p>
                    )}
                    {data && data.lastPage > 1 && (
                        <div className="v-line">
                            <Button
                                size="sm"
                                disabled={page <= 1}
                                onClick={() => {
                                    setPage(page - 1);
                                    setSelected(undefined);
                                }}
                            >
                                {t('Previous')}
                            </Button>
                            <span>
                                {page} / {data.lastPage}
                            </span>
                            <Button
                                size="sm"
                                disabled={page >= data.lastPage}
                                onClick={() => {
                                    setPage(page + 1);
                                    setSelected(undefined);
                                }}
                            >
                                {t('Next')}
                            </Button>
                        </div>
                    )}
                    {selected && (
                        <form
                            className="v11-fields"
                            onSubmit={(e) => {
                                e.preventDefault();
                                void save();
                            }}
                        >
                            <strong>{selected.name}</strong>
                            <label className="v11-field">
                                {t('Client short code')}
                                <input
                                    value={code}
                                    maxLength={4}
                                    pattern="[A-Z]{3,4}"
                                    disabled={busy || selected.locked}
                                    onChange={(e) =>
                                        setCode(e.target.value.toUpperCase())
                                    }
                                    required
                                />
                            </label>
                            <div className="v-line">
                                <Button
                                    type="submit"
                                    variant="primary"
                                    disabled={
                                        selected.locked ||
                                        !/^[A-Z]{3,4}$/.test(code)
                                    }
                                    loading={busy}
                                >
                                    {t('Save')}
                                </Button>
                                <Button
                                    disabled={busy}
                                    onClick={() => setSelected(undefined)}
                                >
                                    {t('Cancel')}
                                </Button>
                            </div>
                        </form>
                    )}
                </div>
            )}
        </div>
    );
}
