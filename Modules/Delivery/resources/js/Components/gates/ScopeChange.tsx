import { toast } from 'sonner';
import { Editor } from '@/components/design-system/OperationsKit';
import type { Phase, Props } from './model';

export function ScopeChange({
    project,
    send,
    phase,
    summary,
    close,
}: Pick<Props, 'project' | 'send'> & {
    phase: Phase;
    summary: string;
    close: () => void;
}) {
    const agreed = phase.history.find((g) => g.response === 'Approved');
    return (
        <Editor
            title="Request a scope change"
            button="Submit change request"
            close={close}
            save={async (form) => {
                const result = await send(
                    '/projects/' + project.id + '/records',
                    {
                        kind: 'Change',
                        status: 'Open',
                        title: form.get('title'),
                        summary: form.get('summary'),
                        shared: form.has('shared'),
                        data: {
                            phase: String(phase.id),
                            scope: summary.slice(0, 3000),
                            days: form.get('days'),
                            cost: form.get('cost'),
                        },
                    },
                );
                if (typeof result === 'string') throw new Error(result);
                if (result)
                    toast.success('Change submitted to the change register');
                return result;
            }}
        >
            <div className="v11-fields dg-fields">
                <p>
                    {phase.name} was agreed in version {agreed?.revision}. This
                    request leaves the agreed deliverables unchanged. Once
                    approved, select the request when revising the phase.
                </p>
                <label className="v11-field">
                    Change
                    <input
                        required
                        name="title"
                        maxLength={230}
                        defaultValue={summary.slice(0, 230)}
                    />
                </label>
                <label className="v11-field">
                    Proposed scope and reason
                    <textarea
                        name="summary"
                        required
                        rows={4}
                        maxLength={5000}
                    />
                </label>
                <div className="dx-grid">
                    <label className="v11-field">
                        Schedule change in days
                        <input
                            type="number"
                            defaultValue="0"
                            name="days"
                            min={-3650}
                            max={3650}
                            required
                        />
                    </label>
                    <label className="v11-field">
                        Budget change
                        <input
                            type="number"
                            defaultValue="0"
                            name="cost"
                            step="0.01"
                            required
                        />
                    </label>
                </div>
                {project.clientAccess && (
                    <label className="dx-row">
                        <input type="checkbox" defaultChecked name="shared" />{' '}
                        Request client approval before sponsor review
                    </label>
                )}
            </div>
        </Editor>
    );
}
