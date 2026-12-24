import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import type { PlanInfo } from './types';

export function PlanModal({
    open,
    plan,
    base,
    choices,
    onClose,
}: {
    open: boolean;
    plan: PlanInfo | null;
    base: string;
    choices: string[];
    onClose: () => void;
}) {
    const [name, setName] = useState(plan?.name ?? '');
    const [approach, setApproach] = useState(
        plan?.approach ?? choices[0] ?? 'Differentiation',
    );
    const [start, setStart] = useState(String(plan?.start ?? 2026));
    const [end, setEnd] = useState(String(plan?.end ?? 2028));
    const [intent, setIntent] = useState(plan?.intent ?? '');
    const [mission, setMission] = useState(plan?.mission ?? '');
    const [vision, setVision] = useState(plan?.vision ?? '');
    const [valuesText, setValuesText] = useState(
        (plan?.values ?? []).join('\n'),
    );
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        if (!open) return;
        setName(plan?.name ?? '');
        setApproach(plan?.approach ?? choices[0] ?? 'Differentiation');
        setStart(String(plan?.start ?? 2026));
        setEnd(String(plan?.end ?? 2028));
        setIntent(plan?.intent ?? '');
        setMission(plan?.mission ?? '');
        setVision(plan?.vision ?? '');
        setValuesText((plan?.values ?? []).join('\n'));
    }, [open, plan, choices]);

    if (!open) return null;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        const payload = {
            name,
            approach,
            intent,
            mission,
            vision,
            values: valuesText
                .split('\n')
                .map((s) => s.trim())
                .filter(Boolean),
            ...(plan ? {} : { start: Number(start), end: Number(end) }),
        };
        const opts = {
            preserveScroll: true,
            onFinish: () => setBusy(false),
            onSuccess: onClose,
        };
        if (plan) {
            router.put(`${base}/plans/${plan.id}`, payload, opts);
        } else {
            router.post(`${base}/plans`, payload, opts);
        }
    };

    return (
        <div className="dir-modal-wrap">
            <button
                type="button"
                className="dir-backdrop"
                aria-label="Close dialog"
                onClick={onClose}
            />
            <div
                className="dir-dialog"
                role="dialog"
                aria-modal="true"
                aria-label={plan ? 'Edit strategic plan' : 'New strategic plan'}
            >
                <header className="dir-dialog-head">
                    <h2>
                        {plan ? 'Edit strategic plan' : 'New strategic plan'}
                    </h2>
                    <Button
                        variant="icon"
                        size="sm"
                        aria-label="Close"
                        onClick={onClose}
                    >
                        <X size={15} />
                    </Button>
                </header>
                <form className="dir-form" onSubmit={submit}>
                    <label className="dir-field">
                        Plan name
                        <input
                            className="dir-input"
                            required
                            value={name}
                            onChange={(e) => setName(e.target.value)}
                            placeholder="Better work for institutions"
                        />
                    </label>
                    <div className="dir-form-row">
                        <div className="dir-field">
                            <span>Strategic approach</span>
                            <Combobox
                                label="Strategic approach"
                                value={approach}
                                options={choices.map((c) => ({
                                    value: c,
                                    label: c,
                                }))}
                                onChange={setApproach}
                            />
                        </div>
                        {!plan && (
                            <>
                                <label className="dir-field">
                                    Start year
                                    <input
                                        className="dir-input"
                                        type="number"
                                        min={2000}
                                        max={2100}
                                        required
                                        value={start}
                                        onChange={(e) =>
                                            setStart(e.target.value)
                                        }
                                    />
                                </label>
                                <label className="dir-field">
                                    End year
                                    <input
                                        className="dir-input"
                                        type="number"
                                        min={2000}
                                        max={2110}
                                        required
                                        value={end}
                                        onChange={(e) => setEnd(e.target.value)}
                                    />
                                </label>
                            </>
                        )}
                    </div>
                    <label className="dir-field">
                        Strategic intent
                        <textarea
                            className="dir-textarea"
                            rows={2}
                            required
                            value={intent}
                            onChange={(e) => setIntent(e.target.value)}
                        />
                    </label>
                    <label className="dir-field">
                        Mission
                        <textarea
                            className="dir-textarea"
                            rows={2}
                            value={mission}
                            onChange={(e) => setMission(e.target.value)}
                        />
                    </label>
                    <label className="dir-field">
                        Vision
                        <textarea
                            className="dir-textarea"
                            rows={2}
                            value={vision}
                            onChange={(e) => setVision(e.target.value)}
                        />
                    </label>
                    <label className="dir-field">
                        Core values (one per line)
                        <textarea
                            className="dir-textarea"
                            rows={3}
                            value={valuesText}
                            onChange={(e) => setValuesText(e.target.value)}
                        />
                    </label>
                    <footer className="dir-dialog-foot">
                        <Button onClick={onClose}>Cancel</Button>
                        <Button type="submit" variant="primary" loading={busy}>
                            {plan ? 'Save plan' : 'Create plan'}
                        </Button>
                    </footer>
                </form>
            </div>
        </div>
    );
}
