import { ChevronsDownUp, ChevronsUpDown, Search } from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import { Button } from '@/components/v11/Button';
import { Tree, TreeRow } from '@/components/v11/CollapsibleTree';
import type { Account } from './types';

type ClassGroup = {
    key: string;
    title: string;
    accounts: Account[];
};

function groupByClass(accounts: Account[]): ClassGroup[] {
    const groups = new Map<string, ClassGroup>();
    for (const account of accounts) {
        const key = String(account.class);
        const group = groups.get(key) ?? { key, title: '', accounts: [] };
        if (account.code === key) group.title = account.name_fr;
        else group.accounts.push(account);
        groups.set(key, group);
    }
    return Array.from(groups.values()).sort(
        (a, b) => Number(a.key) - Number(b.key),
    );
}

export function AccountTree({ accounts }: { accounts: Account[] }) {
    const [query, setQuery] = useState('');
    const [openKeys, setOpenKeys] = useState<string[]>([]);
    const groups = useMemo(() => groupByClass(accounts), [accounts]);
    const needle = query.trim().toLowerCase();
    const searching = needle !== '';

    const visible = useMemo(
        () =>
            groups
                .map((group) => ({
                    ...group,
                    accounts: searching
                        ? group.accounts.filter(
                              (a) =>
                                  a.code.toLowerCase().includes(needle) ||
                                  a.name_fr.toLowerCase().includes(needle) ||
                                  (a.name_en ?? '')
                                      .toLowerCase()
                                      .includes(needle),
                          )
                        : group.accounts,
                }))
                .filter((group) => !searching || group.accounts.length > 0),
        [groups, needle, searching],
    );

    if (accounts.length === 0) {
        return (
            <p className="jpk-muted">
                No chart of accounts has been set up for these rules yet.
            </p>
        );
    }

    const isOpen = (key: string) => searching || openKeys.includes(key);
    const toggle = (key: string, open: boolean) =>
        setOpenKeys((current) =>
            open
                ? [...current.filter((k) => k !== key), key]
                : current.filter((k) => k !== key),
        );

    return (
        <div className="jpk-chart">
            <div className="jpk-chart-tools">
                <label className="jpk-search">
                    <Search size={15} aria-hidden="true" />
                    <input
                        type="search"
                        aria-label="Search accounts by code or name"
                        placeholder="Search by code or name"
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                    />
                </label>
                <Button
                    variant="ghost"
                    size="sm"
                    disabled={searching}
                    onClick={() => setOpenKeys(groups.map((g) => g.key))}
                >
                    <ChevronsUpDown size={14} /> Open all
                </Button>
                <Button
                    variant="ghost"
                    size="sm"
                    disabled={searching}
                    onClick={() => setOpenKeys([])}
                >
                    <ChevronsDownUp size={14} /> Close all
                </Button>
            </div>
            {visible.length === 0 ? (
                <p className="jpk-muted">No account matches your search.</p>
            ) : (
                <Tree label="Chart of accounts" className="jpk-account-tree">
                    {visible.map((group) => {
                        const classId = `class:${group.key}`;
                        const open = isOpen(group.key);
                        return (
                            <Fragment key={group.key}>
                                <TreeRow
                                    id={classId}
                                    depth={0}
                                    name={`Class ${group.key}`}
                                    label={
                                        <span>
                                            <strong>Class {group.key}</strong>
                                            {group.title && ` · ${group.title}`}
                                        </span>
                                    }
                                    open={open}
                                    onToggle={(next) => toggle(group.key, next)}
                                    onSelect={() => toggle(group.key, !open)}
                                    trailing={
                                        <span className="jpk-count">
                                            {group.accounts.length}{' '}
                                            {group.accounts.length === 1
                                                ? 'account'
                                                : 'accounts'}
                                        </span>
                                    }
                                />
                                {open &&
                                    group.accounts.map((account) => (
                                        <TreeRow
                                            key={account.code}
                                            id={`account:${account.code}`}
                                            parentId={classId}
                                            depth={1}
                                            name={`${account.code} ${account.name_fr}`}
                                            label={
                                                <span>
                                                    <strong>
                                                        {account.code}
                                                    </strong>{' '}
                                                    · {account.name_fr}
                                                </span>
                                            }
                                            onSelect={() => {}}
                                        />
                                    ))}
                            </Fragment>
                        );
                    })}
                </Tree>
            )}
        </div>
    );
}
