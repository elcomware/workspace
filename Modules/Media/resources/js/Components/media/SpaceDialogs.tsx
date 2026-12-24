import { router } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { actionIcons } from '@/components/design-system/actionIcons';
import { StorageOverview } from './StorageOverview';
import type { SpaceNode, FolderNode } from './types';

type Person = { id: number; name: string; role: string };
type Org = { id: number; name: string; member_id: number; people: Person[] };
type Details = {
    folders: { id: number; name: string; path: string }[];
    members: Person[];
    prefix: string;
    disk: string;
};
type Props = { close: () => void; done: () => void };
export type FolderChange = {
    mode: 'create' | 'move' | 'rename' | 'delete';
    libraryId?: number;
    parentId?: number | null;
    folder?: FolderNode;
};
function useDetails(id?: number) {
    const [result, setResult] = useState<{ id: number; data: Details }>();
    useEffect(() => {
        if (!id) return;
        const controller = new AbortController();
        void fetch('/media/spaces/' + id, {
            signal: controller.signal,
            headers: { Accept: 'application/json' },
        })
            .then((r) => (r.ok ? r.json() : null))
            .then((data: Details | null) => {
                if (data) setResult({ id, data });
            })
            .catch(() => {});
        return () => controller.abort();
    }, [id]);
    return result && result.id === id ? result.data : undefined;
}
function Panel({
    title,
    children,
    close,
}: {
    title: string;
    children: ReactNode;
    close: () => void;
}) {
    const ref = useRef<HTMLDialogElement>(null);
    useEffect(() => {
        ref.current?.showModal();
    }, []);
    return (
        <dialog
            className="ml-dialog ml-space-panel"
            aria-label={title}
            ref={ref}
            onCancel={close}
        >
            <header>
                <h2>{title}</h2>
                <button
                    type="button"
                    className="ml-btn ml-btn-icon"
                    aria-label="Close"
                    onClick={close}
                >
                    ×
                </button>
            </header>
            {children}
        </dialog>
    );
}
export function FolderDialog({
    state,
    spaces,
    close,
    done,
    select,
}: Props & {
    state: FolderChange;
    spaces: SpaceNode[];
    select: (lib: number, parent: number | null) => void;
}) {
    const { mode, folder } = state;
    const [id, setId] = useState(state.libraryId ?? folder?.library_id);
    const [parent, setParent] = useState(
        state.parentId ?? folder?.parent_id ?? null,
    );
    const [name, setName] = useState(folder?.name ?? '');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const details = useDetails(id);
    const title =
        mode === 'create'
            ? parent
                ? 'New subfolder'
                : 'New folder'
            : mode === 'move'
              ? 'Move folder'
              : mode === 'rename'
                ? 'Rename folder'
                : 'Delete folder';
    return (
        <Panel title={title} close={close}>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!id || busy) return;
                    setBusy(true);
                    router.visit(
                        '/media/' +
                            id +
                            '/folders' +
                            (folder ? '/' + folder.id : '') +
                            (mode === 'move' ? '/move' : ''),
                        {
                            method:
                                mode === 'rename'
                                    ? 'patch'
                                    : mode === 'delete'
                                      ? 'delete'
                                      : 'post',
                            data:
                                mode === 'delete'
                                    ? {}
                                    : mode === 'move'
                                      ? { parent_id: parent }
                                      : { name, parent_id: parent },
                            preserveState: true,
                            preserveScroll: true,
                            onSuccess: (page) => {
                                if (mode === 'create') {
                                    const dest = page.url
                                        .split('?')[0]
                                        .split('/')
                                        .pop();
                                    select(id, Number(dest) || parent);
                                } else if (mode === 'delete')
                                    select(id, parent);
                                done();
                                close();
                            },
                            onError: (errors) =>
                                setError(String(Object.values(errors)[0])),
                            onFinish: () => setBusy(false),
                        },
                    );
                }}
            >
                {mode === 'create' && (
                    <label>
                        Space
                        <select
                            className="ml-input"
                            required
                            value={id ?? ''}
                            onChange={(e) => {
                                setId(Number(e.target.value));
                                setParent(null);
                                setError('');
                            }}
                        >
                            <option value="">Choose a space</option>
                            {spaces.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.title}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
                {(mode === 'create' || mode === 'move') && (
                    <label>
                        Parent folder
                        <select
                            className="ml-input"
                            disabled={!details}
                            value={parent ?? ''}
                            onChange={(e) => {
                                setParent(Number(e.target.value) || null);
                                setError('');
                            }}
                        >
                            <option value="">Space root</option>
                            {details?.folders
                                .filter(
                                    (f) =>
                                        !folder ||
                                        !f.path.includes('/' + folder.id + '/'),
                                )
                                .map((f) => (
                                    <option key={f.id} value={f.id}>
                                        {f.name}
                                    </option>
                                ))}
                        </select>
                    </label>
                )}
                {mode === 'delete' ? (
                    <p>
                        Move “{name}” to the trash? Only empty folders can be
                        removed.
                    </p>
                ) : (
                    mode !== 'move' && (
                        <label>
                            Folder name
                            <input
                                className="ml-input"
                                required
                                maxLength={180}
                                value={name}
                                onChange={(e) => {
                                    setName(e.target.value);
                                    setError('');
                                }}
                            />
                        </label>
                    )
                )}
                {error && <p role="alert">{error}</p>}
                <footer>
                    <button className="ml-btn" type="button" onClick={close}>
                        Cancel
                    </button>
                    <button
                        className="ml-btn ml-btn-main"
                        disabled={
                            busy ||
                            !details ||
                            (mode === 'create' && !name.trim())
                        }
                    >
                        {mode === 'create'
                            ? 'Create folder'
                            : mode === 'move'
                              ? 'Move here'
                              : mode === 'delete'
                                ? 'Delete folder'
                                : 'Save'}
                    </button>
                </footer>
            </form>
        </Panel>
    );
}
const icons = [
    'project',
    'people',
    'board',
    'document',
    'message',
    'chart',
] as const;
export function SpaceDialog({
    space,
    close,
    done,
}: Props & { space?: SpaceNode }) {
    const [orgs, setOrgs] = useState<Org[]>([]);
    const [orgId, setOrgId] = useState(space?.organization_id);
    const [roles, setRoles] = useState<Record<number, string>>();
    const [icon, setIcon] = useState(space?.team_icon ?? 'project');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [archive, setArchive] = useState(false);
    const editable = !space || space.manageable;
    const details = useDetails(space?.id);
    useEffect(() => {
        if (editable)
            void fetch('/media/spaces/options', {
                headers: { Accept: 'application/json' },
            })
                .then((r) => r.json())
                .then(setOrgs)
                .catch(() => setError('Could not load members.'));
    }, [editable]);
    const org = orgs.find((o) => o.id === orgId) ?? orgs[0];
    const members: Record<number, string> =
        roles ??
        Object.fromEntries((details?.members ?? []).map((m) => [m.id, m.role]));
    const owner = space?.owner_id ?? org?.member_id;
    return (
        <Panel title={space ? 'Space settings' : 'New space'} close={close}>
            {!editable && space && (
                <>
                    <h3>{space.title}</h3>
                    <p>
                        {space.team_icon
                            ? 'Team space'
                            : 'System space · ' + space.module}{' '}
                        · {space.visibility}
                    </p>
                    {details?.members.map((m) => (
                        <p key={m.id}>
                            {m.name} · {m.role}
                        </p>
                    ))}
                </>
            )}
            {space && (
                <StorageOverview
                    space={space}
                    prefix={details?.prefix}
                    disk={details?.disk}
                />
            )}
            {editable && (
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (!org || busy) return;
                        const data = Object.fromEntries(
                            new FormData(e.currentTarget),
                        );
                        setBusy(true);
                        router.visit(
                            '/media/spaces' +
                                (space ? '/' + space.id : '') +
                                (archive ? '/archive' : ''),
                            {
                                method: space && !archive ? 'patch' : 'post',
                                data: archive
                                    ? {}
                                    : {
                                          ...data,
                                          organization_id: org.id,
                                          icon,
                                          members: Object.entries(members)
                                              .filter(([, role]) => role)
                                              .map(([id, role]) => ({
                                                  id: Number(id),
                                                  role,
                                              })),
                                      },
                                preserveScroll: true,
                                preserveState: true,
                                onError: (errors) =>
                                    setError(String(Object.values(errors)[0])),
                                onSuccess: () => {
                                    done();
                                    close();
                                },
                                onFinish: () => setBusy(false),
                            },
                        );
                    }}
                >
                    {archive ? (
                        <p>
                            Archive “{space?.title}”? Its contents will be kept
                            and hidden from the library.
                        </p>
                    ) : (
                        <>
                            {!space && orgs.length > 1 && (
                                <label>
                                    Organisation
                                    <select
                                        className="ml-input"
                                        value={org?.id}
                                        onChange={(e) => {
                                            setOrgId(Number(e.target.value));
                                            setRoles({});
                                        }}
                                    >
                                        {orgs.map((o) => (
                                            <option key={o.id} value={o.id}>
                                                {o.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            )}
                            <label>
                                Space name
                                <input
                                    className="ml-input"
                                    name="title"
                                    required
                                    maxLength={160}
                                    defaultValue={space?.title}
                                    placeholder="e.g. Creative team"
                                />
                            </label>
                            <div
                                className="ml-icon-choices"
                                role="group"
                                aria-label="Space icon"
                            >
                                {icons.map((key) => {
                                    const Icon = actionIcons[key];
                                    return (
                                        <button
                                            type="button"
                                            className="ml-btn"
                                            key={key}
                                            onClick={() => setIcon(key)}
                                            aria-pressed={icon === key}
                                            title={key
                                                .replace(/([A-Z])/g, ' $1')
                                                .replace(/^./, (c) =>
                                                    c.toUpperCase(),
                                                )}
                                            aria-label={
                                                'Choose ' +
                                                key
                                                    .replace(/([A-Z])/g, ' $1')
                                                    .toLowerCase() +
                                                ' icon'
                                            }
                                        >
                                            <Icon size={16} />
                                        </button>
                                    );
                                })}
                            </div>
                            <div className="ml-space-fields">
                                <label>
                                    Visibility
                                    <select
                                        name="visibility"
                                        className="ml-input"
                                        defaultValue={
                                            space?.visibility ?? 'private'
                                        }
                                    >
                                        <option value="private">Private</option>
                                        <option value="organisation">
                                            Organisation
                                        </option>
                                        <option value="public-capable">
                                            Public-capable
                                        </option>
                                    </select>
                                </label>
                                <label>
                                    Quota (MiB)
                                    <input
                                        type="number"
                                        className="ml-input"
                                        name="quota"
                                        min="1"
                                        max="1048576"
                                        required
                                        defaultValue={
                                            space
                                                ? Math.ceil(
                                                      space.quota_bytes /
                                                          1048576,
                                                  )
                                                : 1024
                                        }
                                    />
                                </label>
                            </div>
                            <small>
                                Private spaces are for members. Organisation
                                spaces allow everyone in the organisation to
                                view. Public-capable spaces allow individual
                                files to be published.
                            </small>
                            <strong>Members and roles</strong>
                            <div className="ml-member-list">
                                {org?.people.map((m) => (
                                    <label key={m.id}>
                                        {m.name}
                                        <select
                                            aria-label={'Role for ' + m.name}
                                            className="ml-input"
                                            disabled={m.id === owner}
                                            value={
                                                m.id === owner
                                                    ? 'manager'
                                                    : (members[m.id] ?? '')
                                            }
                                            onChange={(e) =>
                                                setRoles({
                                                    ...members,
                                                    [m.id]: e.target.value,
                                                })
                                            }
                                        >
                                            <option value="">No role</option>
                                            <option value="viewer">
                                                Viewer
                                            </option>
                                            <option value="contributor">
                                                Contributor
                                            </option>
                                            <option value="manager">
                                                Manager
                                            </option>
                                        </select>
                                    </label>
                                ))}
                            </div>
                        </>
                    )}
                    {error && <p role="alert">{error}</p>}
                    <footer>
                        {space && !archive && (
                            <button
                                type="button"
                                className="ml-btn"
                                onClick={() => setArchive(true)}
                            >
                                <actionIcons.archive size={15} /> Archive
                            </button>
                        )}
                        <button
                            className="ml-btn"
                            type="button"
                            onClick={() =>
                                archive ? setArchive(false) : close()
                            }
                        >
                            Cancel
                        </button>
                        <button
                            className="ml-btn ml-btn-main"
                            disabled={busy || !org || !!(space && !details)}
                        >
                            {archive
                                ? 'Archive space'
                                : space
                                  ? 'Save changes'
                                  : 'Create space'}
                        </button>
                    </footer>
                </form>
            )}
        </Panel>
    );
}

export function MoreActions({
    id,
    label,
    children,
    split = false,
}: {
    id: string;
    label: string;
    children: ReactNode;
    split?: boolean;
}) {
    return (
        <>
            <button
                type="button"
                aria-label={label}
                title={label}
                className={
                    split
                        ? 'ml-btn ml-btn-main ml-btn-icon'
                        : 'ml-btn ml-btn-icon'
                }
                popoverTarget={id}
                onKeyDown={(e) => e.stopPropagation()}
                onClick={(e) => {
                    e.stopPropagation();
                    const rect = e.currentTarget.getBoundingClientRect();
                    const panel = document.getElementById(id);
                    if (panel) {
                        panel.style.left =
                            Math.max(
                                8,
                                Math.min(
                                    rect.right - 180,
                                    window.innerWidth - 210,
                                ),
                            ) + 'px';
                        panel.style.top =
                            Math.max(
                                8,
                                Math.min(
                                    rect.bottom + 5,
                                    window.innerHeight - 190,
                                ),
                            ) + 'px';
                    }
                }}
            >
                {split ? '▾' : '•••'}
            </button>
            <div
                className="ml-more-actions"
                id={id}
                popover="auto"
                onClick={(e) => {
                    e.stopPropagation();
                    e.currentTarget.hidePopover();
                }}
                onKeyDown={(e) => e.stopPropagation()}
            >
                {children}
            </div>
        </>
    );
}
