import { Button } from '@/components/design-system/Button';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { CalendarDays, CalendarPlus, RefreshCw } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

type Target = {
    id: number;
    version: number;
    title: string;
    date: string;
    timezone: string | null;
    startUtc: string | null;
    endUtc: string | null;
};
type Connection = {
    state:
        | 'disabled'
        | 'not_configured'
        | 'disconnected'
        | 'connecting'
        | 'connected'
        | 'reauthorization_required';
    calendar:
        | 'not_available'
        | 'not_created'
        | 'setup_pending'
        | 'creating'
        | 'ready'
        | 'review_needed';
    generation: number | null;
    canDisconnect: boolean;
};
type Receipt = {
    occurrence: number;
    version: number;
    state:
        | 'not_shared'
        | 'pending'
        | 'sending'
        | 'sent'
        | 'changed'
        | 'cancelled'
        | 'review_needed'
        | 'unavailable';
    canShare: boolean;
    sentVersion: number | null;
};
type Batch = { generation: number | null; items: Receipt[] };
type Action = 'connect' | 'create' | 'disconnect';
const states = {
    disabled: 'Calendar sharing off',
    not_configured: 'Setup unavailable',
    disconnected: 'Not connected',
    connecting: 'Consent pending',
    connected: 'Connected',
    reauthorization_required: 'Sign-in required',
} as const;
const destinations = {
    not_available: 'Calendar unavailable',
    not_created: 'Calendar not created',
    setup_pending: 'Creation pending',
    creating: 'Creating calendar',
    ready: 'Calendar ready',
    review_needed: 'Review needed',
} as const;
const receipts = {
    not_shared: 'Not shared',
    pending: 'Waiting to send',
    sending: 'Sending',
    sent: 'Sent to Google',
    changed: 'Changes not shared',
    cancelled: 'Local sharing cancelled',
    review_needed: 'Review needed',
    unavailable: 'Calendar unavailable',
} as const;
const positive = (v: unknown): v is number =>
    typeof v === 'number' && Number.isSafeInteger(v) && v > 0;
const record = (v: unknown): v is Record<string, unknown> =>
    typeof v === 'object' && v !== null && !Array.isArray(v);
const known = (v: unknown, choices: object): v is string =>
    typeof v === 'string' && Object.hasOwn(choices, v);
