import { type Translate, msg } from '@/lib/i18n';
export type Scheme = {
    id: number;
    document_type: string;
    label: string;
    pattern: string;
    reset: string;
    start_at: number;
    legal_entity_id: number | null;
    legal_entity_name: string | null;
    per_entity: boolean;
    scope_label: string | null;
    next_number: string;
    next_sequence: number;
    next_year_number: string;
    used: boolean;
    is_default: boolean;
};

export type NumberingEntity = {
    id: number;
    name: string;
    code: string;
    fiscal_year_start_month: number;
    is_primary: boolean;
};

export type NumberingProps = {
    organization: { id: number; name: string; slug: string };
    canEdit: boolean;
    schemes: Scheme[];
    entities: NumberingEntity[];
};

export const RESETS = [
    { value: 'never', label: msg('Never') },
    { value: 'yearly', label: msg('Every year') },
    { value: 'monthly', label: msg('Every month') },
    { value: 'fiscal_year', label: msg('Every fiscal year') },
];

export const resetName = (value: string) =>
    RESETS.find((r) => r.value === value)?.label ?? value;

export type PatternPart =
    | { kind: 'text'; text: string }
    | { kind: 'token'; token: string; label: string };

const TOKEN_LABELS: Record<string, string> = {
    YYYY: msg('Year'),
    YY: msg('Year (2 digits)'),
    MM: msg('Month'),
    FY: msg('Fiscal year'),
    ENTITY: msg('Entity code'),
};

export function partsOf(
    t: Translate,
    pattern: string,
    scopeLabel: string | null,
): PatternPart[] {
    const parts: PatternPart[] = [];
    for (const piece of pattern.split(/(\{[^{}]*\})/)) {
        if (piece === '') continue;
        const token = piece.replace(/^\{|\}$/g, '');
        if (!piece.startsWith('{')) {
            parts.push({ kind: 'text', text: piece });
        } else if (/^SEQ:\d+$/.test(token)) {
            const digits = Number(token.slice(4));
            parts.push({
                kind: 'token',
                token,
                label:
                    digits === 1
                        ? t('Number, :count digit', { count: digits })
                        : t('Number, :count digits', { count: digits }),
            });
        } else if (token === 'SCOPE') {
            parts.push({
                kind: 'token',
                token,
                label: scopeLabel ?? t('Scope'),
            });
        } else if (TOKEN_LABELS[token]) {
            parts.push({ kind: 'token', token, label: t(TOKEN_LABELS[token]) });
        } else {
            parts.push({ kind: 'text', text: piece });
        }
    }
    return parts;
}

export function insertableTokens(t: Translate, scopeLabel: string | null) {
    const tokens = [
        { token: '{SEQ:4}', label: t('Number') },
        { token: '{YYYY}', label: t('Year') },
        { token: '{YY}', label: t('Year (2 digits)') },
        { token: '{MM}', label: t('Month') },
        { token: '{FY}', label: t('Fiscal year') },
        { token: '{ENTITY}', label: t('Entity code') },
    ];
    if (scopeLabel) tokens.push({ token: '{SCOPE}', label: scopeLabel });
    return tokens;
}

const pad = (value: number, width: number) =>
    String(value).padStart(width, '0');

export function fiscalYearOf(date: Date, startMonth: number): number {
    const year = date.getFullYear();
    return startMonth > 1 && date.getMonth() + 1 < startMonth ? year - 1 : year;
}

/** The same rules as the server: only used to show a preview while typing. */
export function expandPattern(
    pattern: string,
    sequence: number,
    date: Date,
    fiscalYear: number,
    entityCode: string,
    scope: string,
): string {
    return pattern.replace(
        /\{(SEQ:\d{1,2}|YYYY|YY|MM|FY|ENTITY|SCOPE)\}/g,
        (_all, token: string) => {
            if (token.startsWith('SEQ:')) {
                return pad(sequence, Number(token.slice(4)));
            }
            switch (token) {
                case 'YYYY':
                    return String(date.getFullYear());
                case 'YY':
                    return pad(date.getFullYear() % 100, 2);
                case 'MM':
                    return pad(date.getMonth() + 1, 2);
                case 'FY':
                    return String(fiscalYear);
                case 'ENTITY':
                    return entityCode;
                default:
                    return scope;
            }
        },
    );
}

/** Returns a plain-language problem, or null when the pattern can be saved. */
export function patternProblem(
    t: Translate,
    pattern: string,
    reset: string,
): string | null {
    if (pattern.trim() === '' || pattern.length > 80) {
        return t('The pattern must be between 1 and 80 characters.');
    }
    const pieces = pattern.split(/(\{[^{}]*\})/).filter((p) => p !== '');
    const tokens: string[] = [];
    for (const piece of pieces) {
        if (piece.startsWith('{')) {
            if (!/^\{(SEQ:\d{1,2}|YYYY|YY|MM|FY|ENTITY|SCOPE)\}$/.test(piece)) {
                return t(':part is not a known part.', { part: piece });
            }
            tokens.push(piece.slice(1, -1));
        } else if (!/^[A-Za-z0-9\-/._]+$/.test(piece)) {
            return t(
                'Use only letters, digits and the signs - / . _ between the parts.',
            );
        }
    }
    const numbers = tokens.filter((t) => t.startsWith('SEQ:'));
    if (numbers.length !== 1) {
        return t('The pattern needs the Number part exactly once.');
    }
    const digits = Number(numbers[0].slice(4));
    if (digits < 1 || digits > 8) {
        return t('The number can have between 1 and 8 digits.');
    }
    const hasYear = tokens.includes('YYYY') || tokens.includes('YY');
    if (reset === 'yearly' && !hasYear) {
        return t(
            'Numbers that start again every year must show the year, or two years would share the same number.',
        );
    }
    if (reset === 'monthly' && !(hasYear && tokens.includes('MM'))) {
        return t(
            'Numbers that start again every month must show the year and the month.',
        );
    }
    if (reset === 'fiscal_year' && !tokens.includes('FY')) {
        return t(
            'Numbers that start again every fiscal year must show the fiscal year.',
        );
    }
    const longest = expandPattern(
        pattern,
        Number('9'.repeat(digits)),
        new Date(2026, 11, 31),
        2026,
        'ABCDEFGH',
        'ABCDEF',
    );
    if (longest.length > 40) {
        return t('The finished number would be longer than 40 characters.');
    }
    return null;
}
