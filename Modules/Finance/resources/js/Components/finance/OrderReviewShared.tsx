import { X } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/design-system/Button';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { useT } from '@/lib/i18n';
import '@Modules/Finance/resources/css/order-review-workbench.css';

export async function orderReviewJson<T>(
    url: string,
    signal?: AbortSignal,
    body?: object,
): Promise<T> {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));
    const response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        credentials: 'same-origin',
        cache: 'no-store',
        signal,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    if (!response.ok) {
        if (response.status === 422) {
            const x = (await response.json()) as {
                errors?: Record<string, string[]>;
            };
            throw new Error(Object.values(x.errors ?? {})[0]?.[0] ?? '');
        }
        throw new Error('');
    }
    return response.json() as Promise<T>;
}
export function OrderReviewModal({
    title,
    close,
    children,
    busy = false,
}: {
    title: string;
    close: () => void;
    children: ReactNode;
    busy?: boolean;
}) {
    const { t } = useT();
    return (
        <NativeModalFrame
            aria-label={title}
            className="fr-review-dialog"
            onRequestClose={() => {
                if (!busy) close();
            }}
        >
            <div className="fr-review-modal-head">
                <h2>{title}</h2>
                <Button
                    variant="icon"
                    onClick={close}
                    disabled={busy}
                    aria-label={t('Close')}
                >
                    <X size={18} />
                </Button>
            </div>
            {children}
        </NativeModalFrame>
    );
}
