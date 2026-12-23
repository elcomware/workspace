import { type Formatter } from '@/lib/format';
import type { Translate } from '@/lib/i18n';
import { date, type Summary } from './ClientShell';

type InvoiceIdentity = {
    id: string;
    reference: string;
    issued: string;
    due: string;
    currency: string;
};

export type AvailableInvoice = InvoiceIdentity & {
    amountState: 'legacy';
    status: string;
    amount: number;
    balance: number;
    lines: {
        description: string;
        quantity: string;
        price: string;
        taxRate: string;
    }[];
    receipts: {
        reference: string;
        paid: string;
        method: string;
        amount: number;
    }[];
};

export type Invoice =
    | AvailableInvoice
    | (InvoiceIdentity & {
          amountState: 'unavailable';
          status: 'Unavailable';
          amount: null;
          balance: null;
          lines: [];
          receipts: [];
      });

// Keep the same per-row cap as the legacy read contract, and refuse
// an aggregate before a JavaScript cent or subsequent display conversion can
// become unsafe. Half the safe integer range retains sub-cent float spacing.
const LEGACY_MAJOR_LIMIT = 100_000_000_000;
const MAX_AGGREGATE_CENTS = Math.floor(Number.MAX_SAFE_INTEGER / 2);

function legacyCents(value: unknown): number | null {
    if (
        typeof value !== 'number' ||
        !Number.isFinite(value) ||
        value < 0 ||
        value >= LEGACY_MAJOR_LIMIT
    )
        return null;
    const cents = Math.round(value * 100);
    return Number.isSafeInteger(cents) && cents / 100 === value ? cents : null;
}

export function hasAvailableAmounts(
    invoice: Invoice,
): invoice is AvailableInvoice {
    if (invoice.amountState !== 'legacy') return false;
    const total = legacyCents(invoice.amount);
    const balance = legacyCents(invoice.balance);
    return total !== null && balance !== null && balance <= total;
}

export function outstandingBalance(
    invoices: readonly Invoice[],
): number | null {
    let sum = 0;
    for (const invoice of invoices) {
        if (!hasAvailableAmounts(invoice)) return null;
        const cents = legacyCents(invoice.balance);
        if (cents === null || cents > MAX_AGGREGATE_CENTS - sum) return null;
        sum += cents;
    }
    const value = sum / 100;
    return Math.round(value * 100) === sum ? value : null;
}

export const money = (formatter: Formatter, value: number, currency: string) =>
    formatter.money(value, currency);

export function billingPages(
    formatter: Formatter,
    issuer: string,
    project: Summary,
    invoice: AvailableInvoice,
    t: Translate,
    receipt?: AvailableInvoice['receipts'][number],
) {
    const pages: HTMLCanvasElement[] = [];
    const amount = (n: number) => money(formatter, n, invoice.currency);
    const ink = '#17232d',
        muted = '#516473',
        gold = '#edbf72';
    let ctx!: CanvasRenderingContext2D;
    let y = 0;
    function box(x: number, top: number, w: number, h: number, color: string) {
        ctx.fillStyle = color;
        ctx.fillRect(x, top, w, h);
    }
    function text(
        value: string,
        x: number,
        top: number,
        size = 16,
        color = ink,
        width = 682,
        right = false,
        weight = 500,
    ) {
        ctx.font = weight + ' ' + size + 'px Arial, sans-serif';
        ctx.fillStyle = color;
        ctx.textAlign = right ? 'right' : 'left';
        ctx.fillText(value, x, top, width);
    }
    function newPage() {
        const canvas = document.createElement('canvas');
        canvas.width = 1588;
        canvas.height = 2246;
        ctx = canvas.getContext('2d')!;
        ctx.scale(2, 2);
        pages.push(canvas);
        box(0, 0, 794, 1123, 'white');
        box(0, 0, 794, 136, ink);
        box(0, 136, 794, 6, gold);
        text(issuer, 56, 58, 24, 'white', 365, false, 700);
        text(
            project.code + '   /   ' + project.name,
            56,
            94,
            15,
            '#ced8e0',
            365,
        );
        text(
            t(receipt ? 'Payment receipt' : 'Invoice'),
            738,
            59,
            31,
            gold,
            290,
            true,
            700,
        );
        text(
            receipt?.reference ?? invoice.reference,
            738,
            95,
            17,
            'white',
            295,
            true,
        );
        box(56, 1043, 682, 1, '#cfd7dd');
        text(issuer, 56, 1076, 14, muted, 480);
        text(
            t('Page :number', { number: formatter.number(pages.length) }),
            738,
            1076,
            14,
            muted,
            120,
            true,
        );
        y = 194;
    }
    function space(height: number) {
        if (y + height > 1014) newPage();
    }
    function detail(key: string, value: string) {
        space(45);
        text(key, 56, y, 15, muted, 185);
        text(value, 738, y, 16, ink, 480, true, 600);
        y += 42;
    }
    function banner(key: string, value: string) {
        space(76);
        box(56, y - 18, 682, 68, '#f6eddd');
        text(key, 74, y + 23, 18, ink, 250, false, 700);
        text(value, 718, y + 23, 25, ink, 370, true, 700);
        y += 92;
    }
    newPage();
    text(
        t(receipt ? 'Received from' : 'Bill to').toLocaleUpperCase(
            formatter.locale,
        ),
        56,
        y,
        13,
        muted,
        200,
        false,
        700,
    );
    text(project.client, 56, y + 36, 23, ink, 390, false, 700);
    text(t(receipt ? 'Payment date' : 'Issued'), 480, y, 14, muted, 109);
    text(
        date(formatter, receipt?.paid ?? invoice.issued),
        738,
        y,
        16,
        ink,
        156,
        true,
    );
    text(t(receipt ? 'Invoice' : 'Due'), 480, y + 34, 14, muted, 109);
    text(
        receipt ? invoice.reference : date(formatter, invoice.due),
        738,
        y + 34,
        16,
        ink,
        170,
        true,
    );
    y += 105;
    if (receipt) {
        detail(t('Payment method'), receipt.method);
        detail(t('Applied to invoice'), invoice.reference);
        banner(t('Amount applied'), amount(receipt.amount));
        text(
            t('This receipt covers the amount applied to this invoice only.'),
            56,
            y,
            15,
            muted,
        );
    } else {
        const heading = () => {
            box(56, y - 26, 682, 41, '#edf1f3');
            text(t('Description'), 68, y, 14, muted);
            text(t('Qty'), 418, y, 14, muted, 65, true);
            text(t('Unit price'), 541, y, 14, muted, 110, true);
            text(t('Tax'), 600, y, 14, muted, 50, true);
            text(t('Total'), 726, y, 14, muted, 121, true);
            y += 48;
        };
        heading();
        const digits = (v: number) =>
            Math.min(6, (String(v).split('.')[1] || '').length);
        const number = (v: number) => formatter.number(v, digits(v));
        for (const line of invoice.lines) {
            ctx.font = '500 15px Arial, sans-serif';
            const rows: string[] = [];
            let row = '';
            for (const word of line.description.split(/\s+/)) {
                if (row && ctx.measureText(row + ' ' + word).width > 273) {
                    rows.push(row);
                    row = '';
                }
                for (const letter of word) {
                    if (ctx.measureText(row + letter).width > 273) {
                        rows.push(row);
                        row = '';
                    }
                    row += letter;
                }
                row += ' ';
            }
            rows.push(row);
            if (y + rows.length * 21 + 30 > 1000) {
                newPage();
                heading();
            }
            const net = Number(line.quantity) * Number(line.price);
            const gross = net * (1 + Number(line.taxRate) / 100);
            text(number(Number(line.quantity)), 418, y, 15, ink, 65, true);
            text(amount(Number(line.price)), 541, y, 15, ink, 112, true);
            text(
                formatter.percent(
                    Number(line.taxRate) / 100,
                    digits(Number(line.taxRate)),
                ),
                600,
                y,
                15,
                ink,
                52,
                true,
            );
            text(
                amount(Math.round(gross * 100) / 100),
                726,
                y,
                15,
                ink,
                116,
                true,
                600,
            );
            for (const part of rows) {
                text(part, 68, y, 15, ink, 273);
                y += 21;
            }
            box(56, y + 2, 682, 1, '#dbe1e4');
            y += 31;
        }
        space(225);
        detail(t('Invoice total incl. tax'), amount(invoice.amount));
        detail(t('Paid'), amount(invoice.amount - invoice.balance));
        banner(t('Balance due'), amount(invoice.balance));
        detail(t('Status'), t(invoice.status));
        for (const payment of invoice.receipts)
            detail(
                date(formatter, payment.paid),
                payment.reference + '   ·   ' + amount(payment.amount),
            );
    }
    return pages;
}

