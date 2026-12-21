import { type Formatter } from '@/lib/format';

import { router } from '@inertiajs/react';
import type { DeliveryProps, Lane, Stage, Task } from './types';

export type View = 'projects' | 'board' | 'control' | 'client' | 'mine';
export const lanes: Lane[] = [
    'Backlog',
    'To do',
    'In progress',
    'Review',
    'Done',
];
export const phases: Stage[] = ['Discover', 'Develop', 'Deploy', 'Complete'];
export const priorities: Task['priority'][] = ['Low', 'Medium', 'High'];

export type Desk = DeliveryProps & {
    view: View;
    id: string;
    base: string;
    /** posts to a desk endpoint; resolves true, or the first validation message */
    send: (
        path: string,
        data: Record<string, unknown>,
    ) => Promise<boolean | string>;
};

export function makeSend(base: string) {
    return (path: string, data: Record<string, unknown>) =>
        new Promise<boolean | string>((resolve) => {
            router.post(base + path, data as never, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => resolve(true),
                onError: (errors) => resolve(Object.values(errors)[0] ?? false),
                onCancel: () => resolve(false),
            });
        });
}

export const isLate = (t: Task, today: string) =>
    t.status !== 'Done' && !!t.due && t.due < today;

export const date = (formatter: Formatter, iso: string, _year = false) =>
    iso ? formatter.date(iso) : 'No due date';
export const safeLink = (url: string) => {
    try {
        const resolved = new URL(url, location.origin);
        return ['https:', 'http:'].includes(resolved.protocol) &&
            ((url.startsWith('/') &&
                !url.startsWith('//') &&
                resolved.origin === location.origin) ||
                /^https?:\/\//i.test(url))
            ? resolved.href
            : null;
    } catch {
        return null;
    }
};
