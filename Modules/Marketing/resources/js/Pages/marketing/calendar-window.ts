/** The planner describes calendar dates, never inferred campaign durations. */
const DAY = 86_400_000;
export const PERIOD_DAYS = 14;

const time = (date: string) => Date.parse(date + 'T00:00:00Z');
const iso = (value: number) => new Date(value).toISOString().slice(0, 10);

export function mondayOf(date: string): string {
    const start = time(date);
    const weekday = new Date(start).getUTCDay();
    return iso(start - ((weekday + 6) % 7) * DAY);
}

export function periodDays(date: string): string[] {
    return Array.from({ length: PERIOD_DAYS }, (_, index) =>
        iso(time(date) + index * DAY),
    );
}

/** Inclusive groups for the month band above the exact date cells. */
export function monthGroups(
    days: readonly string[],
): { first: string; start: number; length: number }[] {
    const groups: { first: string; start: number; length: number }[] = [];
    days.forEach((day, index) => {
        const previous = groups.at(-1);
        if (previous && previous.first.slice(0, 7) === day.slice(0, 7)) {
            previous.length += 1;
        } else {
            groups.push({ first: day, start: index, length: 1 });
        }
    });
    return groups;
}

export function shiftPeriod(date: string, periods: number): string {
    return iso(time(date) + periods * PERIOD_DAYS * DAY);
}

export function campaignSpan(
    starts: string,
    ends: string | null,
    period: string,
): { start: number; length: number } | null {
    const first = time(starts);
    const last = time(ends ?? starts);
    const window = time(period);
    if (
        !Number.isFinite(first) ||
        !Number.isFinite(last) ||
        !Number.isFinite(window) ||
        last < first
    )
        return null;
    const start = Math.max(0, (first - window) / DAY);
    const finish = Math.min(PERIOD_DAYS - 1, (last - window) / DAY);
    if (finish < start) return null;
    return { start, length: finish - start + 1 };
}

export function sourceBarWidth(value: number, highest: number): number {
    return highest > 0
        ? Math.min(100, Math.max(0, (value / highest) * 100))
        : 0;
}
