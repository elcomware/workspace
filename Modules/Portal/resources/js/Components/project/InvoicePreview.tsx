import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { PreviewFrame } from '@/components/v11/PreviewFrame';
import { Combobox } from '@/components/v11/Controls';
import { Button } from '@/components/v11/Button';
import {
    billingPages,
    downloadPdf,
    money,
    type Invoice,
} from '../billingDocument';
import { date, type Summary } from '../ClientShell';
import { Link } from '@inertiajs/react';
import { ArrowRight, Download } from 'lucide-react';
import { useMemo, useState } from 'react';
export function InvoicePreview({
    invoice,
    issuer,
    project,
    base,
}: {
    invoice: Invoice;
    issuer: string;
    project: Summary;
    base: string;
}) {
    const { t } = useT();
    const formatter = useFormat();
    const [payment, select] = useState(-1);
    const receipt = invoice.receipts[payment];
    const reference = receipt?.reference ?? invoice.reference;
    const pages = useMemo(
        () => billingPages(formatter, issuer, project, invoice, receipt),
        [formatter, issuer, project, invoice, receipt],
    );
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
                                onClick={() => downloadPdf(pages, reference)}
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
            <div className="sr-only">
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
