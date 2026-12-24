import { useFormat } from '@/lib/format';
import { Tag as Label } from '@/components/design-system/OperationsKit';
import { statusLabel } from './documents';
import {
    SpaceDialog,
    FolderDialog,
    MoreActions,
    type FolderChange,
} from './SpaceDialogs';
import { router } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronRight,
    FolderOpen,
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
            setLoadingItems(true);
            const params = new URLSearchParams(scopeParams);
            params.set('per_page', '24');
            if (cursor !== null) params.set('cursor', String(cursor));

            try {
                const res = await fetch(`/media/items?${params.toString()}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) return;
                const d = (await res.json()) as {
                    items: GridItem[];
                    next_cursor: number | null;
                    total: number;
                };
                setItems((prev) => (append ? [...prev, ...d.items] : d.items));
                setNextCursor(d.next_cursor);
                setTotalCount(d.total);
            } finally {
                setLoadingItems(false);
            }
        },
        [scope, scopeParams],
    );

    useEffect(() => {
        if (viewMode === 'grid') {
            setSelectedIds([]);
            void loadItems(null, false);
        }
    }, [loadItems, viewMode, treeVersion]);

    // Infinite scroll sentinel for grid cursor pagination.
    useEffect(() => {
        if (
            viewMode !== 'grid' ||
            scope === 'storage' ||
            nextCursor === null ||
            loadingItems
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
    }, [viewMode, scope, nextCursor, loadingItems, loadItems]);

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
            label: 'Document',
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
            label: 'Type',
            filter: true,
            render: (r) => <Label>{statusLabel(r.kind)}</Label>,
            value: (r) => r.kind,
        },
        {
            key: 'status',
            label: 'Status',
            filter: true,
            value: (r) => r.status,
            render: (r) => <Label>{statusLabel(r.status)}</Label>,
        },
        {
            key: 'shared',
            label: 'Sharing',
            filter: true,
            sortable: false,
            value: (r) => r.shared_label,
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
    const itemCountLabel = `${visibleCount} ${visibleCount === 1 ? 'item' : 'items'}`;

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
                New folder
            </button>
        </p>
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
                aria-label="Media browser"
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
                            aria-label="Open spaces and folders"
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
                            aria-label="Back"
                        >
                            <ArrowLeft size={15} />
                        </button>
                        <nav
                            className="ml-breadcrumbs"
                            aria-label="Breadcrumbs"
                        >
                            <button
                                type="button"
                                onClick={() => {
                                    setScope('browse');
                                    setLibraryId(null);
                                    setFolderId(null);
                                }}
                            >
                                Media
                            </button>
                            {scope === 'recent' && (
                                <span className="ml-crumb-seg">
                                    <ChevronRight size={14} />
                                    <strong>Recent</strong>
                                </span>
                            )}
                            {scope === 'shared' && (
                                <span className="ml-crumb-seg">
                                    <ChevronRight size={14} />
                                    <strong>Shared</strong>
                                </span>
                            )}
                            {scope === 'trash' && (
                                <span className="ml-crumb-seg">
                                    <ChevronRight size={14} />
                                    <strong>Trash</strong>
                                </span>
                            )}
                            {scope === 'storage' && (
                                <span className="ml-crumb-seg">
                                    <ChevronRight size={14} />
                                    <strong>Storage</strong>
                                </span>
                            )}
                            {scope === 'collection' && (
                                <span className="ml-crumb-seg">
                                    <ChevronRight size={14} />
                                    <strong>
                                        {collections.find(
                                            (c) => c.id === collectionId,
                                        )?.title ?? 'Collection'}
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
                            {scope !== 'storage' && (
                                <span className="ml-badge">
                                    {itemCountLabel}
                                </span>
                            )}
                        </nav>

                        {viewMode === 'grid' && (
                            <div className="ml-search-box">
                                <Search size={15} />
                                <input
                                    type="search"
                                    className="ml-input"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Search across spaces…"
                                    aria-label="Search media across spaces"
                                />
                            </div>
                        )}

                        {scope !== 'storage' && viewMode === 'grid' && (
                            <button
                                type="button"
                                className="ml-btn"
                                aria-expanded={filtersOpen}
                                aria-pressed={filtersOpen}
                                onClick={() => setFiltersOpen((v) => !v)}
                            >
                                <SlidersHorizontal size={14} />
                                <span>Filters</span>
                                {activeFilterCount > 0 && (
                                    <span className="ml-badge is-accent">
                                        {activeFilterCount}
                                    </span>
                                )}
                            </button>
                        )}

                        {scope !== 'storage' && (
                            <div
                                className="kit-seg"
                                role="group"
                                aria-label="View mode"
                            >
                                <button
                                    type="button"
                                    aria-pressed={viewMode === 'grid'}
                                    onClick={() => setViewMode('grid')}
                                    aria-label="Grid view"
                                >
                                    <LayoutGrid size={14} />
                                </button>
                                <button
                                    type="button"
                                    aria-pressed={viewMode === 'list'}
                                    onClick={() => setViewMode('list')}
                                    aria-label="List view"
                                >
                                    <List size={14} />
                                </button>
                            </div>
                        )}

                        <div className="ml-upload-split">
                            <button
                                type="button"
                                className="ml-btn ml-btn-main"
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
                                Upload
                            </button>
                            <MoreActions id="ml-upload-new" label="New" split>
                                <button
                                    type="button"
                                    disabled={!writable.length}
                                    onClick={newFolder}
                                >
                                    <actionIcons.add size={15} />
                                    New folder
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setSpaceDialog(null)}
                                >
                                    <actionIcons.add size={15} />
                                    New space
                                </button>
                            </MoreActions>
                        </div>
                    </div>

                    {scope !== 'storage' &&
                        viewMode === 'grid' &&
                        filtersOpen && (
                            <div className="ml-filters">
                                <select
                                    className="kit-select"
                                    aria-label="Filter by type"
                                    value={kindFilter}
                                    onChange={(e) =>
                                        setKindFilter(e.target.value)
                                    }
                                >
                                    <option value="">All types</option>
                                    <option value="image">Images</option>
                                    <option value="document">Documents</option>
                                    <option value="video">Video</option>
                                </select>
                                <select
                                    className="kit-select"
                                    aria-label="Filter by status"
                                    value={statusFilter}
                                    onChange={(e) =>
                                        setStatusFilter(e.target.value)
                                    }
                                >
                                    <option value="">All statuses</option>
                                    <option value="ready">Ready</option>
                                    <option value="processing">
                                        Processing
                                    </option>
                                    <option value="draft">Draft</option>
                                </select>
                                <select
                                    className="kit-select"
                                    aria-label="Filter by tag"
                                    value={tagFilter}
                                    onChange={(e) =>
                                        setTagFilter(e.target.value)
                                    }
                                >
                                    <option value="">All tags</option>
                                    {tags.map((t) => (
                                        <option key={t} value={t}>
                                            #{t}
                                        </option>
                                    ))}
                                </select>
                                <select
                                    className="kit-select"
                                    aria-label="Filter by usage"
                                    value={usageFilter}
                                    onChange={(e) =>
                                        setUsageFilter(e.target.value)
                                    }
                                >
                                    <option value="">Any usage</option>
                                    <option value="used">Used</option>
                                    <option value="unused">Unused</option>
                                </select>
                                <select
                                    className="kit-select"
                                    aria-label="Date range"
                                    value={datePreset}
                                    onChange={(e) =>
                                        applyDatePreset(e.target.value)
                                    }
                                >
                                    <option value="">Any time</option>
                                    <option value="7">Last 7 days</option>
                                    <option value="30">Last 30 days</option>
                                    <option value="90">Last 90 days</option>
                                    <option value="custom">Custom range</option>
                                </select>
                                {datePreset === 'custom' && (
                                    <div className="ml-date-range">
                                        <input
                                            type="date"
                                            className="ml-input"
                                            aria-label="Updated from"
                                            value={dateFrom}
                                            onChange={(e) =>
                                                setDateFrom(e.target.value)
                                            }
                                        />
                                        <span>to</span>
                                        <input
                                            type="date"
                                            className="ml-input"
                                            aria-label="Updated to"
                                            value={dateTo}
                                            onChange={(e) =>
                                                setDateTo(e.target.value)
                                            }
                                        />
                                    </div>
                                )}
                                {activeFilterCount > 0 && (
                                    <button
                                        type="button"
                                        className="ml-btn ml-btn-sm"
                                        onClick={clearFilters}
                                    >
                                        <X size={13} /> Clear filters
                                    </button>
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
                                            aria-label="Move destination"
                                        >
                                            <option value="">
                                                Move to folder…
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
                                            Move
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
                                    Share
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
                        Could not load files. Retry
                    </button>
                ) : viewMode === 'list' ? (
                    <>
                        <DataTable<TableRow>
                            key={listKey}
                            id="media-library-server"
                            title={activeSpace?.title ?? 'All media'}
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
                            empty="No media items match these filters."
                            actions={(r) => [
                                {
                                    label: 'Inspect & preview',
                                    icon: actionIcons.preview,
                                    run: () => setInspectedId(r.rawId),
                                },
                                {
                                    label: 'Open folder',
                                    icon: actionIcons.open,
                                    run: () => {
                                        setScope('browse');
                                        setLibraryId(r.library_id);
                                        setFolderId(r.folder_id);
                                    },
                                },
                                {
                                    label: r.shared ? 'Make private' : 'Share',
                                    icon: r.shared
                                        ? actionIcons.unpublish
                                        : actionIcons.publish,
                                    run: () =>
                                        handleInspectorAction('share', r.rawId),
                                },
                                {
                                    label: 'Move to trash',
                                    icon: actionIcons.delete,
                                    danger: true,
                                    run: () =>
                                        handleInspectorAction('trash', r.rawId),
                                },
                            ]}
                            bulk={[
                                {
                                    label: 'Share selected',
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
                                    label: 'Trash selected',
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
                        {items.length === 0 && !loadingItems ? (
                            <div
                                className="ml-plate"
                                style={{
                                    padding: '2rem',
                                    textAlign: 'center',
                                    color: 'var(--quiet)',
                                }}
                            >
                                {scope === 'trash'
                                    ? 'Trash is empty.'
                                    : 'No media items here yet. Upload a file or choose another space.'}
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
                                                    aria-label={`Select ${item.title}`}
                                                    onChange={() =>
                                                        toggleSelect(item.id)
                                                    }
                                                />
                                            </label>
                                            <LazyThumb item={item} />
                                            <div className="ml-card-body">
                                                <h3
                                                    className="ml-card-title"
                                                    title={item.title}
                                                >
                                                    {item.title}
                                                </h3>
                                                <div className="ml-card-meta">
                                                    <span>
                                                        {item.folder ||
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
                                                            Published
                                                        </span>
                                                    )}
                                                    {item.shared && (
                                                        <span className="ml-badge is-public">
                                                            Shared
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
                                                            Restore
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
                                ? 'Loading media…'
                                : nextCursor !== null
                                  ? 'Scroll for more…'
                                  : items.length > 0
                                    ? `${items.length} of ${totalCount} loaded`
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
                defaultSize={21}
                min={16}
                max={32}
                stackBelow={960}
                startLabel="Spaces"
                endLabel="Media"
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
