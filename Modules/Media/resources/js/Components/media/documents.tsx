import { useFormat, type Formatter } from '@/lib/format';
import { router, useForm } from '@inertiajs/react';
import {
    Download,
    FileText,
    Image as ImageIcon,
    Link2,
    LockKeyhole,
    Share2,
    ShieldAlert,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    DataTable,
    type DataColumn,
    type DataQuery,
    type DataServerState,
} from '@/components/design-system/DataTable';
import { Editor, Tag } from '@/components/design-system/OperationsKit';
import { actionIcons } from '@/components/design-system/actionIcons';

export type MediaUsageRow = {
    asset_id: number;
    item_id: number | null;
    version_id: number | null;
    source_type: string;
    source_id: number;
    slot: string;
};

export type MediaVersionRow = {
    id: number;
    revision: number;
    note: string | null;
    filename: string;
    media_type: string;
    bytes: number;
    created_at: string | null;
};

export type MediaTableRow = {
    id: number;
    title: string;
    kind: string;
    status: string;
    library_id: number;
    library: string;
    folder_id: number;
    folder: string;
    revision: number | null;
    note: string | null;
    width_px: number | null;
    height_px: number | null;
    filename: string;
    media_type: string;
    bytes: number;
    shared: boolean;
    shared_label: string;
    has_hold: boolean;
    is_image: boolean;
    is_pdf: boolean;
    preview_url: string;
    download_url: string;
    usage_count: number;
    usages: MediaUsageRow[];
    versions: MediaVersionRow[];
    tags: string[];
    updated_at: string | null;
};

export type MediaTablePayload = {
    rows: MediaTableRow[];
    serverState: DataServerState;
    summary: {
        total: number;
        shared: number;
        approved: number;
        totalBytes: number;
    };
};

export type FolderOption = { id: number; library_id: number; label: string };

export const mediaMoney = (
    formatter: Formatter,
    n: number,
    currency = formatter.currency,
) => formatter.money(n, currency);

const statusLabels: Record<string, string> = {
    draft: 'Draft',
    processing: 'Pending',
    ready: 'Approved',
    blocked: 'Blocked',
    archived: 'Archived',
    trashed: 'Trashed',
};

export const statusLabel = (status: string) =>
    statusLabels[status] ??
    status.charAt(0).toUpperCase() + status.slice(1).replace(/_/g, ' ');

export const formatBytes = (formatter: Formatter, bytes: number) => {
    if (!Number.isFinite(bytes) || bytes <= 0) return '0 B';
    if (bytes < 1024) return `${formatter.number(bytes)} B`;
    if (bytes < 1024 * 1024) return `${formatter.number(bytes / 1024, 1)} KB`;
    return `${formatter.number(bytes / (1024 * 1024), 1)} MB`;
};

const humanizeSource = (source: string) =>
    source.replace(/_/g, ' ').replace(/\b\w/g, (ch) => ch.toUpperCase());

