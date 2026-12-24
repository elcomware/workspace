import { useT } from '@/lib/i18n';
import { Combobox } from '@/components/design-system/Controls';
import type { BillingState } from './invoice-utils';
import { Editor, sum } from '@/components/design-system/OperationsKit';
import { brandLogo } from '@/lib/media-slots';
import { createPortal } from 'react-dom';
import { invoiceNumber, invoiceReadLabel, balance } from './invoice-utils';

export function InvoiceDialogs({ b }: { b: BillingState }) {
    const { t } = useT();
    const {
        ctx,
        formatter,
        today,
        projects,
        project,
        setProject,
        edit,
        setEdit,
        current,
        selected,
        unbilled,
        issuing,
        setIssuing,
        payment,
        setPayment,
        printed,
        client,
        save,
        issue,
        collect,
    } = b;

    return (
        <>
            {edit && (
                <Editor
                    title={current ? t('Edit invoice') : t('New invoice')}
                    button={t('Save draft')}
                    save={save}
                    close={() => setEdit(undefined)}
                >
                    <label>
                        {t('Project')}
                        <Combobox
                            label={t('Project')}
                            name="projectId"
                            required
                            value={project}
                            options={projects.map((p) => ({
                                value: p.id,
                                label: p.name + ' · ' + p.client,
                            }))}
                            onChange={setProject}
                        />
                    </label>
                    <label>
                        {t('Work billed')}
                        <input
                            key={'title' + project}
                            name="title"
                            required
                            maxLength={160}
                            defaultValue={(
                                current?.title ||
                                selected?.name ||
                                ''
                            ).slice(0, 160)}
                            placeholder={t('Discovery workshop')}
                        />
                    </label>
                    <label>
                        {t('Amount')}
                        <input
                            name="amount"
                            key={project}
                            type="number"
                            min="1"
                            max="999999999999"
                            step="1"
                            required
                            defaultValue={
                                current?.amount ||
                                (unbilled > 0 ? unbilled : '')
                            }
                        />
                    </label>
                    {selected?.accepted ? (
                        <p>
                            {t(
                                'Accepted proposal · :accepted. Remaining before this invoice · :remaining.',
                                {
                                    accepted: formatter.money(
                                        selected.accepted,
                                    ),
                                    remaining: formatter.money(unbilled),
                                },
                            )}
                        </p>
                    ) : null}
                    <label>
                        {t('Due date')}
                        <input
                            name="due"
                            type="date"
                            required
                            defaultValue={
                                current?.due ||
                                new Date(Date.now() + 14 * 86400000)
                                    .toISOString()
                                    .slice(0, 10)
                            }
                        />
                    </label>
                </Editor>
            )}
            {!!issuing.length && (
                <Editor
                    title={t('Review invoice issue')}
                    button={t('Confirm issue')}
                    save={issue}
                    close={() => setIssuing([])}
                >
                    <p>
                        {t(
                            'Only drafts are shown. Issued invoices are locked and visible to clients with project access.',
                        )}
                    </p>
                    {issuing.map((i) => (
                        <div key={i.id}>
                            <strong>
                                {i.client} · {i.title}
                            </strong>
                            <small>
                                {formatter.money(i.amount)} ·{' '}
                                {t('Due :date', {
                                    date: formatter.date(i.due),
                                })}
                            </small>
                        </div>
                    ))}
                    <strong>
                        {t('Total')} ·{' '}
                        {formatter.money(sum(issuing.map((i) => i.amount)))}
                    </strong>
                </Editor>
            )}
            {payment && (
                <Editor
                    title={t('Record payment')}
                    button={t('Save payment')}
                    save={collect}
                    close={() => setPayment(undefined)}
                >
                    <p>
                        {payment.title} · {payment.client}
                    </p>
                    <strong>
                        {t('Balance')} · {formatter.money(balance(payment))}
                    </strong>
                    <label>
                        {t('Payment amount')}
                        <input
                            type="number"
                            name="amount"
                            required
                            min="1"
                            max={balance(payment)}
                            defaultValue={balance(payment)}
                            step="1"
                        />
                    </label>
                    <label>
                        {t('Date received')}
                        <input
                            type="date"
                            name="date"
                            required
                            max={today}
                            defaultValue={today}
                        />
                    </label>
                    <label>
                        {t('Transfer or mobile-money reference (optional)')}
                        <input
                            name="reference"
                            maxLength={80}
                            placeholder={t('Reference on the transfer')}
                        />
                    </label>
                    <small>
                        {t(
                            'A partial payment leaves the invoice open until the balance reaches zero.',
                        )}
                    </small>
                </Editor>
            )}
            {printed &&
                createPortal(
                    <div className="op-print">
                        <img width="180" src={brandLogo()} alt="Elcomware" />
                        <h1>
                            {t('Invoice')} ·{' '}
                            {printed.reference.startsWith('DRAFT-')
                                ? t('Draft')
                                : invoiceNumber(printed.reference)}
                        </h1>
                        <p>
                            {printed.client}
                            <br />
                            {client(printed)?.name}
                        </p>
                        <p>
                            {t(printed.status)} ·{' '}
                            {t('Due :date', {
                                date: formatter.date(printed.due),
                            })}
                        </p>
                        <hr />
                        <h2>{printed.title}</h2>
                        <h2>{invoiceReadLabel(formatter, printed, 'gross')}</h2>
                        <p>
                            {t('Received')} ·{' '}
                            {invoiceReadLabel(formatter, printed, 'received')}
                            <br />
                            {t('Balance')} ·{' '}
                            {invoiceReadLabel(formatter, printed, 'balance')}
                        </p>
                        <hr />
                        <p>{ctx.organization.name}</p>
                        <p>{t('For review only. No payment is requested.')}</p>
                    </div>,
                    document.body,
                )}
        </>
    );
}
