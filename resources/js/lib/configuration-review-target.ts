import { router } from '@inertiajs/react';

export type ConfigurationReviewTarget = {
    kind: 'tax' | 'payroll';
    entityId: number;
    versionId: number;
};

export function reviewTarget(url: string) {
    const target = new URL(url, 'http://workspace.invalid');
    const integer = (key: string) => {
        const value = target.searchParams.get(key);
        if (value === null || !/^[1-9][0-9]*$/.test(value)) return null;
        const id = Number(value);
        return Number.isSafeInteger(id) ? id : null;
    };
    const entityId = integer('entity');
    const versionId = integer('review_version');
    return entityId !== null && versionId !== null
        ? { entityId, versionId }
        : null;
}

export function closeReviewTarget(url: string) {
    const next = new URL(url, 'http://workspace.invalid');
    next.searchParams.delete('review_version');
    router.replace({
        url: next.pathname + next.search + next.hash,
        preserveState: true,
        preserveScroll: true,
    });
}

export function reviewTargetHref(
    work: string,
    target: ConfigurationReviewTarget,
) {
    const params = new URLSearchParams(
        target.kind === 'tax' ? { section: 'invoices' } : { view: 'estimates' },
    );
    params.set('entity', String(target.entityId));
    params.set('review_version', String(target.versionId));
    return work + (target.kind === 'tax' ? '/finance?' : '/payroll?') + params;
}
