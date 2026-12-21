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
            amount: number | null | undefined,
            code: string = currency,
            digits?: number,
        ): string {
            if (amount === null || amount === undefined || Number.isNaN(amount))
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

export function useFormat(): Formatter {
    const props = usePage().props as Shared;
    const locale = props.auth?.user?.locale || 'en-GB';
    const timeZone = props.auth?.user?.timezone || 'Africa/Lome';
    const currency = props.workspace?.currentOrganization?.currency || 'XOF';
    return useMemo(
        () => makeFormatter(locale, timeZone, currency),
        [locale, timeZone, currency],
    );
}
