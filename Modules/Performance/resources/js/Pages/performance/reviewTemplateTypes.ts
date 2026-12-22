export type Localized = { en?: string | null; fr?: string | null };
export type Axis = 'performance' | 'development';
export type AnswerType =
    | 'single_choice'
    | 'multiple_choice'
    | 'rating'
    | 'numeric'
    | 'short_text'
    | 'rich_text';
export type Scoring = 'qualitative' | 'choice' | 'numeric' | 'rubric';
export type Pillar = 'people' | 'process' | 'purpose' | null;
export type ReviewerRole = 'self' | 'peer' | 'manager';
export type Choice = { key: string; label: Localized; score?: string };
export type ChoiceSet = { option_keys: string[]; score: string };
export type NumericRule = {
    minimum: string;
    maximum: string;
    direction: 'higher' | 'lower';
};
export type Question = {
    key: string;
    type: AnswerType;
    label: Localized;
    pillar?: Pillar;
    required: boolean;
    weight: string;
    na_policy: 'not_allowed' | 'exclude' | 'zero';
    scoring: Scoring;
    options?: Choice[];
    choice_sets?: ChoiceSet[];
    otherwise_score?: string;
    numeric_rule?: NumericRule;
    rubric?: Choice[];
};
export type Section = {
    key: string;
    axis: Axis;
    label: Localized;
    weight: string;
    questions: Question[];
};
export type ReviewerWeight = {
    role: ReviewerRole;
    performance: string;
    development: string;
};
export type Definition = {
    schema_version: 1;
    name: Localized;
    reviewers: ReviewerWeight[];
    sections: Section[];
};
export type TemplateSummary = {
    id: number;
    revision: number;
    updatedAt: string;
    version: number | null;
    hasDraft: boolean;
    name: Localized;
};
export type SelectedTemplate = {
    id: number;
    revision: number;
    hasDraft: boolean;
    readOnly: boolean;
    version: number | null;
    versionId: number | null;
    definition: Definition;
    history: { id: number; version: number; publishedAt: string }[];
};

export const newKey = (prefix: string) => prefix + '_' + crypto.randomUUID();
export const blankLabel = (): Localized => ({ en: '', fr: '' });
export const newChoice = (): Choice => ({
    key: newKey('o'),
    label: blankLabel(),
});
export const newQuestion = (): Question => ({
    key: newKey('q'),
    type: 'rich_text',
    label: blankLabel(),
    pillar: null,
    required: false,
    weight: '0',
    na_policy: 'not_allowed',
    scoring: 'qualitative',
});
export const newSection = (): Section => ({
    key: newKey('s'),
    axis: 'performance',
    label: blankLabel(),
    weight: '0',
    questions: [],
});
export function initialDefinition(): Definition {
    return {
        schema_version: 1,
        name: blankLabel(),
        reviewers: [
            { role: 'self', performance: '20', development: '0' },
            { role: 'peer', performance: '20', development: '0' },
            { role: 'manager', performance: '60', development: '0' },
        ],
        sections: [
            {
                key: 'performance',
                axis: 'performance',
                label: { en: 'Performance', fr: 'Performance' },
                weight: '100',
                questions: [
                    {
                        key: 'agreed_objectives',
                        type: 'rating',
                        label: {
                            en: 'Performance against agreed objectives',
                            fr: 'Atteinte des objectifs convenus',
                        },
                        pillar: 'purpose',
                        required: true,
                        weight: '100',
                        na_policy: 'not_allowed',
                        scoring: 'numeric',
                        numeric_rule: {
                            minimum: '1',
                            maximum: '5',
                            direction: 'higher',
                        },
                    },
                ],
            },
        ],
    };
}
export function localized(
    label: Localized,
    locale: string,
    fallback = '',
): string {
    return (
        (locale === 'fr' ? label.fr : label.en)?.trim() ||
        (locale === 'fr' ? label.en : label.fr)?.trim() ||
        fallback
    );
}
export function weightUnits(value: string): number | null {
    if (!/^(?:0|[1-9][0-9]?|100)(?:\.[0-9]{1,4})?$/.test(value)) return null;
    const [whole, fraction = ''] = value.split('.');
    const result = Number(whole) * 10000 + Number(fraction.padEnd(4, '0'));
    return result <= 1000000 ? result : null;
}
