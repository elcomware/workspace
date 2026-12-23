import { type Formatter } from '@/lib/format';
import { msg, type Translate } from '@/lib/i18n';
export type DirectionSection =
    | 'overview'
    | 'map'
    | 'okrs'
    | 'kpis'
    | 'initiatives'
    | 'annual'
    | 'stakeholders'
    | 'reviews'
    | 'units';

export type PlanInfo = {
    id: number;
    name: string;
    start: number;
    end: number;
    starts: string;
    ends: string;
    approach: string;
    intent: string;
    mission: string;
    vision: string;
    values: string[];
    status: string;
    elapsedPercent: number;
};

export type Perspective = {
    id: number;
    planId: number;
    code: string;
    name: string;
    description: string;
    position: number;
    colorToken: string;
    objectiveCount: number;
    averageProgress: number;
};

export type KrCheckin = {
    id: number;
    date: string;
    value: number;
    confidence: number;
    comment: string;
    by: string;
    evidenceAssetId: number | null;
    evidenceTitle: string | null;
};

export type KeyResult = {
    id: number;
    objectiveId: number;
    ownerId: number | null;
    ownerName: string;
    title: string;
    metricType: string;
    unit: string;
    baseline: number;
    target: number;
    currentValue: number;
    direction: string;
    method: string;
    confidence: number;
    weight: number;
    dueOn: string | null;
    progress: number;
    checkins: KrCheckin[];
};

export type DirectionObjective = {
    id: number;
    goalKey: string | null;
    planId: number;
    year: number;
    parentId: number | null;
    perspectiveId: number | null;
    perspectiveCode: string;
    perspectiveName: string;
    perspectiveColor: string;
    unitId: number;
    unitName: string;
    ownerId: number;
    ownerName: string;
    title: string;
    description: string;
    period: string;
    level: string;
    teamName: string;
    confidence: number;
    status: string;
    dueOn: string;
    weight: number;
    progress: number;
    keyResults: KeyResult[];
};

export type ObjectiveLink = {
    id: number;
    fromId: number;
    toId: number;
    label: string;
};

export type KpiReading = {
    id: string;
    date: string;
    value: number;
    note: string;
    by: string | null;
    source: string;
};

export type IndicatorSourceWindow = {
    id: string;
    start: string;
    end: string;
    source: string;
    reducer: string;
    expected: number;
    received: number;
    pending: number;
    returned: number;
    actual: number | null;
    overdue: boolean;
};

export type KpiItem = {
    id: number;
    objectiveId: number;
    objectiveTitle: string;
    unitId: number | null;
    unitName: string;
    year: number;
    parentIndicatorId: number | null;
    ownerId: number | null;
    ownerName: string;
    name: string;
    definition: string;
    formula: string;
    unit: string;
    cadence: string;
    direction: string;
    method: string;
    baseline: number;
    target: number;
    actual: number | null;
    gap: number | null;
    attainment: number | null;
    status: string;
    thresholdGreen: number | null;
    thresholdAmber: number | null;
    thresholdRed: number | null;
    quarterlyTargets: Record<string, number | null> | null;
    quarterlyActuals: Record<string, number | null>;
    measurements: KpiReading[];
    sourceWindows: IndicatorSourceWindow[];
    allowedSources: Record<string, string[]>;
};

export type DeliveryProjectHealth = {
    id: number;
    code: string;
    name: string;
    status: string;
    health: string;
    progressPercent: number;
    starts: string | null;
    ends: string | null;
    tasksTotal: number;
    tasksDone: number;
    overdueTasks: number;
    client: string;
};

export type InitiativeItem = {
    id: number;
    planId: number;
    objectiveId: number;
    objectiveTitle: string;
    projectId: number | null;
    projectHealth: DeliveryProjectHealth | null;
    title: string;
    description: string;
    ownerId: number;
    ownerName: string;
    status: string;
    health: string;
    budget: number;
    spent: number;
    startsOn: string | null;
    endsOn: string | null;
    baselineStart: string | null;
    baselineEnd: string | null;
    progress: number;
    valueScore: number;
    effortScore: number;
};

export type StakeReadingItem = {
    id: number | string;
    date: string;
    value: number;
    note: string;
    by: string | null;
    source: string;
};

export type StakeCommitment = {
    id: string;
    title: string;
    goalTitle: string;
    source: string;
    measure: string;
    symbol: string;
    target: number | null;
    actual: number | null;
    year: number;
    status: string;
    lastReading: StakeReadingItem | null;
    readings: StakeReadingItem[];
};

export type StakeholderProfile = {
    id: number;
    name: string;
    kind: string;
    power: number;
    interestLevel: number;
    engagementStrategy: string;
    ownerId: number | null;
    ownerName: string;
    notes: string;
    metCount: number;
    shortfallCount: number;
    lastReading: {
        date: string;
        value: number;
        symbol: string;
        note: string;
        status: string;
    } | null;
    stakes: StakeCommitment[];
};

