export type CalendarKind =
    | 'personal'
    | 'delivery'
    | 'goal'
    | 'marketing'
    | 'learning';
export type CalendarEntry = {
    key: string;
    kind: CalendarKind;
    date: string;
    title: string;
    href: string | null;
    timezone: string | null;
    startUtc: string | null;
    endUtc: string | null;
    occurrenceId?: number | null;
    occurrenceVersion?: number | null;
};
export type TimingEntry = Pick<
    CalendarEntry,
    'key' | 'kind' | 'date' | 'timezone' | 'startUtc' | 'endUtc'
>;

const preferences: Record<string, (value: string) => boolean> = {
    work_tab: (value) => ['personal', 'assigned'].includes(value),
    work_mode: (value) => ['list', 'board'].includes(value),
    work_filter: (value) =>
        [
            'open',
            'today',
            'overdue',
            'upcoming',
            'done',
            'all',
            'skipped',
        ].includes(value),
    work_page: (value) =>
        /^[1-9]\d{0,4}$/.test(value) && Number(value) <= 10000,
    assigned_page: (value) =>
        /^[1-9]\d{0,4}$/.test(value) && Number(value) <= 10000,
    agenda_month: (value) =>
        /^(?:19\d{2}|20\d{2}|2100)-(?:0[1-9]|1[0-2])$/.test(value),
};

export function calendarOrigin(source: URLSearchParams, fromCalendar = false) {
    const result = new URLSearchParams();
    for (const [key, check] of Object.entries(preferences)) {
        const value = source.get(fromCalendar ? 'return_' + key : key);
        if (value && check(value)) result.set('return_' + key, value);
    }
    return result;
}
export function calendarReturnUrl(slug: string, source: URLSearchParams) {
    const query = new URLSearchParams({ view: 'mine', organization: slug });
    for (const [name, value] of calendarOrigin(source, true))
        query.set(name.slice(7), value);
    return '/dashboard?' + query;
}
export function calendarUrl(
    path: string,
    origin: URLSearchParams,
    view?: string,
    anchor?: string,
) {
    const query = new URLSearchParams(origin);
    if (view) query.set('view', view);
    if (anchor) query.set('anchor', anchor);
    return path + (query.size ? '?' + query : '');
}
function localParts(instant: Date, timezone: string) {
    const fmt = new Intl.DateTimeFormat('en-CA', {
        timeZone: timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hourCycle: 'h23',
    });
    const parts = Object.fromEntries(
        fmt.formatToParts(instant).map((p) => [p.type, p.value]),
    );
    return {
        date: parts.year + '-' + parts.month + '-' + parts.day,
        minute:
            Number(parts.hour) * 60 +
            Number(parts.minute) +
            Number(parts.second) / 60,
    };
}
export type Timing =
    | { type: 'dated' }
    | { type: 'special' }
    | { type: 'grid'; start: number; end: number };
export function classifyTiming(entry: TimingEntry): Timing {
    if (
        !['personal', 'learning'].includes(entry.kind) ||
        (!entry.startUtc && !entry.endUtc)
    )
        return { type: 'dated' };
    if (!entry.startUtc || !entry.endUtc || !entry.timezone)
        return { type: 'special' };
    try {
        const start = new Date(entry.startUtc),
            end = new Date(entry.endUtc);
        const elapsed = (end.getTime() - start.getTime()) / 60000;
        if (!Number.isFinite(elapsed) || elapsed <= 0)
            return { type: 'special' };
        const a = localParts(start, entry.timezone),
            b = localParts(end, entry.timezone);
        // Wall-clock grid is only true for same-civil-date intervals with
        // matching real duration. DST discontinuities/overnight are listed
        // with both actual endpoints instead of assigning a fictitious block.
        if (
            a.date !== entry.date ||
            b.date !== entry.date ||
            Math.abs(b.minute - a.minute - elapsed) > 0.001
        )
            return { type: 'special' };
        return { type: 'grid', start: a.minute, end: b.minute };
    } catch {
        return { type: 'special' };
    }
}
export function timedLabel(entry: TimingEntry, locale: string) {
    if (!entry.startUtc || !entry.endUtc || !entry.timezone) return null;
    try {
        const a = new Date(entry.startUtc),
            b = new Date(entry.endUtc);
        const full =
            localParts(a, entry.timezone).date !== entry.date ||
            localParts(b, entry.timezone).date !== entry.date;
        const fmt = new Intl.DateTimeFormat(locale, {
            timeZone: entry.timezone,
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
            ...(full
                ? ({ day: 'numeric', month: 'short', year: 'numeric' } as const)
                : {}),
            ...(classifyTiming(entry).type === 'special'
                ? ({ timeZoneName: 'shortOffset' } as const)
                : {}),
        });
        return fmt.format(a) + ' – ' + fmt.format(b);
    } catch {
        return null;
    }
}
export function layoutTimed<T extends TimingEntry>(source: T[]) {
    const slots = source
        .flatMap((entry) => {
            const timing = classifyTiming(entry);
            return timing.type === 'grid'
                ? [
                      {
                          entry,
                          start: timing.start,
                          end: timing.end,
                          lane: 0,
                          lanes: 1,
                      },
                  ]
                : [];
        })
        .sort(
            (a, b) =>
                a.entry.date.localeCompare(b.entry.date) ||
                a.start - b.start ||
                a.end - b.end ||
                a.entry.key.localeCompare(b.entry.key),
        );
    let group: typeof slots = [];
    let ends: number[] = [];
    let lastDate = '',
        maxEnd = 0;
    const finish = () => {
        for (const slot of group) slot.lanes = ends.length;
        group = [];
        ends = [];
        maxEnd = 0;
    };
    for (const slot of slots) {
        if (slot.entry.date !== lastDate || slot.start >= maxEnd) finish();
        lastDate = slot.entry.date;
        let lane = ends.findIndex((end) => end <= slot.start);
        if (lane < 0) lane = ends.length;
        ends[lane] = slot.end;
        slot.lane = lane;
        group.push(slot);
        maxEnd = Math.max(maxEnd, slot.end);
    }
    finish();
    return slots;
}
export function visibleHours(
    source: TimingEntry[],
    fullDay: boolean,
): [number, number] {
    if (fullDay) return [0, 24];
    const slots = layoutTimed(source).filter(
        (slot) => slot.start >= 8 * 60 && slot.end <= 18 * 60,
    );
    return [8, Math.max(12, ...slots.map((slot) => Math.ceil(slot.end / 60)))];
}
