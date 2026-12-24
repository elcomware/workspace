import { useT } from '@/lib/i18n';
import { useState } from 'react';
import { useFormat } from '@/lib/format';
import { Form, Link } from '@inertiajs/react';
import { Panel as SharedPanel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { SupportThread } from '@/components/design-system/SupportThread';
import { date } from '../ClientShell';
import { RecordList } from './RecordList';
import { RecordEmpty } from './RecordEmpty';
import type { Props } from './types';
export function SupportView({
    tickets,
    project: p,
    url,
    current,
    filter,
    readOnly,
}: Pick<Props, 'tickets' | 'project'> & {
    url: string;
    current: string | null;
    filter: string | null;
    readOnly?: boolean;
}) {
    const { t } = useT();
    const formatter = useFormat();
    const [search, setSearch] = useState('');
    const filtered = filter === 'open';
    const records = filtered
        ? tickets.filter((t) => t.status !== 'Resolved')
        : tickets;
    const selected = current ?? records[0]?.id;
    const ticket = tickets.find((t) => t.id === selected);
    const path = url + '?view=support';
    return (
        <div className="cp-columns">
            <RecordList
                fileView={false}
                filtered={filtered}
                path={path}
                records={records}
                search={search}
                setSearch={setSearch}
                filter={filter}
                selected={selected}
            />
            {current === 'new' ? (
                <Form
                    className="db-box cp-details"
                    method="post"
                    action={url + '/tickets'}
                >
                    {({ processing, errors }) => (
                        <>
                            <h2>{t('New support request')}</h2>
                            <label>
                                {t('Subject')}
                                <input
                                    name="subject"
                                    required
                                    maxLength={200}
                                />
                            </label>
                            <label>
                                {t('Details')}
                                <textarea
                                    name="details"
                                    rows={6}
                                    required
                                    maxLength={10000}
                                    placeholder={t(
                                        'What happened, and what did you expect?',
                                    )}
                                />
                            </label>
                            {Object.values(errors).map((error) => (
                                <p key={error} role="alert">
                                    {error}
                                </p>
                            ))}
                            <div className="cp-actions">
                                <Button
                                    variant="primary"
                                    type="submit"
                                    disabled={processing}
                                >
                                    {t('Submit request')}
                                </Button>
                                <Link
                                    href={path}
                                    className="v-button v-secondary"
                                >
                                    {t('Cancel')}
                                </Link>
                            </div>
                        </>
                    )}
                </Form>
            ) : ticket ? (
                <SharedPanel key={ticket.id} className="db-box cp-details">
                    <div className="cp-split">
                        <span className="cp-eyebrow">
                            {ticket.reference ??
                                t('Request #:id', { id: ticket.id })}
                        </span>
                        <span className="cp-status">
                            {t(
                                ticket.status === 'Open'
                                    ? 'Open status'
                                    : ticket.status,
                            )}
                        </span>
                    </div>
                    <div>
                        <h2>{ticket.title}</h2>
                        <small>
                            {date(formatter, ticket.at, true)} ·{' '}
                            {ticket.owner || t('Pending assignment')}
                        </small>
                    </div>
                    <SupportThread
                        ticket={ticket}
                        client={p.client}
                        endpoint={url + '/tickets/' + ticket.id + '/replies'}
                        historyEndpoint={
                            readOnly
                                ? undefined
                                : url +
                                  '/tickets/' +
                                  ticket.id +
                                  '/reply-history'
                        }
                        olderBefore={ticket.olderBefore}
                    />
                </SharedPanel>
            ) : (
                <RecordEmpty
                    current={current}
                    filtered={filtered}
                    fileView={false}
                    path={path}
                />
            )}
        </div>
    );
}
