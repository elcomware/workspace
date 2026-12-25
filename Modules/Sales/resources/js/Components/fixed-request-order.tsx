import { Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { ArrowUpRight, ClipboardCheck } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Dialog, type Ctx, type Lead } from './sales-model';

export function FixedRequestOrderAction({ c, lead }: { c: Ctx; lead: Lead }) {
    const { t, locale } = useT();
    const f = useFormat();
    const [open, setOpen] = useState(false);
    const form = useForm({
        account_id: lead.accountId === null ? '' : String(lead.accountId),
    });
    const review = lead.fixedRequest;
    const state = lead.fixedRequestOrder;

    if (!review || !state || !c.canManage || lead.enquiryId === null)
        return null;

    if (state.state === 'linked' && state.order_id !== null) {
        return (
            <div className="sales-end">
                <Link
                    className="v-button v-secondary v-size-sm"
                    href={c.base + '/orders?open=' + state.order_id}
                >
                    {t('Open order')}{' '}
                    {state.reference && '· ' + state.reference}{' '}
                    <ArrowUpRight size={15} />
                </Link>
            </div>
        );
    }
    if (state.state !== 'ready') {
        return (
            <div>
                <p className="sales-help">
                    {t(
                        state.state === 'closed'
                            ? 'This enquiry is closed. Reopen it before requesting an order.'
                            : 'The reviewed offer is no longer current. Obtain a new request.',
                    )}
                </p>
                {state.state === 'stale' && (
                    <a
                        className="v-button v-secondary v-size-sm"
                        href={
                            '/' +
                            (locale.startsWith('fr') ? 'fr' : 'en') +
                            '/offers/' +
                            review.offer_code +
                            '/'
                        }
                    >
                        {t('Review current offer')} <ArrowUpRight size={15} />
                    </a>
                )}
            </div>
        );
    }

    const accounts = c.accounts.filter(
        (a) =>
            a.status === 'active' &&
            (lead.accountId === null || a.id === lead.accountId),
    );
    const selected = accounts.find(
        (a) => String(a.id) === form.data.account_id,
    );
    const amount = f.money(review.total, review.currency, review.minor_units);
    const title = locale.startsWith('fr') ? review.title_fr : review.title_en;

    function submit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        if (selected && !form.processing) {
            form.post(c.base + '/orders/from-fixed-request/' + lead.enquiryId, {
                onSuccess: () => setOpen(false),
            });
        }
    }

    return (
        <div className="sales-end">
            <Button size="sm" variant="primary" onClick={() => setOpen(true)}>
                <ClipboardCheck size={16} /> {t('Create order request')}
            </Button>
            {open && (
                <Dialog
                    label={t('Create order request')}
                    closeLabel={t('Close')}
                    close={() => {
                        if (!form.processing) setOpen(false);
                    }}
                >
                    <form className="sales-enquiry-form" onSubmit={submit}>
                        <div className="sales-request">
                            <h3>{title}</h3>
                            <p>
                                <span>{t('Reviewed total')}</span>
                                <strong>{amount}</strong>
                            </p>
                        </div>
                        <p className="sales-help">
                            {t(
                                'Choose the existing client account for this reviewed request. No buyer acceptance or payment is recorded.',
                            )}
                        </p>
                        <div className="sales-grid">
                            <label className="sales-wide">
                                {t('Client account')}
                                <Combobox
                                    label={t('Client account')}
                                    value={form.data.account_id}
                                    placeholder={t(
                                        'Choose an active client account.',
                                    )}
                                    options={accounts.map((a) => ({
                                        value: String(a.id),
                                        label: a.name,
                                    }))}
                                    onChange={(value) =>
                                        form.setData('account_id', value)
                                    }
                                    disabled={
                                        lead.accountId !== null ||
                                        form.processing
                                    }
                                    required
                                />
                            </label>
                        </div>
                        {accounts.length === 0 && (
                            <p role="status" className="sales-help">
                                {t('Choose an active client account.')}
                            </p>
                        )}
                        {Object.entries(form.errors).map(([key, error]) => (
                            <p key={key} role="alert" className="sales-help">
                                {error}
                            </p>
                        ))}
                        <div className="sales-end">
                            <Button
                                variant="secondary"
                                onClick={() => setOpen(false)}
                                disabled={form.processing}
                            >
                                {t('Cancel')}
                            </Button>
                            <Button
                                variant="primary"
                                type="submit"
                                disabled={!selected}
                                loading={form.processing}
                            >
                                {t('Create order request')}
                            </Button>
                        </div>
                    </form>
                </Dialog>
            )}
        </div>
    );
}
