import { useState } from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { Editor } from '@/components/design-system/OperationsKit';
import { Combobox } from '@/components/design-system/Controls';
import type { SharingProps } from './FileReview';
export type Folder = { id: number; name: string };
export const privateFolder = (path: string) =>
    path.split(' / ').some((n) => n.toLowerCase() === 'internal');
export function mediaPost(path: string, data: Record<string, unknown>) {
    return new Promise<boolean>((resolve, reject) =>
        router.post('/media/' + path, data as never, {
            preserveScroll: true,
            onSuccess: () => resolve(true),
            onError: (e) =>
                reject(
                    new Error(
                        Object.values(e)[0] || 'File could not be saved.',
                    ),
                ),
            onCancel: () => resolve(false),
        }),
    );
}
export function Upload({
    folders,
    current,
    internal,
    space,
    close,
    refresh,
}: {
    folders: Folder[];
    current?: Folder;
    internal?: Folder;
    space: number;
    close: () => void;
    refresh: (id: number) => void;
}) {
    const [folder, set] = useState(
        current?.id ?? internal?.id ?? folders[0]?.id,
    );
    const [name, title] = useState('');
    const [staff, mark] = useState(
        !!internal && (!current || privateFolder(current.name)),
    );
    return (
        <Editor
            title="Upload project file"
            button="Upload"
            close={close}
            save={async (form) => {
                const dest = staff ? internal?.id : folder;
                if (!dest) throw new Error('Choose a project folder.');
                const ok = await mediaPost(space + '/items', {
                    file: form.get('file'),
                    title: name,
                    folder_id: dest,
                    internal: staff,
                });
                if (ok) refresh(dest);
                return ok;
            }}
        >
            <div className="v11-fields">
                <label className="v11-field">
                    File · up to 50 MB
                    <input
                        type="file"
                        required
                        name="file"
                        onChange={(e) =>
                            title(
                                e.target.files?.[0]?.name.replace(
                                    /\.[^.]+$/,
                                    '',
                                ) ?? '',
                            )
                        }
                    />
                </label>
                <label className="v11-field">
                    Title
                    <input
                        required
                        maxLength={240}
                        value={name}
                        onChange={(e) => title(e.target.value)}
                    />
                </label>
                {internal && (
                    <label className="df-check">
                        <input
                            type="checkbox"
                            checked={staff}
                            onChange={(e) => {
                                mark(e.target.checked);
                                if (!e.target.checked)
                                    set(
                                        folders.find(
                                            (f) => !privateFolder(f.name),
                                        )?.id ?? 0,
                                    );
                            }}
                        />{' '}
                        Internal · staff only
                    </label>
                )}
                <div className="v11-field">
                    Destination
                    <Combobox
                        label="Destination"
                        required
                        disabled={staff}
                        value={staff ? internal?.id : folder}
                        options={folders.map((f) => ({
                            label: f.name,
                            value: f.id,
                        }))}
                        onChange={(v) => {
                            set(Number(v));
                            mark(Number(v) === internal?.id);
                        }}
                    />
                </div>
                <small>
                    {staff
                        ? 'Stored in Internal. An identical file already in the space will also become internal.'
                        : 'Private until shared for client review.'}
                </small>
            </div>
        </Editor>
    );
}
export function ReviewEditor({
    p,
    close,
}: {
    p: SharingProps;
    close: () => void;
}) {
    return (
        <Editor
            title="Add a review link"
            button="Create version"
            close={close}
            save={async (form) => {
                const r = await p.send(
                    '/desk/projects/' + p.project.id + '/versions',
                    Object.fromEntries(form),
                );
                if (typeof r === 'string') throw new Error(r);
                if (r) toast.success('Private review version added');
                return r;
            }}
        >
            <div className="v11-fields">
                <label className="v11-field">
                    Deliverable title
                    <input
                        name="title"
                        required
                        maxLength={110}
                        list="df-titles"
                    />
                </label>
                <datalist id="df-titles">
                    {p.project.versions.map((v) => (
                        <option
                            key={v.id}
                            value={v.title.replace(/\s*·\s*v\d+$/i, '')}
                        />
                    ))}
                </datalist>
                <small>
                    Use an existing title to add a revision. New versions are
                    internal.
                </small>
                <label className="v11-field">
                    Review link
                    <input name="url" placeholder="https://" maxLength={1200} />
                </label>
                <label className="v11-field">
                    Description
                    <textarea name="description" maxLength={3000} />
                </label>
            </div>
        </Editor>
    );
}
