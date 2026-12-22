import { Combobox } from '@/components/v11/Controls';
import type { BillingState } from './invoice-utils';
import { Editor, sum } from '@/components/v11/OperationsKit';
import { brandLogo } from '@/lib/media-slots';
import { createPortal } from 'react-dom';
import { invoiceNumber, invoiceReadLabel, balance } from './invoice-utils';

export function InvoiceDialogs({ b }: { b: BillingState }) {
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
                    title={current ? 'Edit invoice' : 'New invoice'}
                    button="Save draft"
                    save={save}
                    close={() => setEdit(undefined)}
                >
                    <label>
                        Project
                        <Combobox
                            label="Project"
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
                        Work billed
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
                            placeholder="Discovery workshop"
                        />
                    </label>
                    <label>
                        Amount (FCFA)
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
                            Accepted proposal ·{' '}
                            {formatter.money(selected.accepted)}. Remaining
                            before this invoice · {formatter.money(unbilled)}.
                        </p>
                    ) : null}
                    <label>
                        Due date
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
                    title="Review invoice issue"
                    button="Confirm issue"
                    save={issue}
                    close={() => setIssuing([])}
                >
                    <p>
                        Only drafts are shown. Issued invoices are locked and
                        visible to clients with project access.
                    </p>
                    {issuing.map((i) => (
                        <div key={i.id}>
                            <strong>
                                {i.client} · {i.title}
                            </strong>
                            <small>
                                {formatter.money(i.amount)} · Due{' '}
                                {formatter.date(i.due)}
                            </small>
                        </div>
                    ))}
                    <strong>
                        Total ·{' '}
                        {formatter.money(sum(issuing.map((i) => i.amount)))}
                    </strong>
                </Editor>
            )}
            {payment && (
                <Editor
                    title="Record payment"
                    button="Save payment"
                    save={collect}
                    close={() => setPayment(undefined)}
                >
                    <p>
                        {payment.title} · {payment.client}
                    </p>
                    <strong>
                        Balance · {formatter.money(balance(payment))}
                    </strong>
                    <label>
                        Payment amount (FCFA)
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
                        Date received
                        <input
                            type="date"
                            name="date"
                            required
                            max={today}
                            defaultValue={today}
                        />
                    </label>
                    <label>
                        Transfer or mobile-money reference (optional)
                        <input
                            name="reference"
                            maxLength={80}
                            placeholder="Reference on the transfer"
                        />
                    </label>
                    <small>
                        A partial payment leaves the invoice open until the
                        balance reaches zero.
                    </small>
                </Editor>
            )}
            {printed &&
                createPortal(
                    <div className="op-print">
                        <img width="180" src={brandLogo()} alt="Elcomware" />
                        <h1>Invoice · {invoiceNumber(printed.reference)}</h1>
                        <p>
                            {printed.client}
                            <br />
                            {client(printed)?.name}
                        </p>
                        <p>
                            {printed.status} · Due {formatter.date(printed.due)}
                        </p>
                        <hr />
                        <h2>{printed.title}</h2>
                        <h2>{invoiceReadLabel(formatter, printed, 'gross')}</h2>
                        <p>
                            Received ·{' '}
                            {invoiceReadLabel(formatter, printed, 'received')}
                            <br />
                            Balance ·{' '}
                            {invoiceReadLabel(formatter, printed, 'balance')}
                        </p>
                        <hr />
                        <p>{ctx.organization.name}</p>
                        <p>For review only. No payment is requested.</p>
                    </div>,
                    document.body,
                )}
        </>
    );
}
