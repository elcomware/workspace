import { Button } from '@/components/v11/Button';
import { Combobox } from '@/components/v11/Controls';
import { useState } from 'react';
import type { Desk } from '../delivery/desk-model';
import { Charter, Dates, Team } from './Charter';
export default function Wizard(
    p: Desk & { templates: { id: number; name: string }[]; close: () => void },
) {
    const [step, setStep] = useState(0);
    const [approve, setApprove] = useState(false);
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);
    const steps = ['Client and scope', 'Phases and team', 'Baseline'];
    return (
        <form
            className="dx-card"
            onSubmit={async (e) => {
                e.preventDefault();
                if (step < 2) {
                    setStep(step + 1);
                    return;
                }
                const data = new FormData(e.currentTarget);
                const phases = data.get('phases');
                if (typeof phases !== 'string') return;
                setSaving(true);
                const res = await p.send('/desk/projects', {
                    ...Object.fromEntries(data),
                    stage: 'Discover',
                    ends: data.get('finish'),
                    phases: phases
                        .split('\n')
                        .map((v) => v.trim())
                        .filter(Boolean),
                    team: data.getAll('team'),
                    approve,
                });
                setSaving(false);
                if (res === true) p.close();
                else setError(String(res));
            }}
        >
            <div className="dx-row">
                <h2>New project</h2>
                <small>Step {step + 1} of 3</small>
                <Button type="button" onClick={p.close}>
                    Cancel
                </Button>
            </div>
            <h3>{steps[step]}</h3>
            {error && <p role="alert">{error}</p>}
            <div style={{ display: step === 0 ? 'grid' : 'none', gap: 12 }}>
                <label>
                    Project name
                    <input name="name" maxLength={180} required />
                </label>
                <label>
                    Client
                    <Combobox
                        label="Client"
                        name="account_id"
                        placeholder="Choose a client"
                        required
                        options={p.accounts.map((a) => ({
                            value: a.id,
                            label: a.name,
                        }))}
                    />
                </label>
                <label>
                    Scope
                    <textarea name="description" maxLength={3000} />
                </label>
                <label>
                    Control matrix
                    <Combobox
                        label="Control matrix"
                        name="template"
                        defaultValue=""
                        options={[
                            { value: '', label: 'Standard processes' },
                            ...p.templates.map((t) => ({
                                value: t.id,
                                label: t.name,
                            })),
                        ]}
                    />
                </label>
            </div>
            <div style={{ display: step === 1 ? 'grid' : 'none', gap: 12 }}>
                <label>
                    Phases in order, one per line
                    <textarea
                        name="phases"
                        required
                        rows={5}
                        defaultValue={
                            'Initiation\nPlanning\nExecution\nHandover'
                        }
                    />
                </label>
                <Team members={p.members} lead={p.me} />
            </div>
            <div style={{ display: step === 2 ? 'grid' : 'none', gap: 12 }}>
                <Dates start={p.today} end="" required={approve} />
                <label>
                    <input
                        type="checkbox"
                        checked={approve}
                        onChange={(e) => setApprove(e.target.checked)}
                    />{' '}
                    Approve and lock the original baseline now
                </label>
                {approve ? (
                    <Charter currency={p.organization.currency} />
                ) : (
                    <small>You can set the baseline later in Settings.</small>
                )}
            </div>
            <div className="dx-row">
                {step > 0 && (
                    <Button
                        type="button"
                        onClick={() => {
                            setApprove(false);
                            setStep(step - 1);
                        }}
                    >
                        Back
                    </Button>
                )}
                <Button variant="primary" type="submit" disabled={saving}>
                    {step === 2 ? 'Create project' : 'Continue'}
                </Button>
            </div>
        </form>
    );
}
