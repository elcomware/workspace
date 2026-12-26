import { useEffect, useState } from 'react';
import { ChevronLeft, ChevronRight, History } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';

const actions = {
    'role.created': 'Role created',
    'role.permissions_synced': 'Permissions updated',
    'role.canonical_permissions_updated': 'Permissions updated',
    'role.assigned': 'Role assigned',
    'role.revoked': 'Assignment ended',
    'member.status_updated': 'Member status updated',
    'member.password_reset_requested': 'Password reset email requested.',
    'member.password_reset_sent': 'Password reset email sent',
} as const;

const statusLabels = {
    active: 'Staff account active',
    invited: 'Staff account invited',
    suspended: 'Staff account suspended',
} as const;
type Event = {
    id: number;
    action: keyof typeof actions;
    actor: string | null;
    occurredAt: string;
    reason: string | null;
    fromStatus: keyof typeof statusLabels | null;
    toStatus: keyof typeof statusLabels | null;
    addedCount: number | null;
    removedCount: number | null;
};
type Result = { events: Event[]; page: number; hasMore: boolean };

/** Loaded only when opened. Unmounting or changing records cancels the previous request. */
export function AccessEventHistory({ path }: { path: string }) {
    const { t } = useT();
    const format = useFormat();
    const [page, setPage] = useState(1);
    const [retry, setRetry] = useState(0);
    const [result, setResult] = useState<Result | null>(null);
    const [error, setError] = useState(false);
    useEffect(() => {
        const controller = new AbortController();
        fetch(path + '?page=' + page, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            signal: controller.signal,
            cache: 'no-store',
        })
            .then((response) => {
                if (!response.ok) throw new Error('history');
                return response.json() as Promise<Result>;
            })
            .then((data) => {
                if (!controller.signal.aborted) setResult(data);
            })
            .catch(() => {
                if (!controller.signal.aborted) setError(true);
            });
        return () => controller.abort();
    }, [path, page, retry]);

    function changePage(next: number) {
        setResult(null);
        setError(false);
        setPage(next);
    }

    return (
        <section
            aria-label={t('Access history')}
            className="access-event-history"
        >
            {error ? (
                <div role="alert">
                    <p>{t('Unable to load access history.')}</p>
                    <Button
                        size="sm"
                        onClick={() => {
                            setError(false);
                            setRetry((value) => value + 1);
                        }}
                    >
                        {t('Retry')}
                    </Button>
                </div>
            ) : !result ? (
                <p role="status">{t('Loading…')}</p>
            ) : (
                <>
                    {result.events.length === 0 && (
                        <p>{t('No recorded changes.')}</p>
                    )}
                    <ol>
                        {result.events.map((event) => (
                            <li key={event.id}>
                                <History size={17} aria-hidden="true" />
                                <div>
                                    <strong>{t(actions[event.action])}</strong>
                                    <small>
                                        {event.actor ?? t('System')} ·{' '}
                                        {format.dateTime(event.occurredAt)}
                                    </small>
                                    {(event.addedCount !== null ||
                                        event.removedCount !== null) && (
                                        <small>
                                            {t(':count added', {
                                                count: format.number(
                                                    event.addedCount ?? 0,
                                                ),
                                            })}{' '}
                                            ·{' '}
                                            {t(':count removed', {
                                                count: format.number(
                                                    event.removedCount ?? 0,
                                                ),
                                            })}
                                        </small>
                                    )}
                                    {event.fromStatus && event.toStatus && (
                                        <small>
                                            {t(statusLabels[event.fromStatus])}{' '}
                                            → {t(statusLabels[event.toStatus])}
                                        </small>
                                    )}
                                    {event.reason && <p>{event.reason}</p>}
                                </div>
                            </li>
                        ))}
                    </ol>
                    {(result.page > 1 || result.hasMore) && (
                        <div className="access-event-pagination">
                            <Button
                                size="sm"
                                variant="ghost"
                                disabled={page <= 1}
                                onClick={() => changePage(page - 1)}
                                aria-label={t('Previous page')}
                            >
                                <ChevronLeft size={16} />
                            </Button>
                            <span>{format.number(page)}</span>
                            <Button
                                size="sm"
                                variant="ghost"
                                disabled={!result.hasMore}
                                onClick={() => changePage(page + 1)}
                                aria-label={t('Next page')}
                            >
                                <ChevronRight size={16} />
                            </Button>
                        </div>
                    )}
                </>
            )}
        </section>
    );
}
