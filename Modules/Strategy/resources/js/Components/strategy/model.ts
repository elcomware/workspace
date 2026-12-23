import { type Formatter } from '@/lib/format';
import type { FormEvent } from 'react';

// Shapes of the planning desk's server props (Modules/Strategy PlanningState)
// and the scoring helpers of the prototype's strategy.mjs / Strategy.tsx.

export type Plan = {
    id: number;
    name: string;
    start: number;
    end: number;
    approach: string;
    intent: string;
};
export type Annual = {
    year: number;
    target: number | null;
    task: string;
    actual: number | null;
    baseline: number | null;
    lower: boolean;
    measure: string;
    symbol: string;
    method: string;
};
export type Goal = {
    id: string;
    planId: number;
    title: string;
    area: string;
    unit: string;
    unitId: number;
    owner: number;
    measure: string;
    symbol: string;
    audience: string;
    baseline: number;
    lower: boolean;
    method: string;
    annual: Annual[];
};
export type Update = {
    id: string;
    goalId: string;
    date: string;
    value: number;
    by: number | null;
    note: string;
    source: string;
};
export type Position = {
    id: number;
    planId: number;
    offer: number;
    approach: string;
    reason: string;
};
export type Check = {
    id: number;
    offer: number;
    planId: number;
    date: string;
    quality: number;
    revenue: number;
    cost: number;
    note: string;
    by: number | null;
};
export type Group = { id: number; name: string };
export type Stake = {
    id: string;
    groupId: number;
    goalId: string;
    title: string;
    source: 'Direct' | 'Objective';
    measure: string;
    symbol: string;
    method: string;
    lower: boolean;
    targets: { year: number; value: number | null }[];
};
export type Reading = {
    id: number;
    stakeId: string;
    by: number;
    date: string;
    value: number;
    note: string;
};
export type Register = {
    groups: Group[];
    stakes: Stake[];
    readings: Reading[];
};
export type StrategyState = {
    plans: Plan[];
    goals: Goal[];
    updates: Update[];
    positions: Position[];
    checks: Check[];
    stakeholders: Register;
};
export type StrategyProps = {
    organization: {
        id: number;
        name: string;
        slug: string;
        currency: string;
    };
    strategy: StrategyState;
    members: { id: number; name: string; role: string }[];
    units: { id: number; name: string }[];
    offers: { id: number; title: string; group: string }[];
    lines: {
        year: number;
        offer: number | null;
        value: number;
        quantity: number;
        status: string;
    }[];
    choices: string[];
    methods: string[];
    areas: string[];
    me: number;
    admin: boolean;
    moneyAccess: boolean;
    today: string;
};
/** Sends a write and reports success; the caller shows the error. */
export type Send = (
    method: 'post' | 'put',
    url: string,
    data: Record<string, unknown>,
) => Promise<boolean>;

export const number = (formatter: Formatter, n: number) =>
    formatter.number(n, 1);
export const clamp = (value: number) => Math.max(0, Math.min(100, value));
export const avg = (values: number[]) =>
    values.reduce((sum, value) => sum + value, 0) / values.length;

/** Text fields of a submitted form, trimmed (files and missing fields read as empty). */
export function formData(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);

    return (key: string) => {
        const value = data.get(key);

        return typeof value === 'string' ? value.trim() : '';
    };
}

export function annualResult(g: Goal, s: StrategyState, year: number) {
    const records = s.updates
        .filter((u) => u.goalId === g.id && +u.date.slice(0, 4) === year)
        .sort((a, b) => a.date.localeCompare(b.date));
    const annual = g.annual.find((a) => a.year === year) ?? {
        year,
        target: null,
        task: '',
        actual: null,
        baseline: null,
        lower: g.lower,
        measure: g.measure,
        symbol: g.symbol,
        method: g.method,
    };
    const actual = annual.actual;
    const target = annual.target ?? 0;
    const progress =
        actual === null ||
        annual.target === null ||
        annual.baseline === null ||
        target === annual.baseline
            ? null
            : Math.round(
                  ((actual - annual.baseline) * 100) /
                      (target - annual.baseline),
              );

    return {
        ...g,
        baseline: annual.baseline ?? g.baseline,
        lower: annual.lower,
        symbol: annual.symbol,
        measure: annual.measure,
        method: annual.method,
        task: annual.task,
        target,
        records,
        actual,
        progress,
    };
}
export type Result = ReturnType<typeof annualResult>;