/** "Add document version": uploads a file privately into a folder. */
export function AddVersion({
    folders,
    selected,
    close,
}: {
    folders: FolderOption[];
    selected?: number;
    close: () => void;
}) {
    const form = useForm<{
        folder_id: string;
        title: string;
        file: File | null;
        note: string;
    }>({
        folder_id: String(selected ?? folders[0]?.id ?? ''),
        title: '',
        file: null,
        note: '',
    });
    const folder = folders.find((f) => String(f.id) === form.data.folder_id);

    return (
        <Editor
            title="Add document version"
            button="Save privately"
            close={close}
            save={() =>
                new Promise<boolean>((resolve, reject) => {
                    if (!folder) {
                        reject(new Error('Select a folder first.'));
                        return;
                    }
                    form.post(`/media/${folder.library_id}/items`, {
                        forceFormData: true,
                        preserveScroll: true,
                        onSuccess: () => resolve(true),
                        onError: (errors) =>
                            reject(
                                new Error(
                                    Object.values(errors)[0] ??
                                        'Check your entries.',
                                ),
                            ),
                        onCancel: () => resolve(false),
                    });
                })
            }
        >
            <label>
                Folder
                <select
                    name="folder_id"
                    required
                    value={form.data.folder_id}
                    onChange={(e) => form.setData('folder_id', e.target.value)}
                >
                    {folders.map((f) => (
                        <option key={f.id} value={f.id}>
                            {f.label}
                        </option>
                    ))}
                </select>
            </label>
            <label>
                Version title
                <input
                    name="title"
                    maxLength={240}
                    required
                    placeholder="Admissions checklist v2"
                    value={form.data.title}
                    onChange={(e) => form.setData('title', e.target.value)}
                />
            </label>
            <label>
                File
                <input
                    name="file"
                    type="file"
                    required
                    onChange={(e) => {
                        const file = e.target.files?.[0] ?? null;
                        form.setData((d) => ({
                            ...d,
                            file,
                            title:
                                d.title ||
                                (file?.name.replace(/\.[^.]+$/, '') ?? ''),
                        }));
                    }}
                />
            </label>
            <label>
                Review instructions
                <textarea
                    name="note"
                    rows={3}
                    maxLength={500}
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                />
            </label>
            <p>
                A file with the same title in this folder becomes its next
                version. Files stay private until you share them.
            </p>
        </Editor>
    );
}

