import { useFormat } from '@/lib/format';
import { Button } from '@/components/design-system/Button';
import { Panel as SharedPanel } from '@/components/design-system/Panel';
import { toast } from 'sonner';
import { useState } from 'react';
import { Eye, EyeOff, Plus } from 'lucide-react';

import { DateField } from '@/components/design-system/DateField';
import { saveWithUndo } from '@/components/design-system/Controls';
import type { Selected } from './model';
export type Milestone = {
    id: string;
    name: string;
    due: string;
    done: boolean;
    shared: boolean;
};
export function Milestones({ p, rows }: { p: Selected; rows: Milestone[] }) {
    const formatter = useFormat();
    const [adding, add] = useState(false);
    const [due, setDue] = useState(p.today);
    const [busy, pending] = useState(false);
    const editable = p.canManage && p.project.stage !== 'Complete';
    const send = (op: string, data: Record<string, unknown>) =>
        p.send('/projects/' + p.id + '/control/' + op, data);
    function toggle(m: Milestone, field: 'shared' | 'done') {
        const apply = (v: boolean) =>
            send(field === 'shared' ? 'milestone-visibility' : 'toggle', {
                id: m.id,
                [field]: v,
            });
        void saveWithUndo(
            field === 'shared'
                ? 'Milestone visibility updated'
                : 'Milestone updated',
            () => apply(!m[field]),
            () => apply(m[field]),
        );
    }
    return (
        <SharedPanel className="dx-card" id="milestones">
            <h2>Milestones</h2>
            {rows.map((m) => (
                <div className="dx-row dx-milestone" key={m.id}>
                    <input
                        aria-label={m.name}
                        type="checkbox"
                        checked={m.done}
                        disabled={!editable}
                        onChange={() => toggle(m, 'done')}
                    />
                    <span className="dx-end">{m.name}</span>
                    <small>{formatter.date(m.due)}</small>
                    <Button
                        disabled={!editable}
                        title={
                            m.shared
                                ? 'Shared with client · Make internal'
                                : 'Internal · Share with client'
                        }
                        onClick={() => toggle(m, 'shared')}
                    >
                        {m.shared ? <Eye size={15} /> : <EyeOff size={15} />}
                    </Button>
                </div>
            ))}
            {!rows.length && !editable && <p>No scheduled milestones.</p>}
            {editable &&
                (adding ? (
                    <form
                        className="dx-row"
                        onSubmit={async (e) => {
                            e.preventDefault();
                            pending(true);
                            const result = await send('milestone', {
                                name: new FormData(e.currentTarget).get('name'),
                                due,
                                owner: p.project.owner,
                            });
                            pending(false);
                            if (result === true) {
                                add(false);
                                toast.success('Milestone added');
                            } else toast.error(String(result));
                        }}
                    >
                        <input
                            autoFocus
                            name="name"
                            placeholder="Milestone name"
                            aria-label="Milestone name"
                            required
                        />
                        <DateField
                            label="Due date"
                            value={due}
                            onChange={setDue}
                            required
                        />
                        <Button disabled={busy} variant="primary" type="submit">
                            Add
                        </Button>
                        <Button
                            type="button"

                            onClick={() => add(false)}
                        >
                            Cancel
                        </Button>
                    </form>
                ) : (
                    <button className="dx-add" onClick={() => add(true)}>
                        <Plus size={15} />
                        Milestone
                    </button>
                ))}
        </SharedPanel>
    );
}
