import { Button } from '@/components/design-system/Button';
import { StatusChip } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { X } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import {
    params,
    reviewedRequest,
    type Activation,
    type ActivationState,
    type VersionSelection,
} from './reviewed-payroll';

export function PayrollVersionUse({
    base,
    entity,
    today,
    version,
    closed,
}: {
    base: string;
    entity: { id: number; name: string };
    today: string;
    version: VersionSelection;
    closed: (changed: boolean) => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const target =
        base +
        '/estimate-setup/' +
        version.kind +
        '/' +
        version.id +
        '/internal-use';
    const dialog = useRef<HTMLDialogElement>(null);
    const id = useId();
    const [state, setState] = useState<ActivationState>();
    const [start, setStart] = useState('');
    const [end, setEnd] = useState('');
    const [confirm, setConfirm] = useState<'activate' | 'revoke'>();
    const [busy, setBusy] = useState(false);
    const [changed, setChanged] = useState(false);
    const [error, setError] = useState('');
    const [reload, refresh] = useState(0);
    useEffect(() => {
        const el = dialog.current;
        el?.showModal();
        return () => el?.close();
    }, []);
    useEffect(() => {
        const abort = new AbortController();
        void reviewedRequest<ActivationState>(
            target + params({ entity: entity.id }),
            {
                signal: abort.signal,
            },
        ).then(
            (next) => {
                if (!abort.signal.aborted) {
                    setState(next);
                    setStart(next.fiscalYear?.startsOn ?? '');
                    setEnd('');
                }
            },
            (cause: unknown) => {
                if (!abort.signal.aborted)
                    setError(
                        cause instanceof Error
                            ? cause.message
                            : 'Payroll estimates are unavailable.',
                    );
            },
        );
        return () => abort.abort();
    }, [target, entity.id, reload]);
    const activation = state?.activation;
    const year = state?.fiscalYear;
    const from = activation?.fiscalYearStartsOn ?? year?.start;
    const to = activation?.fiscalYearEndsOn ?? year?.end;
    const first = year?.startsOn;
    const last = year && [year.end, version.effectiveTo ?? year.end].sort()[0];
    const canSetDates = !!first && !!last && first <= last;
    async function save() {
        if (busy || !confirm) return;
        setBusy(true);
        setError('');
        try {
            const data = await reviewedRequest<{ activation: Activation }>(
                target + '/' + confirm,
                {
                    body: {
                        entity: entity.id,
                        ...(confirm === 'activate'
                            ? { starts_on: start, ends_on: end }
                            : {}),
                    },
                },
            );
            setState(
                (old) =>
                    old && {
                        ...old,
                        canActivate: false,
                        activation: data.activation,
                    },
            );
            setChanged(true);
            setConfirm(undefined);
        } catch (cause) {
            setState(undefined);
            setConfirm(undefined);
            setError(
                cause instanceof Error
                    ? cause.message
                    : 'Payroll estimates are unavailable.',
            );
        } finally {
            setBusy(false);
        }
    }
    return createPortal(
        <dialog
            ref={dialog}
            className="payroll-version-dialog"
            aria-labelledby={id}
            onCancel={(event) => {
                event.preventDefault();
                if (!busy) closed(changed);
            }}
        >
            <header className="payroll-reviewed-line">
                <div>
                    <h2 id={id}>{t('Use for payroll estimates')}</h2>
                    <p>
                        {entity.name} · {version.label}{' '}
                        <HelpTip label={t('About activation')}>
                            {t(
                                'Activation requires a current approved review. The author and requester cannot activate it.',
                            )}
                        </HelpTip>
                    </p>
                </div>
                <Button
                    variant="icon"
                    size="sm"
                    aria-label={t('Close')}
                    onClick={() => closed(changed)}
                    disabled={busy}
                >
                    <X size={16} aria-hidden="true" />
                </Button>
            </header>
            <p>
                {t('Fiscal year')}:{' '}
                {from && to
                    ? `${f.date(from)} – ${f.date(to)}`
                    : state && t('Fiscal year not recorded')}
            </p>
            {!error && !state && (
                <p role="status">{t('Loading estimate settings…')}</p>
            )}
            {error && (
                <div>
                    <p role="alert">{t(error)}</p>
                    <Button
                        size="sm"
                        onClick={() => {
                            setError('');
                            refresh((n) => n + 1);
                        }}
                    >
                        {t('Refresh')}
                    </Button>
                </div>
            )}
            {activation && (
                <div className="payroll-reviewed-line">
                    <StatusChip
                        value={t(
                            activation.revokedAt
                                ? 'Revoked'
                                : activation.startsOn > today
                                  ? 'Scheduled'
                                  : activation.endsOn < today
                                    ? 'Ended'
                                    : 'Activated',
                        )}
                    />
                    <span>
                        {f.date(activation.startsOn)} –{' '}
                        {f.date(activation.endsOn)}
                    </span>
                    {!activation.revokedAt && (
                        <Button
                            size="sm"
                            onClick={() => setConfirm('revoke')}
                            disabled={busy || !!confirm}
                        >
                            {t('Revoke use')}
                        </Button>
                    )}
                </div>
            )}
            {!activation && state && (!state.canActivate || !canSetDates) && (
                <p>
                    {t(
                        year && !canSetDates
                            ? 'Select a fiscal year that covers this version.'
                            : 'Activation is not available for this version.',
                    )}
                </p>
            )}
            {!activation && state?.canActivate && canSetDates && (
                <form
                    className="payroll-estimate-form"
                    onSubmit={(e) => {
                        e.preventDefault();
                        setConfirm('activate');
                    }}
                >
                    <fieldset disabled={busy || !!confirm}>
                        <label>
                            {t('Effective from')}
                            <input
                                type="date"
                                min={first}
                                max={last}
                                required
                                value={start}
                                onChange={(e) => {
                                    setStart(e.target.value);
                                    setEnd('');
                                }}
                            />
                        </label>
                        <label>
                            {t('Effective to')}
                            <input
                                type="date"
                                min={start}
                                max={last}
                                required
                                value={end}
                                onChange={(e) => setEnd(e.target.value)}
                            />
                        </label>
                        <div>
                            <Button type="submit" size="sm" variant="primary">
                                {t('Activate for estimates')}
                            </Button>
                        </div>
                    </fieldset>
                </form>
            )}
            {confirm && (
                <div>
                    <p role="status">
                        {t(
                            confirm === 'activate'
                                ? 'Activate this version for the selected dates?'
                                : 'Revoke future use? Saved estimates will be kept.',
                        )}
                    </p>
                    <div className="payroll-reviewed-line">
                        <Button
                            size="sm"
                            variant="ghost"
                            disabled={busy}
                            onClick={() => setConfirm(undefined)}
                        >
                            {t('Cancel')}
                        </Button>
                        <Button
                            size="sm"
                            variant="primary"
                            loading={busy}
                            onClick={() => void save()}
                        >
                            {t(
                                confirm === 'activate'
                                    ? 'Confirm activation'
                                    : 'Confirm revocation',
                            )}
                        </Button>
                    </div>
                </div>
            )}
        </dialog>,
        document.body,
    );
}