/** Preview, version history, and "Where it's used" dialog for a media item. */
export function MediaPreviewDrawer({
    item,
    close,
    onToggleShare,
    onDelete,
    busy,
}: {
    item: MediaTableRow;
    close: () => void;
    onToggleShare: (row: MediaTableRow) => void;
    onDelete: (row: MediaTableRow) => void;
    busy: boolean;
}) {
    const formatter = useFormat();
    const ref = useRef<HTMLDialogElement>(null);
    useEffect(() => {
        const modal = ref.current;
        if (!modal) return;
        modal.showModal();
        return () => modal.close();
    }, []);

    return (
        <dialog
            ref={ref}
            aria-label={`Preview ${item.title}`}
            style={{ width: 'min(48rem, calc(100vw - 2rem))', margin: 'auto' }}
            onCancel={(e) => {
                e.preventDefault();
                close();
            }}
        >
            <form method="dialog" style={{ display: 'grid', gap: '1rem' }}>
                <header>
                    <h2>
                        {item.title}
                        {item.revision ? ` · v${item.revision}` : ''}
                    </h2>
                    <button
                        type="button"
                        aria-label="Close preview"
                        onClick={close}
                    >
                        <X size={20} />
                    </button>
                </header>

                <div
                    style={{
                        borderRadius: '8px',
                        border: '1px solid var(--rule)',
                        background: 'var(--chip)',
                        overflow: 'hidden',
                        minHeight: '14rem',
                        display: 'grid',
                        placeItems: 'center',
                    }}
                >
                    {item.is_image ? (
                        <img
                            src={item.preview_url}
                            alt={item.title}
                            style={{
                                display: 'block',
                                maxWidth: '100%',
                                maxHeight: '22rem',
                                objectFit: 'contain',
                            }}
                        />
                    ) : item.is_pdf ? (
                        <iframe
                            src={item.preview_url}
                            title={item.title}
                            style={{
                                width: '100%',
                                height: '22rem',
                                border: 0,
                                background: '#fff',
                            }}
                        />
                    ) : (
                        <div
                            style={{
                                padding: '2rem',
                                textAlign: 'center',
                                display: 'grid',
                                gap: '0.5rem',
                                justifyItems: 'center',
                            }}
                        >
                            <FileText size={32} />
                            <strong>{item.filename || item.title}</strong>
                            <small>
                                {item.media_type} ·{' '}
                                {formatBytes(formatter, item.bytes)}
                            </small>
                        </div>
                    )}
                </div>

                <div
                    style={{
                        display: 'grid',
                        gridTemplateColumns:
                            'repeat(auto-fit, minmax(140px, 1fr))',
                        gap: '0.75rem',
                        fontSize: '0.875rem',
                    }}
                >
                    <div>
                        <small
                            style={{ display: 'block', color: 'var(--quiet)' }}
                        >
                            Status
                        </small>
                        <Tag>{statusLabel(item.status)}</Tag>
                    </div>
                    <div>
                        <small
                            style={{ display: 'block', color: 'var(--quiet)' }}
                        >
                            Sharing
                        </small>
                        <strong>
                            {item.shared ? 'Shared with clients' : 'Private'}
                        </strong>
                    </div>
                    <div>
                        <small
                            style={{ display: 'block', color: 'var(--quiet)' }}
                        >
                            Size
                        </small>
                        <strong>{formatBytes(formatter, item.bytes)}</strong>
                    </div>
                    <div>
                        <small
                            style={{ display: 'block', color: 'var(--quiet)' }}
                        >
                            Location
                        </small>
                        <strong>{item.folder || item.library}</strong>
                    </div>
                    {item.width_px && item.height_px && (
                        <div>
                            <small
                                style={{
                                    display: 'block',
                                    color: 'var(--quiet)',
                                }}
                            >
                                Dimensions
                            </small>
                            <strong>
                                {item.width_px} × {item.height_px} px
                            </strong>
                        </div>
                    )}
                </div>

                {item.note && (
                    <p style={{ margin: 0, fontSize: '0.875rem' }}>
                        <strong>Review note:</strong> {item.note}
                    </p>
                )}

                {item.tags.length > 0 && (
                    <div
                        style={{
                            display: 'flex',
                            flexWrap: 'wrap',
                            gap: '0.35rem',
                        }}
                    >
                        {item.tags.map((tag) => (
                            <span key={tag} className="op-tag">
                                #{tag}
                            </span>
                        ))}
                    </div>
                )}

                {item.has_hold && (
                    <p
                        role="alert"
                        className="op-error"
                        style={{
                            display: 'flex',
                            alignItems: 'center',
                            gap: '0.4rem',
                        }}
                    >
                        <ShieldAlert size={16} />
                        Active legal hold — deletion is blocked until released.
                    </p>
                )}

                <section style={{ display: 'grid', gap: '0.4rem' }}>
                    <h3 style={{ fontSize: '0.9rem', margin: 0 }}>
                        Where it&apos;s used ({item.usages.length})
                    </h3>
                    {item.usages.length === 0 ? (
                        <p className="op-empty" style={{ padding: '0.6rem 0' }}>
                            Not attached to any record yet.
                        </p>
                    ) : (
                        <ul
                            style={{
                                listStyle: 'none',
                                margin: 0,
                                padding: 0,
                                display: 'grid',
                                gap: '0.35rem',
                            }}
                        >
                            {item.usages.map((u, idx) => (
                                <li
                                    key={`${u.source_type}-${u.source_id}-${u.slot}-${idx}`}
                                    style={{
                                        display: 'flex',
                                        alignItems: 'center',
                                        gap: '0.5rem',
                                        padding: '0.45rem 0.65rem',
                                        borderRadius: '6px',
                                        background: 'var(--chip)',
                                        fontSize: '0.85rem',
                                    }}
                                >
                                    <Link2 size={14} />
                                    <strong>
                                        {humanizeSource(u.source_type)} #
                                        {u.source_id}
                                    </strong>
                                    <small style={{ color: 'var(--quiet)' }}>
                                        slot: {u.slot}
                                    </small>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section style={{ display: 'grid', gap: '0.4rem' }}>
                    <h3 style={{ fontSize: '0.9rem', margin: 0 }}>
                        Version history ({item.versions.length})
                    </h3>
                    {item.versions.map((v) => (
                        <div
                            key={v.id}
                            style={{
                                display: 'flex',
                                justifyContent: 'space-between',
                                gap: '0.75rem',
                                padding: '0.45rem 0.65rem',
                                borderRadius: '6px',
                                border: '1px solid var(--rule)',
                                fontSize: '0.85rem',
                            }}
                        >
                            <span>
                                <strong>v{v.revision}</strong> · {v.filename}
                                {v.note ? ` — ${v.note}` : ''}
                            </span>
                            <small
                                style={{
                                    color: 'var(--quiet)',
                                    whiteSpace: 'nowrap',
                                }}
                            >
                                {formatBytes(formatter, v.bytes)} ·{' '}
                                {formatter.date(v.created_at)}
                            </small>
                        </div>
                    ))}
                </section>

                <footer
                    style={{
                        justifyContent: 'space-between',
                        flexWrap: 'wrap',
                    }}
                >
                    <button
                        type="button"
                        className="op-btn"
                        disabled={busy || item.has_hold}
                        onClick={() => onDelete(item)}
                    >
                        Move to trash
                    </button>
                    <div
                        style={{
                            display: 'flex',
                            gap: '0.5rem',
                            flexWrap: 'wrap',
                        }}
                    >
                        <a
                            className="op-btn"
                            href={item.download_url}
                            download={item.filename || undefined}
                        >
                            <Download size={15} />
                            Download
                        </a>
                        <button
                            type="button"
                            className="op-btn op-main"
                            disabled={busy || item.revision === null}
                            onClick={() => onToggleShare(item)}
                        >
                            {item.shared ? (
                                <LockKeyhole size={15} />
                            ) : (
                                <Share2 size={15} />
                            )}
                            {item.shared ? 'Make private' : 'Share version'}
                        </button>
                    </div>
                </footer>
            </form>
        </dialog>
    );
}

/** Shared server-mode DataTable for Media items and folder browsers. */
export function MediaTable({
    id,
    title,
    table,
    baseUrl,
    empty,
    buildActions,
    onPreview,
}: {
    id: string;
    title: string;
    table: MediaTablePayload;
    baseUrl: string;
    empty: string;
    buildActions?: React.ReactNode;
    onPreview: (row: MediaTableRow) => void;
}) {
    const formatter = useFormat();
    const [busy, setBusy] = useState(false);

    const queryServer = (q: DataQuery) => {
        router.get(
            baseUrl,
            {
                page: q.page,
                per_page: q.perPage,
                ...(q.search ? { search: q.search } : {}),
                ...(q.sort ? { sort: q.sort.key, dir: q.sort.dir } : {}),
                ...(Object.keys(q.filters).length
                    ? { filters: q.filters }
                    : {}),
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    };

    const toggleShare = (row: MediaTableRow) => {
        if (busy || row.revision === null) return;
        router.post(
            `/media/items/${row.id}/share`,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    };

    const deleteItem = (row: MediaTableRow) => {
        if (busy || row.has_hold) return;
        router.delete(`/media/items/${row.id}`, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    };

    const rowsWithStringId = table.rows.map((r) => ({
        ...r,
        idKey: String(r.id),
    }));

    type RowWithKey = MediaTableRow & { idKey: string };

    const tableRows = rowsWithStringId.map((r) => ({
        ...r,
        id: r.idKey,
    }));

    type DisplayRow = Omit<RowWithKey, 'id'> & { id: string; rawId: number };

    const normalizedRows: DisplayRow[] = tableRows.map((r) => ({
        ...r,
        rawId: Number(r.idKey),
    }));

    const toMediaRow = (d: DisplayRow): MediaTableRow => ({
        ...d,
        id: d.rawId,
    });

    const columns: DataColumn<DisplayRow>[] = [
        {
            key: 'title',
            label: 'Document',
            value: (r) => r.title,
            render: (r) => (
                <button
                    type="button"
                    className="dt-link"
                    onClick={() => onPreview(toMediaRow(r))}
                    style={{
                        display: 'inline-flex',
                        alignItems: 'center',
                        gap: '0.5rem',
                        textAlign: 'left',
                    }}
                >
                    {r.is_image ? (
                        <ImageIcon size={16} />
                    ) : (
                        <FileText size={16} />
                    )}
                    <span>
                        <strong>
                            {r.title}
                            {r.revision ? ` · v${r.revision}` : ''}
                        </strong>
                        <small
                            style={{ display: 'block', color: 'var(--quiet)' }}
                        >
                            {r.folder || r.library}
                        </small>
                    </span>
                </button>
            ),
        },
        {
            key: 'library',
            label: 'Library',
            filter: true,
            sortable: false,
            hidden: true,
            value: (r) => r.library,
        },
        {
            key: 'kind',
            label: 'Type',
            filter: true,
            render: (r) => <Tag>{statusLabel(r.kind)}</Tag>,
            value: (r) => r.kind,
        },
        {
            key: 'status',
            label: 'Status',
            filter: true,
            value: (r) => r.status,
            render: (r) => <Tag>{statusLabel(r.status)}</Tag>,
        },
        {
            key: 'shared',
            label: 'Sharing',
            filter: true,
            sortable: false,
            value: (r) => r.shared_label,
            render: (r) => (
                <span className={r.shared ? 'op-tag op-good' : 'op-tag'}>
                    {r.shared_label}
                </span>
            ),
        },
        {
            key: 'usage_count',
            label: 'Used',
            align: 'right',
            sortable: false,
            value: (r) => r.usage_count,
            render: (r) =>
                r.usage_count > 0
                    ? `${r.usage_count} ${r.usage_count === 1 ? 'use' : 'uses'}`
                    : '—',
        },
        {
            key: 'bytes',
            label: 'Size',
            align: 'right',
            value: (r) => r.bytes,
            render: (r) => formatBytes(formatter, r.bytes),
        },
        {
            key: 'updated_at',
            label: 'Updated',
            value: (r) => r.updated_at ?? '',
            render: (r) => formatter.date(r.updated_at),
        },
    ];

    return (
        <DataTable<DisplayRow>
            id={id}
            title={title}
            rows={normalizedRows}
            columns={columns}
            serverState={table.serverState}
            onQueryChange={queryServer}
            empty={empty}
            buildActions={buildActions}
            actions={(d) => {
                const row = toMediaRow(d);
                return [
                    {
                        label: 'Preview & usage',
                        icon: actionIcons.preview,
                        run: () => onPreview(row),
                    },
                    {
                        label: 'Download',
                        icon: actionIcons.download,
                        run: () => {
                            window.location.assign(row.download_url);
                        },
                    },
                    {
                        label: 'Open folder',
                        icon: actionIcons.open,
                        run: () =>
                            router.visit(
                                `/media/${row.library_id}/${row.folder_id}`,
                            ),
                    },
                    {
                        label: row.shared ? 'Make private' : 'Share version',
                        icon: row.shared
                            ? actionIcons.unpublish
                            : actionIcons.publish,
                        disabled: busy || row.revision === null,
                        run: () => toggleShare(row),
                    },
                    {
                        label: 'Move to trash',
                        icon: actionIcons.delete,
                        danger: true,
                        disabled: busy || row.has_hold,
                        run: () => deleteItem(row),
                    },
                ];
            }}
            bulk={[
                {
                    label: 'Share selected',
                    icon: actionIcons.publish,
                    disabled: busy,
                    run: (selected) =>
                        router.post(
                            '/media/items/bulk-share',
                            {
                                ids: selected.map((r) => r.rawId),
                                shared: true,
                            },
                            { preserveScroll: true, preserveState: true },
                        ),
                },
                {
                    label: 'Make private',
                    icon: actionIcons.unpublish,
                    disabled: busy,
                    run: (selected) =>
                        router.post(
                            '/media/items/bulk-share',
                            {
                                ids: selected.map((r) => r.rawId),
                                shared: false,
                            },
                            { preserveScroll: true, preserveState: true },
                        ),
                },
            ]}
        />
    );
}
