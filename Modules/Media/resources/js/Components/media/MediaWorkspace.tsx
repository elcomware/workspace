import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Tag as Label } from '@/components/design-system/OperationsKit';
import { statusLabel } from './documents';
import { SpaceDialog, FolderDialog, type FolderChange } from './SpaceDialogs';
import { router } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronRight,
    FolderOpen,
    FolderPlus,
    LayoutGrid,
    List,
    RotateCcw,
    Search,
    SlidersHorizontal,
    Tag,
    Trash2,
    Upload,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import {
    DataTable,
    type DataColumn,
    type DataQuery,
    type DataServerState,
} from '@/components/design-system/DataTable';
import { SplitPane } from '@/components/design-system/SplitPane';
import { actionIcons } from '@/components/design-system/actionIcons';
import '@Modules/Media/resources/css/media.css';
import { ChunkedUploader } from './ChunkedUploader';
import { LazyThumb } from './LazyThumb';
import { MediaInspector } from './MediaInspector';
import { SpacesTree } from './SpacesTree';
import { StorageOverview } from './StorageOverview';
import {
    formatBytes,
    shortDate,
    type Breadcrumb,
    type CollectionNode,
    type GridItem,
    type ScopeMode,
    type SpaceNode,
} from './types';

type TableRow = {
    id: string;
    rawId: number;
    title: string;
    kind: string;
    status: string;
    library: string;
    library_id: number;
    folder: string;
    folder_id: number;
    shared_label: string;
    shared: boolean;
    bytes: number;
    usage_count: number;
    updated_at: string | null;
};

type Props = {
    initialLibraryId?: number | null;
    initialFolderId?: number | null;
    mediaTable?: {
        rows: {
            id: number;
            title: string;
            kind: string;
            status: string;
            library: string;
            library_id: number;
            folder: string;
            folder_id: number;
            shared: boolean;
            shared_label: string;
            bytes: number;
            usage_count: number;
            updated_at: string | null;
        }[];
        serverState: DataServerState;
    };
    baseUrl: string;
};

