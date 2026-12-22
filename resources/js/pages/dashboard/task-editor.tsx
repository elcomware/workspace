import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { type WorkPanel, type Project, type Task, work } from './types';

export type TaskModal = { project: Project; task?: Task };

const priorities = ['Low', 'Medium', 'High'] as const;
const priorityValue = { Low: 1, Medium: 2, High: 3 } as const;

function Field({
    name,
    value = '',
    label,
    required = false,
    type = 'text',
    max = 110,
    readOnly = false,
}: {
    name: string;
    value?: string;
    label: string;
    required?: boolean;
    type?: string;
    max?: number;
    readOnly?: boolean;
}) {
    return (
        <label className="dl-field">
            {label}
            {type === 'textarea' ? (
                <textarea
                    defaultValue={value}
                    rows={3}
                    name={name}
                    required={required}
                    maxLength={max}
                    readOnly={readOnly}
                />
            ) : (
                <input
                    type={type}
                    name={name}
                    defaultValue={value}
                    required={required}
                    maxLength={max}
                    readOnly={readOnly}
                    pattern={
                        required && type === 'text' ? '.*\\S.*' : undefined
                    }
                />
            )}
        </label>
    );
}

export function Editor({
    title,
    save,
    children,
    onClose,
    onSubmit,
}: {
    title: string;
    save: string;
    children: ReactNode;
    onClose: () => void;
    onSubmit: (data: FormData) => Promise<boolean | string>;
}) {
    const ref = useRef<HTMLDialogElement>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        const modal = ref.current!;
        modal.showModal();

        return () => modal.close();
    }, []);

    async function submit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (busy) return;
        setError('');
        setBusy(true);
        try {
            const result = await onSubmit(new FormData(event.currentTarget));
            if (result === true) onClose();
            else
                setError(
                    typeof result === 'string'
                        ? result
                        : 'We could not save the changes. Try again.',
                );
        } catch {
            setError('We could not save the changes. Try again.');
        } finally {
            setBusy(false);
        }
    }

    return (
        <dialog
            ref={ref}
            className="dl-dialog"
            aria-labelledby="dl-edit-title"
            onCancel={(event) => {
                event.preventDefault();
                if (!busy) onClose();
            }}
        >
            <form onSubmit={submit} className="dl-body">
                <header className="dl-row">
                    <h3 id="dl-edit-title">{title}</h3>
                    <button
                        type="button"
                        className="dl-icon"
                        aria-label="Close dialog"
                        disabled={busy}
                        onClick={onClose}
                    >
                        <X size={19} />
                    </button>
                </header>
                {children}
                {error && (
                    <p className="dl-error" role="alert">
                        {error}
                    </p>
                )}
                <div className="dl-footer">
                    <button
                        type="button"
                        className="dl-btn"
                        onClick={onClose}
                        disabled={busy}
                    >
                        Cancel
                    </button>
                    <button
                        className="dl-btn dl-main"
                        type="submit"
                        disabled={busy}
                    >
                        {busy ? 'Saving…' : save}
                    </button>
                </div>
            </form>
        </dialog>
    );
}

const input = (data: FormData, key: string) => {
    const value = data.get(key);

    return typeof value === 'string' ? value.trim() : '';
};

/** Post through Inertia and resolve with true, or the first validation message. */
export function send(
    url: string,
    data: Record<string, string | number | null>,
) {
    return new Promise<boolean | string>((resolve) => {
        router.post(url, data, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => resolve(true),
            onError: (errors) => resolve(Object.values(errors)[0] ?? false),
            onCancel: () => resolve(false),
        });
    });
}

/** Move a task to the board lane of the chosen status (Delivery tasks.move). */
export function moveTask(panel: WorkPanel, task: Task, status: string) {
    const project = panel.portfolio.projects.find(
        (p) => p.id === task.projectId,
    );
    const lane = project?.lanes.find((l) => l.status === status);
    if (!lane)
        return Promise.resolve<boolean | string>(
            'This project has no ' + status + ' lane.',
        );

    return send(
        work(panel.organization.slug, 'delivery') +
            '/tasks/' +
            task.id +
            '/move',
        {
            column_id: lane.id,
        },
    );
}

