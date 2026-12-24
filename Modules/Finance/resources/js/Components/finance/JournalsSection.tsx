import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { DataTable } from '@/components/design-system/DataTable';
import type { DataQuery } from '@/components/design-system/DataTable';
import { SplitPane } from '@/components/design-system/SplitPane';
import { StatusChip } from '@/components/design-system/Controls';
import { SectionAction } from '@/components/design-system/WorkspaceNav';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { EntryDialog } from './EntryDialog';
import { EntryPanel } from './EntryPanel';
import { financeUrl } from './books';
import { JOURNALS, STATE_LABEL, journalName } from './types';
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
    const { t } = useT();
    const journalLabel = (code: string) => {
        const journal = JOURNALS.find((item) => item.value === code);
        return journal ? t(journal.label) : code;
    };
    const statusLabel = (state: string) =>
        STATE_LABEL[state] ? t(STATE_LABEL[state]) : state;

    const [dialog, setDialog] = useState<'new' | 'edit' | null>(null);
    const open = data.entry;
    const url = financeUrl(base, shared.entity.id, 'journals', data.filters);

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
            title={t('Journal entries')}
            help={t(
                'Every entry keeps debits equal to credits. A posted entry is never edited: reverse it and post a corrected one.',
            )}
            empty={t('No entries match. Post the first one with New entry.')}
            rows={data.table.rows}
            serverState={data.table.serverState}
            onQueryChange={query}
            columns={[
                {
                    key: 'date',
                    label: t('Date'),
                    value: (r) => r.date,
                    render: (r) => f.date(r.date),
                    sortable: true,
                    phone: 'meta',
                },
                {
                    key: 'reference',
                    hidden: !!open,
                    label: t('Number'),
                    value: (r) => r.reference,
                    render: (r) =>
                        r.state === 'draft' ? (
                            t('Assigned when posted')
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
                    label: t('Journal'),
                    value: (r) => journalName(r.journal),
                    facetLabel: journalLabel,
                    render: (r) => journalLabel(r.journal),
                    filter: true,
                    sortable: true,
                    phone: 'meta',
                },
                {
                    key: 'description',
                    label: t('Description'),
                    value: (r) => r.description,
                    sortable: true,
                    phone: 'title',
                },
                {
                    key: 'amount',
                    label: t('Amount'),
                    value: (r) => r.amount + ' ' + r.currency,
                    render: (r) => (
                        <span className="fw-journal-amount">
                            {f.decimal(r.amount)} {r.currency}
                        </span>
                    ),
                    align: 'right',
                    sortable: true,
                    phone: 'meta',
                },
                {
                    key: 'status',
                    label: t('Status'),
                    value: (r) => STATE_LABEL[r.state] ?? r.state,
                    facetLabel: statusLabel,
                    filter: true,
                    sortable: true,
                    phone: 'meta',
                    render: (r) => (
                        <StatusChip
                            label={t('Status')}
                            options={[
                                {
                                    value: r.state,
                                    label: statusLabel(r.state),
                                },
                            ]}
                            value={r.state}
                            disabled
                        />
                    ),
                },
            ]}
            actions={(r) => [
                { label: t('Open entry'), run: () => select(r.id) },
            ]}
        />
    );

    return (
        <div className="fw-page">
            {shared.canManage && (
                <SectionAction>
                    <Button variant="primary" onClick={() => setDialog('new')}>
                        <Plus size={14} aria-hidden="true" /> {t('New entry')}
                    </Button>
                </SectionAction>
            )}
            {open ? (
                <SplitPane
                    id="finance-journal"
                    startLabel={t('Entries')}
                    endLabel={t('Entry')}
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
