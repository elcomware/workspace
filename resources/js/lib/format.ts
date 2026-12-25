import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';

/**
 * The one place that turns dates, money and numbers into text.
 * Every screen uses useFormat(); never call toLocaleDateString or build
 * "2027-03-19" / "Dec 15, 2026" strings by hand.
 *
 *   const f = useFormat();
 *   f.date('2026-12-21')            -> "21 Dec 2026" (user's locale)
 *   f.dateShort('2026-12-21')       -> "21 Dec"
 *   f.dateTime('2026-12-21T13:21Z') -> "21 Dec 2026, 13:21" (user's timezone)
 *   f.money(14500000)               -> "14 500 000 F CFA" (organisation currency)
 *   f.money(1250.5, 'GHS')          -> "GH₵1,250.50"
 *   f.number(0.98, 2)               -> "0.98"
 *   f.percent(0.14)                 -> "14%"
 */
export type Formatter = ReturnType<typeof makeFormatter>;

type Shared = {
    auth?: {
        user?: { locale?: string | null; timezone?: string | null } | null;
    };
    workspace?: { currentOrganization?: { currency?: string | null } | null };
};

const DATE_ONLY = /^\d{4}-\d{2}-\d{2}$/;

function isExactDecimal(value: string): value is `${number}` {
    return /^-?\d+(?:\.\d+)?$/.test(value);
}

function toDate(value: string | number | Date): Date {
    if (value instanceof Date) return value;
    // A plain calendar date has no time zone: read it as noon UTC so it never
    // shifts to the previous or next day.
    if (typeof value === 'string' && DATE_ONLY.test(value))
        return new Date(`${value}T12:00:00Z`);
    return new Date(value);
}

export function makeFormatter(
    locale = 'en-GB',
    timeZone = 'Africa/Lome',
    currency = 'XOF',
) {
    const tzFor = (value: string | number | Date) =>
        typeof value === 'string' && DATE_ONLY.test(value) ? 'UTC' : timeZone;
    const blank = (value: unknown) =>
        value === null || value === undefined || value === '';

    const decimalFormats = new Map<string, Intl.NumberFormat>();
    let decimalDigits: string[] | undefined;

    return {
        locale,
        timeZone,
        currency,
        date(value: string | number | Date | null | undefined): string {
            if (blank(value)) return '—';
            const d = toDate(value as string);
            return new Intl.DateTimeFormat(locale, {
                day: 'numeric',
                month: 'short',
                year: 'numeric',
                timeZone: tzFor(value as string),
            }).format(d);
        },
        dateShort(value: string | number | Date | null | undefined): string {
            if (blank(value)) return '—';
            const d = toDate(value as string);
            return new Intl.DateTimeFormat(locale, {
                day: 'numeric',
                month: 'short',
                timeZone: tzFor(value as string),
            }).format(d);
        },
        dateTime(value: string | number | Date | null | undefined): string {
            if (blank(value)) return '—';
            return new Intl.DateTimeFormat(locale, {
                day: 'numeric',
                month: 'short',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                timeZone,
            }).format(toDate(value as string));
        },
        weekday(
            value: string | number | Date | null | undefined,
            style: 'short' | 'long' = 'short',
        ): string {
            if (blank(value)) return '—';
            return new Intl.DateTimeFormat(locale, {
                weekday: style,
                timeZone: tzFor(value as string),
            }).format(toDate(value as string));
        },
        monthYear(value: string | number | Date | null | undefined): string {
            if (blank(value)) return '—';
            return new Intl.DateTimeFormat(locale, {
                month: 'short',
                year: 'numeric',
                timeZone: tzFor(value as string),
            }).format(toDate(value as string));
        },
        money(
            amount: number | string | null | undefined,
            code: string = currency,
            digits?: number,
        ): string {
            if (amount === null || amount === undefined || Number.isNaN(amount))
                return '—';
            if (typeof amount === 'string' && !isExactDecimal(amount))
                return '—';
            return new Intl.NumberFormat(locale, {
                style: 'currency',
                currency: code,
                maximumFractionDigits: digits,
                minimumFractionDigits: digits,
            }).format(amount);
        },
        number(value: number | null | undefined, digits = 0): string {
            if (value === null || value === undefined || Number.isNaN(value))
                return '—';
            return new Intl.NumberFormat(locale, {
                maximumFractionDigits: digits,
                minimumFractionDigits: digits,
            }).format(value);
        },
        /** Formats a server decimal without converting its value to a float. */
        decimal(value: string, showPlus = false): string {
            const match = /^(-?)(\d+)(?:\.(\d{1,20}))?$/.exec(value);
            if (!match) return '—';
            const [, minus, whole, fraction = ''] = match;
            const integer = BigInt(whole);
            const nonzero = integer !== 0n || /[1-9]/.test(fraction);
            const negative = !!minus && nonzero;
            const positiveFraction =
                showPlus && !negative && nonzero && integer === 0n;
            const signDisplay = showPlus && !negative ? 'exceptZero' : 'auto';
            const formatKey = fraction.length + ':' + signDisplay;
            let signed = decimalFormats.get(formatKey);
            if (!signed) {
                signed = new Intl.NumberFormat(locale, {
                    signDisplay,
                    minimumFractionDigits: fraction.length,
                    maximumFractionDigits: fraction.length,
                });
                decimalFormats.set(formatKey, signed);
            }
            if (!decimalDigits) {
                const numerals = new Intl.NumberFormat(locale, {
                    useGrouping: false,
                });
                decimalDigits = Array.from({ length: 10 }, (_, digit) =>
                    numerals.format(digit),
                );
            }
            const digits = decimalDigits;
            const wholeForFormat = negative
                ? integer === 0n
                    ? -0
                    : -integer
                : positiveFraction
                  ? 1n
                  : integer;
            return signed
                .formatToParts(wholeForFormat)
                .map((part) => {
                    if (positiveFraction && part.type === 'integer')
                        return digits[0];
                    if (part.type === 'fraction')
                        return Array.from(
                            fraction,
                            (digit) => digits[Number(digit)],
                        ).join('');
                    return part.value;
                })
                .join('');
        },
        /** value is a ratio: 0.14 -> "14%" */
        percent(value: number | null | undefined, digits = 0): string {
            if (value === null || value === undefined || Number.isNaN(value))
                return '—';
            return new Intl.NumberFormat(locale, {
                style: 'percent',
                maximumFractionDigits: digits,
                minimumFractionDigits: digits,
            }).format(value);
        },
    };
}

export function useFormat(guestLocale?: string): Formatter {
    const props = usePage().props as Shared;
    const locale = props.auth?.user?.locale || guestLocale || 'en-GB';
    const timeZone = props.auth?.user?.timezone || 'Africa/Lome';
    const currency = props.workspace?.currentOrganization?.currency || 'XOF';
    return useMemo(
        () => makeFormatter(locale, timeZone, currency),
        [locale, timeZone, currency],
    );
}
