import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/v11/Button';
import { DataTable } from '@/components/v11/DataTable';
import type { DataQuery } from '@/components/v11/DataTable';
import { SplitPane } from '@/components/v11/SplitPane';
import { StatusChip } from '@/components/v11/Controls';
import { SectionAction } from '@/components/v11/WorkspaceNav';
import { useFormat } from '@/lib/format';
import { EntryDialog } from './EntryDialog';
import { EntryPanel } from './EntryPanel';
import { financeUrl, useMoney } from './books';
import { STATE_LABEL, journalName } from './types';
import type {
    AccountChoice,
    EntryDetail,
    EntryRow,
    FinanceShared,
    TableState,
} from './types';
import type { Project } from './types';

export type JournalsData = {
    table: { rows: EntryRow[]; serverState: TableState };
    accountChoices: AccountChoice[];
    roleAccounts: Record<string, number>;
    periods: { id: number; starts: string; status: string }[];
    filters: { period: number | null; account: number | null };
    billing: {
        projects: Project[];
        journalTypes: [string, string, string, string][];
    };
    entry: EntryDetail | null;
};

type Props = { shared: FinanceShared; base: string; data: JournalsData };

export function JournalsSection({ shared, base, data }: Props) {
    const f = useFormat();
    const money = useMoney(shared.entity.currency);
    const [dialog, setDialog] = useState<'new' | 'edit' | null>(null);
    const open = data.entry;
    const url = financeUrl(base, shared.entity.id, 'journals');

    function query(q: DataQuery) {
        const target = new URL(url, window.location.origin);
        target.searchParams.set('page', String(q.page));
        target.searchParams.set('per_page', String(q.perPage));
        if (q.search) target.searchParams.set('search', q.search);
        if (q.sort) {
            target.searchParams.set('sort', q.sort.key);
            target.searchParams.set('dir', q.sort.dir);
        }
        for (const [key, values] of Object.entries(q.filters))
            values.forEach((v) =>
                target.searchParams.append(`filters[${key}][]`, v),
            );
        router.get(
            target.toString(),
            {},
            {
                only: ['data'],
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    }

    function select(id: number | null) {
        const target = new URL(window.location.href);
        if (id === null) target.searchParams.delete('open');
        else target.searchParams.set('open', String(id));
        router.get(
            target.toString(),
            {},
            {
                only: ['data'],
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    }

    const table = (
        <DataTable
            id="finance-journal"
            title="Journal entries"
            help="Every entry keeps debits equal to credits. A posted entry is never edited: reverse it and post a corrected one."
            empty="No entries match. Post the first one with New entry."
            rows={data.table.rows}
            serverState={data.table.serverState}
            onQueryChange={query}
            columns={[
                {
                    key: 'date',
                    label: 'Date',
                    value: (r) => r.date,
                    render: (r) => f.date(r.date),
                    sortable: true,
                    phone: 'meta',
                },
                {
                    key: 'reference',
                    hidden: !!open,
                    label: 'Number',
                    value: (r) => r.reference,
                    render: (r) =>
                        r.state === 'draft' ? (
                            'Assigned when posted'
                        ) : (
                            <span className="fw-journal-value">
                                {r.reference}
                            </span>
                        ),
                    sortable: true,
                    phone: 'meta',
                },
                {
                    key: 'journal',
                    hidden: !!open,
                    label: 'Journal',
                    value: (r) => journalName(r.journal),
                    filter: true,
                    sortable: true,
                    phone: 'meta',
                },
                {
                    key: 'description',
                    label: 'Description',
                    value: (r) => r.description,
                    sortable: true,
                    phone: 'title',
                },
                {
                    key: 'amount',
                    label: 'Amount',
                    value: (r) => Number(r.amount),
                    render: (r) => (
                        <span className="fw-journal-value">
                            {money(r.amount)}
                        </span>
                    ),
                    align: 'right',
                    sortable: true,
                    phone: 'meta',
                },
                {
                    key: 'status',
                    label: 'Status',
                    value: (r) => STATE_LABEL[r.state] ?? r.state,
                    filter: true,
                    sortable: true,
                    phone: 'meta',
                    render: (r) => (
                        <StatusChip
                            label="Status"
                            options={[
                                {
                                    value: r.state,
                                    label: STATE_LABEL[r.state] ?? r.state,
                                },
                            ]}
                            value={r.state}
                            disabled
                        />
                    ),
                },
            ]}
            actions={(r) => [{ label: 'Open entry', run: () => select(r.id) }]}
        />
    );

    return (
        <div className="fw-page">
            {shared.canManage && (
                <SectionAction>
                    <Button variant="primary" onClick={() => setDialog('new')}>
                        <Plus size={14} aria-hidden="true" /> New entry
                    </Button>
                </SectionAction>
            )}
            {open ? (
                <SplitPane
                    id="finance-journal"
                    startLabel="Entries"
                    endLabel="Entry"
                    defaultSize={58}
                    start={table}
                    end={
                        <EntryPanel
                            key={open.id}
                            entry={open}
                            shared={shared}
                            base={base}
                            close={() => select(null)}
                            edit={() => setDialog('edit')}
                            open={select}
                        />
                    }
                />
            ) : (
                table
            )}
            {dialog && (
                <EntryDialog
                    key={dialog + (open?.id ?? '')}
                    shared={shared}
                    base={base}
                    choices={data.accountChoices}
                    roles={data.roleAccounts}
                    templates={data.billing.journalTypes}
                    projects={data.billing.projects}
                    draft={dialog === 'edit' ? open : null}
                    close={() => setDialog(null)}
                />
            )}
        </div>
    );
}