/**
 * The prototype's task dialog. New tasks post to Delivery's tasks.store; an
 * existing task can change status (lane), the other fields are read-only
 * because Delivery exposes no task update endpoint yet.
 */
export function TaskEditor({
    panel,
    modal,
    close,
}: {
    panel: WorkPanel;
    modal: TaskModal;
    close: () => void;
}) {
    const { project, task } = modal;
    const lanes = Array.from(new Set(project.lanes.map((l) => l.status)));
    const locked = !!task;

    return (
        <div className="dl">
            <Editor
                title={task ? 'Edit task' : 'New task'}
                save={task ? 'Save task' : 'Create task'}
                onClose={close}
                onSubmit={async (form) => {
                    const status = input(form, 'status');
                    if (task) {
                        return status === task.status
                            ? true
                            : moveTask(panel, task, status);
                    }
                    const lane =
                        project.lanes.find((l) => l.status === status) ??
                        project.lanes[0];
                    if (!lane)
                        return 'Add a board column to this project first.';

                    return send(
                        work(panel.organization.slug, 'delivery') +
                            '/projects/' +
                            project.id +
                            '/tasks',
                        {
                            column_id: lane.id,
                            title: input(form, 'title'),
                            description: input(form, 'description') || null,
                            assignee_id: input(form, 'assignee') || null,
                            priority:
                                priorityValue[
                                    input(
                                        form,
                                        'priority',
                                    ) as keyof typeof priorityValue
                                ] ?? 2,
                            points: Number(input(form, 'points')),
                            ends: input(form, 'due') || null,
                        },
                    );
                }}
            >
                <p className="dl-meta">{project.name}</p>
                <Field
                    label="Task title"
                    name="title"
                    value={task?.title}
                    required
                    max={180}
                    readOnly={locked}
                />
                <Field
                    label="Description"
                    name="description"
                    type="textarea"
                    max={2400}
                    value={task?.description}
                    readOnly={locked}
                />
                <div className="dl-grid">
                    <label className="dl-field">
                        Assignee
                        <select
                            name="assignee"
                            defaultValue={String(
                                task
                                    ? (task.assigneeMemberId ?? '')
                                    : (panel.me.memberId ?? ''),
                            )}
                            disabled={locked}
                        >
                            <option value="">Unassigned</option>
                            {panel.members.map((m) => (
                                <option value={m.id} key={m.id}>
                                    {m.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <Field
                        label="Due date"
                        type="date"
                        name="due"
                        value={task?.due ?? ''}
                        readOnly={locked}
                    />
                    <label className="dl-field">
                        Status
                        <select
                            name="status"
                            defaultValue={
                                task?.status ??
                                (lanes.includes('To do') ? 'To do' : lanes[0])
                            }
                        >
                            {lanes.map((l) => (
                                <option key={l}>{l}</option>
                            ))}
                        </select>
                    </label>
                    <label className="dl-field">
                        Sprint
                        <input
                            name="sprint"
                            defaultValue={task?.sprint ?? ''}
                            placeholder="Unscheduled"
                            readOnly
                        />
                    </label>
                    <label className="dl-field">
                        Priority
                        <select
                            name="priority"
                            defaultValue={task?.priority ?? 'Medium'}
                            disabled={locked}
                        >
                            {priorities.map((l) => (
                                <option key={l}>{l}</option>
                            ))}
                        </select>
                    </label>
                    <label className="dl-field">
                        Story points
                        <input
                            name="points"
                            type="number"
                            min="0"
                            max="100"
                            step="1"
                            required
                            readOnly={locked}
                            defaultValue={task?.points ?? 1}
                        />
                    </label>
                </div>
            </Editor>
        </div>
    );
}
