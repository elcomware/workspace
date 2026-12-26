import { router } from '@inertiajs/react';
import type { Page } from '@inertiajs/core';
import type { Draft } from './document-brand';

export type DraftScope = { user: number; organization: number; member: number };

export type ParkedDraft = {
    scope: DraftScope;
    route: string;
    draft: Draft;
    recordId: string;
    revision: number;
    attempt: string | null;
    checkLibrary: boolean;
    source: string;
    section: number;
};

// One slot in this tab's running JS. Never use Inertia remember/history.state,
// sessionStorage, or localStorage for private document text.
let parked: ParkedDraft | null = null;

export function parkDraft(draft: ParkedDraft): void {
    parked = draft;
}

export function parkedDraft(scope: DraftScope): ParkedDraft | null {
    if (
        parked &&
        (parked.scope.user !== scope.user ||
            parked.scope.organization !== scope.organization ||
            parked.scope.member !== scope.member)
    ) {
        parked = null;
    }
    return parked;
}

export function clearParkedDraft(): void {
    parked = null;
}

function hasId(value: unknown, id: string | number): boolean {
    return (
        !!value && typeof value === 'object' && 'id' in value && value.id === id
    );
}

export function canRestoreDraft(page: Page, state: ParkedDraft): boolean {
    const fresh = page.props;
    if (
        page.component !== 'documents/index' ||
        !fresh.auth ||
        typeof fresh.auth !== 'object' ||
        !('user' in fresh.auth) ||
        !hasId(fresh.auth.user, state.scope.user) ||
        !hasId(fresh.organization, state.scope.organization) ||
        !hasId(fresh.me, state.scope.member) ||
        !fresh.entryOperations ||
        typeof fresh.entryOperations !== 'object' ||
        !(state.recordId
            ? 'update' in fresh.entryOperations &&
              fresh.entryOperations.update === true
            : 'create' in fresh.entryOperations &&
              fresh.entryOperations.create === true)
    )
        return false;

    if (!state.recordId) return true;
    if (!Array.isArray(fresh.records)) return false;
    const record: unknown = fresh.records.find((item: unknown) =>
        hasId(item, state.recordId),
    );
    if (
        !record ||
        typeof record !== 'object' ||
        !('revisions' in record) ||
        !Array.isArray(record.revisions)
    )
        return false;
    const latest: unknown = record.revisions[0];
    return (
        !!latest &&
        typeof latest === 'object' &&
        'number' in latest &&
        latest.number === state.revision
    );
}

if (typeof window !== 'undefined') {
    router.on('navigate', ({ detail: { page } }) => {
        if (!parked) return;
        const { auth, workspace } = page.props;
        if (
            auth?.user?.id !== parked.scope.user ||
            (workspace?.currentOrganization &&
                workspace.currentOrganization.id !==
                    parked.scope.organization) ||
            (workspace?.currentOrganization &&
                !workspace.capabilities?.includes(
                    parked.recordId
                        ? 'documents.entries.update'
                        : 'documents.entries.create',
                ))
        ) {
            clearParkedDraft();
        }
    });
}
