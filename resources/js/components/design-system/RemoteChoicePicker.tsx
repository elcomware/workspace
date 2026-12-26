import { useEffect, useRef, useState } from 'react';
import { Combobox } from '@/components/design-system/Controls';
import { useT } from '@/lib/i18n';
export type Choice = { value: number; label: string; detail?: string | null };
export function RemoteChoicePicker({
    path,
    kind,
    scope,
    label,
    value,
    onChange,
}: {
    path: string;
    kind: string;
    scope?: Record<string, string | number>;
    label: string;
    value: Choice | null;
    onChange: (item: Choice | null) => void;
}) {
    const { t } = useT();
    const [choices, setChoices] = useState<Choice[]>([]);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState(false);
    const request = useRef<AbortController | null>(null);
    const timeout = useRef<number | undefined>(undefined);
    useEffect(() => {
        return () => {
            request.current?.abort();
            window.clearTimeout(timeout.current);
        };
    }, []);
    function search(term: string) {
        request.current?.abort();
        window.clearTimeout(timeout.current);
        setPending(true);
        setError(false);
        timeout.current = window.setTimeout(async () => {
            const controller = new AbortController();
            request.current = controller;
            const query = new URLSearchParams({ kind, search: term });
            for (const [key, id] of Object.entries(scope ?? {}))
                query.set(key, String(id));
            try {
                const response = await fetch(path + '/choices?' + query, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                if (!response.ok) throw new Error('choices');
                const result = (await response.json()) as { choices: Choice[] };
                if (!controller.signal.aborted) setChoices(result.choices);
            } catch {
                if (!controller.signal.aborted) setError(true);
            } finally {
                if (!controller.signal.aborted) setPending(false);
            }
        }, 180);
    }
    const options =
        value && !choices.some((item) => item.value === value.value)
            ? [value, ...choices]
            : choices;
    return (
        <div className="access-grant-field">
            <Combobox
                label={label}
                value={value?.value ?? ''}
                options={options.map((item) => ({
                    ...item,
                    label: item.detail
                        ? item.label + ' · ' + item.detail
                        : item.label,
                }))}
                placeholder={t('Choose')}
                onChange={(id) =>
                    onChange(
                        options.find((item) => String(item.value) === id) ??
                            null,
                    )
                }
                remote={{
                    onSearch: search,
                    pending,
                    emptyText: t(
                        error
                            ? 'Unable to load choices'
                            : 'No matching options',
                    ),
                }}
            />
        </div>
    );
}