export type StakeResult = {
    goal: Goal;
    records: {
        id: number | string;
        date: string;
        value: number;
        note: string;
        by: number | null;
    }[];
    measure: string;
    symbol: string;
    method: string;
    lower: boolean;
    target: number | null;
    actual: number | null;
    gap: number | null;
    status: 'Met' | 'Shortfall' | 'Unreported';
};
export type StakeRow = StakeResult & {
    id: string;
    group: string;
    stake: Stake;
};

function stakeResult(
    s: StrategyState,
    stake: Stake,
    year: number,
): StakeResult | null {
    const objective = s.goals.find((g) => g.id === stake.goalId);

    if (!objective) {
        return null;
    }

    const linked = stake.source === 'Objective';
    const metric = linked ? annualResult(objective, s, year) : stake;
    const target =
        (linked
            ? objective.annual.find((a) => a.year === year)?.target
            : stake.targets.find((a) => a.year === year)?.value) ?? null;
    const records = (
        linked
            ? s.updates.filter((r) => r.goalId === objective.id)
            : s.stakeholders.readings.filter((r) => r.stakeId === stake.id)
    )
        .filter((r) => +r.date.slice(0, 4) === year)
        .sort((a, b) => a.date.localeCompare(b.date));
    const total = records.reduce((a, b) => a + b.value, 0);
    const last = records[records.length - 1];
    const actual = linked
        ? annualResult(objective, s, year).actual
        : !records.length
          ? null
          : metric.method === 'Total'
            ? total
            : metric.method === 'Average'
              ? total / records.length
              : last.value;
    const gap =
        actual === null || target === null
            ? null
            : Math.round(
                  (metric.lower ? target - actual : actual - target) * 1e8,
              ) / 1e8;

    return {
        goal: objective,
        records,
        measure: metric.measure,
        method: metric.method,
        symbol: metric.symbol,
        lower: metric.lower,
        target,
        actual,
        gap,
        status: gap === null ? 'Unreported' : gap >= 0 ? 'Met' : 'Shortfall',
    };
}

export function stakeRows(
    s: StrategyState,
    planId: number,
    year: number,
    unit = '',
): StakeRow[] {
    const groups = new Map(s.stakeholders.groups.map((g) => [g.id, g.name]));
    const rows: StakeRow[] = [];

    for (const stake of s.stakeholders.stakes) {
        const group = groups.get(stake.groupId);
        const result = stakeResult(s, stake, year);

        if (
            group === undefined ||
            result === null ||
            result.goal.planId !== planId ||
            (unit && result.goal.unit !== unit)
        ) {
            continue;
        }

        rows.push({ id: stake.id, group, stake, ...result });
    }

    return rows;
}

export const amount = (
    formatter: Formatter,
    value: number | null,
    unit: string,
) => {
    if (value === null) {
        return '—';
    }

    const label =
        Math.abs(value) === 1 &&
        /^(teams|days|hours|months|projects|clients|years|weeks|points|units)$/i.test(
            unit,
        )
            ? unit.slice(0, -1)
            : unit;

    return label === '%'
        ? formatter.percent(value / 100, 3)
        : formatter.number(value, 3) + ' ' + label;
};
export function difference(formatter: Formatter, r: StakeRow) {
    if (r.gap === null) {
        return '—';
    }

    if (r.gap === 0) {
        return 'On target';
    }

    return (
        (r.gap > 0 ? '+' : '−') +
        amount(formatter, Math.abs(r.gap), r.symbol === '%' ? 'pp' : r.symbol)
    );
}
export function stakeholderReport(formatter: Formatter, rows: StakeRow[]) {
    if (!rows.length) {
        return [];
    }

    return [
        '## Stakeholder outcomes',
        ...rows.flatMap((r) => {
            const last = r.records[r.records.length - 1];

            return [
                r.group + ' · ' + r.stake.title,
                r.measure +
                    ' · ' +
                    amount(formatter, r.actual, r.symbol) +
                    ' / ' +
                    amount(formatter, r.target, r.symbol) +
                    ' · ' +
                    r.status +
                    ' · ' +
                    difference(formatter, r),
                ...(last
                    ? [formatter.date(last.date) + ' · ' + last.note]
                    : []),
            ];
        }),
    ];
}
