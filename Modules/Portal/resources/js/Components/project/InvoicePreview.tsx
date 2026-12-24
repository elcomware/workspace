import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { PreviewFrame } from '@/components/design-system/PreviewFrame';
import { Combobox } from '@/components/design-system/Controls';
import { Button } from '@/components/design-system/Button';
import {
    billingPages,
    downloadPdf,
    hasAvailableAmounts,
    money,
    type AvailableInvoice,
    type Invoice,
} from '../billingDocument';
import { date, type Summary } from '../ClientShell';
import { Link } from '@inertiajs/react';
import { ArrowRight, Download } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

type Props = {
    invoice: Invoice;
    issuer: string;
    project: Summary;
    base: string;
};

export function InvoicePreview({ invoice, issuer, project, base }: Props) {
    const { t } = useT();
    const formatter = useFormat();
    if (!hasAvailableAmounts(invoice)) {
        return (
            <section className="cp-stack">
                <div className="cp-split">
                    <h2>
                        {invoice.reference} · {t('Unavailable')}
                    </h2>
                    <Link className="cp-text" href={base + '?view=invoices'}>
                        {t('All invoices')} <ArrowRight />
                    </Link>
                </div>
                <p>
                    {t(
                        'Invoice amounts are unavailable. Ask the team for details.',
                    )}
                </p>
                <p>
                    {t('Issued')} {date(formatter, invoice.issued)} ·{' '}
                    {t('Due :date', { date: date(formatter, invoice.due) })} ·{' '}
                    {t('Currency')} {invoice.currency}
                </p>
                <Link className="cp-text" href={base + '?view=messages'}>
                    {t('Ask a billing question')} <ArrowRight />
                </Link>
            </section>
        );
    }

    return (
        <AvailableInvoicePreview
            invoice={invoice}
            issuer={issuer}
            project={project}
            base={base}
        />
    );
}

function AvailableInvoicePreview({
    invoice,
    issuer,
    project,
    base,
}: Omit<Props, 'invoice'> & { invoice: AvailableInvoice }) {
    const { t } = useT();
    const formatter = useFormat();
    const [payment, select] = useState(-1);
    const [attempt, retry] = useState(0);
    const receipt = invoice.receipts[payment];
    const reference = receipt?.reference ?? invoice.reference;
    // Pure identity for the currently selected document, including locale and
    // data changes. The server and first browser render both show real billing
    // details; canvas creation runs only after hydration.
    const input = useMemo(
        () => ({ formatter, t, issuer, project, invoice, receipt, attempt }),
        [formatter, t, issuer, project, invoice, receipt, attempt],
    );
    const [rendered, setRendered] = useState<{
        input: typeof input;
        pages: HTMLCanvasElement[] | null;
    }>();
    useEffect(() => {
        let pages: HTMLCanvasElement[] | null = null;
        try {
            pages = billingPages(
                input.formatter,
                input.issuer,
                input.project,
                input.invoice,
                input.t,
                input.receipt,
            );
        } catch {
            // Preserve the accessible billing details when canvas is unavailable.
        }
        setRendered({ input, pages });

        return () => {
            for (const page of pages ?? []) {
                page.width = 0;
                page.height = 0;
            }
        };
    }, [input]);

    // Do not display or download the preceding invoice/receipt while the
    // selected document or its locale/data has changed.
    const pages = rendered?.input === input ? rendered.pages : undefined;
    return (
        <section className="cp-stack">
            <div className="cp-split">
                <h2>
                    {invoice.reference} · {t(invoice.status)}
                </h2>
                <Link className="cp-text" href={base + '?view=invoices'}>
                    {t('All invoices')} <ArrowRight />
                </Link>
            </div>
            {invoice.receipts.length > 0 && (
                <div className="db-actions">
                    <Combobox
                        label={t('Billing document')}
                        value={payment}
                        onChange={(value) => select(Number(value))}
                        options={[
                            {
                                value: -1,
                                label: t('Invoice') + ' · ' + invoice.reference,
                            },
                            ...invoice.receipts.map((r, i) => ({
                                value: i,
                                label:
                                    t('Receipt') +
                                    ' · ' +
                                    r.reference +
                                    ' · ' +
                                    date(formatter, r.paid),
                            })),
                        ]}
                    />
                </div>
            )}
            {pages ? (
                <div className="client-proof">
                    <PreviewFrame
                        paper
                        pageWidth={794}
                        sheetHeight={1123}
                        label={reference}
                        storageKey="client-billing"
                        toolbar={
                            <div className="pf-set">
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    type="button"
                                    onClick={() =>
                                        downloadPdf(pages, reference)
                                    }
                                >
                                    <Download size={16} /> {t('Download PDF')}
                                </Button>
                            </div>
                        }
                    >
                        {pages.map((page, i) => (
                            <div
                                key={i}
                                ref={(node) => {
                                    if (node) node.replaceChildren(page);
                                }}
                            />
                        ))}
                    </PreviewFrame>
                </div>
            ) : pages === null ? (
                <div>
                    <p role="alert">
                        {t(
                            'The document preview could not be prepared. The billing details are shown below.',
                        )}
                    </p>
                    <Button type="button" onClick={() => retry((n) => n + 1)}>
                        {t('Retry preview')}
                    </Button>
                </div>
            ) : (
                <p>
                    {t('Document preview loads when JavaScript is available.')}
                </p>
            )}
            <div className={pages ? 'sr-only' : 'cp-stack'}>
                <p>
                    {issuer} · {project.client} · {project.name}
                </p>
                {receipt ? (
                    <p>
                        {receipt.reference} · {date(formatter, receipt.paid)} ·{' '}
                        {receipt.method} ·{' '}
                        {money(formatter, receipt.amount, invoice.currency)}
                    </p>
                ) : (
                    <>
                        <p>
                            {t('Issued')} {date(formatter, invoice.issued)} ·{' '}
                            {t('Due :date', {
                                date: date(formatter, invoice.due),
                            })}
                        </p>
                        {invoice.lines.map((line, i) => (
                            <p key={i}>
                                {line.description} · {line.quantity} ×{' '}
                                {line.price} · {t('Tax')} {line.taxRate}%
                            </p>
                        ))}
                        <p>
                            {t('Total')}{' '}
                            {money(formatter, invoice.amount, invoice.currency)}{' '}
                            · {t('Balance')}{' '}
                            {money(
                                formatter,
                                invoice.balance,
                                invoice.currency,
                            )}
                        </p>
                    </>
                )}
            </div>
        </section>
    );
}
