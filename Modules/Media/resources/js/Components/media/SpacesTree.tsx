import { useT } from '@/lib/i18n';
import { actionIcons } from '@/components/design-system/actionIcons';
import { MoreActions } from './SpaceDialogs';
import {
    Bookmark,
    Clock,
    Folder,
    FolderOpen,
    Globe,
    HardDrive,
    Layers,
    Lock,
    Share2,
    Trash2,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useState, type DragEvent } from 'react';
import { Tree, TreeRow } from '@/components/design-system/CollapsibleTree';
import {
    type CollectionNode,
    type FolderNode,
    type ScopeMode,
    type SpaceNode,
} from './types';

type Props = {
    spaces: SpaceNode[];
    collections: CollectionNode[];
    sharedCount: number;
    trashCount: number;
    scope: ScopeMode;
    activeLibraryId: number | null;
    activeFolderId: number | null;
    activeCollectionId: number | null;
    openDrawer: boolean;
    onCloseDrawer: () => void;
    onSelectScope: (scope: ScopeMode, collectionId?: number | null) => void;
    onSelectSpace: (libraryId: number | null) => void;
    onSelectFolder: (libraryId: number, folderId: number) => void;
    onDropItems: (folderId: number) => void;
    onDropFolder: (
        libraryId: number,
        folderId: number,
        targetParentId: number | null,
    ) => void;
    onCreateFolder: (libraryId: number, parentId: number | null) => void;
    onSpace: (space: SpaceNode | null) => void;
    onUpload: (files: File[], lib: number, folder: number | null) => void;
    onChangeFolder: (
        folder: FolderNode,
        mode: 'rename' | 'move' | 'delete',
    ) => void;
    treeVersion: number;
};

type ChildrenState = {
    folders: FolderNode[];
    page: number;
    hasMore: boolean;
    loading: boolean;
};

/**
 * Single sidebar pane: flat quick links hierarchy (All, Recent, Shared, Trash,
 * Storage) followed by the Spaces & lazy-expanding folder tree built on the
 * shared CollapsibleTree component. No nested card chrome, no horizontal scroll.
 */
