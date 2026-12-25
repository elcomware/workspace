import { useT } from '@/lib/i18n';
import { Combobox } from './Controls';
import { actionIcons } from './actionIcons';
import { Check, FileText, Folder, Search, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import '@styles/design-system/builders-kit.css';

export type PickedMedia = {
    id: number;
    title: string;
    public_url: string | null;
    kind: string;
    filename: string;
    media_type: string;
    bytes: number;
    library_id: number;
    library_key: string;
    folder_id: number;
    thumbs: Record<string, string>;
};

type Space = { id: number; key: string; title: string };
type FolderOption = { id: number; name: string };

/**
 * Reusable "Choose media" dialog backed by the same `/media/tree` and
 * `/media/items` queries and policies as the main Media workspace.
 * Never imports from any module; zero cross-module coupling.
 */
export function MediaPicker({
    open,
    onClose,
    onSelect,
    spaceKey,
    libraryId,
    folderId,
    accept = 'all',
    modern = false,
    multiple = false,
    title,
}: {
    open: boolean;
    onClose: () => void;
    onSelect: (items: PickedMedia[]) => void;
    spaceKey?: string;
    libraryId?: number;
    folderId?: number;
    accept?: 'all' | 'image' | 'document' | 'video';
    modern?: boolean;
    multiple?: boolean;
    title?: string;
}) {
    const { t } = useT();
    const dialogRef = useRef<HTMLDialogElement>(null);
    const [spaces, setSpaces] = useState<Space[]>([]);
    const [activeSpaceId, setActiveSpaceId] = useState<number | null>(null);
    const [folders, setFolders] = useState<FolderOption[]>([]);
    const [activeFolderId, setActiveFolderId] = useState<number | null>(
        folderId ?? null,
    );
    const [search, setSearch] = useState('');
    const [items, setItems] = useState<PickedMedia[]>([]);
    const [selected, setSelected] = useState<PickedMedia[]>([]);
    const [next, setNext] = useState<number | null>(null);
    const [cursor, setCursor] = useState<number | null>(null);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        const el = dialogRef.current;
        if (!el) return;
        if (open && !el.open) el.showModal();
        if (!open && el.open) el.close();
    }, [open]);

    useEffect(() => {
        if (!open) return;
        setCursor(null);
        setActiveFolderId(folderId ?? null);
        setItems([]);
        setActiveSpaceId(null);
        setSelected([]);
        void fetch('/media/tree', { headers: { Accept: 'application/json' } })
            .then((r) => (r.ok ? r.json() : null))
            .then((d: { spaces?: Space[] } | null) => {
                const list = (d?.spaces ?? []).filter(
                    (s) =>
                        (!spaceKey || s.key === spaceKey) &&
                        (!libraryId || s.id === libraryId),
                );
                setSpaces(list);
                const preferred = spaceKey
                    ? list.find((s) => s.key === spaceKey)
                    : list[0];
                if (preferred) setActiveSpaceId(preferred.id);
            })
            .catch(() => {});
    }, [open, spaceKey, libraryId, folderId]);

    useEffect(() => {
        if (!open || !activeSpaceId) return;
        void fetch(`/media/spaces/${activeSpaceId}`, {
            headers: { Accept: 'application/json' },
        })
            .then((r) => (r.ok ? r.json() : null))
            .then((d: { folders?: FolderOption[] } | null) => {
                setFolders(d?.folders ?? []);
            })
            .catch(() => {});
    }, [open, activeSpaceId]);

    useEffect(() => {
        if (
            !open ||
            (!activeSpaceId && (spaceKey || libraryId)) ||
            (libraryId && activeSpaceId !== libraryId)
        )
            return;
        const controller = new AbortController();
        setLoading(true);
        if (!cursor) setItems([]);
        setNext(null);
        const params = new URLSearchParams({
            scope: 'browse',
            per_page: '60',
        });
        if (activeSpaceId !== null)
            params.set('library_id', String(activeSpaceId));
        if (activeFolderId !== null)
            params.set('folder_id', String(activeFolderId));
        if (cursor) params.set('cursor', String(cursor));
        if (spaceKey === 'website') params.set('published_only', '1');
        if (accept !== 'all') params.set('kind', accept);
        if (search.trim()) params.set('search', search.trim());

        void fetch(`/media/items?${params.toString()}`, {
            signal: controller.signal,
            headers: { Accept: 'application/json' },
        })
            .then((r) => (r.ok ? r.json() : null))
            .then(
                (d: { items?: PickedMedia[]; next_cursor?: number } | null) => {
                    const batch = (d?.items ?? []).filter(
                        (i) => spaceKey !== 'website' || i.public_url,
                    );
                    setItems((prev) => (cursor ? [...prev, ...batch] : batch));
                    setNext(d?.next_cursor ?? null);
                    setLoading(false);
                },
            )
            .catch(() => {
                if (!controller.signal.aborted) setLoading(false);
            });
        return () => controller.abort();
    }, [
        open,
        activeSpaceId,
        activeFolderId,
        accept,
        search,
        spaceKey,
        libraryId,
        cursor,
    ]);

    if (!open) return null;

    const toggle = (item: PickedMedia) => {
        setSelected((prev) =>
            !multiple
                ? [item]
                : prev.some((x) => x.id === item.id)
                  ? prev.filter((x) => x.id !== item.id)
                  : [...prev, item],
        );
    };

    const confirm = () => {
        if (!selected.length) return;
        onSelect(selected);
        onClose();
    };

    return (
        <dialog
            ref={dialogRef}
            aria-label={title ?? t('Choose media')}
            style={{
                width: 'min(54rem, calc(100vw - 2rem))',
                maxHeight: '85dvh',
                margin: 'auto',
                border: 0,
                borderRadius: 'var(--r-lg)',
                background: 'var(--surface)',
                color: 'var(--ink)',
                boxShadow: 'var(--cut-frame), 0 24px 60px rgb(0 0 0 / 32%)',
                padding: '1rem 1.15rem',
            }}
            onCancel={(e) => {
                e.preventDefault();
                onClose();
            }}
        >
            <div style={{ display: 'grid', gap: '0.75rem' }}>
                <header
                    style={{
                        display: 'flex',
                        justifyContent: 'space-between',
                        alignItems: 'center',
                        gap: '0.5rem',
                    }}
                >
                    <h2
                        style={{
                            margin: 0,
                            fontSize: 'var(--fs-lg)',
                            fontWeight: 650,
                        }}
                    >
                        {title}
                    </h2>
                    <button
                        type="button"
                        className="kit-icon-btn"
                        aria-label={t('Close media picker')}
                        onClick={onClose}
                    >
                        <X size={16} />
                    </button>
                </header>

                <div
                    style={{
                        display: 'flex',
                        flexWrap: 'wrap',
                        gap: '0.5rem',
                        alignItems: 'center',
                    }}
                >
                    {modern ? (
                        <Combobox
                            label={t('Media space')}
                            value={activeSpaceId ?? ''}
                            onChange={(v) => {
                                setCursor(null);
                                setFolders([]);
                                setSelected([]);
                                setActiveSpaceId(v ? Number(v) : null);
                                setActiveFolderId(null);
                            }}
                            options={[
                                ...(!spaceKey && !libraryId
                                    ? [{ value: '', label: t('All spaces') }]
                                    : []),
                                ...spaces.map((s) => ({
                                    value: s.id,
                                    label:
                                        s.key === 'learning' &&
                                        s.title === 'Learning resources'
                                            ? t('Learning resources')
                                            : s.title,
                                })),
                            ]}
                        />
                    ) : (
                        <select
                            className="kit-select"
                            aria-label={t('Media space')}
                            value={activeSpaceId ?? ''}
                            onChange={(e) => {
                                setCursor(null);
                                setFolders([]);
                                setSelected([]);
                                setActiveSpaceId(
                                    e.target.value
                                        ? Number(e.target.value)
                                        : null,
                                );
                                setActiveFolderId(null);
                            }}
                        >
                            {!spaceKey && !libraryId && (
                                <option value="">{t('All spaces')}</option>
                            )}
                            {spaces.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.key === 'learning' &&
                                    s.title === 'Learning resources'
                                        ? t('Learning resources')
                                        : s.title}
                                </option>
                            ))}
                        </select>
                    )}

                    {folders.length > 0 &&
                        (modern ? (
                            <Combobox
                                label={t('Folder')}
                                value={activeFolderId ?? ''}
                                options={[
                                    { value: '', label: t('All folders') },
                                    ...folders.map((f) => ({
                                        label: f.name,
                                        value: f.id,
                                    })),
                                ]}
                                onChange={(v) => {
                                    setCursor(null);
                                    setActiveFolderId(v ? Number(v) : null);
                                }}
                            />
                        ) : (
                            <select
                                className="kit-select"
                                aria-label={t('Folder')}
                                value={activeFolderId ?? ''}
                                onChange={(e) => {
                                    setCursor(null);
                                    setActiveFolderId(
                                        e.target.value
                                            ? Number(e.target.value)
                                            : null,
                                    );
                                }}
                            >
                                <option value="">{t('All folders')}</option>
                                {folders.map((f) => (
                                    <option key={f.id} value={f.id}>
                                        {f.name}
                                    </option>
                                ))}
                            </select>
                        ))}

                    <div
                        style={{
                            position: 'relative',
                            flex: '1 1 12rem',
                            display: 'flex',
                            alignItems: 'center',
                        }}
                    >
                        <Search
                            size={14}
                            style={{
                                position: 'absolute',
                                insetInlineStart: '0.6rem',
                                color: 'var(--quiet)',
                                pointerEvents: 'none',
                            }}
                        />
                        <input
                            type="search"
                            value={search}
                            onChange={(e) => {
                                setCursor(null);
                                setSearch(e.target.value);
                            }}
                            placeholder={t('Search media…')}
                            style={{
                                width: '100%',
                                minHeight: 'var(--control-h)',
                                border: 0,
                                borderRadius: 'var(--r-sm)',
                                background: 'var(--field)',
                                color: 'var(--ink)',
                                boxShadow: 'var(--cut-well)',
                                padding: '0 0.65rem 0 2rem',
                                fontSize: 'var(--fs-md)',
                            }}
                        />
                    </div>
                </div>

                <div
                    style={{
                        display: 'grid',
                        gridTemplateColumns:
                            'repeat(auto-fill, minmax(min(8.25rem, 100%), 1fr))',
                        gridAutoRows: 'max-content',
                        gap: '0.6rem',
                        maxHeight: '50dvh',
                        overflow: 'auto',
                        padding: '0.35rem',
                        borderRadius: 'var(--r-md)',
                        background: 'var(--canvas)',
                        boxShadow: 'var(--cut-well)',
                    }}
                >
                    {loading && items.length === 0 ? (
                        <div style={{ padding: '1rem', color: 'var(--quiet)' }}>
                            {t('Loading media…')}
                        </div>
                    ) : items.length === 0 ? (
                        <div style={{ padding: '1rem', color: 'var(--quiet)' }}>
                            {spaceKey === 'website'
                                ? t(
                                      'No matching published images. Publish an image in Website & CMS first.',
                                  )
                                : t('No matching media found.')}
                        </div>
                    ) : (
                        items.map((item) => {
                            const thumb =
                                item.thumbs['320'] ||
                                item.thumbs['160'] ||
                                item.thumbs['640'] ||
                                item.thumbs.svg;
                            const active = selected.some(
                                (x) => x.id === item.id,
                            );
                            return (
                                <button
                                    key={item.id}
                                    type="button"
                                    aria-pressed={active}
                                    onClick={() => toggle(item)}
                                    style={{
                                        display: 'grid',
                                        gap: '0.3rem',
                                        padding: 0,
                                        border: 0,
                                        borderRadius: 'var(--r-md)',
                                        background: active
                                            ? 'var(--canvas)'
                                            : 'var(--surface)',
                                        color: 'var(--ink)',
                                        overflow: 'hidden',
                                        cursor: 'pointer',
                                        textAlign: 'left',
                                        boxShadow: active
                                            ? 'var(--cut-pressed)'
                                            : 'var(--cut-frame)',
                                    }}
                                >
                                    <div
                                        style={{
                                            aspectRatio: '16 / 10',
                                            background: 'var(--canvas)',
                                            display: 'grid',
                                            placeItems: 'center',
                                            position: 'relative',
                                            overflow: 'hidden',
                                        }}
                                    >
                                        {thumb ? (
                                            <img
                                                className={
                                                    item.thumbs.svg
                                                        ? 'kit-media-svg'
                                                        : undefined
                                                }
                                                src={thumb}
                                                alt={item.title}
                                                loading="lazy"
                                                style={{
                                                    width: '100%',
                                                    height: '100%',
                                                    objectFit: item.thumbs.svg
                                                        ? 'contain'
                                                        : 'cover',
                                                }}
                                            />
                                        ) : item.kind === 'document' ? (
                                            <FileText size={22} />
                                        ) : (
                                            <Folder size={22} />
                                        )}
                                        {active && (
                                            <span
                                                style={{
                                                    position: 'absolute',
                                                    top: '0.35rem',
                                                    insetInlineEnd: '0.35rem',
                                                    background: 'var(--accent)',
                                                    color: '#fff',
                                                    borderRadius:
                                                        'var(--r-pill)',
                                                    width: '1.25rem',
                                                    height: '1.25rem',
                                                    display: 'grid',
                                                    placeItems: 'center',
                                                }}
                                            >
                                                <Check size={12} />
                                            </span>
                                        )}
                                    </div>
                                    <span
                                        style={{
                                            padding: '0 0.45rem 0.45rem',
                                            fontSize: 'var(--fs-xs)',
                                            fontWeight: 560,
                                            overflow: 'hidden',
                                            whiteSpace: 'nowrap',
                                            textOverflow: 'ellipsis',
                                        }}
                                    >
                                        {item.title}
                                    </span>
                                </button>
                            );
                        })
                    )}
                </div>

                {next && (
                    <button
                        className="kit-btn"
                        type="button"
                        onClick={() => setCursor(next)}
                    >
                        {t('Load more')}
                    </button>
                )}
                <footer
                    style={{
                        display: 'flex',
                        justifyContent: 'flex-end',
                        gap: '0.5rem',
                        paddingTop: '0.6rem',
                        boxShadow: 'var(--cut-top)',
                    }}
                >
                    <button
                        type="button"
                        onClick={onClose}
                        style={{
                            minHeight: 'var(--control-h)',
                            padding: '0 0.85rem',
                            border: 0,
                            borderRadius: 'var(--r-sm)',
                            background: 'var(--surface)',
                            color: 'var(--ink)',
                            boxShadow: 'var(--cut-frame)',
                            cursor: 'pointer',
                        }}
                    >
                        {t('Cancel')}
                    </button>
                    <button
                        type="button"
                        disabled={selected.length === 0}
                        onClick={confirm}
                        style={{
                            minHeight: 'var(--control-h)',
                            padding: '0 0.9rem',
                            border: 0,
                            borderRadius: 'var(--r-sm)',
                            background: 'linear-gradient(#edcd8c, #d8b16a)',
                            color: '#2a2213',
                            fontWeight: 600,
                            boxShadow: 'var(--cut-frame)',
                            cursor:
                                selected.length === 0
                                    ? 'not-allowed'
                                    : 'pointer',
                            opacity: selected.length === 0 ? 0.5 : 1,
                        }}
                    >
                        {t('Choose')}
                        {selected.length > 0 ? ` (${selected.length})` : ''}
                    </button>
                </footer>
            </div>
        </dialog>
    );
}

