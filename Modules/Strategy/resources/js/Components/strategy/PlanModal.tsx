import { router } from '@inertiajs/react';
import { Compass, X } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { Combobox } from '@/components/design-system/Controls';
import { useT } from '@/lib/i18n';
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
    const { t } = useT();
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
        <NativeModalFrame
            className="dir-dialog"
            aria-label={plan ? t('Edit strategic plan') : t('New plan')}
            onRequestClose={() => {
                if (!busy) onClose();
            }}
        >
            <header className="dir-dialog-head">
                <h2 className="ew-modal-title">
                    <Compass size={18} aria-hidden />
                    {plan ? t('Edit strategic plan') : t('New plan')}
                </h2>
                <Button
                    variant="icon"
                    size="sm"
                    aria-label={t('Close')}
                    onClick={onClose}
                    disabled={busy}
                >
                    <X size={15} />
                </Button>
            </header>
            <form className="dir-form" onSubmit={submit}>
                <label className="dir-field">
                    {t('Plan name')}
                    <input
                        className="dir-input"
                        required
                        data-dialog-initial-focus
                        value={name}
                        onChange={(e) => setName(e.target.value)}
                    />
                </label>
                <div className="dir-form-row">
                    <div className="dir-field">
                        <span>{t('Strategic approach')}</span>
                        <Combobox
                            label={t('Strategic approach')}
                            value={approach}
                            options={choices.map((c) => ({
                                value: c,
                                label: t(c),
                            }))}
                            onChange={setApproach}
                        />
                    </div>
                    {!plan && (
                        <>
                            <label className="dir-field">
                                {t('Start year')}
                                <input
                                    className="dir-input"
                                    type="number"
                                    min={2000}
                                    max={2100}
                                    required
                                    value={start}
                                    onChange={(e) => setStart(e.target.value)}
                                />
                            </label>
                            <label className="dir-field">
                                {t('End year')}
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
                    {t('Strategic intent')}
                    <textarea
                        className="dir-textarea"
                        rows={2}
                        required
                        value={intent}
                        onChange={(e) => setIntent(e.target.value)}
                    />
                </label>
                <label className="dir-field">
                    {t('Mission')}
                    <textarea
                        className="dir-textarea"
                        rows={2}
                        value={mission}
                        onChange={(e) => setMission(e.target.value)}
                    />
                </label>
                <label className="dir-field">
                    {t('Vision')}
                    <textarea
                        className="dir-textarea"
                        rows={2}
                        value={vision}
                        onChange={(e) => setVision(e.target.value)}
                    />
                </label>
                <label className="dir-field">
                    {t('Core values (one per line)')}
                    <textarea
                        className="dir-textarea"
                        rows={3}
                        value={valuesText}
                        onChange={(e) => setValuesText(e.target.value)}
                    />
                </label>
                <footer className="dir-dialog-foot">
                    <Button onClick={onClose} disabled={busy}>
                        {t('Cancel')}
                    </Button>
                    <Button type="submit" variant="primary" loading={busy}>
                        {plan ? t('Save plan') : t('Create plan')}
                    </Button>
                </footer>
            </form>
        </NativeModalFrame>
    );
}
