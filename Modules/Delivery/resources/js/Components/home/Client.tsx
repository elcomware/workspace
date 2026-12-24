import { useFormat, type Formatter } from '@/lib/format';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { ProjectNews, type News } from '@/components/design-system/ProjectNews';
import { RichEditor } from '@/components/design-system/RichEditor';
import { DateField } from '@/components/design-system/DateField';
import { useState } from 'react';
import { router, usePage, Link } from '@inertiajs/react';
import { toast } from 'sonner';
import { SectionAction } from '@/components/design-system/WorkspaceNav';
import { StatusChip, saveWithUndo } from '@/components/design-system/Controls';

import { agreement, baseline, canRevise } from '../gates/model';
import { url } from '../registers/model';
import type { Selected } from './model';
import './sharing.css';

export type ShareRow = {
    id: string;
    title: string;
    kind: string;
    status: string;
    shared: boolean;
    summary: string;
    href: string;
    waiting?: boolean;
    save?: (shared: boolean, undo: boolean) => Promise<boolean | string>;
};
type Milestone = {
    id: string;
    name: string;
    due: string;
    done: boolean;
    shared: boolean;
};

function sharingRows(formatter: Formatter, p: Selected): ShareRow[] {
    const path = '/projects/' + p.project.id;
    const rows: ShareRow[] = [];
    for (const r of p.registers.records) {
        if (r.kind === 'Process' || r.title.startsWith('Legacy control import'))
            continue;
        rows.push({
            id: 'record-' + r.id,
            title: r.title,
            kind: r.kind,
            status: r.status,
            summary: r.summary ?? '',
            shared: r.shared,
            href: url(p, {
                tab: 'registers',
                kind: r.kind,
                record: String(r.id),
            }),
            waiting: r.status === 'Awaiting client',
            save:
                r.kind === 'Change'
                    ? undefined
                    : (shared, undo) =>
                          p.send(path + '/records', {
                              id: r.id,
                              kind: r.kind,
                              title: r.title,
                              summary: r.summary,
                              status: r.status,
                              process: r.process,
                              data: r.data,
                              revision: r.revision + (undo ? 1 : 0),
                              shared,
                          }),
        });
    }
    for (const v of p.project.versions)
        rows.push({
            id: 'version-' + v.id,
            title: v.title,
            kind: 'File',
            summary: v.description,
            status: v.status,
            waiting: v.status === 'Pending',
            shared: v.shared,
            href: url(p, { tab: 'files', files: 'reviews' }),
            save: () => p.send('/desk/versions/' + v.id + '/share', {}),
        });
    for (const [i, phase] of p.gates.phases.entries()) {
        const gate = phase.history[0];
        if (!gate) continue;
        rows.push({
            id: 'phase-' + phase.id,
            title: phase.name + ' · Version ' + gate.revision,
            kind: 'Gate',
            shared: gate.shared,
            summary: gate.items
                .filter((d) => d.shared)
                .map((d) => d.title)
                .join(' · '),
            status: agreement(gate),
            waiting: gate.approval && !gate.response,
            href: url(p, { tab: 'gates', phase: String(phase.id) }),
            save:
                !canRevise(phase) || gate.decision || gate.approval
                    ? undefined
                    : (shared, undo) =>
                          p.send(path + '/gates', {
                              ...baseline(p, i),
                              revision: gate.revision + (undo ? 1 : 0),
                              shared,
                          }),
        });
    }
    for (const m of (p.control as { milestones: Milestone[] } | null)
        ?.milestones ?? [])
        rows.push({
            id: 'milestone-' + m.id,
            title: m.name,
            kind: 'Milestone',
            shared: m.shared,
            summary: formatter.date(m.due),
            status: m.done ? 'Done' : 'Scheduled',
            href: url(p, { tab: 'overview' }),
            save: (shared) =>
                p.send(path + '/control/milestone-visibility', {
                    id: m.id,
                    shared,
                }),
        });
    return rows;
}

