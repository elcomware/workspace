import { Link, router } from '@inertiajs/react';
import {
    Award,
    ClipboardCheck,
    FileText,
    FileArchive,
    ReceiptText,
    Download,
    Search,
    ChevronRight,
    ChevronLeft,
    Eye,
    FileQuestion,
    Printer,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { Combobox } from '@/components/design-system/Controls';
import { useFormat } from '@/lib/format';
import { useT, msg } from '@/lib/i18n';
import { ClientShell } from '../../Components/ClientShell';
import '@Modules/Portal/resources/css/client-documents.css';

type Kind =
    | 'certificate'
    | 'completion'
    | 'transcript'
    | 'deliverable'
    | 'invoice'
    | 'purchase'
    | 'generated';
type Entry = {
    kind: Kind;
    id: number;
    date: string;
    title: string;
    reference: string | null;
    state: string;
    locale: string | null;
    viewUrl: string;
    downloadUrl: string | null;
    previewUrl: string | null;
};
type DocumentPage = {
    rows: Entry[];
    selected: Entry | null;
    kind: Kind | 'all';
    search: string;
    cursor: string | null;
    nextCursor: string | null;
    receiptUrl: string | null;
    generationResultUrl: string | null;
    generationCsrf: string | null;
    kinds: Kind[];
};
const labels = {
    certificate: msg('Certificate'),
    completion: msg('Completion record'),
    transcript: msg('Transcript'),
    deliverable: msg('Deliverable'),
    invoice: msg('Invoice'),
    purchase: msg('Purchase record'),
    generated: msg('Generated document'),
};
const icons = {
    certificate: Award,
    completion: ClipboardCheck,
    transcript: FileText,
    deliverable: FileArchive,
    invoice: ReceiptText,
    purchase: ReceiptText,
    generated: FileText,
};
const states: Record<string, string> = {
    available: msg('Available'),
    rendered: msg('Rendered'),
    recorded: msg('Recorded'),
    withdrawn: msg('Withdrawn'),
    superseded: msg('Superseded'),
    pending: msg('Pending'),
    approved: msg('Approved'),
    changes_requested: msg('Changes requested'),
    issued: msg('Issued'),
    accepted: msg('Accepted'),
};
function key(row: Entry) {
    return row.kind + ':' + row.id;
}
function Preview({ row }: { row: Entry }) {
    const { t } = useT();
    const [failed, setFailed] = useState(false);
    if (row.previewUrl && row.kind === 'certificate' && !failed)
        return (
            <figure className="client-document-paper">
                <img
                    src={row.previewUrl}
                    alt={t('Certificate preview')}
                    loading="lazy"
                    onError={() => setFailed(true)}
                />
                <figcaption>{t('Certificate preview')}</figcaption>
            </figure>
        );
    if (row.previewUrl && row.kind === 'transcript')
        return (
            <iframe
                className="client-document-transcript"
                src={row.previewUrl}
                title={t('Transcript')}
                sandbox="allow-same-origin"
                loading="lazy"
            />
        );
    const Icon = icons[row.kind];
    return (
        <div className="client-document-no-preview">
            <Icon size={48} />
            <strong>{t(labels[row.kind])}</strong>
            <span>{row.reference ?? row.title}</span>
            <small>
                <FileQuestion size={16} />
                {t('No preview available')}
            </small>
        </div>
    );
}
export default function ClientDocuments({
    documents,
    projects,
    commerceOrdersUrl,
}: {
    documents: DocumentPage;
    projects: { url: string; name: string }[];
    commerceOrdersUrl: string | null;
}) {
    const { t } = useT(),
        f = useFormat(),
        [search, setSearch] = useState(documents.search),
        [history, setHistory] = useState<(string | null)[]>([]),
        row = documents.selected;
    function visit(kind: Kind | 'all', q: string, cursor: string | null) {
        router.get(
            '/portal/documents',
            { kind, search: q, ...(cursor ? { cursor } : {}) },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }
    const choose = (item: Entry) =>
        '/portal/documents?' +
        new URLSearchParams({
            kind: documents.kind,
            search: documents.search,
            ...(documents.cursor ? { cursor: documents.cursor } : {}),
            selected: key(item),
        }).toString();
    return (
        <ClientShell
            title={t('Document register')}
            projects={projects}
            commerceOrdersUrl={commerceOrdersUrl}
        >
            <main className="client-document-workspace">
                <Panel
                    title={
                        <span className="client-document-heading">
                            <span className="v-icon-tile tone-info">
                                <FileText size={23} />
                            </span>
                            {t('Document register')}
                        </span>
                    }
                >
                    <div className="client-document-filters">
                        <Combobox
                            label={t('Type')}
                            value={documents.kind}
                            options={[
                                { value: 'all', label: t('All documents') },
                                ...documents.kinds.map((kind) => ({
                                    value: kind,
                                    label: t(labels[kind]),
                                })),
                            ]}
                            onChange={(kind) => {
                                setHistory([]);
                                visit(
                                    kind as Kind | 'all',
                                    documents.search,
                                    null,
                                );
                            }}
                        />
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                setHistory([]);
                                visit(documents.kind, search, null);
                            }}
                        >
                            <input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                maxLength={100}
                                aria-label={t('Search documents')}
                                placeholder={t('Search documents')}
                            />
                            <Button
                                variant="icon"
                                size="sm"
                                type="submit"
                                aria-label={t('Search')}
                            >
                                <Search size={16} />
                            </Button>
                        </form>
                    </div>
                </Panel>
                <div className="client-document-grid">
                    <Panel
                        title={t('Documents')}
                        actions={
                            <small>{f.number(documents.rows.length)}</small>
                        }
                        className="client-document-list-panel"
                    >
                        <ul className="client-document-list">
                            {documents.rows.map((item) => {
                                const Icon = icons[item.kind];
                                return (
                                    <li key={key(item)}>
                                        <Link
                                            href={choose(item)}
                                            preserveState
                                            preserveScroll
                                            data-active={
                                                row
                                                    ? key(row) === key(item)
                                                    : false
                                            }
                                            aria-current={
                                                row && key(row) === key(item)
                                                    ? 'page'
                                                    : undefined
                                            }
                                        >
                                            <span
                                                className={
                                                    'client-document-kind ' +
                                                    item.kind
                                                }
                                            >
                                                <Icon size={19} />
                                            </span>
                                            <span className="client-document-list-title">
                                                <strong>{item.title}</strong>
                                                <small>
                                                    {t(labels[item.kind])}
                                                    {item.reference
                                                        ? ' · ' + item.reference
                                                        : ''}
                                                </small>
                                            </span>
                                            <small>{f.date(item.date)}</small>
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                        {!documents.rows.length && (
                            <p>{t('No documents found')}</p>
                        )}
                        <div className="client-document-pagination">
                            <Button
                                size="sm"
                                variant="ghost"
                                disabled={!history.length}
                                onClick={() => {
                                    const previous = history.at(-1) ?? null;
                                    setHistory(history.slice(0, -1));
                                    visit(
                                        documents.kind,
                                        documents.search,
                                        previous,
                                    );
                                }}
                            >
                                <ChevronLeft size={15} />
                                {t('Previous')}
                            </Button>
                            {documents.cursor && (
                                <button
                                    className="client-document-first"
                                    onClick={() => {
                                        setHistory([]);
                                        visit(
                                            documents.kind,
                                            documents.search,
                                            null,
                                        );
                                    }}
                                >
                                    {t('First page')}
                                </button>
                            )}
                            <Button
                                size="sm"
                                variant="ghost"
                                disabled={!documents.nextCursor}
                                onClick={() => {
                                    setHistory([...history, documents.cursor]);
                                    visit(
                                        documents.kind,
                                        documents.search,
                                        documents.nextCursor,
                                    );
                                }}
                            >
                                {t('Next')}
                                <ChevronRight size={15} />
                            </Button>
                        </div>
                    </Panel>
                    {row ? (
                        <Panel
                            title={
                                <span className="client-document-heading">
                                    <span
                                        className={
                                            'client-document-kind ' + row.kind
                                        }
                                    >
                                        {(() => {
                                            const Icon = icons[row.kind];
                                            return <Icon size={19} />;
                                        })()}
                                    </span>
                                    {t(labels[row.kind])}
                                </span>
                            }
                            actions={
                                <span className="client-document-detail-actions">
                                    {row.downloadUrl && (
                                        <a
                                            className="v-button v-primary v-size-sm"
                                            href={row.downloadUrl}
                                        >
                                            <Download size={16} />
                                            {t('Download')}
                                        </a>
                                    )}
                                    {documents.receiptUrl && (
                                        <Link
                                            href={documents.receiptUrl}
                                            className="v-button v-primary v-size-sm"
                                        >
                                            <ReceiptText size={16} />
                                            {t('Payment receipt')}
                                        </Link>
                                    )}
                                    {documents.generationResultUrl &&
                                        documents.generationCsrf && (
                                            <form
                                                method="post"
                                                action={
                                                    documents.generationResultUrl
                                                }
                                            >
                                                <input
                                                    type="hidden"
                                                    name="_token"
                                                    value={
                                                        documents.generationCsrf
                                                    }
                                                />
                                                <Button
                                                    variant="primary"
                                                    size="sm"
                                                    type="submit"
                                                >
                                                    <Download size={16} />
                                                    {t(
                                                        'Check and download result',
                                                    )}
                                                </Button>
                                            </form>
                                        )}
                                    {row.kind === 'transcript' && (
                                        <a
                                            href={row.viewUrl + '?print=1'}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="v-button v-secondary v-size-sm"
                                        >
                                            <Printer size={16} />
                                            {t('Print transcript page')}
                                        </a>
                                    )}
                                    <Link
                                        className="v-button v-secondary v-size-sm"
                                        href={row.viewUrl}
                                    >
                                        <Eye size={16} />
                                        {t(
                                            row.kind === 'generated'
                                                ? 'Generated documents'
                                                : 'Open document',
                                        )}
                                    </Link>
                                </span>
                            }
                        >
                            <div className="client-document-details">
                                <div>
                                    <strong>{row.title}</strong>
                                    <small>
                                        {row.reference ?? t(labels[row.kind])}
                                    </small>
                                </div>
                                <small>
                                    {f.date(row.date)} ·{' '}
                                    {t(states[row.state] ?? 'Available')}
                                    {row.locale
                                        ? ' · ' + row.locale.toUpperCase()
                                        : ''}
                                </small>
                            </div>
                            <Preview key={key(row)} row={row} />
                        </Panel>
                    ) : (
                        <Panel title={t('Document details')}>
                            <div className="client-document-no-preview">
                                <FileText size={40} />
                                <p>{t('No documents found')}</p>
                            </div>
                        </Panel>
                    )}
                </div>
            </main>
        </ClientShell>
    );
}
