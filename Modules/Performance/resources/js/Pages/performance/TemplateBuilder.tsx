import { Button } from '@/components/design-system/Button';
import { CheckboxField, Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { SplitPane } from '@/components/design-system/SplitPane';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    LabelFields,
    TemplateQuestionEditor,
    WeightField,
} from './TemplateQuestionEditor';
import {
    initialDefinition,
    localized,
    newQuestion,
    newSection,
    weightUnits,
    type Definition,
    type ReviewerRole,
    type Section,
    type SelectedTemplate,
    type Question,
} from './reviewTemplateTypes';

function move<T>(items: T[], index: number, direction: number): T[] {
    const next = [...items];
    const other = index + direction;
    if (other < 0 || other >= next.length) return next;
    [next[index], next[other]] = [next[other], next[index]];
    return next;
}

export function TemplateBuilder({
    base,
    selected,
    onBack,
}: {
    base: string;
    selected: SelectedTemplate | null;
    onBack: () => void;
}) {
    const { t, locale } = useT();
    const formatter = useFormat();
    const [definition, setDefinition] = useState<Definition>(() =>
        structuredClone(selected?.definition ?? initialDefinition()),
    );
    const [editing, setEditing] = useState(!selected?.readOnly);
    const [dirty, setDirty] = useState(false);
    const [busy, setBusy] = useState(false);
    const ownVisit = useRef(false);
    const sectionPanel = useRef<HTMLElement>(null);
    const questionPanel = useRef<HTMLElement>(null);
    const [error, setError] = useState('');
    const [sectionId, setSectionId] = useState(
        definition.sections[0]?.key ?? '',
    );
    const section =
        definition.sections.find((item) => item.key === sectionId) ??
        definition.sections[0];
    const [questionId, setQuestionId] = useState(
        section?.questions[0]?.key ?? '',
    );
    const question =
        section?.questions.find((item) => item.key === questionId) ??
        section?.questions[0];
    const disabled = !editing || busy;
    const openQuestion = (key: string) => {
        setQuestionId(key);
        requestAnimationFrame(() =>
            questionPanel.current?.scrollIntoView({ block: 'start' }),
        );
    };
    const change = (next: Definition) => {
        setDefinition(next);
        setDirty(true);
        setError('');
    };
    const changeSection = (next: Section) =>
        change({
            ...definition,
            sections: definition.sections.map((item) =>
                item.key === next.key ? next : item,
            ),
        });
    const changeQuestion = (next: Question) => {
        if (section)
            changeSection({
                ...section,
                questions: section.questions.map((item) =>
                    item.key === next.key ? next : item,
                ),
            });
    };
    useEffect(() => {
        if (!dirty && !busy) return;
        const guard = router.on('before', ({ detail: { visit } }) => {
            if (visit.prefetch) return;
            if (ownVisit.current) {
                ownVisit.current = false;
                return;
            }
            if (busy) return false;
            if (
                dirty &&
                !window.confirm(t('Leave and discard unsaved changes?'))
            )
                return false;
        });
        const unload = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', unload);
        return () => {
            guard();
            window.removeEventListener('beforeunload', unload);
        };
    }, [dirty, busy, t]);
    const request = (publish: boolean) => {
        if (busy) return;
        setBusy(true);
        ownVisit.current = true;
        setError('');
        const options = {
            preserveScroll: true,
            onSuccess: () => setDirty(false),
            onError: (errors: Record<string, string>) =>
                setError(
                    Object.values(errors)[0] ??
                        t('Could not save the template.'),
                ),
            onFinish: () => {
                setBusy(false);
                ownVisit.current = false;
            },
        };
        const revision = selected?.revision ?? 0;
        if (publish && selected)
            router.post(
                base + '/' + selected.id + '/publish',
                { revision },
                options,
            );
        else if (selected)
            router.put(
                base + '/' + selected.id,
                { revision, definition } as never,
                options,
            );
        else router.post(base, { revision, definition } as never, options);
    };
    const axisTotal = (axis: 'performance' | 'development') =>
        definition.sections
            .filter((item) => item.axis === axis)
            .reduce((sum, item) => sum + (weightUnits(item.weight) ?? 0), 0) /
        10000;
    const questionTotal =
        section?.questions.reduce(
            (sum, item) => sum + (weightUnits(item.weight) ?? 0),
            0,
        ) ?? 0;
    return (
        <div className="suite review-template-builder">
            <div className="suite-head template-builder-head">
                <div className="suite-row">
                    <Button
                        disabled={busy}
                        onClick={() => {
                            if (
                                dirty &&
                                !window.confirm(
                                    t('Leave and discard unsaved changes?'),
                                )
                            )
                                return;
                            ownVisit.current = true;
                            setDirty(false);
                            onBack();
                        }}
                    >
                        {t('Back')}
                    </Button>
                    <h3>
                        {editing
                            ? t('Edit review template')
                            : t('Published review template')}
                    </h3>
                    {selected?.version && (
                        <span className="suite-pill">
                            {t('Version')} {selected.version}
                        </span>
                    )}
                </div>
                <div className="suite-row">
                    {selected && selected.history.length > 0 && (
                        <Combobox
                            label={t('Version')}
                            value={selected.versionId ?? 'draft'}
                            disabled={busy}
                            options={[
                                ...(selected.hasDraft
                                    ? [{ value: 'draft', label: t('Draft') }]
                                    : []),
                                ...selected.history.map((item) => ({
                                    value: item.id,
                                    label: t('Version') + ' ' + item.version,
                                })),
                            ]}
                            onChange={(next) =>
                                router.get(base, {
                                    template: selected.id,
                                    ...(next === 'draft'
                                        ? {}
                                        : { version: next }),
                                })
                            }
                        />
                    )}
                    {!editing && selected && (
                        <Button
                            variant="primary"
                            onClick={() => {
                                if (selected.hasDraft)
                                    router.get(base, { template: selected.id });
                                else setEditing(true);
                            }}
                        >
                            {t(
                                selected.hasDraft
                                    ? 'Open draft'
                                    : 'Edit as new version',
                            )}
                        </Button>
                    )}
                    {editing && (
                        <Button
                            variant="primary"
                            disabled={busy}
                            loading={busy}
                            onClick={() => request(false)}
                        >
                            {t('Save draft')}
                        </Button>
                    )}
                    {editing && selected?.hasDraft && !selected.readOnly && (
                        <Button
                            disabled={busy || dirty}
                            onClick={() => request(true)}
                        >
                            {t('Publish template')}
                        </Button>
                    )}
                </div>
            </div>
            {error && (
                <p className="suite-card" role="alert">
                    {error}
                </p>
            )}
            <div className="rev-overview">
                <section className="suite-card suite">
                    <h3>{t('Template name')}</h3>
                    <div className="suite-form">
                        <LabelFields
                            label={t('Name')}
                            value={definition.name}
                            disabled={disabled}
                            onChange={(name) => change({ ...definition, name })}
                        />
                    </div>
                    <div className="suite-row">
                        <span className="suite-pill">
                            {t('Performance')}{' '}
                            {formatter.decimal(
                                String(axisTotal('performance')),
                            )}{' '}
                            %
                        </span>
                        <span className="suite-pill">
                            {t('Development')}{' '}
                            {formatter.decimal(
                                String(axisTotal('development')),
                            )}{' '}
                            %
                        </span>
                        <HelpTip
                            label={t('Section weights')}
                            ariaLabel={t('Help with :setting settings', {
                                setting: t('Section weights'),
                            })}
                        >
                            {t(
                                'Scored sections and reviewer weights must each total 100% for the assessed axis.',
                            )}
                        </HelpTip>
                    </div>
                </section>
                <section className="suite-card suite">
                    <h3>{t('Reviewer weights')}</h3>
                    <div className="template-reviewer-row" aria-hidden="true">
                        <small>{t('Evaluator')}</small>
                        <small>{t('Performance')} (%)</small>
                        <small>{t('Development')} (%)</small>
                    </div>
                    {(['self', 'peer', 'manager'] as ReviewerRole[]).map(
                        (role) => {
                            const existing = definition.reviewers.find(
                                (item) => item.role === role,
                            );
                            const name = t(
                                role === 'self'
                                    ? 'Self reviewer'
                                    : role === 'peer'
                                      ? 'Peer'
                                      : 'Manager',
                            );
                            return (
                                <div
                                    className="template-reviewer-row"
                                    key={role}
                                >
                                    <CheckboxField
                                        label={name}
                                        checked={!!existing}
                                        disabled={disabled}
                                        onChange={(checked) =>
                                            change({
                                                ...definition,
                                                reviewers: checked
                                                    ? [
                                                          ...definition.reviewers,
                                                          {
                                                              role,
                                                              performance: '0',
                                                              development: '0',
                                                          },
                                                      ]
                                                    : definition.reviewers.filter(
                                                          (item) =>
                                                              item.role !==
                                                              role,
                                                      ),
                                            })
                                        }
                                    />
                                    {existing ? (
                                        <>
                                            <WeightField
                                                hiddenLabel
                                                label={
                                                    name +
                                                    ' · ' +
                                                    t('Performance')
                                                }
                                                value={existing.performance}
                                                disabled={disabled}
                                                onChange={(performance) =>
                                                    change({
                                                        ...definition,
                                                        reviewers:
                                                            definition.reviewers.map(
                                                                (item) =>
                                                                    item.role ===
                                                                    role
                                                                        ? {
                                                                              ...item,
                                                                              performance,
                                                                          }
                                                                        : item,
                                                            ),
                                                    })
                                                }
                                            />
                                            <WeightField
                                                hiddenLabel
                                                label={
                                                    name +
                                                    ' · ' +
                                                    t('Development')
                                                }
                                                value={existing.development}
                                                disabled={disabled}
                                                onChange={(development) =>
                                                    change({
                                                        ...definition,
                                                        reviewers:
                                                            definition.reviewers.map(
                                                                (item) =>
                                                                    item.role ===
                                                                    role
                                                                        ? {
                                                                              ...item,
                                                                              development,
                                                                          }
                                                                        : item,
                                                            ),
                                                    })
                                                }
                                            />
                                        </>
                                    ) : (
                                        <>
                                            <span>—</span>
                                            <span>—</span>
                                        </>
                                    )}
                                </div>
                            );
                        },
                    )}
                </section>
            </div>
            <SplitPane
                id="review-template-outline"
                className="template-builder-split"
                defaultSize={28}
                min={25}
                max={50}
                startLabel={t('Sections')}
                endLabel={t('Section editor')}
                start={
                    <section className="suite-card suite">
                        <div className="suite-head">
                            <h3>{t('Sections')}</h3>
                            <Button
                                disabled={disabled}
                                onClick={() => {
                                    const added = newSection();
                                    change({
                                        ...definition,
                                        sections: [
                                            ...definition.sections,
                                            added,
                                        ],
                                    });
                                    setSectionId(added.key);
                                    setQuestionId('');
                                }}
                            >
                                <Plus size={14} />
                                {t('Add section')}
                            </Button>
                        </div>
                        {definition.sections.map((item, index) => (
                            <div className="suite-row" key={item.key}>
                                <Button
                                    variant={
                                        section?.key === item.key
                                            ? 'primary'
                                            : 'secondary'
                                    }
                                    onClick={() => {
                                        setSectionId(item.key);
                                        setQuestionId(
                                            item.questions[0]?.key ?? '',
                                        );
                                        requestAnimationFrame(() =>
                                            sectionPanel.current?.scrollIntoView(
                                                { block: 'start' },
                                            ),
                                        );
                                    }}
                                >
                                    {localized(
                                        item.label,
                                        locale,
                                        t('Untitled section'),
                                    )}{' '}
                                    · {item.questions.length}
                                </Button>
                                <Button
                                    variant="icon"
                                    disabled={disabled || index === 0}
                                    title={t('Move up')}
                                    aria-label={t('Move up')}
                                    onClick={() =>
                                        change({
                                            ...definition,
                                            sections: move(
                                                definition.sections,
                                                index,
                                                -1,
                                            ),
                                        })
                                    }
                                >
                                    <ArrowUp size={14} />
                                </Button>
                                <Button
                                    variant="icon"
                                    disabled={
                                        disabled ||
                                        index === definition.sections.length - 1
                                    }
                                    title={t('Move down')}
                                    aria-label={t('Move down')}
                                    onClick={() =>
                                        change({
                                            ...definition,
                                            sections: move(
                                                definition.sections,
                                                index,
                                                1,
                                            ),
                                        })
                                    }
                                >
                                    <ArrowDown size={14} />
                                </Button>
                            </div>
                        ))}
                        {section && (
                            <div className="suite template-question-outline">
                                {' '}
                                <div className="suite-head">
                                    <div className="suite-row">
                                        <h3>{t('Questions')}</h3>
                                        <span className="suite-pill">
                                            {formatter.decimal(
                                                String(questionTotal / 10000),
                                            )}{' '}
                                            %
                                        </span>
                                    </div>
                                    <Button
                                        disabled={disabled}
                                        onClick={() => {
                                            const item = newQuestion();
                                            changeSection({
                                                ...section,
                                                questions: [
                                                    ...section.questions,
                                                    item,
                                                ],
                                            });
                                            openQuestion(item.key);
                                        }}
                                    >
                                        <Plus size={14} />
                                        {t('Add question')}
                                    </Button>
                                </div>
                                {section.questions.map((item, index) => (
                                    <div className="suite-row" key={item.key}>
                                        <Button
                                            variant={
                                                question?.key === item.key
                                                    ? 'primary'
                                                    : 'secondary'
                                            }
                                            onClick={() =>
                                                openQuestion(item.key)
                                            }
                                        >
                                            {index + 1}.{' '}
                                            {localized(
                                                item.label,
                                                locale,
                                                t('Untitled question'),
                                            )}
                                        </Button>
                                        <Button
                                            variant="icon"
                                            disabled={disabled || index === 0}
                                            aria-label={t('Move up')}
                                            onClick={() =>
                                                changeSection({
                                                    ...section,
                                                    questions: move(
                                                        section.questions,
                                                        index,
                                                        -1,
                                                    ),
                                                })
                                            }
                                        >
                                            <ArrowUp size={14} />
                                        </Button>
                                        <Button
                                            variant="icon"
                                            disabled={
                                                disabled ||
                                                index ===
                                                    section.questions.length - 1
                                            }
                                            aria-label={t('Move down')}
                                            onClick={() =>
                                                changeSection({
                                                    ...section,
                                                    questions: move(
                                                        section.questions,
                                                        index,
                                                        1,
                                                    ),
                                                })
                                            }
                                        >
                                            <ArrowDown size={14} />
                                        </Button>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                }
                end={
                    section ? (
                        <section
                            ref={sectionPanel}
                            className="suite-card suite"
                        >
                            <div className="suite-head">
                                <h3>
                                    {localized(
                                        section.label,
                                        locale,
                                        t('Untitled section'),
                                    )}
                                </h3>
                                <Button
                                    variant="ghost"
                                    disabled={disabled}
                                    onClick={() => {
                                        if (
                                            !window.confirm(
                                                t('Remove this section?'),
                                            )
                                        )
                                            return;
                                        change({
                                            ...definition,
                                            sections:
                                                definition.sections.filter(
                                                    (item) =>
                                                        item.key !==
                                                        section.key,
                                                ),
                                        });
                                        setSectionId('');
                                        setQuestionId('');
                                    }}
                                >
                                    <Trash2 size={14} />
                                    {t('Remove section')}
                                </Button>
                            </div>
                            <div className="suite-form">
                                <LabelFields
                                    label={t('Section name')}
                                    value={section.label}
                                    disabled={disabled}
                                    onChange={(label) =>
                                        changeSection({ ...section, label })
                                    }
                                />
                                <label>
                                    {t('Assessment axis')}
                                    <Combobox
                                        label={t('Assessment axis')}
                                        value={section.axis}
                                        disabled={disabled}
                                        options={[
                                            {
                                                value: 'performance',
                                                label: t('Performance'),
                                            },
                                            {
                                                value: 'development',
                                                label: t('Development'),
                                            },
                                        ]}
                                        onChange={(next) =>
                                            changeSection({
                                                ...section,
                                                axis: next as
                                                    | 'performance'
                                                    | 'development',
                                            })
                                        }
                                    />
                                </label>
                                <WeightField
                                    label={t('Section weight')}
                                    value={section.weight}
                                    disabled={disabled}
                                    onChange={(weight) =>
                                        changeSection({ ...section, weight })
                                    }
                                />
                            </div>
                            {question && (
                                <section
                                    ref={questionPanel}
                                    className="suite-card suite template-question-panel"
                                >
                                    <div className="suite-head">
                                        <h3>{t('Question settings')}</h3>
                                        <Button
                                            variant="ghost"
                                            disabled={disabled}
                                            onClick={() => {
                                                changeSection({
                                                    ...section,
                                                    questions:
                                                        section.questions.filter(
                                                            (item) =>
                                                                item.key !==
                                                                question.key,
                                                        ),
                                                });
                                                setQuestionId('');
                                            }}
                                        >
                                            <Trash2 size={14} />
                                            {t('Remove question')}
                                        </Button>
                                    </div>
                                    <TemplateQuestionEditor
                                        key={question.key}
                                        question={question}
                                        previewEndpoint={
                                            base + '/preview-answer'
                                        }
                                        disabled={disabled}
                                        onChange={changeQuestion}
                                    />
                                </section>
                            )}
                        </section>
                    ) : (
                        <section className="suite-card">
                            {t('Add a section to begin.')}
                        </section>
                    )
                }
            />
        </div>
    );
}
