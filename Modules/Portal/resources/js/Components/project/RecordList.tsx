import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Panel } from '@/components/design-system/Panel';
import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { date } from '../ClientShell';
import type { SharedFile, Ticket } from './types';
export function RecordList({
    fileView,
    filtered,
    path,
    records,
    search,
    setSearch,
    filter,
    selected,
}: {
    fileView: boolean;
    filtered: boolean;
    path: string;
    records: (SharedFile | Ticket)[];
    search: string;
    setSearch: (v: string) => void;
    filter: string | null;
    selected: string | undefined;
}) {
    const { t } = useT();
    const formatter = useFormat();
    const query = search.trim().toLowerCase();
    const list = records.filter((row) =>
        [
            'reference' in row ? row.reference : null,
            row.title,
            row.status,
            t(row.status === 'Open' ? 'Open status' : row.status),
            'description' in row ? row.description : row.body,
        ]
            .join(' ')
            .toLowerCase()
            .includes(query),
    );
    return (
        <Panel className="db-box cp-details">
            <div className="cp-split">
                <h2>
                    {t(fileView ? 'Shared files' : 'Requests')} ·{' '}
                    {formatter.number(list.length)}
                </h2>
                <Link
                    className="cp-text"
                    href={
                        filtered
                            ? path
                            : path +
                              '&filter=' +
                              (fileView ? 'pending' : 'open')
                    }
                >
                    {t(
                        filtered
                            ? 'Show all'
                            : fileView
                              ? 'Pending only'
                              : 'Open only',
                    )}
                </Link>
            </div>
            {!fileView && (
                <Link className="v-button v-primary" href={path + '&open=new'}>
                    <Plus />
                    {t('New request')}
                </Link>
            )}
            {records.length > 3 && (
                <input
                    type="search"
                    value={search}
                    aria-label={t(
                        fileView ? 'Search files' : 'Search requests',
                    )}
                    placeholder={t(
                        fileView ? 'Search files' : 'Search requests',
                    )}
                    onChange={(e) => setSearch(e.target.value)}
                />
            )}
            {query && !list.length && (
                <p role="status">{t('No matching results.')}</p>
            )}
            {list.map((row) => (
                <Link
                    className="client-choice"
                    key={row.id}
                    href={
                        path +
                        (filtered ? '&filter=' + filter : '') +
                        '&open=' +
                        row.id
                    }
                    aria-current={selected === row.id ? 'page' : undefined}
                >
                    <strong>
                        {'reference' in row && row.reference && (
                            <small>{row.reference} · </small>
                        )}
                        {row.title}
                    </strong>
                    <small>
                        {t(row.status === 'Open' ? 'Open status' : row.status)}{' '}
                        ·{' '}
                        {date(
                            formatter,
                            'created' in row ? row.created : row.at,
                        )}
                    </small>
                </Link>
            ))}
        </Panel>
    );
}
