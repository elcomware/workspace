import { useEffect, useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';

export type PaidPolicy = {
    code: string;
    currency: string;
    total: string;
    minorUnits: number;
    holdMinutes: number;
    accessDays: number | null;
};
type Choice = {
    code: string;
    currency: string;
    total: string;
    minorUnits: number;
    titleEn: string;
    titleFr: string;
};
export function PaidOfferingPolicy({
    base,
    offering,
    draft,
    mode,
    policy,
    seats,
}: {
    base: string;
    offering: number;
    draft: boolean;
    mode: string;
    policy: PaidPolicy | null;
    seats: Record<string, number>;
}) {
    const { t } = useT(),
        f = useFormat();
    const [open, setOpen] = useState(false),
        [term, setTerm] = useState(''),
        [choices, setChoices] = useState<Choice[]>([]),
        [loading, setLoading] = useState(false);
    const form = useForm({
        code: policy?.code ?? '',
        currency: policy?.currency ?? '',
        holdMinutes: policy?.holdMinutes.toString() ?? '',
        accessDays: policy?.accessDays?.toString() ?? '',
    });
    useEffect(() => {
        if (!open) return;
        const c = new AbortController();
        setLoading(true);
        const timer = window.setTimeout(() => {
            fetch(
                base +
                    '/training-purchases?' +
                    new URLSearchParams({ search: term }),
                {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                    signal: c.signal,
                },
            )
                .then((r) => {
                    if (!r.ok) throw new Error();
                    return r.json();
                })
                .then((d) => {
                    if (!c.signal.aborted) {
                        setChoices(d.rows);
                        setLoading(false);
                    }
                })
                .catch(() => {
                    if (!c.signal.aborted) {
                        setChoices([]);
                        setLoading(false);
                    }
                });
        }, 200);
        return () => {
            clearTimeout(timer);
            c.abort();
        };
    }, [open, base, term]);
    return (
        <section className="learning-question">
            <div className="learning-toolbar">
                <strong>{t('Registration payment')}</strong>
                <span className="learning-spacer" />
                {draft && (
                    <Button size="sm" onClick={() => setOpen(true)}>
                        {t(
                            policy
                                ? 'Edit paid policy'
                                : 'Configure paid registration',
                        )}
                    </Button>
                )}
            </div>
            {policy ? (
                <>
                    <div className="learning-toolbar">
                        <strong>
                            {f.money(
                                policy.total,
                                policy.currency,
                                policy.minorUnits,
                            )}
                        </strong>
                        <small>
                            {policy.holdMinutes} {t('Hold minutes')}
                            {policy.accessDays === null
                                ? ''
                                : ' · ' +
                                  policy.accessDays +
                                  ' ' +
                                  t('Access days')}
                        </small>
                    </div>
                    <div className="learning-toolbar">
                        <small>
                            {t('Held seats')}: {seats.held ?? 0}
                        </small>
                        <small>
                            {t('Claimed seats')}: {seats.claimed ?? 0}
                        </small>
                        <small>
                            {t('Expired')}: {seats.expired ?? 0}
                        </small>
                        <small>
                            {t('Review required')}: {seats.review_required ?? 0}
                        </small>
                        <small>
                            {t('Waitlisted')}: {seats.waitlisted ?? 0}
                        </small>
                        <small>
                            {t('Referred to Finance')}:{' '}
                            {seats.finance_review ?? 0}
                        </small>
                        <Link
                            className="learning-link"
                            href={base + '/' + offering + '/paid-seats'}
                        >
                            {t('Review paid seats')}
                        </Link>
                    </div>
                </>
            ) : (
                <small>{t('Free registration · manager approval')}</small>
            )}
            {open && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t('Configure paid registration')}
                    onRequestClose={() => setOpen(false)}
                >
                    <h2>{t('Configure paid registration')}</h2>
                    <form
                        className="learning-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(base + '/' + offering + '/paid-policy', {
                                preserveScroll: true,
                                onSuccess: () => setOpen(false),
                            });
                        }}
                    >
                        <label>
                            {t('Reviewed training purchase')}
                            <Combobox
                                label={t('Reviewed training purchase')}
                                value={
                                    form.data.code + '|' + form.data.currency
                                }
                                options={choices.map((c) => ({
                                    value: c.code + '|' + c.currency,
                                    label:
                                        (f.locale.startsWith('fr')
                                            ? c.titleFr
                                            : c.titleEn) +
                                        ' · ' +
                                        f.money(
                                            c.total,
                                            c.currency,
                                            c.minorUnits,
                                        ),
                                }))}
                                remote={{
                                    onSearch: setTerm,
                                    pending: loading,
                                    emptyText: t(
                                        'No reviewed training purchases',
                                    ),
                                }}
                                onChange={(value) => {
                                    const choice = choices.find(
                                        (c) =>
                                            c.code + '|' + c.currency === value,
                                    );
                                    if (choice)
                                        form.setData({
                                            ...form.data,
                                            code: choice.code,
                                            currency: choice.currency,
                                        });
                                }}
                            />
                        </label>
                        <label>
                            {t('Hold minutes')}
                            <input
                                required
                                type="number"
                                min={5}
                                max={10080}
                                value={form.data.holdMinutes}
                                onChange={(e) =>
                                    form.setData('holdMinutes', e.target.value)
                                }
                            />
                        </label>
                        {mode === 'self_paced' && (
                            <label>
                                {t('Access days')}
                                <input
                                    required
                                    type="number"
                                    min={1}
                                    max={3660}
                                    value={form.data.accessDays}
                                    onChange={(e) =>
                                        form.setData(
                                            'accessDays',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                        )}
                        {Object.values(form.errors).map((e, i) => (
                            <p key={i} role="alert">
                                {e}
                            </p>
                        ))}
                        <div className="learning-actions">
                            <Button onClick={() => setOpen(false)}>
                                {t('Cancel')}
                            </Button>
                            <Button
                                type="submit"
                                variant="primary"
                                disabled={
                                    !form.data.code || !form.data.holdMinutes
                                }
                                loading={form.processing}
                            >
                                {t('Save')}
                            </Button>
                        </div>
                    </form>
                </NativeModalFrame>
            )}
        </section>
    );
}
