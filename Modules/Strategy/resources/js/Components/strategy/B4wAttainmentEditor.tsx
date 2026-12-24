import { Button } from '@/components/design-system/Button';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { useRef, useState, type FormEvent } from 'react';

export function B4wAttainmentEditor({
    url,
    year,
    version,
    thresholds,
}: {
    url: string;
    year: number;
    version: number;
    thresholds: string[] | null;
}) {
    const { t } = useT();
    const f = useFormat();
    const [open, setOpen] = useState(false);
    const initialValues = () =>
        thresholds?.map((v) =>
            f.decimal(v.replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '')),
        ) ?? ['', '', '', ''];
    const [values, setValues] = useState(initialValues);
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const lock = useRef(false);

    async function save(event: FormEvent) {
        event.preventDefault();
        if (lock.current) return;
        lock.current = true;
        setBusy(true);
        setError('');
        try {
            const cookie = document.cookie
                .split('; ')
                .find((part) => part.startsWith('XSRF-TOKEN='));
            const result = await fetch(url + '/attainment-policy', {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
                },
                body: JSON.stringify({
                    year,
                    expected: version,
                    thresholds: values.map((v) => v.trim().replace(',', '.')),
                    reason,
                }),
            });
            if (result.status === 422) {
                const data = (await result.json()) as {
                    errors?: Record<string, string[]>;
                };
                setError(
                    Object.values(data.errors ?? {}).flat()[0] ??
                        t('Unable to save. Try again.'),
                );
                return;
            }
            if (result.status !== 201) throw new Error();
            setOpen(false);
            router.reload();
        } catch {
            setError(t('Unable to save. Try again.'));
        } finally {
            lock.current = false;
            setBusy(false);
        }
    }

    return (
        <Panel
            title={t('Annual attainment thresholds')}
            actions={
                <div className="dir-row-actions">
                    <HelpTip label={t('Annual attainment thresholds')}>
                        {t(
                            'Set four increasing boundaries on the five-point scale. Level one starts at zero. A revision keeps the measurement rules and published history unchanged.',
                        )}
                    </HelpTip>
                    <Button
                        size="sm"
                        onClick={() => {
                            if (open) {
                                setValues(initialValues());
                                setReason('');
                                setError('');
                            }
                            setOpen(!open);
                        }}
                        disabled={busy}
                        aria-expanded={open}
                    >
                        {open ? t('Cancel') : t('Revise thresholds')}
                    </Button>
                </div>
            }
        >
            {open && (
                <form className="dir-form" onSubmit={save}>
                    <div className="dir-form-row">
                        {values.map((value, i) => (
                            <label className="dir-field" key={i}>
                                {t('Level :level starts at', { level: i + 2 })}
                                <input
                                    className="dir-input"
                                    inputMode="decimal"
                                    required
                                    maxLength={6}
                                    autoFocus={i === 0}
                                    value={value}
                                    onChange={(event) =>
                                        setValues(
                                            values.map((v, n) =>
                                                n === i
                                                    ? event.target.value
                                                    : v,
                                            ),
                                        )
                                    }
                                />
                            </label>
                        ))}
                    </div>
                    <label className="dir-field">
                        {t('Reason for revision')}
                        <textarea
                            className="dir-textarea"
                            rows={2}
                            required
                            maxLength={500}
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                        />
                    </label>
                    {error && <p role="alert">{error}</p>}
                    <div className="dir-row-actions">
                        <Button
                            type="submit"
                            variant="primary"
                            loading={busy}
                            disabled={
                                reason.trim() === '' ||
                                values.some((v) => v.trim() === '')
                            }
                        >
                            {t('Save new rules version')}
                        </Button>
                    </div>
                </form>
            )}
        </Panel>
    );
}
