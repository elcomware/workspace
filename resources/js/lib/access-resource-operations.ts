const labels: Record<string, string> = {
    view: 'View',
    create: 'Create',
    update: 'Update',
    move: 'Move',
    close: 'Close lead',
    import: 'Import',
    follow_up: 'Follow-up',
    log: 'Log activity',
    draft: 'Draft document',
    share: 'Share',
    decline: 'Decline',
    delete: 'Delete',
    approve: 'Approve',
    confirm: 'Confirm',
    accept: 'Accept',
    cancel: 'Cancel',
    export: 'Export',
    suspend: 'Suspend',
    resume: 'Resume',
    reactivate: 'Reactivate',
    request_reset: 'Request reset',
    hold: 'Hold',
    release: 'Release',
    issue: 'Invite',
    revoke: 'Revoke',
    revoke_binding: 'Revoke binding',
    manage: 'Manage',
    '*': '*',
};

/** The backend's registered operations are the source of columns, not a fixed CRUD list. */
export function accessOperationColumns(
    resources: { operations: Record<string, unknown> }[],
): [string, string][] {
    const keys = new Set(
        resources.flatMap((row) => Object.keys(row.operations)),
    );
    const known = Object.keys(labels).filter(
        (key) => keys.has(key) && key !== 'manage' && key !== '*',
    );
    const unknown = [...keys].filter((key) => !(key in labels)).sort();
    const aliases = ['manage', '*'].filter((key) => keys.has(key));
    return [...known, ...unknown, ...aliases].map((key) => [
        key,
        labels[key] ?? key,
    ]);
}
