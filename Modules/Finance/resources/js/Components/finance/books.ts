import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useFormat } from '@/lib/format';

/** Shows an exact decimal string (never a float sum) in the entity currency. */
export function useMoney(currency: string) {
    const f = useFormat();

    return (value: string | number | null | undefined, digits?: number) =>
        value === null || value === undefined || value === ''
            ? '—'
            : f.money(Number(value), currency, digits ?? 0);
}

export const isZero = (value: string) => Number(value) === 0;

/** A link inside the Finance workspace that keeps the chosen legal entity. */
export function financeUrl(
    base: string,
    entityId: number,
    section: string,
    extra: Record<string, string | number | null | undefined> = {},
) {
    const q = new URLSearchParams({ section, entity: String(entityId) });
    for (const [k, v] of Object.entries(extra))
        if (v !== null && v !== undefined && v !== '') q.set(k, String(v));

    return base + '?' + q.toString();
}

type Errors = Record<string, string>;

/** Sends a change to the server and keeps the plain-words error to show next to the form. */
export function useSend(base: string, entityId: number) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    function send(
        method: 'post' | 'put',
        path: string,
        data: Record<string, unknown>,
        done?: () => void,
    ) {
        setBusy(true);
        setError('');
        router[method](base + path, { ...data, entity: entityId } as never, {
            preserveScroll: true,
            onError: (e: Errors) =>
                setError(
                    Object.values(e)[0] ??
                        'This could not be saved. Try again.',
                ),
            onSuccess: () => done?.(),
            onFinish: () => setBusy(false),
        });
    }

    return { send, busy, error, setError };
}
