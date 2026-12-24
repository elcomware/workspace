import { Button } from '@/components/design-system/Button';
import { useState } from 'react';
import { Combobox, MemberPicker } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { lanes, priorities } from '../delivery/desk-model';
import type { ViewProps } from './model';
export function NewTask({ p }: { p: ViewProps }) {
    const [end, setEnd] = useState(p.today);
    return (
        <form
            className="v11-fields"
            onSubmit={async (e) => {
                e.preventDefault();
                const fields = Object.fromEntries(
                    new FormData(e.currentTarget),
                );
                if (
                    await p.post('/desk/projects/' + p.project.id + '/tasks', {
                        ...fields,
                        ends: end,
                    })
                )
                    p.open('');
            }}
        >
            <label className="v11-field">
                Title
                <input name="title" required />
            </label>
            <label className="v11-field">
                Description
                <textarea name="description" />
            </label>
            <div className="v11-field">
                <span>Assignee</span>
                <MemberPicker
                    label="Assignee"
                    members={p.members}
                    name="assignee_id"
                />
            </div>
            <div className="wk-grid">
                <div className="v11-field">
                    <span>Status</span>
                    <Combobox
                        label="Status"
                        options={lanes}
                        name="lane"
                        defaultValue="To do"
                    />
                </div>
                <div className="v11-field">
                    <span>Priority</span>
                    <Combobox
                        label="Priority"
                        options={priorities}
                        name="priority"
                        defaultValue="Medium"
                    />
                </div>
                <label className="v11-field">
                    Points
                    <input
                        name="points"
                        type="number"
                        min={0}
                        max={100}
                        defaultValue={1}
                    />
                </label>
                <label className="v11-field">
                    Sprint
                    <input name="sprint" defaultValue={p.project.sprint} />
                </label>
                <div className="v11-field">
                    <span>Due</span>
                    <DateField label="Due" value={end} onChange={setEnd} />
                </div>
            </div>
            <Button variant="primary" type="submit">
                Create task
            </Button>
        </form>
    );
}
