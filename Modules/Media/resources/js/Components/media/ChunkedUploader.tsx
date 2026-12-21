import { useFormat } from '@/lib/format';
import { Pause, Play, RotateCcw, Upload, X } from 'lucide-react';
import { useEffect, useRef, useState, type DragEvent } from 'react';
import { csrfToken, formatBytes, type SpaceNode } from './types';

type TaskStatus =
    | 'queued'
    | 'uploading'
    | 'paused'
    | 'done'
    | 'error'
    | 'cancelled';

type UploadTask = {
    uid: string;
    file: File;
    libraryId: number;
    folderId: number;
    uploadId: number | null;
    chunkSize: number;
    nextPart: number;
    totalParts: number;
    receivedBytes: number;
    status: TaskStatus;
    error: string | null;
};

/**
 * Chunked resumable uploader using `media_uploads` and `media_upload_parts`.
 * Supports drag-and-drop, progress bars, Pause / Resume, Cancel, and Retry.
 */
export function ChunkedUploader({
    open,
    onClose,
    spaces,
    files,
    defaultLibraryId,
    defaultFolderId,
    onUploaded,
}: {
    open: boolean;
    onClose: () => void;
    spaces: SpaceNode[];
    files?: File[];
    defaultLibraryId: number | null;
    defaultFolderId: number | null;
    onUploaded: () => void;
}) {
    const formatter = useFormat();
    const ref = useRef<HTMLDialogElement>(null);
    const [pending, setPending] = useState<File[]>([]);
    const [libraryId, setLibraryId] = useState<number>(
        defaultLibraryId ?? spaces[0]?.id ?? 0,
    );
    const [folderOptions, setFolderOptions] = useState<
        { id: number; name: string }[]
    >([]);
    const [folderId, setFolderId] = useState<number | null>(defaultFolderId);
    const [tasks, setTasks] = useState<UploadTask[]>([]);
    const [over, setOver] = useState(false);
    const flags = useRef<Record<string, 'run' | 'pause' | 'cancel'>>({});

    useEffect(() => {
        if (open) {
            setLibraryId(defaultLibraryId ?? spaces[0]?.id ?? 0);
            setFolderId(defaultFolderId);
            setPending(files ?? []);
        }
        const dialog = ref.current;
        if (!dialog) return;
        if (open && !dialog.open) dialog.showModal();
        if (!open && dialog.open) dialog.close();
    }, [open, files, defaultLibraryId, defaultFolderId, spaces[0]?.id]);

    useEffect(() => {
        if (!open || !libraryId) return;
        let cancelled = false;
        void fetch(`/media/spaces/${libraryId}`, {
            headers: { Accept: 'application/json' },
        })
            .then((r) => r.json())
            .then((d: { folders?: { id: number; name: string }[] }) => {
                if (cancelled) return;
                const list = d.folders ?? [];
                setFolderOptions(list);
                setFolderId((cur) =>
                    cur && list.some((f) => f.id === cur)
                        ? cur
                        : defaultFolderId &&
                            list.some((f) => f.id === defaultFolderId)
                          ? defaultFolderId
                          : (list[0]?.id ?? null),
                );
            })
            .catch(() => {});
        return () => {
            cancelled = true;
        };
    }, [open, libraryId, defaultFolderId]);

    const patchTask = (uid: string, patch: Partial<UploadTask>) =>
        setTasks((prev) =>
            prev.map((t) => (t.uid === uid ? { ...t, ...patch } : t)),
        );

    const runTask = async (task: UploadTask) => {
        flags.current[task.uid] = 'run';
        patchTask(task.uid, { status: 'uploading', error: null });

        let uploadId = task.uploadId;
        let chunkSize = task.chunkSize;
        let partNumber = task.nextPart;

        try {
            if (!uploadId) {
                const initRes = await fetch(
                    `/media/${task.libraryId}/uploads`,
                    {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-XSRF-TOKEN': csrfToken(),
                        },
                        body: JSON.stringify({
                            folder_id: task.folderId,
                            client_name: task.file.name,
                            declared_type:
                                task.file.type || 'application/octet-stream',
                            expected_bytes: Math.max(1, task.file.size),
                        }),
                    },
                );
                if (!initRes.ok) {
                    throw new Error(
                        (await initRes.json()).message ||
                            'Could not start upload session.',
                    );
                }
                const init = (await initRes.json()) as {
                    upload_id: number;
                    chunk_size: number;
                };
                uploadId = init.upload_id;
                chunkSize = init.chunk_size || 524_288;
                const totalParts = Math.max(
                    1,
                    Math.ceil(task.file.size / chunkSize),
                );
                patchTask(task.uid, { uploadId, chunkSize, totalParts });
                task = { ...task, uploadId, chunkSize, totalParts };
            }

            const totalParts = Math.max(
                1,
                Math.ceil(task.file.size / chunkSize),
            );
            while (partNumber <= totalParts) {
                const flag = flags.current[task.uid];
                if (flag === 'pause') {
                    patchTask(task.uid, {
                        status: 'paused',
                        nextPart: partNumber,
                    });
                    return;
                }
                if (flag === 'cancel') {
                    await fetch(`/media/uploads/${uploadId}`, {
                        method: 'DELETE',
                        headers: {
                            Accept: 'application/json',
                            'X-XSRF-TOKEN': csrfToken(),
                        },
                    });
                    patchTask(task.uid, { status: 'cancelled' });
                    return;
                }

                const start = (partNumber - 1) * chunkSize;
                const end = Math.min(task.file.size, start + chunkSize);
                const blob = task.file.slice(start, end);
                const fd = new FormData();
                fd.append('chunk', blob, `${task.file.name}.part${partNumber}`);

                const partRes = await fetch(
                    `/media/uploads/${uploadId}/parts/${partNumber}`,
                    {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'X-XSRF-TOKEN': csrfToken(),
                        },
                        body: fd,
                    },
                );
                if (!partRes.ok) {
                    throw new Error(`Part ${partNumber} failed.`);
                }
                const partData = (await partRes.json()) as {
                    received_bytes: number;
                };
                partNumber++;
                patchTask(task.uid, {
                    nextPart: partNumber,
                    receivedBytes: partData.received_bytes,
                });
            }

            const doneRes = await fetch(`/media/uploads/${uploadId}/complete`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({
                    title: task.file.name.replace(/\.[^.]+$/, ''),
                }),
            });
            if (!doneRes.ok) {
                throw new Error('Could not finalize upload.');
            }
            patchTask(task.uid, {
                status: 'done',
                receivedBytes: task.file.size,
            });
            onUploaded();
        } catch (err) {
            patchTask(task.uid, {
                status: 'error',
                nextPart: partNumber,
                error:
                    err instanceof Error
                        ? err.message
                        : 'Upload interrupted. Retry to resume.',
            });
        }
    };

    const enqueue = (fileList: FileList | File[] | null) => {
        if (!fileList || !folderId || !libraryId) return;
        const created: UploadTask[] = Array.from(fileList).map((file) => ({
            uid: `${Date.now()}-${Math.random().toString(36).slice(2)}`,
            file,
            libraryId,
            folderId,
            uploadId: null,
            chunkSize: 524_288,
            nextPart: 1,
            totalParts: Math.max(1, Math.ceil(file.size / 524_288)),
            receivedBytes: 0,
            status: 'queued',
            error: null,
        }));
        setTasks((prev) => [...created, ...prev]);
        for (const task of created) {
            void runTask(task);
        }
    };

    const onDrop = (e: DragEvent) => {
        e.preventDefault();
        setOver(false);
        enqueue(e.dataTransfer.files);
    };

    if (!open) return null;

    return (
        <dialog
            ref={ref}
            className="ml-dialog ml-dialog-wide"
            aria-label="Upload media"
            onCancel={(e) => {
                e.preventDefault();
                onClose();
            }}
        >
            <div style={{ display: 'grid', gap: '0.8rem' }}>
                <header
                    style={{
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'space-between',
                    }}
                >
                    <h2 style={{ margin: 0, fontSize: 'var(--fs-lg)' }}>
                        Upload media (chunked &amp; resumable)
                    </h2>
                    <button
                        type="button"
                        className="ml-btn"
                        aria-label="Close uploader"
                        onClick={onClose}
                    >
                        <X size={16} />
                    </button>
                </header>

                <div
                    style={{
                        display: 'grid',
                        gridTemplateColumns: '1fr 1fr',
                        gap: '0.6rem',
                    }}
                >
                    <label className="ml-field">
                        Space
                        <select
                            className="ml-select"
                            value={libraryId}
                            onChange={(e) => {
                                setFolderId(null);
                                setFolderOptions([]);
                                setLibraryId(Number(e.target.value));
                            }}
                        >
                            {spaces.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.title}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="ml-field">
                        Folder
                        <select
                            className="ml-select"
                            value={folderId ?? ''}
                            onChange={(e) =>
                                setFolderId(Number(e.target.value))
                            }
                        >
                            {folderOptions.map((f) => (
                                <option key={f.id} value={f.id}>
                                    {f.name}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>

                {pending.length > 0 && (
                    <div className="ml-storage-info">
                        <span>{pending.map((f) => f.name).join(', ')}</span>
                        <button
                            className="ml-btn ml-btn-main"
                            type="button"
                            disabled={!folderId}
                            onClick={() => {
                                enqueue(pending);
                                setPending([]);
                            }}
                        >
                            Upload {pending.length}{' '}
                            {pending.length === 1 ? 'file' : 'files'}
                        </button>
                    </div>
                )}
                {!folderId && (
                    <small>
                        Choose a space with a folder or create a folder first.
                    </small>
                )}
                <label
                    className={'ml-dropzone' + (over ? ' is-over' : '')}
                    onDragOver={(e) => {
                        e.preventDefault();
                        setOver(true);
                    }}
                    onDragLeave={() => setOver(false)}
                    onDrop={onDrop}
                >
                    <Upload size={22} />
                    <strong>Drop files here or click to choose</strong>
                    <small style={{ color: 'var(--quiet)' }}>
                        512 KB chunks · SHA-256 deduplicated inside the space ·
                        WebP thumbnails queued automatically
                    </small>
                    <input
                        type="file"
                        disabled={!folderId}
                        multiple
                        style={{ display: 'none' }}
                        onChange={(e) => enqueue(e.target.files)}
                    />
                </label>

                {tasks.length > 0 && (
                    <div
                        style={{
                            display: 'grid',
                            gap: '0.45rem',
                            maxHeight: '16rem',
                            overflow: 'auto',
                        }}
                    >
                        {tasks.map((t) => {
                            const pct = t.file.size
                                ? Math.min(
                                      100,
                                      Math.round(
                                          (t.receivedBytes / t.file.size) * 100,
                                      ),
                                  )
                                : 0;
                            return (
                                <div key={t.uid} className="ml-upload-row">
                                    <div
                                        style={{
                                            display: 'flex',
                                            justifyContent: 'space-between',
                                            gap: '0.5rem',
                                            alignItems: 'center',
                                        }}
                                    >
                                        <span className="ml-upload-name">
                                            {t.file.name}
                                        </span>
                                        <small
                                            style={{
                                                color: 'var(--quiet)',
                                                whiteSpace: 'nowrap',
                                            }}
                                        >
                                            {formatBytes(
                                                formatter,
                                                t.receivedBytes,
                                            )}{' '}
                                            /{' '}
                                            {formatBytes(
                                                formatter,
                                                t.file.size,
                                            )}{' '}
                                            · {t.status}
                                        </small>
                                    </div>
                                    <div className="ml-meter">
                                        <i style={{ width: `${pct}%` }} />
                                    </div>
                                    {t.error && (
                                        <small
                                            style={{ color: 'var(--danger)' }}
                                        >
                                            {t.error}
                                        </small>
                                    )}
                                    <div
                                        style={{
                                            display: 'flex',
                                            gap: '0.35rem',
                                            justifyContent: 'flex-end',
                                        }}
                                    >
                                        {t.status === 'uploading' && (
                                            <button
                                                type="button"
                                                className="ml-btn ml-btn-sm"
                                                onClick={() => {
                                                    flags.current[t.uid] =
                                                        'pause';
                                                }}
                                            >
                                                <Pause size={12} /> Pause
                                            </button>
                                        )}
                                        {(t.status === 'paused' ||
                                            t.status === 'error') && (
                                            <button
                                                type="button"
                                                className="ml-btn ml-btn-sm"
                                                onClick={() => void runTask(t)}
                                            >
                                                {t.status === 'error' ? (
                                                    <RotateCcw size={12} />
                                                ) : (
                                                    <Play size={12} />
                                                )}{' '}
                                                {t.status === 'error'
                                                    ? 'Retry'
                                                    : 'Resume'}
                                            </button>
                                        )}
                                        {t.status !== 'done' &&
                                            t.status !== 'cancelled' && (
                                                <button
                                                    type="button"
                                                    className="ml-btn ml-btn-sm ml-btn-danger"
                                                    onClick={() => {
                                                        flags.current[t.uid] =
                                                            'cancel';
                                                        if (
                                                            t.status !==
                                                                'uploading' &&
                                                            t.uploadId
                                                        ) {
                                                            void fetch(
                                                                `/media/uploads/${t.uploadId}`,
                                                                {
                                                                    method: 'DELETE',
                                                                    headers: {
                                                                        Accept: 'application/json',
                                                                        'X-XSRF-TOKEN':
                                                                            csrfToken(),
                                                                    },
                                                                },
                                                            );
                                                            patchTask(t.uid, {
                                                                status: 'cancelled',
                                                            });
                                                        }
                                                    }}
                                                >
                                                    <X size={12} /> Cancel
                                                </button>
                                            )}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}

                <footer
                    style={{
                        display: 'flex',
                        justifyContent: 'flex-end',
                        boxShadow: 'var(--cut-top)',
                        paddingTop: '0.6rem',
                    }}
                >
                    <button
                        type="button"
                        className="ml-btn ml-btn-main"
                        onClick={onClose}
                    >
                        Done
                    </button>
                </footer>
            </div>
        </dialog>
    );
}
