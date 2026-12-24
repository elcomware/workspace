import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { useT } from '@/lib/i18n';
import { useState } from 'react';
import type { Desk } from '../delivery/desk-model';
import { Charter, Dates, Team } from './Charter';
export default function Wizard(
    p: Desk & { templates: { id: number; name: string }[]; close: () => void },
) {
    const { t } = useT();
    const [step, setStep] = useState(0);
    const [approve, setApprove] = useState(false);
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);
    const steps = [t('Client and scope'), t('Phases and team'), t('Baseline')];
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
                <h2>{t('New project')}</h2>
                <small>
                    {t('Step :step of :total', {
                        step: step + 1,
                        total: steps.length,
                    })}
                </small>
                <Button type="button" onClick={p.close}>
                    {t('Cancel')}
                </Button>
            </div>
            <h3>{steps[step]}</h3>
            {error && <p role="alert">{error}</p>}
            <div style={{ display: step === 0 ? 'grid' : 'none', gap: 12 }}>
                <label>
                    {t('Project name')}
                    <input name="name" maxLength={180} required />
                </label>
                <label>
                    {t('Client')}
                    <Combobox
                        label={t('Client')}
                        name="account_id"
                        placeholder={t('Choose a client')}
                        required
                        options={p.accounts.map((a) => ({
                            value: a.id,
                            label: a.name,
                        }))}
                    />
                </label>
                <label>
                    {t('Scope')}
                    <textarea name="description" maxLength={3000} />
                </label>
                <label>
                    {t('Control matrix')}
                    <Combobox
                        label={t('Control matrix')}
                        name="template"
                        defaultValue=""
                        options={[
                            { value: '', label: t('Standard processes') },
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
                    {t('Phases in order, one per line')}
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
                    {t('Approve and lock the original baseline now')}
                </label>
                {approve ? (
                    <Charter currency={p.organization.currency} />
                ) : (
                    <small>
                        {t('You can set the baseline later in Settings.')}
                    </small>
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
                        {t('Back')}
                    </Button>
                )}
                <Button variant="primary" type="submit" disabled={saving}>
                    {step === 2 ? t('Create project') : t('Continue')}
                </Button>
            </div>
        </form>
    );
}