export type MediaRef = {
    id: number;
    title: string;
    url: string;
    public_url: string | null;
};
export function MediaField({
    label,
    value = [],
    onChange,
    spaceKey = 'website',
    multiple = false,
    accept = 'image',
}: {
    label: string;
    value?: MediaRef[];
    onChange: (files: MediaRef[]) => void;
    spaceKey?: string;
    multiple?: boolean;
    accept?: 'image' | 'all';
}) {
    const [open, setOpen] = useState(false);
    return (
        <div className="kit-media-field">
            <button type="button" onClick={() => setOpen(true)}>
                <actionIcons.add size={15} />
                {label}
            </button>
            {value.map((m) => (
                <div key={m.id}>
                    {accept === 'image' && <img alt="" src={m.url} />}
                    <a href={m.url} target="_blank" rel="noreferrer">
                        {m.title}
                    </a>
                    <button
                        type="button"
                        aria-label={'Remove ' + m.title}
                        onClick={() =>
                            onChange(value.filter((v) => v.id !== m.id))
                        }
                    >
                        <X size={14} />
                    </button>
                </div>
            ))}
            {open && (
                <MediaPicker
                    open={open}
                    title={label}
                    multiple={multiple}
                    onClose={() => setOpen(false)}
                    spaceKey={spaceKey}
                    accept={accept}
                    onSelect={(items) => {
                        const picked = items.map((i) => ({
                            id: i.id,
                            title: i.title,
                            public_url: i.public_url,
                            url:
                                i.public_url ||
                                '/media/items/' +
                                    i.id +
                                    (accept === 'image'
                                        ? '/preview'
                                        : '/download'),
                        }));
                        onChange(
                            multiple
                                ? [
                                      ...value.filter(
                                          (v) =>
                                              !picked.some(
                                                  (m) => m.id === v.id,
                                              ),
                                      ),
                                      ...picked,
                                  ]
                                : picked,
                        );
                    }}
                />
            )}
        </div>
    );
}
