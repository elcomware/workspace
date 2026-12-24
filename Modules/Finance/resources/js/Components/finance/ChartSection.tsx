import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { CheckboxField } from '@/components/design-system/Controls';
import { useT } from '@/lib/i18n';
import {
    Tree,
    TreeRow,
    TreeToolbar,
    useTreeState,
} from '@/components/design-system/CollapsibleTree';
import { Panel } from '@/components/design-system/Panel';
import { SplitPane } from '@/components/design-system/SplitPane';
import { AccountDialog } from './AccountDialog';
import { AccountPanel } from './AccountPanel';
import { financeUrl, useMoney } from './books';
import type { ChartAccount, FinanceShared } from './types';

type Props = {
    shared: FinanceShared;
    base: string;
    data: { accounts: ChartAccount[]; asAt: string };
};

export function ChartSection({ shared, base, data }: Props) {
    const money = useMoney(shared.entity.currency);
    const { t } = useT();
    const [term, setTerm] = useState('');
    const [withBalance, setWithBalance] = useState(false);
    const [selectedId, select] = useState<number | null>(null);
    const [adding, setAdding] = useState<ChartAccount | null>(null);
    const byParent = useMemo(() => {
        const map = new Map<number | null, ChartAccount[]>();
        const ids = new Set(data.accounts.map((a) => a.id));
        for (const a of data.accounts) {
            const key =
                a.parentId !== null && ids.has(a.parentId) ? a.parentId : null;
            map.set(key, [...(map.get(key) ?? []), a]);
        }

        return map;
    }, [data.accounts]);
    const expandable = useMemo(
        () =>
            data.accounts
                .filter((a) => byParent.has(a.id))
                .map((a) => String(a.id)),
        [data.accounts, byParent],
    );
    const tree = useTreeState(
        'finance-chart:' + shared.meId + ':' + shared.entity.id,
        expandable,
    );
    const needle = term.trim().toLowerCase();
    const visible = useMemo(() => {
        if (!needle && !withBalance) return null;
        const keep = new Set<number>();
        const byId = new Map(data.accounts.map((a) => [a.id, a]));
        for (const a of data.accounts) {
            const hit =
                (!needle ||
                    (a.code + ' ' + a.name + ' ' + a.officialName)
                        .toLowerCase()
                        .includes(needle)) &&
                (!withBalance || Number(a.balance) !== 0);
            if (!hit) continue;
            let up: ChartAccount | undefined = a;
            while (up && !keep.has(up.id)) {
                keep.add(up.id);
                up = up.parentId !== null ? byId.get(up.parentId) : undefined;
            }
        }

        return keep;
    }, [data.accounts, needle, withBalance]);
    const selected = data.accounts.find((a) => a.id === selectedId) ?? null;

    function rows(parent: number | null, depth: number): React.ReactNode[] {
        return (byParent.get(parent) ?? [])
            .filter((a) => !visible || visible.has(a.id))
            .flatMap((a) => {
                const children = byParent.get(a.id) ?? [];
                const open = visible ? true : tree.isOpen(String(a.id));
                const node = (
                    <TreeRow
                        key={a.id}
                        id={String(a.id)}
                        parentId={parent !== null ? String(parent) : undefined}
                        depth={depth}
                        name={a.code + ' ' + a.name}
                        selected={a.id === selectedId}
                        muted={!a.active}
                        open={children.length ? open : undefined}
                        onToggle={(o) => tree.setOpen(String(a.id), o)}
                        onSelect={() => select(a.id)}
                        label={
                            <span className="fw-tree-row">
                                <span>
                                    <code>{a.code}</code> {a.name}
                                    {!a.postable && (
                                        <span className="fw-chip">Heading</span>
                                    )}
                                    {!a.inChart && (
                                        <span
                                            className="fw-chip"
                                            data-tone="warn"
                                        >
                                            {t('Not in the chart')}
                                        </span>
                                    )}
                                    {!a.active && (
                                        <span className="fw-chip">
                                            {t('Deactivated')}
                                        </span>
                                    )}
                                </span>
                                <span
                                    className={
                                        'fw-num' +
                                        (Number(a.balance) < 0
                                            ? ' fw-negative'
                                            : '')
                                    }
                                >
                                    {Number(a.balance) !== 0
                                        ? money(a.balance)
                                        : ''}
                                </span>
                            </span>
                        }
                    />
                );

                return children.length && open
                    ? [node, ...rows(a.id, depth + 1)]
                    : [node];
            });
    }

    return (
        <div className="fw-page">
            {!shared.rules.verified && (
                <p className="fw-notice" data-tone="warn">
                    {t(
                        'The :country chart has not been confirmed by an accountant. Check account names and numbers before using it.',
                        { country: shared.rules.name },
                    )}
                </p>
            )}
            <Panel
                title={t('Chart of accounts')}
                description={t(
                    ':country · :count accounts. Post only to detailed accounts; headings group them.',
                    { country: shared.rules.name, count: data.accounts.length },
                )}
                actions={
                    <Link
                        href={
                            '/work/' +
                            shared.organization.slug +
                            '/jurisdictions'
                        }
                    >
                        {t('Country rules')}
                    </Link>
                }
            >
                <div className="fw-scope">
                    <input
                        className="fw-input"
                        aria-label={t('Search accounts')}
                        placeholder={t('Search by number or name')}
                        value={term}
                        onChange={(e) => setTerm(e.target.value)}
                    />
                    <CheckboxField
                        checked={withBalance}
                        onChange={setWithBalance}
                        label={t('Only accounts with a balance')}
                    />
                    <TreeToolbar state={tree} label={t('Chart of accounts')} />
                </div>
            </Panel>
            <SplitPane
                id="finance-chart"
                startLabel={t('Accounts')}
                endLabel={t('Account')}
                defaultSize={62}
                start={
                    <Panel>
                        <Tree label={t('Chart of accounts')}>
                            {rows(null, 0)}
                        </Tree>
                        {data.accounts.length === 0 && (
                            <p className="fw-empty">
                                {t(
                                    'No chart yet. Apply the country rules to create it.',
                                )}
                            </p>
                        )}
                        <p className="fw-empty">
                            {t(
                                'Balances are as at today. Class 5 holds bank, mobile money and cash: add each mobile money wallet as a sub-account of the mobile money heading.',
                            )}
                        </p>
                    </Panel>
                }
                end={
                    selected ? (
                        <AccountPanel
                            key={selected.id}
                            account={selected}
                            shared={shared}
                            base={base}
                            ledgerHref={financeUrl(
                                base,
                                shared.entity.id,
                                'ledger',
                                { account: selected.id },
                            )}
                            addSub={() => setAdding(selected)}
                        />
                    ) : (
                        <Panel title={t('Account details')}>
                            <p className="fw-empty">
                                {t(
                                    'Choose an account to rename it, add a sub-account or see its ledger.',
                                )}
                            </p>
                            {shared.canManage && (
                                <Button
                                    onClick={() =>
                                        setAdding(
                                            data.accounts.find(
                                                (a) =>
                                                    a.parentId === null &&
                                                    a.code === '5',
                                            ) ??
                                                data.accounts[0] ??
                                                null,
                                        )
                                    }
                                >
                                    <Plus size={14} aria-hidden="true" />{' '}
                                    {t('Add a sub-account')}
                                </Button>
                            )}
                        </Panel>
                    )
                }
            />
            {adding && (
                <AccountDialog
                    parent={adding}
                    base={base}
                    entityId={shared.entity.id}
                    close={() => setAdding(null)}
                />
            )}
        </div>
    );
}