// Wrap the same high-resolution sheets shown in PreviewFrame in an A4 PDF.
// Only JPEG bytes and numeric offsets enter the PDF object stream.
export function downloadPdf(pages: HTMLCanvasElement[], reference: string) {
    const parts: BlobPart[] = [];
    const offsets = [0];
    let size = 0;
    function write(value: string | Uint8Array<ArrayBuffer>) {
        const bytes =
            typeof value === 'string' ? new TextEncoder().encode(value) : value;
        parts.push(bytes);
        size += bytes.byteLength;
    }
    function object(id: number, content: string) {
        offsets[id] = size;
        write(id + ' 0 obj\n' + content + '\n');
    }
    write('%PDF-1.4\n');
    object(1, '<< /Type /Catalog /Pages 2 0 R >>\nendobj');
    object(
        2,
        '<< /Type /Pages /Count ' +
            pages.length +
            ' /Kids [' +
            pages.map((_, i) => 3 + i * 3 + ' 0 R').join(' ') +
            '] >>\nendobj',
    );
    pages.forEach((page, i) => {
        const id = 3 + i * 3;
        const image = Uint8Array.from(
            atob(page.toDataURL('image/jpeg', 0.95).split(',')[1]),
            (c) => c.charCodeAt(0),
        );
        object(
            id,
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /XObject << /Sheet ' +
                (id + 2) +
                ' 0 R >> >> /Contents ' +
                (id + 1) +
                ' 0 R >>\nendobj',
        );
        const paint = 'q 595 0 0 842 0 0 cm /Sheet Do Q';
        object(
            id + 1,
            '<< /Length ' +
                paint.length +
                ' >>\nstream\n' +
                paint +
                '\nendstream\nendobj',
        );
        object(
            id + 2,
            '<< /Type /XObject /Subtype /Image /Width ' +
                page.width +
                ' /Height ' +
                page.height +
                ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' +
                image.length +
                ' >>\nstream',
        );
        write(image);
        write('\nendstream\nendobj\n');
    });
    const start = size;
    write('xref\n0 ' + offsets.length + '\n0000000000 65535 f \n');
    for (const offset of offsets.slice(1))
        write(String(offset).padStart(10, '0') + ' 00000 n \n');
    write(
        'trailer\n<< /Size ' +
            offsets.length +
            ' /Root 1 0 R >>\nstartxref\n' +
            start +
            '\n%%EOF\n',
    );
    const link = document.createElement('a');
    link.href = URL.createObjectURL(
        new Blob(parts, { type: 'application/pdf' }),
    );
    link.download = reference.replace(/[^a-z0-9_-]/gi, '-') + '.pdf';
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 30000);
}
