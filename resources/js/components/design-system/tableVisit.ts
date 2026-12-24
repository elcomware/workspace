import { router } from '@inertiajs/react';
import type { DataQuery } from './DataTable';
export function tableVisit(url: string, query: DataQuery, only: string[]) {
    const target = new URL(url, window.location.origin);
    target.searchParams.delete('open');
    target.searchParams.set('table', JSON.stringify(query));
    router.get(
        target.toString(),
        {},
        { only, preserveScroll: true, preserveState: true, replace: true },
    );
}