export type DecisionItem = {
    id: string;
    kind: string;
    title: string;
    reason:
        | { type: 'objective'; progress: number; confidence: number }
        | { type: 'paused' }
        | { type: 'behind'; progress: number }
        | { type: 'agenda'; count: number };
    scheduledOn?: string | null;
    status: string;
    section: DirectionSection;
    recordId: number;
};

export type ReviewAgendaItem = {
    id: string;
    kind: string;
    title: string;
    status: string;
    ref_id?: number;
    notes?: string;
};

export type ReviewDecision = {
    id: string;
    text: string;
};

export type ReviewAction = {
    id: string;
    title: string;
    owner: string;
    due: string;
    status: string;
};

export type StrategyReview = {
    id: number;
    planId: number;
    title: string;
    quarter: string;
    scheduledOn: string;
    status: string;
    chairId: number | null;
    chairName: string;
    agenda: ReviewAgendaItem[];
    decisions: ReviewDecision[];
    actions: ReviewAction[];
    exportedDocumentId: number | null;
    summary: string;
};

export type RecentCheckin = {
    id: number;
    keyResultId: number;
    objectiveId: number | null;
    keyResultTitle: string;
    date: string;
    value: number;
    confidence: number;
    comment: string;
    byId?: number | null;
    by: string;
    evidenceTitle: string | null;
};

export type UnitTreeItem = {
    id: number;
    parentId: number | null;
    code: string;
    name: string;
    leadMemberId?: number | null;
    leadName: string | null;
    officerTitle: string | null;
    charter: string | null;
    teams: { id: number; name: string }[];
    objectiveCount: number;
    kpiCount: number;
    averageProgress: number | null;
    objectives: {
        id: number;
        title: string;
        status: string;
        progress: number;
    }[];
    kpis: {
        id: number;
        name: string;
        status: string;
        actual: number | null;
        target: number;
        unit: string;
    }[];
};

export type DirectionData = {
    companyQuotedWork?: {
        period: { start: string; end: string } | null;
        totals:
            | {
                  currency: string;
                  proposals: number;
                  quotedValue: string | null;
              }[]
            | null;
        setupHref: string | null;
    } | null;
    activePlanId: number | null;
    activeYear?: number;
    activeSection: DirectionSection;
    canManage: boolean;
    me: number;
    today: string;
    currency: string;
    plans: PlanInfo[];
    perspectives: Perspective[];
    objectives: DirectionObjective[];
    objectiveLinks: ObjectiveLink[];
    kpis: KpiItem[];
    annualKpis?: KpiItem[];
    initiatives: InitiativeItem[];
    stakeholderProfiles: StakeholderProfile[];
    decisionsNeeded: DecisionItem[];
    reviews: StrategyReview[];
    suggestedAgenda: ReviewAgendaItem[];
    recentCheckins: RecentCheckin[];
    unitTree: UnitTreeItem[];
    deliveryProjects: DeliveryProjectHealth[];
    members: { id: number; name: string; role: string }[];
};

export const fmtDate = (
    formatter: Formatter,
    value: string | null | undefined,
) => formatter.date(value);

export function fmtMoney(
    formatter: Formatter,
    n: number,
    currency = formatter.currency,
): string {
    return formatter.money(n, currency);
}

export function fmtNum(
    formatter: Formatter,
    n: number | null | undefined,
    unit = '',
): string {
    return n === null || n === undefined || !Number.isFinite(n)
        ? '—'
        : unit === '%'
          ? formatter.percent(n / 100, 1)
          : formatter.number(n, 1) + (unit ? ' ' + unit : '');
}

export function fmtConfidence(
    formatter: Formatter,
    n: number,
    t: Translate,
): string {
    return t('Confidence: :level (:percent)', {
        level: n >= 75 ? t('High') : n >= 50 ? t('Medium') : t('Low'),
        percent: formatter.percent(n / 100),
    });
}

export function pluralize(
    count: number,
    singular: string,
    plural?: string,
): string {
    return `${count} ${count === 1 ? singular : (plural ?? `${singular}s`)}`;
}

export const PERSPECTIVE_QUESTIONS: Record<string, string> = {
    financial: msg('Are we financially sustainable?'),
    customer: msg('Are partners and users well served?'),
    process: msg('Are our workflows fast and reliable?'),
    learning: msg('Are our teams growing and independent?'),
};

const STANDARD_PERSPECTIVE_NAMES: Record<string, string> = {
    financial: msg('Financial'),
    customer: msg('Customer'),
    process: msg('Internal Process'),
    learning: msg('Learning & Growth'),
};

export function perspectiveLabel(
    code: string,
    name: string,
    t: Translate,
): string {
    return STANDARD_PERSPECTIVE_NAMES[code] === name ? t(name) : name;
}
export function perspectiveQuestion(
    code: string,
    name: string,
    description: string,
    t: Translate,
): string {
    return STANDARD_PERSPECTIVE_NAMES[code] === name &&
        PERSPECTIVE_QUESTIONS[code]
        ? t(PERSPECTIVE_QUESTIONS[code])
        : description;
}
