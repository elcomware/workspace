import { useFormat, type Formatter } from '@/lib/format';
import { Panel as SharedPanel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { useEffect, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
    Upload,
    ReviewEditor,
    mediaPost,
    privateFolder,
    type Folder,
} from './FileEditors';
import { SectionAction } from '@/components/design-system/WorkspaceNav';
import { Segmented } from '@/components/design-system/charts';
import { actionIcons } from '@/components/design-system/actionIcons';
import { Editor } from '@/components/design-system/OperationsKit';
import {
    DataTable,
    type DataQuery,
    type DataServerState,
} from '@/components/design-system/DataTable';
import { VersionReview, type SharingProps } from './FileReview';
import './sharing.css';

type Doc = {
    id: number;
    title: string;
    folder: string;
    folder_id: number;
    kind: string;
    revision: number;
    shared_label: string;
    preview_url: string;
    download_url: string;
    bytes: number;
    updated_at: string;
    is_image: boolean;
};
type Table = { rows: Doc[]; serverState: DataServerState };
const kb = (formatter: Formatter, bytes: number) =>
    formatter.number(bytes / 1024, 1) + ' kB';

function useJson<T>(url: string, epoch: number) {
    const [response, set] = useState<{
        url: string;
        epoch: number;
        data?: T;
        error?: boolean;
    }>();
    useEffect(() => {
        if (!url) return;
        const controller = new AbortController();
        void fetch(url, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then(async (r) => {
                if (!r.ok) throw new Error();
                const data = (await r.json()) as T;
                if (!controller.signal.aborted) set({ url, epoch, data });
            })
            .catch(() => {
                if (!controller.signal.aborted)
                    set({ url, epoch, error: true });
            });
        return () => controller.abort();
    }, [url, epoch]);
    return response?.url === url && response.epoch === epoch
        ? response
        : undefined;
}
export default function Files(p: SharingProps) {
    const formatter = useFormat();
    const { project, space, canManage } = p;
    const url = usePage().url;
    const params = new URLSearchParams(url.split('?')[1]);
    const reviews = params.get('files') === 'reviews';
    const folder = Number(params.get('folder'));
    const [epoch, bump] = useState(0);
    const [adding, add] = useState(false);
    const [move, setMove] = useState<Doc>();
    const [fileTools, mountTools] = useState<HTMLDivElement | null>(null);
    const settings = useJson<{ folders: Folder[] }>(
        space ? '/media/spaces/' + space : '',
        epoch,
    );
    const folders = settings?.data?.folders ?? [];
    const internal = folders.find((f) => f.name.toLowerCase() === 'internal');
    const current = folders.find((f) => f.id === folder);
    const list = new URLSearchParams({
        view: 'list',
        library_id: String(space),
        recursive: '1',
        per_page: params.get('per_page') || '10',
    });
    if (folder) list.set('folder_id', String(folder));
    for (const k of ['search', 'page', 'sort', 'dir'])
        if (params.has(k)) list.set(k, params.get(k)!);
    const result = useJson<Table>(
        space && !reviews ? '/media/items?' + list : '',
        epoch,
    );
    const table = result?.data;
    const empty = table ? 'No files in this folder.' : 'Loading files…';
    function go(next: URLSearchParams) {
        router.push({
            url: p.base + '?' + next,
            preserveScroll: true,
            preserveState: true,
        });
    }
    function browse(id?: number, review = false) {
        const next = new URLSearchParams({ project: project.id, tab: 'files' });
        if (id) next.set('folder', String(id));
        if (review) next.set('files', 'reviews');
        go(next);
    }
    function query(q: DataQuery) {
        params.set('page', String(q.page));
        params.set('per_page', String(q.perPage));
        if (q.search) params.set('search', q.search);
        else params.delete('search');
        if (q.sort) {
            params.set('sort', q.sort.key);
            params.set('dir', q.sort.dir);
        } else {
            params.delete('sort');
            params.delete('dir');
        }
        go(params);
    }
    function isPrivate(row: Doc) {
        return privateFolder(
            folders.find((f) => f.id === row.folder_id)?.name || row.folder,
        );
    }
    return (
        <>
            {canManage && (!!space || reviews) && (
                <SectionAction>
                    <Button variant="primary" onClick={() => add(true)}>
                        <actionIcons.add size={15} />
                        {reviews ? 'Review link' : 'Upload file'}
                    </Button>
                </SectionAction>
            )}
            <div className="dx-row dx-tools">
                <Segmented
                    label="File view"
                    items={[
                        { id: 'browse', label: 'Project files' },
                        {
                            id: 'reviews',
                            label: 'Review versions',
                            count: project.versions.length,
                        },
                    ]}
                    value={reviews ? 'reviews' : 'browse'}
                    onChange={(v) => browse(undefined, v === 'reviews')}
                />
                <span className="dx-end" />
                {!reviews && (
                    <div className="ew-table dx-table-tools" ref={mountTools} />
                )}
                {space && (
                    <a
                        className="v-button v-secondary"
                        href={'/media/' + space + (folder ? '/' + folder : '')}
                    >
                        Media library
                    </a>
                )}
                <a
                    className="v-button v-secondary"
                    href={p.base + '?project=' + project.id + '&tab=gates'}
                >
                    Deliver a file
                </a>
            </div>
            {reviews ? (
                <div className="dx-grid">
                    {project.versions.map((v) => (
                        <VersionReview key={v.id} p={p} v={v} />
                    ))}
                    {!project.versions.length && <p>No review versions yet.</p>}
                </div>
            ) : !space ? (
                <SharedPanel className="dx-card">
                    <h2>No project media space</h2>
                </SharedPanel>
            ) : settings?.error || result?.error ? (
                <SharedPanel className="dx-card">
                    <p role="alert">
                        The project media space is unavailable. Check your
                        access to this library.
                    </p>
                    <Button onClick={() => bump(epoch + 1)}>Retry</Button>
                </SharedPanel>
            ) : (
                <>
                    <nav className="df-folders" aria-label="Project folders">
                        <button aria-pressed={!folder} onClick={() => browse()}>
                            <actionIcons.project size={16} />
                            All files
                        </button>
                        {folders.map((f) => (
                            <button
                                key={f.id}
                                aria-pressed={folder === f.id}
                                onClick={() => browse(f.id)}
                                title={f.name}
                                data-private={privateFolder(f.name)}
                            >
                                {privateFolder(f.name) ? (
                                    <actionIcons.unpublish size={16} />
                                ) : (
                                    <actionIcons.project size={16} />
                                )}
                                <span>{f.name}</span>
                            </button>
                        ))}
                    </nav>
                    {current && privateFolder(current.name) && (
                        <p className="df-note">
                            Internal files are restricted to staff. Moving a
                            file here withdraws its client reviews and shared
                            links.
                        </p>
                    )}
                    <div className="df-table">
                        <DataTable
                            key={folder}
                            toolbarHost={fileTools}
                            title={current?.name || 'All files'}
                            id="delivery.files"
                            rows={table?.rows ?? []}
                            serverState={{
                                total: 0,
                                page: Number(list.get('page') || 1),
                                perPage: Number(list.get('per_page')),
                                search: list.get('search') || '',
                                ...table?.serverState,
                                loading: !table,
                            }}
                            onQueryChange={query}
                            empty={empty}
                            columns={[
                                {
                                    key: 'title',
                                    label: 'File',
                                    value: (r) => r.title,
                                    render: (r) => (
                                        <a
                                            className="df-file"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            href={r.preview_url}
                                        >
                                            {r.is_image ? (
                                                <img
                                                    alt=""
                                                    loading="lazy"
                                                    src={r.preview_url}
                                                />
                                            ) : (
                                                <actionIcons.document
                                                    size={24}
                                                />
                                            )}
                                            <span>
                                                <strong>{r.title}</strong>
                                                <small>
                                                    {r.folder} · version{' '}
                                                    {r.revision} ·{' '}
                                                    {kb(formatter, r.bytes)}
                                                </small>
                                            </span>
                                        </a>
                                    ),
                                },
                                {
                                    key: 'kind',
                                    label: 'Type',
                                    value: (r) => r.kind,
                                    render: (r) => (
                                        <span className="df-kind">
                                            {r.kind}
                                        </span>
                                    ),
                                },
                                {
                                    key: 'updated_at',
                                    label: 'Updated',
                                    value: (r) => formatter.date(r.updated_at),
                                },
                                {
                                    key: 'sharing',
                                    label: 'Sharing',
                                    sortable: false,
                                    value: (r) =>
                                        isPrivate(r)
                                            ? 'Internal'
                                            : r.shared_label,
                                    render: (r) => (
                                        <span className="df-chip">
                                            {isPrivate(r)
                                                ? 'Internal'
                                                : r.shared_label}
                                        </span>
                                    ),
                                },
                            ]}
                            actions={(r) => [
                                {
                                    label: 'Preview',
                                    icon: actionIcons.preview,
                                    run: () =>
                                        window.open(
                                            r.preview_url,
                                            '_blank',
                                            'noopener,noreferrer',
                                        ),
                                },
                                {
                                    label: 'Download',
                                    icon: actionIcons.download,
                                    run: () =>
                                        window.location.assign(r.download_url),
                                },
                                ...(canManage && internal && !isPrivate(r)
                                    ? [
                                          {
                                              label: 'Mark internal',
                                              icon: actionIcons.unpublish,
                                              run: () => setMove(r),
                                          },
                                      ]
                                    : []),
                                {
                                    label: 'Open folder in Media',
                                    icon: actionIcons.project,
                                    run: () =>
                                        window.location.assign(
                                            '/media/' +
                                                space +
                                                '/' +
                                                r.folder_id,
                                        ),
                                },
                            ]}
                        />
                    </div>
                </>
            )}
            {move && internal && (
                <Editor
                    title="Mark internal"
                    button="Move to Internal"
                    close={() => setMove(undefined)}
                    save={async () => {
                        const ok = await mediaPost('items/bulk-move', {
                            ids: [move.id],
                            folder_id: internal.id,
                        });
                        if (ok) bump(epoch + 1);
                        return ok;
                    }}
                >
                    <p>
                        Move {move.title} into Internal? Shared links and portal
                        versions for this file will be withdrawn.
                    </p>
                </Editor>
            )}
            {adding &&
                (reviews ? (
                    <ReviewEditor p={p} close={() => add(false)} />
                ) : (
                    <Upload
                        folders={folders}
                        current={current}
                        internal={internal}
                        space={space!}
                        close={() => add(false)}
                        refresh={(id) => {
                            bump(epoch + 1);
                            browse(id);
                        }}
                    />
                ))}
        </>
    );
}