export function SpacesTree({
    spaces,
    collections,
    sharedCount,
    trashCount,
    scope,
    activeLibraryId,
    activeFolderId,
    activeCollectionId,
    openDrawer,
    onCloseDrawer,
    onSelectScope,
    onSelectSpace,
    onSelectFolder,
    onDropItems,
    onDropFolder,
    onCreateFolder,
    onChangeFolder,
    onSpace,
    onUpload,
    treeVersion,
}: Props) {
    const { t } = useT();
    const [expanded, setExpanded] = useState<Record<string, boolean>>(() => {
        const init: Record<string, boolean> = {};
        if (activeLibraryId) init[`lib:${activeLibraryId}`] = true;
        return init;
    });
    const [nodes, setNodes] = useState<Record<string, ChildrenState>>({});
    const [overId, setOverId] = useState<string | null>(null);
    const [draggedFolder, setDraggedFolder] = useState<FolderNode | null>(null);

    const loadChildren = useCallback(
        async (libraryId: number, parentId: number | null, page = 1) => {
            const key = `${libraryId}:${parentId ?? 'root'}`;
            setNodes((prev) => ({
                ...prev,
                [key]: {
                    folders: page === 1 ? [] : (prev[key]?.folders ?? []),
                    page,
                    hasMore: prev[key]?.hasMore ?? false,
                    loading: true,
                },
            }));
            const params = new URLSearchParams({
                library_id: String(libraryId),
                page: String(page),
                per_page: '40',
            });
            if (parentId !== null) params.set('parent_id', String(parentId));
            try {
                const res = await fetch(`/media/tree?${params.toString()}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) return;
                const data = (await res.json()) as {
                    folders: FolderNode[];
                    has_more: boolean;
                    page: number;
                };
                setNodes((prev) => ({
                    ...prev,
                    [key]: {
                        folders:
                            page === 1
                                ? data.folders
                                : [
                                      ...(prev[key]?.folders ?? []),
                                      ...data.folders,
                                  ],
                        page: data.page,
                        hasMore: data.has_more,
                        loading: false,
                    },
                }));
            } catch {
                setNodes((prev) => ({
                    ...prev,
                    [key]: {
                        folders: prev[key]?.folders ?? [],
                        page,
                        hasMore: false,
                        loading: false,
                    },
                }));
            }
        },
        [],
    );

    useEffect(() => {
        for (const [k, open] of Object.entries(expanded)) {
            if (!open) continue;
            if (k.startsWith('lib:')) {
                void loadChildren(Number(k.slice(4)), null, 1);
            } else if (k.startsWith('fld:')) {
                const [, lib, fld] = k.split(':');
                void loadChildren(Number(lib), Number(fld), 1);
            }
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [treeVersion]);

    const toggleSpace = (space: SpaceNode, next: boolean) => {
        const key = `lib:${space.id}`;
        setExpanded((p) => ({ ...p, [key]: next }));
        if (next && !nodes[`${space.id}:root`]) {
            void loadChildren(space.id, null, 1);
        }
    };

    const toggleFolder = (folder: FolderNode, next: boolean) => {
        const key = `fld:${folder.library_id}:${folder.id}`;
        setExpanded((p) => ({ ...p, [key]: next }));
        if (next && !nodes[`${folder.library_id}:${folder.id}`]) {
            void loadChildren(folder.library_id, folder.id, 1);
        }
    };

    const makeDrop = (id: string, onDrop: (e: DragEvent) => void) => ({
        draggable: false,
        over: overId === id ? ('into' as const) : null,
        onDragStart: () => {},
        onDragOver: (e: DragEvent) => {
            e.preventDefault();
            if (overId !== id) setOverId(id);
        },
        onDragLeave: () => setOverId((cur) => (cur === id ? null : cur)),
        onDrop: (e: DragEvent) => {
            e.preventDefault();
            setOverId(null);
            onDrop(e);
        },
        onDragEnd: () => setOverId(null),
    });

    function tools(space: SpaceNode, folder?: FolderNode) {
        const label = folder?.name ?? space.title;
        const create = () => onCreateFolder(space.id, folder?.id ?? null);
        return (
            <span className="ml-row-tools">
                {space.writable && (
                    <button
                        type="button"
                        className="ml-row-plus"
                        aria-label={'New folder in ' + label}
                        onKeyDown={(e) => e.stopPropagation()}
                        onClick={(e) => {
                            e.stopPropagation();
                            create();
                        }}
                    >
                        <actionIcons.add size={14} />
                    </button>
                )}
                {(!folder || space.writable) && (
                    <MoreActions
                        label={'More actions for ' + label}
                        id={
                            'ml-more-' + space.id + '-' + (folder?.id ?? 'root')
                        }
                    >
                        {space.writable && (
                            <button type="button" onClick={create}>
                                <actionIcons.add size={15} />
                                {folder ? 'New subfolder' : 'New folder'}
                            </button>
                        )}
                        {folder ? (
                            <>
                                <button
                                    type="button"
                                    onClick={() =>
                                        onChangeFolder(folder, 'rename')
                                    }
                                >
                                    <actionIcons.edit size={15} />
                                    Rename
                                </button>
                                <button
                                    type="button"
                                    onClick={() =>
                                        onChangeFolder(folder, 'move')
                                    }
                                >
                                    <actionIcons.move size={15} />
                                    Move
                                </button>
                                <button
                                    type="button"
                                    title="Only empty folders can be deleted"
                                    disabled={
                                        folder.has_children ||
                                        folder.item_count > 0
                                    }
                                    onClick={() =>
                                        onChangeFolder(folder, 'delete')
                                    }
                                >
                                    <actionIcons.delete size={15} />
                                    Delete
                                </button>
                            </>
                        ) : (
                            <button
                                type="button"
                                onClick={() => onSpace(space)}
                            >
                                <actionIcons.details size={15} />
                                Space settings
                            </button>
                        )}
                    </MoreActions>
                )}
            </span>
        );
    }
    const renderFolderRows = (
        libraryId: number,
        parentId: number | null,
        depth: number,
        parentRowId: string,
    ) => {
        const key = `${libraryId}:${parentId ?? 'root'}`;
        const state = nodes[key];
        if (!state) return null;
        return (
            <>
                {state.folders.map((folder) => {
                    const rowId = `fld:${folder.library_id}:${folder.id}`;
                    const isOpen = !!expanded[rowId];
                    const selected =
                        scope === 'browse' && activeFolderId === folder.id;
                    return (
                        <div key={rowId}>
                            <TreeRow
                                id={rowId}
                                parentId={parentRowId}
                                depth={depth}
                                name={folder.name}
                                label={
                                    <span title={folder.name}>
                                        {folder.name}
                                    </span>
                                }
                                icon={
                                    isOpen ? (
                                        <FolderOpen size={15} />
                                    ) : (
                                        <Folder size={15} />
                                    )
                                }
                                trailing={
                                    <>
                                        {folder.item_count > 0 && (
                                            <span className="ml-tree-count">
                                                {folder.item_count}
                                            </span>
                                        )}
                                        {spaces
                                            .filter(
                                                (s) =>
                                                    s.id === folder.library_id,
                                            )
                                            .map((s) => (
                                                <span key={s.id}>
                                                    {tools(s, folder)}
                                                </span>
                                            ))}
                                    </>
                                }
                                selected={selected}
                                open={folder.has_children ? isOpen : undefined}
                                onToggle={
                                    folder.has_children
                                        ? (next) => toggleFolder(folder, next)
                                        : undefined
                                }
                                onSelect={() => {
                                    onSelectFolder(
                                        folder.library_id,
                                        folder.id,
                                    );
                                    onCloseDrawer();
                                }}
                                drag={{
                                    draggable: true,
                                    over: overId === rowId ? 'into' : null,
                                    onDragStart: () => setDraggedFolder(folder),
                                    onDragOver: (e) => {
                                        e.preventDefault();
                                        if (overId !== rowId) setOverId(rowId);
                                    },
                                    onDragLeave: () =>
                                        setOverId((cur) =>
                                            cur === rowId ? null : cur,
                                        ),
                                    onDrop: (e) => {
                                        e.preventDefault();
                                        setOverId(null);
                                        if (e.dataTransfer.files.length) {
                                            if (
                                                spaces.some(
                                                    (s) =>
                                                        s.id ===
                                                            folder.library_id &&
                                                        s.writable,
                                                )
                                            )
                                                onUpload(
                                                    Array.from(
                                                        e.dataTransfer.files,
                                                    ),
                                                    folder.library_id,
                                                    folder.id,
                                                );
                                            return;
                                        }
                                        if (
                                            draggedFolder &&
                                            draggedFolder.library_id ===
                                                folder.library_id &&
                                            draggedFolder.id !== folder.id
                                        ) {
                                            onDropFolder(
                                                folder.library_id,
                                                draggedFolder.id,
                                                folder.id,
                                            );
                                            setDraggedFolder(null);
                                            return;
                                        }
                                        onDropItems(folder.id);
                                    },
                                    onDragEnd: () => {
                                        setOverId(null);
                                        setDraggedFolder(null);
                                    },
                                }}
                            />
                            {isOpen &&
                                renderFolderRows(
                                    folder.library_id,
                                    folder.id,
                                    depth + 1,
                                    rowId,
                                )}
                        </div>
                    );
                })}
                {state.loading && (
                    <div
                        className="ml-tree-loading"
                        style={{
                            paddingInlineStart: `${(depth + 1) * 1.1}rem`,
                        }}
                    >
                        {t('Loading folders…')}
                    </div>
                )}
                {state.hasMore && !state.loading && (
                    <button
                        type="button"
                        className="ml-btn ml-btn-sm"
                        style={{ marginInlineStart: `${depth * 1.0}rem` }}
                        onClick={() =>
                            void loadChildren(
                                libraryId,
                                parentId,
                                state.page + 1,
                            )
                        }
                    >
                        {t('Load more')}
                    </button>
                )}
            </>
        );
    };

    const totalItems = spaces.reduce((sum, s) => sum + s.item_count, 0);

    return (
        <>
            {openDrawer && (
                <button
                    type="button"
                    className="ml-drawer-backdrop"
                    aria-label={t('Close folder drawer')}
                    onClick={onCloseDrawer}
                />
            )}
            <aside
                className={
                    'ml-plate ml-rail' + (openDrawer ? ' is-drawer-open' : '')
                }
                aria-label={t('Media spaces and folders')}
            >
                <div className="ml-rail-head ml-mobile-only">
                    <h2 className="ml-eyebrow">{t('Browse')}</h2>
                    <button
                        type="button"
                        className="ml-btn ml-btn-sm ml-btn-icon"
                        aria-label={t('Close folder drawer')}
                        onClick={onCloseDrawer}
                    >
                        <X size={15} />
                    </button>
                </div>

                <nav className="ml-quick-list" aria-label={t('Library views')}>
                    <button
                        type="button"
                        className="ml-quick-item"
                        aria-current={
                            scope === 'browse' &&
                            activeLibraryId === null &&
                            activeFolderId === null
                                ? 'page'
                                : undefined
                        }
                        onClick={() => {
                            onSelectSpace(null);
                            onCloseDrawer();
                        }}
                    >
                        <Layers size={15} aria-hidden="true" />
                        <span className="ml-quick-label">{t('All media')}</span>
                        {totalItems > 0 && (
                            <span className="ml-tree-count">{totalItems}</span>
                        )}
                    </button>
                    <button
                        type="button"
                        className="ml-quick-item"
                        aria-current={scope === 'recent' ? 'page' : undefined}
                        onClick={() => {
                            onSelectScope('recent');
                            onCloseDrawer();
                        }}
                    >
                        <Clock size={15} aria-hidden="true" />
                        <span className="ml-quick-label">{t('Recent')}</span>
                    </button>
                    <button
                        type="button"
                        className="ml-quick-item"
                        aria-current={scope === 'shared' ? 'page' : undefined}
                        onClick={() => {
                            onSelectScope('shared');
                            onCloseDrawer();
                        }}
                    >
                        <Share2 size={15} aria-hidden="true" />
                        <span className="ml-quick-label">
                            {t('Shared media')}
                        </span>
                        {sharedCount > 0 && (
                            <span className="ml-tree-count">{sharedCount}</span>
                        )}
                    </button>
                    <button
                        type="button"
                        className="ml-quick-item"
                        aria-current={scope === 'trash' ? 'page' : undefined}
                        onClick={() => {
                            onSelectScope('trash');
                            onCloseDrawer();
                        }}
                    >
                        <Trash2 size={15} aria-hidden="true" />
                        <span className="ml-quick-label">{t('Trash')}</span>
                        {trashCount > 0 && (
                            <span className="ml-tree-count">{trashCount}</span>
                        )}
                    </button>
                    <button
                        type="button"
                        className="ml-quick-item"
                        aria-current={scope === 'storage' ? 'page' : undefined}
                        onClick={() => {
                            onSelectScope('storage');
                            onCloseDrawer();
                        }}
                    >
                        <HardDrive size={15} aria-hidden="true" />
                        <span className="ml-quick-label">{t('Storage')}</span>
                    </button>
                </nav>

                <div className="ml-divider" role="presentation" />

                <div className="ml-rail-head">
                    <h2 className="ml-eyebrow">{t('Spaces')}</h2>
                    <button
                        type="button"
                        className="ml-btn ml-btn-sm"
                        onClick={() => onSpace(null)}
                    >
                        <actionIcons.add size={14} />
                        {t('New space')}
                    </button>
                </div>

                <Tree label={t('Media spaces')} className="ml-tree-wrap">
                    {spaces.map((space) => {
                        const Icon = space.team_icon
                            ? actionIcons[space.team_icon]
                            : null;
                        const rowId = `lib:${space.id}`;
                        const isOpen = !!expanded[rowId];
                        const selected =
                            scope === 'browse' &&
                            activeLibraryId === space.id &&
                            activeFolderId === null;
                        return (
                            <div key={rowId}>
                                <TreeRow
                                    id={rowId}
                                    depth={0}
                                    name={space.title}
                                    label={
                                        <span title={space.title}>
                                            {space.title}
                                        </span>
                                    }
                                    icon={
                                        Icon ? (
                                            <Icon size={15} />
                                        ) : space.restricted_root ? (
                                            <Lock size={15} />
                                        ) : space.visibility ===
                                          'public-capable' ? (
                                            <Globe size={15} />
                                        ) : (
                                            <Folder size={15} />
                                        )
                                    }
                                    trailing={
                                        <>
                                            <span className="ml-tree-count">
                                                {space.item_count}
                                            </span>
                                            {tools(space)}
                                        </>
                                    }
                                    selected={selected}
                                    open={
                                        space.has_children ? isOpen : undefined
                                    }
                                    onToggle={
                                        space.has_children
                                            ? (next) => toggleSpace(space, next)
                                            : undefined
                                    }
                                    onSelect={() => {
                                        onSelectSpace(space.id);
                                        if (space.has_children && !isOpen) {
                                            toggleSpace(space, true);
                                        }
                                        onCloseDrawer();
                                    }}
                                    drag={makeDrop(rowId, (e) => {
                                        if (e.dataTransfer.files.length) {
                                            if (space.writable)
                                                onUpload(
                                                    Array.from(
                                                        e.dataTransfer.files,
                                                    ),
                                                    space.id,
                                                    null,
                                                );
                                            return;
                                        }
                                        if (
                                            draggedFolder &&
                                            draggedFolder.library_id ===
                                                space.id
                                        ) {
                                            onDropFolder(
                                                space.id,
                                                draggedFolder.id,
                                                null,
                                            );
                                            setDraggedFolder(null);
                                        }
                                    })}
                                />
                                {isOpen &&
                                    renderFolderRows(space.id, null, 1, rowId)}
                            </div>
                        );
                    })}
                </Tree>

                {collections.length > 0 && (
                    <>
                        <div className="ml-divider" role="presentation" />
                        <div className="ml-rail-head">
                            <h2 className="ml-eyebrow">{t('Collections')}</h2>
                        </div>
                        <div className="ml-quick-list">
                            {collections.map((c) => (
                                <button
                                    key={c.id}
                                    type="button"
                                    className="ml-quick-item"
                                    aria-current={
                                        scope === 'collection' &&
                                        activeCollectionId === c.id
                                            ? 'page'
                                            : undefined
                                    }
                                    onClick={() => {
                                        onSelectScope('collection', c.id);
                                        onCloseDrawer();
                                    }}
                                >
                                    <Bookmark size={14} aria-hidden="true" />
                                    <span
                                        className="ml-quick-label"
                                        title={c.title}
                                    >
                                        {c.title}
                                    </span>
                                    <span className="ml-tree-count">
                                        {c.item_count}
                                    </span>
                                </button>
                            ))}
                        </div>
                    </>
                )}
            </aside>
        </>
    );
}