export function MediaWorkspace({
    initialLibraryId = null,
    initialFolderId = null,
    mediaTable: initialTable,
}: Props) {
    const formatter = useFormat();
    const { t, tc } = useT();
    const [spaces, setSpaces] = useState<SpaceNode[]>([]);
    const [collections, setCollections] = useState<CollectionNode[]>([]);
    const [tags, setTags] = useState<string[]>([]);
    const [sharedCount, setSharedCount] = useState(0);
    const [trashCount, setTrashCount] = useState(0);

    const [scope, setScope] = useState<ScopeMode>('browse');
    const [libraryId, setLibraryId] = useState<number | null>(initialLibraryId);
    const [folderId, setFolderId] = useState<number | null>(initialFolderId);
    const [collectionId, setCollectionId] = useState<number | null>(null);
    const [breadcrumbs, setBreadcrumbs] = useState<Breadcrumb[]>([]);

    const [viewMode, setViewMode] = useState<'grid' | 'list'>('grid');
    const [filtersOpen, setFiltersOpen] = useState(false);
    const [search, setSearch] = useState('');
    const searchField = useRef<HTMLInputElement>(null);
    const [kindFilter, setKindFilter] = useState('');
    const [statusFilter, setStatusFilter] = useState('');
    const [tagFilter, setTagFilter] = useState('');
    const [usageFilter, setUsageFilter] = useState('');
    const [datePreset, setDatePreset] = useState('');
    const [dateFrom, setDateFrom] = useState('');
    const [dateTo, setDateTo] = useState('');

    const [items, setItems] = useState<GridItem[]>([]);
    const [nextCursor, setNextCursor] = useState<number | null>(null);
    const [totalCount, setTotalCount] = useState(0);
    const [loadingItems, setLoadingItems] = useState(false);
    const [gridError, setGridError] = useState(false);
    const gridRequest = useRef<AbortController | null>(null);

    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [inspectedId, setInspectedId] = useState<number | null>(null);
    const [inspectRefresh, setInspectRefresh] = useState(0);
    const [treeVersion, setTreeVersion] = useState(0);
    const [drawerOpen, setDrawerOpen] = useState(false);
    const [uploaderOpen, setUploaderOpen] = useState(false);
    const [folderDialog, setFolderDialog] = useState<FolderChange | null>(null);
    const [spaceDialog, setSpaceDialog] = useState<
        SpaceNode | null | undefined
    >();
    const [drop, setDrop] = useState<{
        files: File[];
        lib: number | null;
        folder: number | null;
    } | null>(null);
    const [over, setOver] = useState(false);
    const writable = spaces.filter((s) => s.writable);
    const current = writable.find((s) => s.id === libraryId);
    const newFolder = () =>
        setFolderDialog({
            mode: 'create',
            libraryId: current?.id,
            parentId: current ? folderId : null,
        });
    const upload = (
        files: File[],
        lib: number | null,
        folder: number | null,
    ) => {
        if (!writable.length) return;
        setDrop({ files, lib, folder });
        setUploaderOpen(true);
    };
    const [bulkTagInput, setBulkTagInput] = useState('');
    const [bulkMoveTarget, setBulkMoveTarget] = useState('');
    const [moveTargets, setMoveTargets] = useState<
        { id: number; name: string }[]
    >([]);

    const sentinelRef = useRef<HTMLDivElement>(null);

    const loadRootTree = useCallback(async () => {
        try {
            const res = await fetch('/media/tree', {
                headers: { Accept: 'application/json' },
            });
            if (!res.ok) return;
            const d = (await res.json()) as {
                spaces: SpaceNode[];
                collections: CollectionNode[];
                tags: string[];
                shared_count?: number;
                trash_count: number;
            };
            setSpaces(d.spaces);
            setCollections(d.collections);
            setTags(d.tags);
            setSharedCount(d.shared_count ?? 0);
            setTrashCount(d.trash_count);
        } catch {
            /* ignore network error */
        }
    }, []);

    useEffect(() => {
        void loadRootTree();
    }, [loadRootTree, treeVersion]);

    // Fetch breadcrumbs & root move targets when library/folder changes.
    useEffect(() => {
        if (libraryId === null) {
            setBreadcrumbs([]);
            setMoveTargets([]);
            return;
        }
        const params = new URLSearchParams({
            library_id: String(libraryId),
            per_page: '100',
        });
        if (folderId !== null) params.set('parent_id', String(folderId));
        void fetch(`/media/tree?${params.toString()}`, {
            headers: { Accept: 'application/json' },
        })
            .then((r) => (r.ok ? r.json() : null))
            .then(
                (
                    d: {
                        breadcrumbs?: Breadcrumb[];
                        folders?: { id: number; name: string }[];
                    } | null,
                ) => {
                    if (!d) return;
                    setBreadcrumbs(d.breadcrumbs ?? []);
                    if (folderId === null) setMoveTargets(d.folders ?? []);
                },
            )
            .catch(() => {});
    }, [libraryId, folderId, treeVersion]);

    const params = new URLSearchParams({ scope });
    if (libraryId !== null && scope === 'browse')
        params.set('library_id', String(libraryId));
    if (folderId !== null && scope === 'browse')
        params.set('folder_id', String(folderId));
    if (collectionId !== null && scope === 'collection')
        params.set('collection_id', String(collectionId));
    if (search.trim()) params.set('search', search.trim());
    if (kindFilter) params.set('kind', kindFilter);
    if (statusFilter) params.set('status', statusFilter);
    if (tagFilter) params.set('tag', tagFilter);
    if (usageFilter) params.set('usage', usageFilter);
    if (dateFrom) params.set('date_from', dateFrom);
    if (dateTo) params.set('date_to', dateTo);
    const scopeParams = params.toString();
    const listKey = [scope, libraryId, folderId, collectionId].join(':');
    const [listState, setListState] = useState<{
        key: string;
        query: DataQuery;
    }>();
    const query = listState?.key === listKey ? listState.query : null;
    const listParams = new URLSearchParams(scopeParams);
    listParams.set('view', 'list');
    listParams.set('page', String(query?.page ?? 1));
    listParams.set(
        'per_page',
        String(query?.perPage ?? initialTable?.serverState.perPage ?? 20),
    );
    if (query?.sort) {
        listParams.set('sort', query.sort.key);
        listParams.set('dir', query.sort.dir);
    }
    for (const [name, values] of Object.entries(query?.filters ?? {})) {
        for (const value of values)
            listParams.append('filters[' + name + '][]', value);
    }
    const url = '/media/items?' + listParams.toString();
    const [result, setResult] = useState<{
        url: string;
        table?: Props['mediaTable'];
        error?: boolean;
    }>();
    const mediaTable = result?.url === url ? result.table : undefined;
    useEffect(() => {
        if (viewMode !== 'list' || scope === 'storage') return;
        const controller = new AbortController();
        void fetch(url, {
            signal: controller.signal,
            headers: { Accept: 'application/json' },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error();
                const table = (await res.json()) as Props['mediaTable'];
                if (!controller.signal.aborted) setResult({ url, table });
            })
            .catch(() => {
                if (!controller.signal.aborted) setResult({ url, error: true });
            });
        return () => controller.abort();
    }, [url, viewMode, scope, treeVersion]);

    const loadItems = useCallback(
        async (cursor: number | null = null, append = false) => {
            if (scope === 'storage') return;
            gridRequest.current?.abort();
            const controller = new AbortController();
            gridRequest.current = controller;
            setLoadingItems(true);
            setGridError(false);
            const params = new URLSearchParams(scopeParams);
            params.set('per_page', '24');
            if (cursor !== null) params.set('cursor', String(cursor));

            try {
                const res = await fetch(`/media/items?${params.toString()}`, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                if (!res.ok) throw new Error('Grid request failed');
                const d = (await res.json()) as {
                    items: GridItem[];
                    next_cursor: number | null;
                    total: number;
                };
                if (controller.signal.aborted) return;
                setItems((prev) => (append ? [...prev, ...d.items] : d.items));
                setNextCursor(d.next_cursor);
                // Cursor pages return the remaining count; preserve the total of the first page.
                if (!append) setTotalCount(d.total);
            } catch {
                if (!controller.signal.aborted) setGridError(true);
            } finally {
                if (!controller.signal.aborted) setLoadingItems(false);
            }
        },
        [scope, scopeParams],
    );

    useEffect(() => {
        if (viewMode === 'grid') {
            setSelectedIds([]);
            void loadItems(null, false);
        }
        return () => gridRequest.current?.abort();
    }, [loadItems, viewMode, treeVersion]);

    // Infinite scroll sentinel for grid cursor pagination.
    useEffect(() => {
        if (
            viewMode !== 'grid' ||
            scope === 'storage' ||
            nextCursor === null ||
            loadingItems ||
            gridError
        )
            return;
        const el = sentinelRef.current;
        if (!el || typeof IntersectionObserver === 'undefined') return;
        const observer = new IntersectionObserver(
            (entries) => {
                if (entries.some((e) => e.isIntersecting)) {
                    void loadItems(nextCursor, true);
                }
            },
            { rootMargin: '200px' },
        );
        observer.observe(el);
        return () => observer.disconnect();
    }, [viewMode, scope, nextCursor, loadingItems, gridError, loadItems]);

    const refreshAll = () => {
        setTreeVersion((v) => v + 1);
        setInspectRefresh((v) => v + 1);
    };

    const handleInspectorAction = (
        action: 'share' | 'publish' | 'withdraw' | 'trash' | 'restore',
        itemId: number,
    ) => {
        const opts = {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                refreshAll();
                if (action === 'trash') setInspectedId(null);
            },
        };
        if (action === 'share')
            router.post(`/media/items/${itemId}/share`, {}, opts);
        else if (action === 'publish')
            router.post(`/media/items/${itemId}/publish`, {}, opts);
        else if (action === 'withdraw')
            router.post(
                `/media/items/${itemId}/publish`,
                { withdraw: true },
                opts,
            );
        else if (action === 'trash')
            router.delete(`/media/items/${itemId}`, opts);
        else if (action === 'restore')
            router.post(
                '/media/trash/restore',
                { type: 'item', id: itemId },
                opts,
            );
    };

    const toggleSelect = (id: number) => {
        setSelectedIds((prev) =>
            prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id],
        );
    };

    const activeSpace = spaces.find((s) => s.id === libraryId) ?? null;

    const listRows: TableRow[] = (mediaTable?.rows ?? []).map((r) => ({
        id: String(r.id),
        rawId: r.id,
        title: r.title,
        kind: r.kind,
        status: r.status,
        library: r.library,
        library_id: r.library_id,
        folder: r.folder,
        folder_id: r.folder_id,
        shared: r.shared,
        shared_label: r.shared_label,
        bytes: r.bytes,
        usage_count: r.usage_count,
        updated_at: r.updated_at,
    }));

    const listColumns: DataColumn<TableRow>[] = [
        {
            key: 'title',
            label: t('Document'),
            align: 'left',
            value: (r) => r.title,
            render: (r) => (
                <button
                    type="button"
                    className="dt-link"
                    style={{ textAlign: 'left' }}
                    onClick={() => setInspectedId(r.rawId)}
                >
                    <strong>{r.title}</strong>
                    <small style={{ display: 'block', color: 'var(--quiet)' }}>
                        {r.library} / {r.folder}
                    </small>
                </button>
            ),
        },
        {
            key: 'kind',
            label: t('Type'),
            filter: true,
            render: (r) => <Label>{statusLabel(r.kind)}</Label>,
            value: (r) => r.kind,
        },
        {
            key: 'status',
            label: t('Status'),
            filter: true,
            value: (r) => r.status,
            render: (r) => <Label>{statusLabel(r.status)}</Label>,
        },
        {
            key: 'shared',
            label: t('Sharing'),
            filter: true,
            sortable: false,
            value: (r) => r.shared_label,
        },
        {
            key: 'usage_count',
            label: t('Used'),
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
            label: t('Size'),
            align: 'right',
            value: (r) => r.bytes,
            render: (r) => formatBytes(formatter, r.bytes),
        },
        {
            key: 'updated_at',
            label: t('Updated'),
            value: (r) => r.updated_at ?? '',
            render: (r) => shortDate(formatter, r.updated_at),
        },
    ];

    const queryList = (q: DataQuery) => {
        setSearch(q.search);
        setListState({ key: listKey, query: q });
    };

    const goBack = () => {
        if (breadcrumbs.length > 1) {
            setFolderId(breadcrumbs[breadcrumbs.length - 2].id);
        } else if (folderId !== null) {
            setFolderId(null);
        } else if (libraryId !== null) {
            setLibraryId(null);
        } else {
            setScope('browse');
        }
    };

    const activeFilterCount = [
        kindFilter,
        statusFilter,
        tagFilter,
        usageFilter,
        datePreset || dateFrom || dateTo,
    ].filter(Boolean).length;

    const applyDatePreset = (preset: string) => {
        setDatePreset(preset);
        if (!preset) {
            setDateFrom('');
            setDateTo('');
            return;
        }
        if (preset === 'custom') return;
        const days = Number(preset);
        if (!Number.isFinite(days) || days <= 0) return;
        const end = new Date();
        const start = new Date();
        start.setDate(end.getDate() - days);
        setDateFrom(start.toISOString().slice(0, 10));
        setDateTo(end.toISOString().slice(0, 10));
    };

    const clearFilters = () => {
        setKindFilter('');
        setStatusFilter('');
        setTagFilter('');
        setUsageFilter('');
        setDatePreset('');
        setDateFrom('');
        setDateTo('');
    };

    const visibleCount =
        viewMode === 'list' ? (mediaTable?.serverState.total ?? 0) : totalCount;
    const itemCountLabel = tc(':count item|:count items', visibleCount);

    const railElement = (
        <SpacesTree
            spaces={spaces}
            collections={collections}
            sharedCount={sharedCount}
            trashCount={trashCount}
            scope={scope}
            activeLibraryId={libraryId}
            activeFolderId={folderId}
            activeCollectionId={collectionId}
            openDrawer={drawerOpen}
            onCloseDrawer={() => setDrawerOpen(false)}
            onSelectScope={(next, colId = null) => {
                setScope(next);
                setLibraryId(null);
                setFolderId(null);
                setCollectionId(colId);
                setInspectedId(null);
            }}
            onSelectSpace={(libId) => {
                setScope('browse');
                setLibraryId(libId);
                setFolderId(null);
            }}
            onSelectFolder={(libId, fldId) => {
                setScope('browse');
                setLibraryId(libId);
                setFolderId(fldId);
            }}
            onDropItems={(targetFolderId) => {
                if (selectedIds.length === 0) return;
                router.post(
                    '/media/items/bulk-move',
                    { ids: selectedIds, folder_id: targetFolderId },
                    {
                        preserveScroll: true,
                        preserveState: true,
                        onSuccess: () => {
                            setSelectedIds([]);
                            refreshAll();
                        },
                    },
                );
            }}
            onDropFolder={(libId, fldId, targetParentId) => {
                router.post(
                    `/media/${libId}/folders/${fldId}/move`,
                    { parent_id: targetParentId },
                    {
                        preserveScroll: true,
                        preserveState: true,
                        onSuccess: refreshAll,
                    },
                );
            }}
            onSpace={setSpaceDialog}
            onUpload={upload}
            onCreateFolder={(id, parentId) =>
                setFolderDialog({ mode: 'create', libraryId: id, parentId })
            }
            onChangeFolder={(folder, mode) => setFolderDialog({ mode, folder })}
            treeVersion={treeVersion}
        />
    );

    const emptyAction = scope === 'browse' && writable.length > 0 && (
        <p>
            <button type="button" className="ml-btn" onClick={newFolder}>
                <actionIcons.add size={15} />
                {t('New folder')}
            </button>
        </p>
    );
    const viewControl = (
        <div className="kit-seg" role="group" aria-label={t('View mode')}>
            <button
                type="button"
                aria-pressed={viewMode === 'grid'}
                onClick={() => setViewMode('grid')}
                aria-label={t('Grid view')}
            >
                <LayoutGrid size={14} />
            </button>
            <button
                type="button"
                aria-pressed={viewMode === 'list'}
                onClick={() => setViewMode('list')}
                aria-label={t('List view')}
            >
                <List size={14} />
            </button>
        </div>
    );
    const mainArea = (
        <div
            className={
                'ml-main-panes' +
                (inspectedId !== null && scope !== 'storage'
                    ? ' has-inspector'
                    : '')
            }
        >
            <section
                className={'ml-center' + (over ? ' ml-drop-active' : '')}
                aria-label={t('Media browser')}
                onDragOver={(e) => {
                    if (e.dataTransfer.types.includes('Files')) {
                        e.preventDefault();
                        setOver(true);
                    }
                }}
                onDragLeave={(e) => {
                    if (!e.currentTarget.contains(e.relatedTarget as Node))
                        setOver(false);
                }}
                onDrop={(e) => {
                    e.preventDefault();
                    setOver(false);
                    if (e.dataTransfer.files.length)
                        upload(
                            Array.from(e.dataTransfer.files),
                            current?.id ?? null,
                            current ? folderId : null,
                        );
                }}
            >
                <div className="ml-plate ml-topbar">
                    <div className="ml-topbar-row">
                        <button
                            type="button"
                            className="ml-btn ml-btn-icon ml-mobile-only"
                            onClick={() => setDrawerOpen(true)}
                            aria-label={t('Open spaces and folders')}
                        >
                            <FolderOpen size={15} />
                        </button>
                        <button
                            type="button"
                            className="ml-btn ml-btn-icon"
                            disabled={
                                scope === 'browse' &&
                                libraryId === null &&
                                folderId === null
                            }
                            onClick={goBack}
                            aria-label={t('Back')}
                        >
                            <ArrowLeft size={15} />
                        </button>
                        <nav
                            className="ml-breadcrumbs"
                            aria-label={t('Breadcrumbs')}
                        >
                            <button
                                type="button"
                                onClick={() => {
                                    setScope('browse');
                                    setLibraryId(null);
                                    setFolderId(null);
                                }}
                            >
                                {t('Media')}
                            </button>
                            {scope === 'recent' && (
                                <span className="ml-crumb-seg">
                                    <ChevronRight size={14} />
                                    <strong>{t('Recent')}</strong>
                                </span>
                            )}
                            {scope === 'shared' && (
                                <span className="ml-crumb-seg">
                                    <ChevronRight size={14} />
                                    <strong>{t('Shared media')}</strong>
                                </span>
                            )}
                            {scope === 'trash' && (
                                <span className="ml-crumb-seg">
                                    <ChevronRight size={14} />
                                    <strong>{t('Trash')}</strong>
                                </span>
                            )}
                            {scope === 'storage' && (
                                <span className="ml-crumb-seg">
                                    <ChevronRight size={14} />
                                    <strong>{t('Storage')}</strong>
                                </span>
                            )}
                            {scope === 'collection' && (
                                <span className="ml-crumb-seg">
                                    <ChevronRight size={14} />
                                    <strong>
                                        {collections.find(
                                            (c) => c.id === collectionId,
                                        )?.title ?? t('Collection')}
                                    </strong>
                                </span>
                            )}
                            {scope === 'browse' && activeSpace && (
                                <span className="ml-crumb-seg">
                                    <ChevronRight size={14} />
                                    {breadcrumbs.length === 0 ? (
                                        <strong>{activeSpace.title}</strong>
                                    ) : (
                                        <button
                                            type="button"
                                            onClick={() => setFolderId(null)}
                                        >
                                            {activeSpace.title}
                                        </button>
                                    )}
                                </span>
                            )}
                            {scope === 'browse' &&
                                breadcrumbs.map((b, i) => (
                                    <span key={b.id} className="ml-crumb-seg">
                                        <ChevronRight size={14} />
                                        {i === breadcrumbs.length - 1 ? (
                                            <strong>{b.name}</strong>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setFolderId(b.id)
                                                }
                                            >
                                                {b.name}
                                            </button>
                                        )}
                                    </span>
                                ))}
                        </nav>

                        <div className="ml-upload-split">
                            <button
                                type="button"
                                className="ml-btn ml-btn-sm"
                                disabled={!writable.length}
                                onClick={newFolder}
                            >
                                <FolderPlus size={15} aria-hidden="true" />
                                {t('New folder')}
                            </button>
                            <button
                                type="button"
                                className="ml-btn ml-btn-sm ml-btn-main"
                                disabled={!writable.length}
                                onClick={() =>
                                    upload(
                                        [],
                                        current?.id ?? null,
                                        current ? folderId : null,
                                    )
                                }
                            >
                                <Upload size={15} />
                                {t('Upload')}
                            </button>
                            {scope !== 'storage' && viewMode === 'list' && (
                                <>
                                    {activeFilterCount > 0 && (
                                        <button
                                            type="button"
                                            className="ml-btn ml-btn-sm"
                                            onClick={clearFilters}
                                        >
                                            <X size={13} aria-hidden="true" />{' '}
                                            {t('Clear filters')}
                                        </button>
                                    )}
                                    {viewControl}
                                </>
                            )}
                        </div>
                    </div>

                    {scope !== 'storage' && viewMode === 'grid' && (
                        <div className="ml-browser-tools">
                            {
                                <div className="ml-search-box">
                                    <Search size={15} />
                                    <input
                                        type="search"
                                        ref={searchField}
                                        className="ml-input"
                                        value={search}
                                        onChange={(e) =>
                                            setSearch(e.target.value)
                                        }
                                        placeholder={t('Search media…')}
                                        aria-label={t(
                                            'Search media across spaces',
                                        )}
                                    />
                                    {search && (
                                        <button
                                            type="button"
                                            className="ml-search-clear"
                                            aria-label={t('Clear search')}
                                            onClick={() => {
                                                setSearch('');
                                                searchField.current?.focus();
                                            }}
                                        >
                                            <X size={13} aria-hidden="true" />
                                        </button>
                                    )}
                                </div>
                            }

                            {
                                <div className="ml-basic-filters">
                                    <select
                                        className="kit-select"
                                        aria-label={t('Filter by type')}
                                        value={kindFilter}
                                        onChange={(e) =>
                                            setKindFilter(e.target.value)
                                        }
                                    >
                                        <option value="">
                                            {t('All types')}
                                        </option>
                                        <option value="image">
                                            {t('Images')}
                                        </option>
                                        <option value="document">
                                            {t('Documents')}
                                        </option>
                                        <option value="video">
                                            {t('Video')}
                                        </option>
                                    </select>
                                    <select
                                        className="kit-select"
                                        aria-label={t('Filter by status')}
                                        value={statusFilter}
                                        onChange={(e) =>
                                            setStatusFilter(e.target.value)
                                        }
                                    >
                                        <option value="">
                                            {t('All statuses')}
                                        </option>
                                        <option value="ready">
                                            {t('Ready')}
                                        </option>
                                        <option value="processing">
                                            {t('Processing')}
                                        </option>
                                        <option value="draft">
                                            {t('Draft')}
                                        </option>
                                    </select>
                                    <select
                                        className="kit-select"
                                        aria-label={t('Filter by tag')}
                                        value={tagFilter}
                                        onChange={(e) =>
                                            setTagFilter(e.target.value)
                                        }
                                    >
                                        <option value="">
                                            {t('All tags')}
                                        </option>
                                        {tags.map((t) => (
                                            <option key={t} value={t}>
                                                #{t}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            }
                            {
                                <button
                                    type="button"
                                    className="ml-btn ml-btn-sm"
                                    aria-expanded={filtersOpen}
                                    aria-pressed={filtersOpen}
                                    onClick={() => setFiltersOpen((v) => !v)}
                                >
                                    <SlidersHorizontal size={14} />
                                    <span>{t('More filters')}</span>
                                    {activeFilterCount > 0 && (
                                        <span className="ml-badge is-accent">
                                            {activeFilterCount}
                                        </span>
                                    )}
                                </button>
                            }

                            {viewControl}
                        </div>
                    )}
                    {scope !== 'storage' && viewMode === 'grid' && (
                        <div className="ml-result-count" aria-live="polite">
                            {itemCountLabel}
                            {activeFilterCount > 0 && (
                                <button
                                    type="button"
                                    className="ml-btn ml-btn-sm"
                                    onClick={clearFilters}
                                >
                                    <X size={13} aria-hidden="true" />{' '}
                                    {t('Clear filters')}
                                </button>
                            )}
                        </div>
                    )}

                    {scope !== 'storage' &&
                        viewMode === 'grid' &&
                        filtersOpen && (
                            <div className="ml-filters">
                                <select
                                    className="kit-select"
                                    aria-label={t('Filter by usage')}
                                    value={usageFilter}
                                    onChange={(e) =>
                                        setUsageFilter(e.target.value)
                                    }
                                >
                                    <option value="">{t('Any usage')}</option>
                                    <option value="used">{t('Used')}</option>
                                    <option value="unused">
                                        {t('Unused')}
                                    </option>
                                </select>
                                <select
                                    className="kit-select"
                                    aria-label={t('Date range')}
                                    value={datePreset}
                                    onChange={(e) =>
                                        applyDatePreset(e.target.value)
                                    }
                                >
                                    <option value="">{t('Any time')}</option>
                                    <option value="7">
                                        {t('Last 7 days')}
                                    </option>
                                    <option value="30">
                                        {t('Last 30 days')}
                                    </option>
                                    <option value="90">
                                        {t('Last 90 days')}
                                    </option>
                                    <option value="custom">
                                        {t('Custom range')}
                                    </option>
                                </select>
                                {datePreset === 'custom' && (
                                    <div className="ml-date-range">
                                        <input
                                            type="date"
                                            className="ml-input"
                                            aria-label={t('Updated from')}
                                            value={dateFrom}
                                            onChange={(e) =>
                                                setDateFrom(e.target.value)
                                            }
                                        />
                                        <span>{t('to')}</span>
                                        <input
                                            type="date"
                                            className="ml-input"
                                            aria-label={t('Updated to')}
                                            value={dateTo}
                                            onChange={(e) =>
                                                setDateTo(e.target.value)
                                            }
                                        />
                                    </div>
                                )}
                            </div>
                        )}

                    {selectedIds.length > 0 &&
                        viewMode === 'grid' &&
                        scope !== 'storage' && (
                            <div className="ml-bulk-bar">
                                <strong>{selectedIds.length} selected</strong>
                                {moveTargets.length > 0 && (
                                    <>
                                        <select
                                            className="ml-select"
                                            value={bulkMoveTarget}
                                            onChange={(e) =>
                                                setBulkMoveTarget(
                                                    e.target.value,
                                                )
                                            }
                                            aria-label={t('Move destination')}
                                        >
                                            <option value="">
                                                {t('Move to folder…')}
                                            </option>
                                            {moveTargets.map((f) => (
                                                <option key={f.id} value={f.id}>
                                                    {f.name}
                                                </option>
                                            ))}
                                        </select>
                                        <button
                                            type="button"
                                            className="ml-btn"
                                            disabled={!bulkMoveTarget}
                                            onClick={() =>
                                                router.post(
                                                    '/media/items/bulk-move',
                                                    {
                                                        ids: selectedIds,
                                                        folder_id:
                                                            Number(
                                                                bulkMoveTarget,
                                                            ),
                                                    },
                                                    {
                                                        preserveScroll: true,
                                                        preserveState: true,
                                                        onSuccess: () => {
                                                            setSelectedIds([]);
                                                            setBulkMoveTarget(
                                                                '',
                                                            );
                                                            refreshAll();
                                                        },
                                                    },
                                                )
                                            }
                                        >
                                            {t('Move')}
                                        </button>
                                    </>
                                )}
                                <input
                                    className="ml-input"
                                    style={{ width: '8rem' }}
                                    placeholder="#tag"
                                    value={bulkTagInput}
                                    onChange={(e) =>
                                        setBulkTagInput(e.target.value)
                                    }
                                />
                                <button
                                    type="button"
                                    className="ml-btn"
                                    disabled={!bulkTagInput.trim()}
                                    onClick={() =>
                                        router.post(
                                            '/media/items/bulk-tag',
                                            {
                                                ids: selectedIds,
                                                tag: bulkTagInput.trim(),
                                            },
                                            {
                                                preserveScroll: true,
                                                preserveState: true,
                                                onSuccess: () => {
                                                    setBulkTagInput('');
                                                    refreshAll();
                                                },
                                            },
                                        )
                                    }
                                >
                                    <Tag size={13} /> Tag
                                </button>
                                <button
                                    type="button"
                                    className="ml-btn"
                                    onClick={() =>
                                        router.post(
                                            '/media/items/bulk-share',
                                            {
                                                ids: selectedIds,
                                                shared: true,
                                            },
                                            {
                                                preserveScroll: true,
                                                preserveState: true,
                                                onSuccess: refreshAll,
                                            },
                                        )
                                    }
                                >
                                    {t('Share')}
                                </button>
                                <button
                                    type="button"
                                    className="ml-btn ml-btn-danger"
                                    onClick={() =>
                                        router.post(
                                            '/media/items/bulk-trash',
                                            { ids: selectedIds },
                                            {
                                                preserveScroll: true,
                                                preserveState: true,
                                                onSuccess: () => {
                                                    setSelectedIds([]);
                                                    refreshAll();
                                                },
                                            },
                                        )
                                    }
                                >
                                    <Trash2 size={13} /> Trash
                                </button>
                                <button
                                    type="button"
                                    className="ml-btn"
                                    onClick={() => setSelectedIds([])}
                                >
                                    <X size={13} /> Clear
                                </button>
                            </div>
                        )}
                </div>

                {scope === 'storage' ? (
                    <StorageOverview />
                ) : viewMode === 'list' &&
                  result?.url === url &&
                  result.error ? (
                    <button className="ml-btn" onClick={refreshAll}>
                        {t('Could not load files. Retry')}
                    </button>
                ) : viewMode === 'list' ? (
                    <>
                        <DataTable<TableRow>
                            key={listKey}
                            id="media-library-server"
                            title={activeSpace?.title ?? t('All media')}
                            rows={listRows}
                            columns={listColumns}
                            serverState={{
                                ...mediaTable?.serverState,
                                total: mediaTable?.serverState.total ?? 0,
                                perPage: mediaTable?.serverState.perPage ?? 20,
                                page: mediaTable?.serverState.page ?? 1,
                                search,
                                loading: !mediaTable,
                            }}
                            onQueryChange={queryList}
                            empty={t('No media items match these filters.')}
                            actions={(r) => [
                                {
                                    label: t('Inspect & preview'),
                                    icon: actionIcons.preview,
                                    run: () => setInspectedId(r.rawId),
                                },
                                {
                                    label: t('Open folder'),
                                    icon: actionIcons.open,
                                    run: () => {
                                        setScope('browse');
                                        setLibraryId(r.library_id);
                                        setFolderId(r.folder_id);
                                    },
                                },
                                {
                                    label: r.shared
                                        ? t('Make private')
                                        : t('Share'),
                                    icon: r.shared
                                        ? actionIcons.unpublish
                                        : actionIcons.publish,
                                    run: () =>
                                        handleInspectorAction('share', r.rawId),
                                },
                                {
                                    label: t('Move to trash'),
                                    icon: actionIcons.delete,
                                    danger: true,
                                    run: () =>
                                        handleInspectorAction('trash', r.rawId),
                                },
                            ]}
                            bulk={[
                                {
                                    label: t('Share selected'),
                                    icon: actionIcons.publish,
                                    run: (rows) =>
                                        router.post(
                                            '/media/items/bulk-share',
                                            {
                                                ids: rows.map((x) => x.rawId),
                                                shared: true,
                                            },
                                            {
                                                preserveScroll: true,
                                                preserveState: true,
                                                onSuccess: refreshAll,
                                            },
                                        ),
                                },
                                {
                                    label: t('Trash selected'),
                                    icon: actionIcons.delete,
                                    danger: true,
                                    run: (rows) =>
                                        router.post(
                                            '/media/items/bulk-trash',
                                            { ids: rows.map((x) => x.rawId) },
                                            {
                                                preserveScroll: true,
                                                preserveState: true,
                                                onSuccess: refreshAll,
                                            },
                                        ),
                                },
                            ]}
                        />
                        {mediaTable && listRows.length === 0 && emptyAction}
                    </>
                ) : (
                    <>
                        {gridError && (
                            <button
                                type="button"
                                className="ml-btn"
                                onClick={() => void loadItems()}
                            >
                                {t('Could not load files. Retry')}
                            </button>
                        )}
                        {items.length === 0 && !loadingItems && !gridError ? (
                            <div
                                className="ml-plate"
                                style={{
                                    padding: '2rem',
                                    textAlign: 'center',
                                    color: 'var(--quiet)',
                                }}
                            >
                                {scope === 'trash'
                                    ? t('Trash is empty.')
                                    : t(
                                          'No media items here yet. Upload a file or choose another space.',
                                      )}
                                {emptyAction}
                            </div>
                        ) : (
                            <div
                                className={
                                    'ml-grid' +
                                    (selectedIds.length > 0
                                        ? ' is-selecting'
                                        : '')
                                }
                            >
                                {items.map((item) => {
                                    const isSelected = selectedIds.includes(
                                        item.id,
                                    );
                                    return (
                                        <article
                                            key={item.id}
                                            className={
                                                'ml-card' +
                                                (isSelected ||
                                                inspectedId === item.id
                                                    ? ' is-selected'
                                                    : '')
                                            }
                                            draggable={!item.trashed}
                                            onDragStart={() => {
                                                if (
                                                    !selectedIds.includes(
                                                        item.id,
                                                    )
                                                ) {
                                                    setSelectedIds([item.id]);
                                                }
                                            }}
                                            onClick={() =>
                                                setInspectedId(item.id)
                                            }
                                        >
                                            <label
                                                className="ml-card-check"
                                                onClick={(e) =>
                                                    e.stopPropagation()
                                                }
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={isSelected}
                                                    aria-label={t(
                                                        'Select :name',
                                                        { name: item.title },
                                                    )}
                                                    onChange={() =>
                                                        toggleSelect(item.id)
                                                    }
                                                />
                                            </label>
                                            <LazyThumb item={item} />
                                            <div className="ml-card-body">
                                                <button
                                                    type="button"
                                                    className="ml-card-title"
                                                    title={item.title}
                                                    aria-label={t(
                                                        'Inspect :name',
                                                        { name: item.title },
                                                    )}
                                                    onClick={(e) => {
                                                        e.stopPropagation();
                                                        setInspectedId(item.id);
                                                    }}
                                                >
                                                    {item.title}
                                                </button>
                                                <div className="ml-card-meta">
                                                    <span>
                                                        {item.width_px &&
                                                        item.height_px
                                                            ? `${item.width_px} × ${item.height_px}`
                                                            : item.folder ||
                                                              item.library}
                                                    </span>
                                                    <span>
                                                        {formatBytes(
                                                            formatter,
                                                            item.bytes,
                                                        )}
                                                    </span>
                                                </div>
                                                <div className="ml-pills">
                                                    {item.published && (
                                                        <span className="ml-badge is-public">
                                                            {t('Published')}
                                                        </span>
                                                    )}
                                                    {item.shared && (
                                                        <span className="ml-badge is-public">
                                                            {t('Shared media')}
                                                        </span>
                                                    )}
                                                    {item.trashed && (
                                                        <button
                                                            type="button"
                                                            className="ml-btn ml-btn-sm"
                                                            onClick={(e) => {
                                                                e.stopPropagation();
                                                                handleInspectorAction(
                                                                    'restore',
                                                                    item.id,
                                                                );
                                                            }}
                                                        >
                                                            <RotateCcw
                                                                size={11}
                                                            />{' '}
                                                            {t('Restore')}
                                                        </button>
                                                    )}
                                                </div>
                                            </div>
                                        </article>
                                    );
                                })}
                            </div>
                        )}
                        <div ref={sentinelRef} className="ml-sentinel">
                            {loadingItems
                                ? t('Loading media…')
                                : nextCursor !== null
                                  ? t('Scroll for more…')
                                  : items.length > 0
                                    ? t(':loaded of :total loaded', {
                                          loaded: items.length,
                                          total: totalCount,
                                      })
                                    : ''}
                        </div>
                    </>
                )}
            </section>

            {inspectedId !== null && scope !== 'storage' && (
                <MediaInspector
                    itemId={inspectedId}
                    refreshKey={inspectRefresh}
                    onClose={() => setInspectedId(null)}
                    onAction={handleInspectorAction}
                />
            )}
        </div>
    );

    return (
        <div className="ml-shell">
            <SplitPane
                id="media-workspace-rail"
                className="ml-split"
                defaultSize={17}
                min={15}
                max={32}
                stackBelow={840}
                startLabel={t('Spaces')}
                endLabel={t('Media')}
                start={railElement}
                end={mainArea}
            />

            <ChunkedUploader
                open={uploaderOpen}
                onClose={() => {
                    setUploaderOpen(false);
                    setDrop(null);
                }}
                spaces={writable}
                files={drop?.files}
                defaultLibraryId={drop?.lib ?? null}
                defaultFolderId={drop?.folder ?? null}
                onUploaded={refreshAll}
            />
            {folderDialog && (
                <FolderDialog
                    state={folderDialog}
                    spaces={writable}
                    close={() => setFolderDialog(null)}
                    done={refreshAll}
                    select={(lib, parent) => {
                        setLibraryId(lib);
                        setFolderId(parent);
                        setScope('browse');
                    }}
                />
            )}
            {spaceDialog !== undefined && (
                <SpaceDialog
                    space={spaceDialog ?? undefined}
                    close={() => setSpaceDialog(undefined)}
                    done={() => {
                        setScope('browse');
                        setLibraryId(null);
                        setFolderId(null);
                        setInspectedId(null);
                        refreshAll();
                    }}
                />
            )}
        </div>
    );
}