function connectionData(v: unknown): Connection {
    if (
        !record(v) ||
        v.provider !== 'google_calendar' ||
        !known(v.state, states) ||
        !known(v.calendar, destinations) ||
        (v.generation !== null && !positive(v.generation)) ||
        typeof v.canDisconnect !== 'boolean'
    )
        throw new Error();
    return v as unknown as Connection;
}
function batchData(v: unknown, selected: number): Batch {
    if (
        !record(v) ||
        (v.generation !== null && !positive(v.generation)) ||
        !Array.isArray(v.items) ||
        v.items.length > 1
    )
        throw new Error();
    for (const row of v.items) {
        if (
            !record(row) ||
            row.occurrence !== selected ||
            !positive(row.version) ||
            !known(row.state, receipts) ||
            typeof row.canShare !== 'boolean' ||
            (row.sentVersion !== null && !positive(row.sentVersion))
        )
            throw new Error();
    }
    return v as unknown as Batch;
}
function csrf() {
    return decodeURIComponent(
        document.cookie
            .split('; ')
            .find((p) => p.startsWith('XSRF-TOKEN='))
            ?.slice(11) ?? '',
    );
}
function request(url: string, options: RequestInit = {}) {
    const headers = new Headers(options.headers);
    headers.set('Accept', 'application/json');
    if (options.body) {
        headers.set('Content-Type', 'application/json');
        headers.set('X-XSRF-TOKEN', csrf());
    }
    return fetch(url, {
        ...options,
        credentials: 'same-origin',
        cache: 'no-store',
        redirect: 'error',
        headers,
    });
}
function jsonBody(payload: object, method = 'POST'): RequestInit {
    return { method, body: JSON.stringify(payload) };
}
export function useCalendarSharing(slug: string, available: boolean) {
    const base =
        '/work/' +
        encodeURIComponent(slug) +
        '/integrations/connections/google-calendar';
    const [status, setStatus] = useState<{
        base: string;
        connection: Connection;
    } | null>(null);
    const connection =
        available && status?.base === base ? status.connection : null;
    const [connectionError, setConnectionError] = useState(false);
    const [selection, setSelection] = useState<{
        base: string;
        target: Target;
    } | null>(null);
    const target =
        available && selection?.base === base ? selection.target : null;
    const [tick, setTick] = useState(0);
    useEffect(() => {
        const abort = new AbortController();
        if (!available) return;
        setStatus(null);
        setConnectionError(false);
        void request(base, { signal: abort.signal })
            .then(async (r) => {
                if (!r.ok) throw new Error();
                const v = connectionData(await r.json());
                if (!abort.signal.aborted) setStatus({ base, connection: v });
            })
            .catch(() => {
                if (!abort.signal.aborted) setConnectionError(true);
            });
        return () => abort.abort();
    }, [base, available, tick]);
    useEffect(() => {
        setSelection(null);
    }, [base, available]);
    return {
        available,
        base,
        connection,
        connectionError,
        refresh: () => {
            setStatus(null);
            setTick((x) => x + 1);
        },
        target,
        choose: (next: Target | null) =>
            setSelection(next ? { base, target: next } : null),
        canChoose:
            available &&
            !!connection &&
            (connection.calendar === 'ready' ||
                connection.calendar === 'review_needed'),
    };
}
type Calendar = ReturnType<typeof useCalendarSharing>;
export function CalendarTaskAction({
    calendar,
    target,
    compact = false,
}: {
    calendar: Calendar;
    target: Target;
    compact?: boolean;
}) {
    const { t } = useT();
    if (
        !calendar.canChoose ||
        !positive(target.id) ||
        !positive(target.version)
    )
        return null;
    return (
        <Button
            size="sm"
            variant="ghost"
            title={t('Google Calendar for this task')}
            aria-label={t('Google Calendar for :task', { task: target.title })}
            onClick={() => calendar.choose(target)}
        >
            <CalendarPlus size={14} aria-hidden="true" />
            {!compact && t('Google Calendar')}
        </Button>
    );
}
export function PersonalCalendarSharing({ calendar }: { calendar: Calendar }) {
    const { t } = useT();
    const [confirmation, setConfirmation] = useState<{
        action: Action;
        scope: string;
    } | null>(null);
    const [busy, setBusy] = useState(false);
    const lock = useRef(false);
    const [error, setError] = useState(false);
    const connection = calendar.connection;
    const confirmationScope = [
        calendar.base,
        connection?.state,
        connection?.calendar,
        connection?.generation,
    ].join(':');
    const currentScope = useRef(confirmationScope);
    currentScope.current = confirmationScope;
    useEffect(
        () => () => {
            currentScope.current = '';
        },
        [],
    );
    useEffect(() => {
        setConfirmation(null);
        setError(false);
    }, [calendar.base, calendar.available]);
    if (!calendar.available)
        return (
            <Panel
                className="pw-calendar-connection"
                title={t('Google Calendar')}
            >
                <strong className="pw-calendar-state">
                    {t('Calendar unavailable')}
                </strong>
                <p className="pw-row-meta">
                    {t('Calendar sharing needs setup by your administrator.')}
                </p>
            </Panel>
        );
    const canConnect =
        connection !== null &&
        connection.calendar !== 'review_needed' &&
        ['disconnected', 'connecting', 'reauthorization_required'].includes(
            connection.state,
        );
    const canCreate =
        connection?.state === 'connected' &&
        positive(connection.generation) &&
        ['not_created', 'setup_pending'].includes(connection.calendar);
    const allowed = (action: Action) =>
        action === 'connect'
            ? canConnect
            : action === 'create'
              ? canCreate
              : connection?.canDisconnect === true;
    const shownConfirmation =
        confirmation?.scope === confirmationScope &&
        allowed(confirmation.action)
            ? confirmation.action
            : null;
    const chooseAction = (action: Action) =>
        setConfirmation({ action, scope: confirmationScope });
    const label = (action: Action) =>
        action === 'connect'
            ? connection?.state === 'disconnected'
                ? 'Connect Google Calendar'
                : 'Reconnect Google Calendar'
            : action === 'create'
              ? connection?.calendar === 'setup_pending'
                  ? 'Resume calendar creation'
                  : 'Create task calendar'
              : 'Disconnect Google Calendar';
    async function perform(action: Action) {
        if (lock.current || shownConfirmation !== action || !allowed(action))
            return;
        lock.current = true;
        setBusy(true);
        setError(false);
        try {
            if (action === 'connect') {
                const response = await request(calendar.base + '/connect', {
                    ...jsonBody({ confirmed: true }),
                    headers: { 'X-Inertia': 'true' },
                });
                const location = response.headers.get('X-Inertia-Location');
                if (response.status !== 409 || !location) throw new Error();
                const url = new URL(location);
                if (
                    url.origin !== 'https://accounts.google.com' ||
                    url.pathname !== '/o/oauth2/v2/auth' ||
                    url.username ||
                    url.password ||
                    url.hash
                )
                    throw new Error();
                if (currentScope.current === confirmationScope)
                    window.location.assign(url.href);
                return;
            }
            const response = await request(
                action === 'create'
                    ? calendar.base + '/provision'
                    : calendar.base,
                action === 'create'
                    ? jsonBody({
                          confirmed: true,
                          generation: connection?.generation,
                      })
                    : jsonBody({ confirmed: true }, 'DELETE'),
            );
            if (!response.ok && response.status !== 409) throw new Error();
            if (response.status === 409) setError(true);
        } catch {
            setError(true);
        } finally {
            lock.current = false;
            setBusy(false);
            setConfirmation(null);
            calendar.refresh();
        }
    }
    const details =
        shownConfirmation === 'connect'
            ? connection?.state === 'disconnected'
                ? 'Allow Google Calendar access only. No calendar or task is created.'
                : 'Reconnecting invalidates the previous local permission and destination. Existing Google events are not removed.'
            : shownConfirmation === 'create'
              ? 'Create one private Workspace task calendar. No tasks will be shared automatically.'
              : 'Stop local sharing and remove saved permission. Existing Google events are not removed.';
    return (
        <>
            <Panel
                className="pw-calendar-connection"
                title={
                    <>
                        <span className="v-icon-tile is-sm" aria-hidden="true">
                            <CalendarDays size={18} />
                        </span>
                        {t('Google Calendar')}
                        <HelpTip
                            label={t('Google Calendar')}
                            ariaLabel={t('Google Calendar help')}
                        >
                            {t(
                                'Calendar sharing is optional. Each occurrence must be confirmed separately.',
                            )}
                        </HelpTip>
                    </>
                }
                actions={
                    <Button
                        size="sm"
                        variant="ghost"
                        disabled={busy}
                        onClick={calendar.refresh}
                        aria-label={t('Refresh calendar status')}
                    >
                        <RefreshCw size={15} aria-hidden="true" />
                    </Button>
                }
            >
                <div className="pw-toolbar">
                    <div className="pw-small-row" role="status">
                        {connection ? (
                            <>
                                <strong
                                    className="pw-calendar-state"
                                    data-tone={
                                        connection.calendar === 'review_needed'
                                            ? 'warning'
                                            : connection.calendar === 'ready'
                                              ? 'good'
                                              : 'neutral'
                                    }
                                >
                                    {t(states[connection.state])}
                                </strong>
                                <small>
                                    {t(destinations[connection.calendar])}
                                </small>
                            </>
                        ) : (
                            <small>
                                {t(
                                    calendar.connectionError
                                        ? 'Calendar status unavailable'
                                        : 'Loading',
                                )}
                            </small>
                        )}
                    </div>
                    {!shownConfirmation && (
                        <div className="pw-small-row">
                            {canConnect && (
                                <Button
                                    size="sm"
                                    variant="secondary"
                                    onClick={() => chooseAction('connect')}
                                >
                                    {t(label('connect'))}
                                </Button>
                            )}
                            {canCreate && (
                                <Button
                                    size="sm"
                                    variant="secondary"
                                    onClick={() => chooseAction('create')}
                                >
                                    {t(label('create'))}
                                </Button>
                            )}
                            {connection?.canDisconnect && (
                                <Button
                                    size="sm"
                                    onClick={() => chooseAction('disconnect')}
                                >
                                    {t(label('disconnect'))}
                                </Button>
                            )}
                        </div>
                    )}
                </div>
                {connection?.state === 'disabled' && (
                    <p className="pw-row-meta">
                        {t(
                            'Calendar sharing is off. Ask your administrator to enable it.',
                        )}
                    </p>
                )}
                {connection?.state === 'not_configured' && (
                    <p className="pw-row-meta">
                        {t(
                            'Calendar sharing needs setup by your administrator.',
                        )}
                    </p>
                )}
                {connection?.state === 'disconnected' &&
                    connection.calendar !== 'review_needed' && (
                        <p className="pw-row-meta">
                            {t(
                                'Connect Google Calendar to share individual tasks after confirmation.',
                            )}
                        </p>
                    )}
                {connection?.state === 'connected' &&
                    connection.calendar === 'not_created' && (
                        <p className="pw-row-meta">
                            {t(
                                'Create a private task calendar before sharing.',
                            )}
                        </p>
                    )}
                {connection?.calendar === 'review_needed' && (
                    <p className="pw-row-meta">
                        {t(
                            'Check your Google Calendar separately. A prior operation may have created a calendar; no new calendar will be created automatically.',
                        )}
                    </p>
                )}
                {connection?.calendar === 'ready' && (
                    <p className="pw-row-meta">
                        {t('Choose a personal task to share one occurrence.')}
                    </p>
                )}
                {shownConfirmation && (
                    <div className="pw-form">
                        <p>{t(details)}</p>
                        <div className="pw-small-row">
                            <Button
                                size="sm"
                                variant="primary"
                                loading={busy}
                                onClick={() => void perform(shownConfirmation)}
                            >
                                {t(label(shownConfirmation))}
                            </Button>
                            <Button
                                size="sm"
                                disabled={busy}
                                onClick={() => setConfirmation(null)}
                            >
                                {t('Cancel')}
                            </Button>
                        </div>
                    </div>
                )}
                {error && (
                    <p className="pw-error" role="alert">
                        {t(
                            'Calendar action could not be confirmed. Check the current status before trying again.',
                        )}
                    </p>
                )}
            </Panel>
            {calendar.target && (
                <CalendarOccurrenceDialog
                    key={
                        calendar.base +
                        ':' +
                        calendar.target.id +
                        ':' +
                        calendar.target.version
                    }
                    calendar={calendar}
                    target={calendar.target}
                />
            )}
        </>
    );
}
function timedRange(locale: string, target: Target): string | null {
    if (!target.startUtc || !target.endUtc) return null;
    const start = new Date(target.startUtc);
    const end = new Date(target.endUtc);
    if (
        !Number.isFinite(start.getTime()) ||
        !Number.isFinite(end.getTime()) ||
        start >= end
    )
        return null;
    // The actual UTC instants, not the planned civil date, determine the displayed range.
    // A legacy unsupported zone can still be displayed exactly in UTC.
    for (const zone of [target.timezone ?? 'UTC', 'UTC']) {
        try {
            const fmt = new Intl.DateTimeFormat(locale, {
                timeZone: zone,
                day: 'numeric',
                month: 'short',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
            });
            const range =
                typeof fmt.formatRange === 'function'
                    ? fmt.formatRange(start, end)
                    : fmt.format(start) + ' – ' + fmt.format(end);
            return range + ' · ' + zone;
        } catch {
            // Try the exact UTC representation.
        }
    }
    return null;
}
function CalendarOccurrenceDialog({
    calendar,
    target,
}: {
    calendar: Calendar;
    target: Target;
}) {
    const { t } = useT();
    const f = useFormat();
    const timing =
        target.startUtc === null && target.endUtc === null
            ? f.date(target.date) + ' · ' + t('All day')
            : timedRange(f.locale, target);
    const ref = useRef<HTMLDialogElement>(null);
    const [batch, setBatch] = useState<Batch | null>(null);
    const [busy, setBusy] = useState(false);
    const [confirm, setConfirm] = useState(false);
    const [failed, setFailed] = useState(false);
    const [tick, setTick] = useState(0);
    const lock = useRef(false);
    useEffect(() => {
        const dialog = ref.current;
        dialog?.showModal();
        return () => dialog?.close();
    }, []);
    useEffect(() => {
        const abort = new AbortController();
        setBatch(null);
        setFailed(false);
        setConfirm(false);
        void request(calendar.base + '/occurrences/status', {
            ...jsonBody({ occurrences: [target.id] }),
            signal: abort.signal,
        })
            .then(async (r) => {
                if (!r.ok) throw new Error();
                const v = batchData(await r.json(), target.id);
                if (!abort.signal.aborted) setBatch(v);
            })
            .catch(() => {
                if (!abort.signal.aborted) setFailed(true);
            });
        return () => abort.abort();
    }, [calendar.base, target.id, target.version, tick]);
    const receipt = batch?.items[0];
    const matches = receipt?.version === target.version;
    const canShare =
        timing !== null &&
        !!receipt &&
        matches &&
        receipt.canShare &&
        positive(batch?.generation) &&
        calendar.connection?.state === 'connected' &&
        calendar.connection.calendar === 'ready' &&
        calendar.connection.generation === batch.generation;
    async function share() {
        if (!canShare || !confirm || lock.current) return;
        lock.current = true;
        setBusy(true);
        setFailed(false);
        try {
            const response = await request(
                calendar.base + '/occurrences/' + target.id + '/share',
                jsonBody({
                    generation: batch?.generation,
                    version: target.version,
                    confirmed: true,
                }),
            );
            if (!response.ok && response.status !== 409) throw new Error();
            const next = batchData(await response.json(), target.id);
            setBatch(next);
            if (response.status === 409) setFailed(true);
        } catch {
            // Do not show guessed pending/sent status after an ambiguous request.
            setBatch(null);
            setFailed(true);
        } finally {
            lock.current = false;
            setBusy(false);
            setConfirm(false);
        }
    }
    return (
        <dialog
            ref={ref}
            className="pw-dialog pw-calendar-dialog"
            aria-label={t('Share one calendar occurrence')}
            onCancel={(e) => {
                e.preventDefault();
                if (!busy) calendar.choose(null);
            }}
        >
            <div className="pw-form">
                <div className="pw-toolbar">
                    <h2>{t('Share one calendar occurrence')}</h2>
                    <Button
                        size="sm"
                        disabled={busy}
                        onClick={() => calendar.choose(null)}
                    >
                        {t('Close')}
                    </Button>
                </div>
                <div className="pw-calendar-target">
                    <strong>{target.title}</strong>
                    <small>{timing ?? t('Task unavailable')}</small>
                </div>
                <div className="pw-toolbar" role="status">
                    <strong
                        className="pw-calendar-state"
                        data-tone={
                            receipt?.state === 'sent'
                                ? 'good'
                                : receipt?.state === 'review_needed'
                                  ? 'warning'
                                  : receipt?.state === 'pending' ||
                                      receipt?.state === 'sending'
                                    ? 'info'
                                    : 'neutral'
                        }
                    >
                        {receipt
                            ? t(receipts[receipt.state])
                            : t(
                                  failed
                                      ? 'Calendar status unavailable'
                                      : batch
                                        ? 'Task unavailable'
                                        : 'Loading',
                              )}
                    </strong>
                    <Button
                        size="sm"
                        disabled={busy}
                        onClick={() => setTick((n) => n + 1)}
                    >
                        <RefreshCw size={14} aria-hidden="true" />
                        {t('Refresh status')}
                    </Button>
                </div>
                {receipt && !matches && (
                    <p role="alert">
                        {t(
                            'This task changed. Reopen it to review the current version before sharing.',
                        )}
                    </p>
                )}
                {receipt?.state === 'sent' && (
                    <p>
                        {t(
                            'This version has a verified local delivery receipt. Later changes require a new confirmation.',
                        )}
                    </p>
                )}
                {receipt?.state === 'review_needed' && (
                    <p>
                        {t(
                            'Delivery was not confirmed. Check Google Calendar independently before requesting help. No automatic resend.',
                        )}
                    </p>
                )}
                {canShare && (
                    <>
                        <p>
                            {t(
                                'Only the date or time of this occurrence and the neutral title “Workspace task” are shared. Other repeats and private details stay here.',
                            )}{' '}
                            <HelpTip
                                label={t('What is shared?')}
                                ariaLabel={t('What is shared?')}
                            >
                                {t(
                                    'Editing, skipping or disconnecting does not delete an event already sent to Google.',
                                )}
                            </HelpTip>
                        </p>
                        {!confirm ? (
                            <Button
                                variant="primary"
                                onClick={() => setConfirm(true)}
                            >
                                {t(
                                    receipt?.state === 'pending'
                                        ? 'Resume this pending share'
                                        : 'Share this occurrence',
                                )}
                            </Button>
                        ) : (
                            <div className="pw-small-row">
                                <Button
                                    variant="primary"
                                    loading={busy}
                                    onClick={() => void share()}
                                >
                                    {t('Confirm sharing')}
                                </Button>
                                <Button
                                    disabled={busy}
                                    onClick={() => setConfirm(false)}
                                >
                                    {t('Cancel')}
                                </Button>
                            </div>
                        )}
                    </>
                )}
                {failed && (
                    <p role="alert" className="pw-error">
                        {t(
                            'Calendar action could not be confirmed. Check the current status before trying again.',
                        )}
                    </p>
                )}
            </div>
        </dialog>
    );
}