export default function Client(p: Selected) {
    const formatter = useFormat();
    const { project } = p;
    const [busy, pending] = useState(false);
    const page = usePage();
    const params = new URLSearchParams(page.url.split('?')[1]);
    const canPreview = page.props.workspace.permissions.some((permission) =>
        ['portal.manage', 'delivery.manage', 'access.manage'].includes(
            permission,
        ),
    );
    const preview = canPreview && params.get('client') === 'preview';
    const rows = sharingRows(formatter, p);
    const shared = rows.filter((r) => r.shared);
    const waiting = shared.filter((r) => r.waiting);
    const open = project.clientAccess;
    const state = open ? 'Open' : 'Closed';
    const manage = p.canManage && project.stage !== 'Complete';
    async function toggle() {
        pending(true);
        try {
            const result = await p.send(
                '/desk/projects/' + project.id + '/client-access',
                {
                    open: !open,
                },
            );
            if (result !== true) toast.error(String(result));
        } finally {
            pending(false);
        }
    }
    const [compose, edit] = useState(false);
    const [post, change] = useState({
        title: '',
        summary: '',
        body: '',
        versions: [] as string[],
        scheduled: '',
    });
    const [sample, show] = useState(false);
    const news = (usePage().props.news ?? []) as News[];
    const files = project.versions.filter((v) => v.shared);
    const publish = async (data: typeof post) => {
        pending(true);
        try {
            const result = await p.send('/work/' + project.id, {
                ...data,
                publish: true,
            });
            if (result !== true) {
                toast.error(String(result));
                return;
            }
            toast.success(
                data.scheduled
                    ? 'Update scheduled'
                    : 'Posted to the client portal',
            );
            edit(false);
            show(false);
            change({
                title: '',
                summary: '',
                body: '',
                versions: [],
                scheduled: '',
            });
        } finally {
            pending(false);
        }
    };
    const [filter, search] = useState('');
    return (
        <>
            {manage && (
                <SectionAction>
                    <Button variant="primary" onClick={() => edit(!compose)}>
                        {compose ? 'Close editor' : 'Post an update'}
                    </Button>
                </SectionAction>
            )}
            <div className="v-line">
                <h2 className="dx-end news-title">Updates to the client</h2>
                <small>{state} portal</small>
                {manage && (
                    <Button onClick={toggle} loading={busy}>
                        {open ? 'Pause access' : 'Open access'}
                    </Button>
                )}
                {open && canPreview && (
                    <Button
                        onClick={() =>
                            router.get(
                                url(p, {
                                    tab: 'client',
                                    client: preview ? '' : 'preview',
                                }),
                            )
                        }
                    >
                        {preview ? 'Back to updates' : 'Preview as client'}
                    </Button>
                )}
            </div>
            {preview && open ? (
                <iframe
                    title="Client portal preview"
                    className="v-preview"
                    src={
                        '/work/' +
                        p.organization.slug +
                        '/portal/preview/' +
                        project.id
                    }
                />
            ) : (
                <div className="news-layout">
                    <div className="dx-stack">
                        {!open && (
                            <Panel title="Client access is paused">
                                Only your team can see these updates until
                                access is open and the client has an active
                                invitation.
                            </Panel>
                        )}
                        {compose && (
                            <Panel title="Write an update">
                                <label>
                                    Title
                                    <input
                                        value={post.title}
                                        onChange={(e) =>
                                            change({
                                                ...post,
                                                title: e.target.value,
                                            })
                                        }
                                    />
                                </label>
                                <label>
                                    Short summary
                                    <textarea
                                        value={post.summary}
                                        onChange={(e) =>
                                            change({
                                                ...post,
                                                summary: e.target.value,
                                            })
                                        }
                                    />
                                </label>
                                <RichEditor
                                    value={post.body}
                                    label="Update details"
                                    onChange={(body) =>
                                        change({ ...post, body })
                                    }
                                />
                                {files.length > 0 && (
                                    <fieldset>
                                        <legend>
                                            Link a shared file or deliverable
                                        </legend>
                                        {files.map((f) => (
                                            <label
                                                key={f.id}
                                                className="v-line"
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={post.versions.includes(
                                                        f.id,
                                                    )}
                                                    onChange={(e) =>
                                                        change({
                                                            ...post,
                                                            versions: e.target
                                                                .checked
                                                                ? [
                                                                      ...post.versions,
                                                                      f.id,
                                                                  ]
                                                                : post.versions.filter(
                                                                      (i) =>
                                                                          i !==
                                                                          f.id,
                                                                  ),
                                                        })
                                                    }
                                                />
                                                {f.title}
                                            </label>
                                        ))}
                                    </fieldset>
                                )}
                                <DateField
                                    label="Publish on"
                                    value={post.scheduled}
                                    onChange={(scheduled) =>
                                        change({ ...post, scheduled })
                                    }
                                />
                                <div className="v-line">
                                    <Button onClick={() => show(!sample)}>
                                        Preview update
                                    </Button>
                                    {post.scheduled && (
                                        <Button
                                            onClick={() =>
                                                change({
                                                    ...post,
                                                    scheduled: '',
                                                })
                                            }
                                        >
                                            Clear date
                                        </Button>
                                    )}
                                    <Button
                                        variant="primary"
                                        loading={busy}
                                        disabled={
                                            !post.title.trim() ||
                                            !post.summary.trim()
                                        }
                                        onClick={() => publish(post)}
                                    >
                                        {post.scheduled
                                            ? 'Schedule update'
                                            : 'Post now'}
                                    </Button>
                                </div>
                                {sample && (
                                    <ProjectNews
                                        items={[
                                            {
                                                ...post,
                                                kind: 'Update',
                                                state: 'Preview',
                                                by: 'Project team',
                                                at: post.scheduled || p.today,
                                                files: post.versions,
                                            },
                                        ]}
                                        files={files}
                                    />
                                )}
                            </Panel>
                        )}
                        <ProjectNews items={news} files={files} />
                    </div>
                    <div className="dx-stack">
                        <Panel
                            title={'Waiting on the client · ' + waiting.length}
                        >
                            {waiting.length === 0 && (
                                <small>All caught up.</small>
                            )}
                            {waiting.map((r) => (
                                <div key={r.id} className="news-row">
                                    <Link href={r.href}>{r.title}</Link>
                                    <small>
                                        {r.kind} · {r.status} ·{' '}
                                        {formatter.date(
                                            p.gates.phases.find(
                                                (f) => 'phase-' + f.id === r.id,
                                            )?.ends || project.due,
                                        )}
                                    </small>
                                    {manage && open && (
                                        <Button
                                            size="sm"
                                            loading={busy}
                                            onClick={() =>
                                                publish({
                                                    ...post,
                                                    title:
                                                        'Reminder · ' + r.title,
                                                    body: '',
                                                    scheduled: '',
                                                    versions:
                                                        r.kind === 'File'
                                                            ? [r.id.slice(8)]
                                                            : [],
                                                    summary:
                                                        'Please review this ' +
                                                        r.kind.toLowerCase() +
                                                        ' in your project space and let us know your decision.',
                                                })
                                            }
                                        >
                                            Post reminder
                                        </Button>
                                    )}
                                </div>
                            ))}
                        </Panel>
                        <Panel
                            title={'Shared with the client · ' + shared.length}
                        >
                            <input
                                type="search"
                                placeholder="Find an item"
                                aria-label="Find an item"
                                value={filter}
                                onChange={(e) => search(e.target.value)}
                            />
                            {rows
                                .filter((r) =>
                                    r.title
                                        .toLowerCase()
                                        .includes(filter.toLowerCase()),
                                )
                                .sort(
                                    (a, b) =>
                                        Number(b.shared) - Number(a.shared),
                                )
                                .map((r) => (
                                    <div className="news-share" key={r.id}>
                                        <Link href={r.href}>
                                            <small>{r.kind}</small>
                                            {r.title}
                                        </Link>
                                        <StatusChip
                                            label={'Visibility of ' + r.title}
                                            value={
                                                r.shared ? 'Shared' : 'Internal'
                                            }
                                            options={['Internal', 'Shared']}
                                            onChange={
                                                manage && r.save
                                                    ? (v) =>
                                                          void saveWithUndo(
                                                              'Visibility updated',
                                                              () =>
                                                                  r.save!(
                                                                      v ===
                                                                          'Shared',
                                                                      false,
                                                                  ),
                                                              () =>
                                                                  r.save!(
                                                                      r.shared,
                                                                      true,
                                                                  ),
                                                          )
                                                    : undefined
                                            }
                                        />
                                    </div>
                                ))}
                        </Panel>
                    </div>
                </div>
            )}
        </>
    );
}
