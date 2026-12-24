import { Button } from '@/components/design-system/Button';
import { CheckboxField, Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { msg, useT } from '@/lib/i18n';
import { Plus, X } from 'lucide-react';
import { lazy, Suspense, useState } from 'react';
import {
    blankLabel,
    newChoice,
    newKey,
    type AnswerType,
    type Choice,
    type Localized,
    type Question,
    type Scoring,
    localized,
} from './reviewTemplateTypes';

const ReviewRichTextEditor = lazy(() => import('./ReviewRichTextEditor'));

export const answerTypes: { value: AnswerType; label: string }[] = [
    { value: 'single_choice', label: msg('Single choice') },
    { value: 'multiple_choice', label: msg('Multiple choice') },
    { value: 'rating', label: msg('Rating') },
    { value: 'numeric', label: msg('Numeric answer') },
    { value: 'short_text', label: msg('Short answer') },
    { value: 'rich_text', label: msg('Rich-text answer') },
];
const scoringTypes: { value: Scoring; label: string }[] = [
    { value: 'qualitative', label: msg('Qualitative only') },
    { value: 'choice', label: msg('Choice scoring') },
    { value: 'numeric', label: msg('Numeric scoring') },
    { value: 'rubric', label: msg('Manual rubric') },
];

export function LabelFields({
    label,
    value,
    onChange,
    disabled,
}: {
    label: string;
    value: Localized;
    onChange: (value: Localized) => void;
    disabled: boolean;
}) {
    return (
        <>
            <label>
                {label} · EN
                <input
                    disabled={disabled}
                    value={value.en ?? ''}
                    maxLength={200}
                    onChange={(event) =>
                        onChange({ ...value, en: event.target.value })
                    }
                />
            </label>
            <label>
                {label} · FR
                <input
                    disabled={disabled}
                    value={value.fr ?? ''}
                    maxLength={200}
                    onChange={(event) =>
                        onChange({ ...value, fr: event.target.value })
                    }
                />
            </label>
        </>
    );
}

export function WeightField({
    label,
    value,
    onChange,
    disabled,
    hiddenLabel = false,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    disabled: boolean;
    hiddenLabel?: boolean;
}) {
    const { locale } = useT();
    return (
        <label>
            <span className={hiddenLabel ? 'sr-only' : undefined}>
                {label} (%)
            </span>
            <input
                disabled={disabled}
                inputMode="decimal"
                value={locale === 'fr' ? value.replace('.', ',') : value}
                onChange={(event) =>
                    onChange(event.target.value.replace(',', '.'))
                }
            />
        </label>
    );
}

export function TemplateQuestionEditor({
    question,
    disabled,
    onChange,
    previewEndpoint,
}: {
    previewEndpoint: string;
    question: Question;
    disabled: boolean;
    onChange: (value: Question) => void;
}) {
    const { t, locale } = useT();
    const [showPreview, setShowPreview] = useState(false);
    const choice =
        question.type === 'single_choice' ||
        question.type === 'multiple_choice';
    const number = question.type === 'numeric' || question.type === 'rating';
    const setType = (type: AnswerType) => {
        const { key, label, pillar, required, na_policy } = question;
        onChange({
            key,
            label,
            pillar,
            required,
            na_policy: na_policy === 'zero' ? 'exclude' : na_policy,
            type,
            scoring: 'qualitative',
            weight: '0',
            ...(type === 'single_choice' || type === 'multiple_choice'
                ? { options: [newChoice(), newChoice()] }
                : {}),
        });
    };
    const setScoring = (scoring: Scoring) => {
        const { key, type, label, pillar, required, na_policy } = question;
        const options = question.options?.map(({ score, ...option }) => ({
            ...option,
            ...(scoring === 'choice' && question.type === 'single_choice'
                ? { score: score ?? '0' }
                : {}),
        }));
        onChange({
            key,
            type,
            label,
            pillar,
            required,
            na_policy,
            scoring,
            weight:
                scoring === 'qualitative'
                    ? '0'
                    : question.weight === '0'
                      ? '100'
                      : question.weight,
            ...(choice ? { options: options ?? [] } : {}),
            ...(scoring === 'choice' && question.type === 'multiple_choice'
                ? { choice_sets: [], otherwise_score: '0' }
                : {}),
            ...(scoring === 'numeric'
                ? {
                      numeric_rule: {
                          minimum: '1',
                          maximum: '5',
                          direction: 'higher' as const,
                      },
                  }
                : {}),
            ...(scoring === 'rubric'
                ? {
                      rubric: [
                          { key: newKey('r'), label: blankLabel(), score: '0' },
                          {
                              key: newKey('r'),
                              label: blankLabel(),
                              score: '100',
                          },
                      ],
                  }
                : {}),
            ...(scoring === 'qualitative' && question.na_policy === 'zero'
                ? { na_policy: 'exclude' as const }
                : {}),
        });
    };
    const patchChoice = (
        field: 'options' | 'rubric',
        key: string,
        value: Choice,
    ) => {
        onChange({
            ...question,
            [field]: (question[field] ?? []).map((option) =>
                option.key === key ? value : option,
            ),
        });
    };
    const removeChoice = (field: 'options' | 'rubric', key: string) => {
        onChange({
            ...question,
            [field]: (question[field] ?? []).filter(
                (option) => option.key !== key,
            ),
            ...(field === 'options' && question.choice_sets
                ? {
                      choice_sets: question.choice_sets.filter(
                          (set) => !set.option_keys.includes(key),
                      ),
                  }
                : {}),
        });
    };
    return (
        <div className="suite">
            <div className="suite-form">
                <LabelFields
                    label={t('Question')}
                    value={question.label}
                    onChange={(label) => onChange({ ...question, label })}
                    disabled={disabled}
                />
                <label>
                    {t('Answer type')}
                    <Combobox
                        label={t('Answer type')}
                        value={question.type}
                        disabled={disabled}
                        options={answerTypes.map((item) => ({
                            ...item,
                            label: t(item.label),
                        }))}
                        onChange={(next) => setType(next as AnswerType)}
                    />
                </label>
                <label>
                    {t('Scoring')}
                    <Combobox
                        label={t('Scoring')}
                        value={question.scoring}
                        disabled={disabled}
                        options={scoringTypes
                            .filter(
                                (item) =>
                                    item.value === 'qualitative' ||
                                    item.value === 'rubric' ||
                                    (item.value === 'choice' && choice) ||
                                    (item.value === 'numeric' && number),
                            )
                            .map((item) => ({ ...item, label: t(item.label) }))}
                        onChange={(next) => setScoring(next as Scoring)}
                    />
                </label>
                <label>
                    {t('Pillar')}
                    <Combobox
                        label={t('Pillar')}
                        value={question.pillar ?? 'none'}
                        disabled={disabled}
                        options={[
                            { value: 'none', label: t('None') },
                            { value: 'people', label: t('People') },
                            { value: 'process', label: t('Process') },
                            { value: 'purpose', label: t('Purpose') },
                        ]}
                        onChange={(next) =>
                            onChange({
                                ...question,
                                pillar:
                                    next === 'none'
                                        ? null
                                        : (next as Question['pillar']),
                            })
                        }
                    />
                </label>
                <WeightField
                    label={t('Question weight')}
                    value={question.weight}
                    disabled={disabled || question.scoring === 'qualitative'}
                    onChange={(weight) => onChange({ ...question, weight })}
                />
                <CheckboxField
                    label={t('Required answer')}
                    checked={question.required}
                    disabled={disabled}
                    onChange={(required) => onChange({ ...question, required })}
                />
                <label>
                    {t('Not applicable')}
                    <Combobox
                        label={t('Not applicable')}
                        value={question.na_policy}
                        disabled={disabled}
                        options={[
                            { value: 'not_allowed', label: t('Not allowed') },
                            {
                                value: 'exclude',
                                label: t('Exclude from score'),
                            },
                            ...(question.scoring === 'qualitative'
                                ? []
                                : [
                                      {
                                          value: 'zero',
                                          label: t('Score as zero'),
                                      },
                                  ]),
                        ]}
                        onChange={(next) =>
                            onChange({
                                ...question,
                                na_policy: next as Question['na_policy'],
                            })
                        }
                    />
                </label>
            </div>
            {(['options', 'rubric'] as const)
                .filter((field) =>
                    field === 'options'
                        ? choice
                        : question.scoring === 'rubric',
                )
                .map((field) => (
                    <section className="suite-card suite" key={field}>
                        <div className="suite-head">
                            <h3>
                                {t(
                                    field === 'options'
                                        ? 'Options'
                                        : 'Rubric levels',
                                )}
                            </h3>
                            <Button
                                disabled={disabled}
                                onClick={() =>
                                    onChange({
                                        ...question,
                                        [field]: [
                                            ...(question[field] ?? []),
                                            {
                                                ...newChoice(),
                                                ...(field === 'rubric' ||
                                                (question.scoring ===
                                                    'choice' &&
                                                    question.type ===
                                                        'single_choice')
                                                    ? { score: '0' }
                                                    : {}),
                                            },
                                        ],
                                    })
                                }
                            >
                                <Plus size={14} />
                                {t('Add')}
                            </Button>
                        </div>
                        {(question[field] ?? []).map((option) => (
                            <div key={option.key} className="suite-form">
                                <LabelFields
                                    label={t(
                                        field === 'options'
                                            ? 'Option'
                                            : 'Rubric level',
                                    )}
                                    value={option.label}
                                    disabled={disabled}
                                    onChange={(label) =>
                                        patchChoice(field, option.key, {
                                            ...option,
                                            label,
                                        })
                                    }
                                />
                                {(field === 'rubric' ||
                                    (question.scoring === 'choice' &&
                                        question.type === 'single_choice')) && (
                                    <WeightField
                                        label={t('Score')}
                                        value={option.score ?? ''}
                                        disabled={disabled}
                                        onChange={(score) =>
                                            patchChoice(field, option.key, {
                                                ...option,
                                                score,
                                            })
                                        }
                                    />
                                )}
                                <Button
                                    variant="ghost"
                                    disabled={disabled}
                                    aria-label={t('Remove')}
                                    onClick={() =>
                                        removeChoice(field, option.key)
                                    }
                                >
                                    <X size={14} />
                                    {t('Remove')}
                                </Button>
                            </div>
                        ))}
                    </section>
                ))}
            {question.scoring === 'choice' &&
                question.type === 'multiple_choice' && (
                    <section className="suite-card suite">
                        <div className="suite-head">
                            <div className="suite-row">
                                <h3>{t('Exact choice combinations')}</h3>
                                <HelpTip label={t('Exact choice combinations')}>
                                    {t(
                                        'A score applies only when the chosen options exactly match a configured combination.',
                                    )}
                                </HelpTip>
                            </div>
                            <Button
                                disabled={disabled}
                                onClick={() =>
                                    onChange({
                                        ...question,
                                        choice_sets: [
                                            ...(question.choice_sets ?? []),
                                            { option_keys: [], score: '0' },
                                        ],
                                    })
                                }
                            >
                                <Plus size={14} />
                                {t('Add')}
                            </Button>
                        </div>
                        {(question.choice_sets ?? []).map((set, i) => (
                            <div className="suite" key={i}>
                                {(question.options ?? []).map((option) => (
                                    <CheckboxField
                                        key={option.key}
                                        label={localized(
                                            option.label,
                                            locale,
                                            t('Option'),
                                        )}
                                        checked={set.option_keys.includes(
                                            option.key,
                                        )}
                                        disabled={disabled}
                                        onChange={(checked) =>
                                            onChange({
                                                ...question,
                                                choice_sets: (
                                                    question.choice_sets ?? []
                                                ).map((current, index) =>
                                                    index === i
                                                        ? {
                                                              ...current,
                                                              option_keys:
                                                                  checked
                                                                      ? [
                                                                            ...current.option_keys,
                                                                            option.key,
                                                                        ]
                                                                      : current.option_keys.filter(
                                                                            (
                                                                                key,
                                                                            ) =>
                                                                                key !==
                                                                                option.key,
                                                                        ),
                                                          }
                                                        : current,
                                                ),
                                            })
                                        }
                                    />
                                ))}
                                <WeightField
                                    label={t('Score')}
                                    value={set.score}
                                    disabled={disabled}
                                    onChange={(score) =>
                                        onChange({
                                            ...question,
                                            choice_sets: (
                                                question.choice_sets ?? []
                                            ).map((current, index) =>
                                                index === i
                                                    ? { ...current, score }
                                                    : current,
                                            ),
                                        })
                                    }
                                />
                                <Button
                                    disabled={disabled}
                                    variant="ghost"
                                    onClick={() =>
                                        onChange({
                                            ...question,
                                            choice_sets: (
                                                question.choice_sets ?? []
                                            ).filter((_, index) => i !== index),
                                        })
                                    }
                                >
                                    {t('Remove')}
                                </Button>
                            </div>
                        ))}
                        <WeightField
                            label={t('Other combinations score')}
                            value={question.otherwise_score ?? '0'}
                            disabled={disabled}
                            onChange={(otherwise_score) =>
                                onChange({ ...question, otherwise_score })
                            }
                        />
                    </section>
                )}
            {question.scoring === 'numeric' && question.numeric_rule && (
                <div className="suite-form">
                    <label>
                        {t('Minimum')}
                        <input
                            disabled={disabled}
                            inputMode="decimal"
                            value={question.numeric_rule.minimum}
                            onChange={(event) =>
                                onChange({
                                    ...question,
                                    numeric_rule: {
                                        ...question.numeric_rule!,
                                        minimum: event.target.value.replace(
                                            ',',
                                            '.',
                                        ),
                                    },
                                })
                            }
                        />
                    </label>
                    <label>
                        {t('Maximum')}
                        <input
                            disabled={disabled}
                            inputMode="decimal"
                            value={question.numeric_rule.maximum}
                            onChange={(event) =>
                                onChange({
                                    ...question,
                                    numeric_rule: {
                                        ...question.numeric_rule!,
                                        maximum: event.target.value.replace(
                                            ',',
                                            '.',
                                        ),
                                    },
                                })
                            }
                        />
                    </label>
                    <label>
                        {t('Target direction')}
                        <Combobox
                            label={t('Target direction')}
                            value={question.numeric_rule.direction}
                            disabled={disabled}
                            options={[
                                {
                                    value: 'higher',
                                    label: t('Higher is better'),
                                },
                                { value: 'lower', label: t('Lower is better') },
                            ]}
                            onChange={(next) =>
                                onChange({
                                    ...question,
                                    numeric_rule: {
                                        ...question.numeric_rule!,
                                        direction: next as 'higher' | 'lower',
                                    },
                                })
                            }
                        />
                    </label>
                </div>
            )}
            {question.type === 'rich_text' && (
                <>
                    <div className="suite-row">
                        <Button onClick={() => setShowPreview(!showPreview)}>
                            {t(
                                showPreview
                                    ? 'Close sample answer'
                                    : 'Preview sample answer',
                            )}
                        </Button>
                    </div>
                    {showPreview && (
                        <Suspense
                            fallback={<p role="status">{t('Loading…')}</p>}
                        >
                            <ReviewRichTextEditor endpoint={previewEndpoint} />
                        </Suspense>
                    )}
                </>
            )}
        </div>
    );
}
