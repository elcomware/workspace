import { useEffect, useRef, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { Combobox } from '@/components/design-system/Controls';
import { TabList } from '@/components/design-system/TabList';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { useT, msg } from '@/lib/i18n';
import { Plus, Trash2, CheckCircle2, LibraryBig, Search } from 'lucide-react';

type Localized = Record<string, string>;
type Choice = { id: string; labels: Localized };
type Criterion = { id: string; weight: number; labels: Localized };
type Question = {
    id: string;
    type: 'single' | 'multiple' | 'short' | 'rich' | 'file';
    weight: number;
    prompts: Localized;
    choices: Choice[];
    correct: string[];
    rubric: Criterion[];
};
type Section = {
    id: string;
    weight: number;
    titles: Localized;
    questions: Question[];
};
export type Definition = {
    titles: Localized;
    instructions: Localized;
    kind: 'diagnostic' | 'formative' | 'summative';
    max_attempts: number;
    time_limit_minutes: number | null;
    pass_threshold: number | null;
    feedback: 'immediate' | 'reviewed';
    sections: Section[];
};
export type Creation = {
    releaseId: number;
    lessonId: number;
    locales: string[];
    title: string;
    locked: boolean;
};
export type AssessmentDraft = {
    id: number;
    releaseId: number;
    lessonId: number;
    revision: number;
    state: 'draft' | 'published';
    definition: Definition;
    locales: string[];
};
const types = {
    single: msg('Single choice'),
    multiple: msg('Multiple choice'),
    short: msg('Short answer'),
    rich: msg('Rich text answer'),
    file: msg('File response'),
};
const kinds = {
    diagnostic: msg('Diagnostic assessment'),
    formative: msg('Formative assessment'),
    summative: msg('Summative assessment'),
};
const local = (locales: string[]) =>
    Object.fromEntries(locales.map((locale) => [locale, '']));
const newId = (prefix: string, used: string[]) => {
    let n = 1;
    while (used.includes(prefix + n)) n++;
    return prefix + n;
};
const equal = <T extends { weight: number }>(items: T[]): T[] =>
    items.map((row, i) => ({
        ...row,
        weight:
            Math.floor(10000 / items.length) +
            (i < 10000 % items.length ? 1 : 0),
    }));
const weightTotal = (rows: { weight: number }[]) =>
    rows.reduce((total, row) => total + row.weight, 0);
const percent = (weight: number) => weight / 100 + '%';
function newQuestion(id: string, locales: string[], weight: number): Question {
    return {
        id,
        type: 'single',
        weight,
        prompts: local(locales),
        choices: [
            { id: 'a', labels: local(locales) },
            { id: 'b', labels: local(locales) },
        ],
        correct: [],
        rubric: [],
    };
}
function initialDefinition(locales: string[]): Definition {
    return {
        titles: local(locales),
        instructions: local(locales),
        kind: 'formative',
        max_attempts: 1,
        time_limit_minutes: null,
        pass_threshold: null,
        feedback: 'reviewed',
        sections: [
            {
                id: 's1',
                weight: 10000,
                titles: local(locales),
                questions: [newQuestion('q1', locales, 10000)],
            },
        ],
    };
}
function Weight({
    value,
    onChange,
    label,
}: {
    value: number;
    onChange: (v: number) => void;
    label: string;
}) {
    return (
        <label className="learning-weight">
            {label}
            <input
                type="number"
                min={0}
                max={100}
                step={0.01}
                value={value / 100}
                onChange={(e) =>
                    onChange(
                        Math.round(
                            Math.max(0, Math.min(100, Number(e.target.value))) *
                                100,
                        ),
                    )
                }
            />
        </label>
    );
}
function QuestionEditor({
    q,
    locale,
    locales,
    onChange,
    remove,
    canRemove,
}: {
    q: Question;
    locale: string;
    locales: string[];
    onChange: (v: Question) => void;
    remove: () => void;
    canRemove: boolean;
}) {
    const { t } = useT(),
        auto = q.type === 'single' || q.type === 'multiple';
    return (
        <div className="learning-question">
            <div className="learning-toolbar">
                <strong>{t(types[q.type])}</strong>
                <span className="learning-spacer" />
                <Combobox
                    label={t('Question type')}
                    value={q.type}
                    options={Object.entries(types).map(([value, label]) => ({
                        value,
                        label: t(label),
                    }))}
                    onChange={(value) => {
                        const type = value as Question['type'];
                        const choice = type === 'single' || type === 'multiple';
                        onChange({
                            ...q,
                            type,
                            choices: choice
                                ? auto
                                    ? q.choices
                                    : [
                                          { id: 'a', labels: local(locales) },
                                          { id: 'b', labels: local(locales) },
                                      ]
                                : [],
                            correct:
                                choice && auto
                                    ? type === 'single'
                                        ? q.correct.slice(0, 1)
                                        : q.correct
                                    : [],
                            rubric: choice
                                ? []
                                : !auto
                                  ? q.rubric
                                  : [
                                        {
                                            id: 'r1',
                                            weight: 10000,
                                            labels: local(locales),
                                        },
                                    ],
                        });
                    }}
                />
                <Weight
                    label={t('Weight')}
                    value={q.weight}
                    onChange={(weight) => onChange({ ...q, weight })}
                />
                <Button
                    variant="icon"
                    disabled={!canRemove}
                    aria-label={t('Remove question')}
                    onClick={remove}
                >
                    <Trash2 size={15} />
                </Button>
            </div>
            <label>
                {t('Question prompt')}
                <textarea
                    aria-label={t('Question prompt')}
                    rows={3}
                    maxLength={8000}
                    value={q.prompts[locale] ?? ''}
                    onChange={(e) =>
                        onChange({
                            ...q,
                            prompts: { ...q.prompts, [locale]: e.target.value },
                        })
                    }
                />
            </label>
            {auto ? (
                <div className="learning-form">
                    <small>{t('Select the correct answer or answers.')}</small>
                    {q.choices.map((c) => (
                        <div className="learning-choice-row" key={c.id}>
                            <input
                                aria-label={t('Correct answer') + ' ' + c.id}
                                type={
                                    q.type === 'single' ? 'radio' : 'checkbox'
                                }
                                name={'correct-' + q.id}
                                checked={q.correct.includes(c.id)}
                                onChange={(e) =>
                                    onChange({
                                        ...q,
                                        correct:
                                            q.type === 'single'
                                                ? [c.id]
                                                : e.target.checked
                                                  ? [...q.correct, c.id]
                                                  : q.correct.filter(
                                                        (id) => id !== c.id,
                                                    ),
                                    })
                                }
                            />
                            <input
                                aria-label={t('Choice label')}
                                maxLength={1000}
                                value={c.labels[locale] ?? ''}
                                onChange={(e) =>
                                    onChange({
                                        ...q,
                                        choices: q.choices.map((item) =>
                                            item.id === c.id
                                                ? {
                                                      ...item,
                                                      labels: {
                                                          ...item.labels,
                                                          [locale]:
                                                              e.target.value,
                                                      },
                                                  }
                                                : item,
                                        ),
                                    })
                                }
                            />
                            <Button
                                variant="icon"
                                disabled={q.choices.length <= 2}
                                aria-label={t('Remove choice')}
                                onClick={() =>
                                    onChange({
                                        ...q,
                                        choices: q.choices.filter(
                                            (item) => item.id !== c.id,
                                        ),
                                        correct: q.correct.filter(
                                            (id) => id !== c.id,
                                        ),
                                    })
                                }
                            >
                                <Trash2 size={15} />
                            </Button>
                        </div>
                    ))}
                    <div>
                        <Button
                            size="sm"
                            disabled={q.choices.length >= 20}
                            onClick={() =>
                                onChange({
                                    ...q,
                                    choices: [
                                        ...q.choices,
                                        {
                                            id: newId(
                                                'c',
                                                q.choices.map((x) => x.id),
                                            ),
                                            labels: local(locales),
                                        },
                                    ],
                                })
                            }
                        >
                            <Plus size={15} />
                            {t('Add choice')}
                        </Button>
                    </div>
                </div>
            ) : (
                <div className="learning-form">
                    <div className="learning-toolbar">
                        <strong>
                            {t('Marking criteria')} ·{' '}
                            {percent(weightTotal(q.rubric))}
                        </strong>
                        <span className="learning-spacer" />
                        <Button
                            size="sm"
                            onClick={() =>
                                onChange({ ...q, rubric: equal(q.rubric) })
                            }
                        >
                            {t('Equal weights')}
                        </Button>
                    </div>
                    {q.rubric.map((r) => (
                        <div className="learning-rubric-row" key={r.id}>
                            <input
                                aria-label={t('Criterion')}
                                maxLength={1000}
                                value={r.labels[locale] ?? ''}
                                onChange={(e) =>
                                    onChange({
                                        ...q,
                                        rubric: q.rubric.map((item) =>
                                            item.id === r.id
                                                ? {
                                                      ...item,
                                                      labels: {
                                                          ...item.labels,
                                                          [locale]:
                                                              e.target.value,
                                                      },
                                                  }
                                                : item,
                                        ),
                                    })
                                }
                            />
                            <Weight
                                label={t('Weight')}
                                value={r.weight}
                                onChange={(weight) =>
                                    onChange({
                                        ...q,
                                        rubric: q.rubric.map((item) =>
                                            item.id === r.id
                                                ? { ...item, weight }
                                                : item,
                                        ),
                                    })
                                }
                            />
                            <Button
                                variant="icon"
                                disabled={q.rubric.length <= 1}
                                aria-label={t('Remove criterion')}
                                onClick={() =>
                                    onChange({
                                        ...q,
                                        rubric: q.rubric.filter(
                                            (item) => item.id !== r.id,
                                        ),
                                    })
                                }
                            >
                                <Trash2 size={15} />
                            </Button>
                        </div>
                    ))}
                    <div>
                        <Button
                            size="sm"
                            disabled={q.rubric.length >= 10}
                            onClick={() =>
                                onChange({
                                    ...q,
                                    rubric: [
                                        ...q.rubric,
                                        {
                                            id: newId(
                                                'r',
                                                q.rubric.map((item) => item.id),
                                            ),
                                            weight: 0,
                                            labels: local(locales),
                                        },
                                    ],
                                })
                            }
                        >
                            <Plus size={15} />
                            {t('Add criterion')}
                        </Button>
                    </div>
                </div>
            )}
        </div>
    );
}
type BankSource = { id: number; title: string; kind: string; revision: number };
type BankList = {
    sources: BankSource[];
    page: number;
    lastPage: number;
    total: number;
};
function QuestionBank({
    base,
    locale,
    close,
    choose,
}: {
    base: string;
    locale: string;
    close: () => void;
    choose: (question: Question) => void;
}) {
    const { t } = useT();
    const [term, setTerm] = useState(''),
        [search, setSearch] = useState(''),
        [page, setPage] = useState(1),
        [source, setSource] = useState<BankSource | null>(null),
        [list, setList] = useState<BankList | null>(null),
        [questions, setQuestions] = useState<Question[]>([]),
        [loading, setLoading] = useState(true),
        [failed, setFailed] = useState(false);
    useEffect(() => {
        const controller = new AbortController();
        setLoading(true);
        setFailed(false);
        const query =
            source === null
                ? new URLSearchParams({ search, page: String(page) })
                : new URLSearchParams({ version: String(source.id) });
        fetch(base + '/question-bank?' + query.toString(), {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
            credentials: 'same-origin',
            cache: 'no-store',
        })
            .then(async (response) => {
                if (!response.ok) throw new Error('Unable to load');
                return response.json();
            })
            .then(
                (
                    data: BankList | { version: number; questions: Question[] },
                ) => {
                    if (controller.signal.aborted) return;
                    if ('sources' in data) setList(data);
                    else setQuestions(data.questions);
                    setLoading(false);
                },
            )
            .catch(() => {
                if (!controller.signal.aborted) {
                    setFailed(true);
                    setLoading(false);
                }
            });
        return () => controller.abort();
    }, [base, search, page, source]);
    return (
        <NativeModalFrame
            className="learning-modal"
            aria-label={t('Question bank')}
            onRequestClose={close}
        >
            <div className="learning-modal-head learning-toolbar">
                <h2>{t('Question bank')}</h2>
                <Button size="sm" onClick={close}>
                    {t('Close')}
                </Button>
            </div>
            <small>
                {t(
                    'Copy a reviewed question into this draft. The source stays unchanged.',
                )}
            </small>
            {source === null ? (
                <form
                    className="learning-toolbar learning-inline"
                    onSubmit={(event) => {
                        event.preventDefault();
                        setPage(1);
                        setSearch(term);
                    }}
                >
                    <input
                        aria-label={t('Search assessments')}
                        value={term}
                        maxLength={120}
                        onChange={(event) => setTerm(event.target.value)}
                    />
                    <Button size="sm" type="submit">
                        <Search size={15} />
                        {t('Search')}
                    </Button>
                </form>
            ) : (
                <div className="learning-toolbar">
                    <Button
                        size="sm"
                        onClick={() => {
                            setQuestions([]);
                            setSource(null);
                        }}
                    >
                        {t('Back')}
                    </Button>
                    <strong>{source.title}</strong>
                </div>
            )}
            {loading ? (
                <p>{t('Loading…')}</p>
            ) : failed ? (
                <p role="alert">{t('Unable to load the question bank.')}</p>
            ) : source === null ? (
                <>
                    {list?.sources.length === 0 && (
                        <p>{t('No published assessments found.')}</p>
                    )}
                    <div className="learning-form">
                        {list?.sources.map((row) => (
                            <Button key={row.id} onClick={() => setSource(row)}>
                                <LibraryBig size={15} />
                                {row.title} · {t('Version')} {row.revision}
                            </Button>
                        ))}
                    </div>
                    {list && (
                        <div className="learning-actions">
                            <Button
                                size="sm"
                                disabled={page <= 1}
                                onClick={() => setPage(page - 1)}
                            >
                                {t('Previous')}
                            </Button>
                            <small>
                                {list.page} / {list.lastPage}
                            </small>
                            <Button
                                size="sm"
                                disabled={page >= list.lastPage}
                                onClick={() => setPage(page + 1)}
                            >
                                {t('Next')}
                            </Button>
                        </div>
                    )}
                </>
            ) : (
                <div className="learning-form">
                    {questions.map((q) => (
                        <section className="learning-question" key={q.id}>
                            <small>
                                {t(types[q.type])}
                                {q.prompts[locale] === undefined &&
                                    ' · ' +
                                        t('Content language') +
                                        ': ' +
                                        Object.keys(
                                            q.prompts,
                                        )[0]?.toUpperCase()}
                            </small>
                            <p>
                                {q.prompts[locale] ??
                                    Object.values(q.prompts)[0]}
                            </p>
                            <div className="learning-actions">
                                <Button size="sm" onClick={() => choose(q)}>
                                    {t('Copy question')}
                                </Button>
                            </div>
                        </section>
                    ))}
                </div>
            )}
        </NativeModalFrame>
    );
}
export function AssessmentEditor({
    draft,
    creation,
    base,
}: {
    draft: AssessmentDraft | null;
    creation: Creation | null;
    base: string;
}) {
    const { t } = useT();
    const locales = draft?.locales ?? creation!.locales;
    const [locale, setLocale] = useState(locales[0]),
        [tab, setTab] = useState<'questions' | 'policy' | 'translation'>(
            'questions',
        ),
        [publish, setPublish] = useState(false),
        [publishError, setPublishError] = useState(''),
        [leave, setLeave] = useState<string | null>(null),
        [bankSection, setBankSection] = useState<number | null>(null);
    const allow = useRef(false);
    const form = useForm({
        release: draft?.releaseId ?? creation!.releaseId,
        lesson: draft?.lessonId ?? creation!.lessonId,
        assessment: draft?.id ?? null,
        revision: draft?.revision ?? 0,
        definition: draft?.definition ?? initialDefinition(locales),
    });
    const d = form.data.definition,
        readonly = draft?.state === 'published' || creation?.locked === true;
    const update = (definition: Definition) =>
        form.setData('definition', definition);
    const changeSection = (index: number, section: Section) =>
        update({
            ...d,
            sections: d.sections.map((item, i) =>
                i === index ? section : item,
            ),
        });
    useEffect(() => {
        if (!form.isDirty) return;
        const off = router.on('before', ({ detail: { visit } }) => {
            if (visit.method !== 'get' || visit.prefetch) return;
            if (allow.current) {
                allow.current = false;
                return;
            }
            const url = new URL(visit.url, window.location.origin);
            if (url.origin !== window.location.origin) return false;
            setLeave(url.pathname + url.search + url.hash);
            return false;
        });
        const unload = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', unload);
        return () => {
            off();
            window.removeEventListener('beforeunload', unload);
        };
    }, [form.isDirty]);
    const source = locales[0];
    const copy = (label: Localized) => ({
        ...label,
        [locale]: label[source] ?? '',
    });
    const fields = [
        d.titles,
        d.instructions,
        ...d.sections.flatMap((s) => [
            s.titles,
            ...s.questions.flatMap((q) => [
                q.prompts,
                ...q.choices.map((c) => c.labels),
                ...q.rubric.map((r) => r.labels),
            ]),
        ]),
    ];
    return (
        <div className="ew-tab-frame">
            {leave && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t('Discard unsaved changes?')}
                    onRequestClose={() => setLeave(null)}
                >
                    <h2>{t('Discard unsaved changes?')}</h2>
                    <p>{t('Your unsaved changes will be lost.')}</p>
                    <div className="learning-actions">
                        <Button onClick={() => setLeave(null)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            variant="primary"
                            onClick={() => {
                                const target = leave;
                                setLeave(null);
                                allow.current = true;
                                router.visit(target);
                            }}
                        >
                            {t('Discard changes')}
                        </Button>
                    </div>
                </NativeModalFrame>
            )}
            {bankSection !== null && !readonly && (
                <QuestionBank
                    base={base}
                    locale={locale}
                    close={() => setBankSection(null)}
                    choose={(question) => {
                        const section = d.sections[bankSection];
                        if (!section) return;
                        const normalize = (values: Localized) =>
                            Object.fromEntries(
                                locales.map((lang) => [
                                    lang,
                                    values[lang] ?? '',
                                ]),
                            );
                        const copied: Question = {
                            ...question,
                            id: newId(
                                'q',
                                d.sections.flatMap((item) =>
                                    item.questions.map((q) => q.id),
                                ),
                            ),
                            weight: 0,
                            prompts: normalize(question.prompts),
                            choices: question.choices.map((choice) => ({
                                ...choice,
                                labels: normalize(choice.labels),
                            })),
                            rubric: question.rubric.map((r) => ({
                                ...r,
                                labels: normalize(r.labels),
                            })),
                        };
                        changeSection(bankSection, {
                            ...section,
                            questions: [...section.questions, copied],
                        });
                        setBankSection(null);
                    }}
                />
            )}
            {publish && draft && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t('Publish assessment')}
                    onRequestClose={() => setPublish(false)}
                >
                    <h2>{t('Publish assessment')}</h2>
                    <p>
                        {t(
                            'This freezes all reviewed questions, languages, weights and grading rules for the curriculum release.',
                        )}
                    </p>
                    {publishError && <p role="alert">{publishError}</p>}
                    <div className="learning-actions">
                        <Button onClick={() => setPublish(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            variant="primary"
                            onClick={() =>
                                router.post(
                                    base + '/' + draft.id + '/publish',
                                    { revision: draft.revision },
                                    {
                                        onSuccess: () => setPublish(false),
                                        onError: (errors) =>
                                            setPublishError(
                                                String(
                                                    Object.values(errors)[0] ??
                                                        '',
                                                ),
                                            ),
                                    },
                                )
                            }
                        >
                            {t('Publish assessment')}
                        </Button>
                    </div>
                </NativeModalFrame>
            )}
            <TabList
                id="assessment-editor-tabs"
                label={t('Assessment sections')}
                attached
                value={tab}
                onChange={setTab}
                items={[
                    {
                        id: 'questions',
                        label: t('Questions'),
                        panelId: 'assessment-questions',
                    },
                    {
                        id: 'policy',
                        label: t('Assessment policy'),
                        panelId: 'assessment-policy',
                    },
                    {
                        id: 'translation',
                        label: t('Translation review'),
                        panelId: 'assessment-translation',
                    },
                ]}
            />
            <div className="learning-toolbar learning-assessment-tools">
                <Combobox
                    label={t('Content language')}
                    value={locale}
                    options={locales.map((value) => ({
                        value,
                        label: value.toUpperCase(),
                    }))}
                    onChange={setLocale}
                />
                <span className="learning-spacer" />
                {readonly && (
                    <small>
                        <CheckCircle2 size={14} />{' '}
                        {draft?.state === 'published'
                            ? t('Published')
                            : t('Release already in use')}
                    </small>
                )}
            </div>
            <div
                className="ew-tab-panel"
                role="tabpanel"
                id="assessment-questions"
                aria-labelledby="assessment-editor-tabs-tab-questions"
                hidden={tab !== 'questions'}
            >
                <Panel title={t('Questions')}>
                    <fieldset
                        className="learning-form learning-assessment-fieldset"
                        disabled={readonly}
                    >
                        <label>
                            {t('Assessment title')}
                            <input
                                maxLength={180}
                                value={d.titles[locale] ?? ''}
                                onChange={(e) =>
                                    update({
                                        ...d,
                                        titles: {
                                            ...d.titles,
                                            [locale]: e.target.value,
                                        },
                                    })
                                }
                            />
                        </label>
                        <label>
                            {t('Instructions')}
                            <textarea
                                aria-label={t('Instructions')}
                                rows={3}
                                maxLength={4000}
                                value={d.instructions[locale] ?? ''}
                                onChange={(e) =>
                                    update({
                                        ...d,
                                        instructions: {
                                            ...d.instructions,
                                            [locale]: e.target.value,
                                        },
                                    })
                                }
                            />
                        </label>
                        <div className="learning-toolbar">
                            <strong>
                                {t('Sections')} ·{' '}
                                {percent(weightTotal(d.sections))}
                            </strong>
                            <span className="learning-spacer" />
                            <Button
                                size="sm"
                                onClick={() =>
                                    update({
                                        ...d,
                                        sections: equal(d.sections),
                                    })
                                }
                            >
                                {t('Equal weights')}
                            </Button>
                        </div>
                        {d.sections.map((section, index) => (
                            <div
                                className="learning-plan-activity"
                                key={section.id}
                            >
                                <div className="learning-toolbar">
                                    <strong>
                                        {t('Section')} {index + 1}
                                    </strong>
                                    <span className="learning-spacer" />
                                    <Weight
                                        label={t('Weight')}
                                        value={section.weight}
                                        onChange={(weight) =>
                                            changeSection(index, {
                                                ...section,
                                                weight,
                                            })
                                        }
                                    />
                                    <Button
                                        variant="icon"
                                        disabled={d.sections.length === 1}
                                        aria-label={t('Remove section')}
                                        onClick={() =>
                                            update({
                                                ...d,
                                                sections: d.sections.filter(
                                                    (_, i) => i !== index,
                                                ),
                                            })
                                        }
                                    >
                                        <Trash2 size={15} />
                                    </Button>
                                </div>
                                <input
                                    aria-label={t('Section title')}
                                    maxLength={180}
                                    value={section.titles[locale] ?? ''}
                                    onChange={(e) =>
                                        changeSection(index, {
                                            ...section,
                                            titles: {
                                                ...section.titles,
                                                [locale]: e.target.value,
                                            },
                                        })
                                    }
                                />
                                <div className="learning-toolbar">
                                    <small>
                                        {t('Question weights')} ·{' '}
                                        {percent(
                                            weightTotal(section.questions),
                                        )}
                                    </small>
                                    <span className="learning-spacer" />
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            changeSection(index, {
                                                ...section,
                                                questions: equal(
                                                    section.questions,
                                                ),
                                            })
                                        }
                                    >
                                        {t('Equal weights')}
                                    </Button>
                                </div>
                                {section.questions.map((q, i) => (
                                    <QuestionEditor
                                        key={q.id}
                                        q={q}
                                        locale={locale}
                                        locales={locales}
                                        onChange={(question) =>
                                            changeSection(index, {
                                                ...section,
                                                questions:
                                                    section.questions.map(
                                                        (item, j) =>
                                                            j === i
                                                                ? question
                                                                : item,
                                                    ),
                                            })
                                        }
                                        canRemove={section.questions.length > 1}
                                        remove={() =>
                                            changeSection(index, {
                                                ...section,
                                                questions:
                                                    section.questions.filter(
                                                        (_, j) => j !== i,
                                                    ),
                                            })
                                        }
                                    />
                                ))}
                                <div>
                                    <Button
                                        size="sm"
                                        disabled={
                                            d.sections.reduce(
                                                (sum, s) =>
                                                    sum + s.questions.length,
                                                0,
                                            ) >= 100
                                        }
                                        onClick={() =>
                                            changeSection(index, {
                                                ...section,
                                                questions: [
                                                    ...section.questions,
                                                    newQuestion(
                                                        newId(
                                                            'q',
                                                            d.sections.flatMap(
                                                                (s) =>
                                                                    s.questions.map(
                                                                        (q) =>
                                                                            q.id,
                                                                    ),
                                                            ),
                                                        ),
                                                        locales,
                                                        0,
                                                    ),
                                                ],
                                            })
                                        }
                                    >
                                        <Plus size={15} />
                                        {t('Add question')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        disabled={
                                            d.sections.reduce(
                                                (sum, s) =>
                                                    sum + s.questions.length,
                                                0,
                                            ) >= 100
                                        }
                                        onClick={() => setBankSection(index)}
                                    >
                                        <LibraryBig size={15} />{' '}
                                        {t('Question bank')}
                                    </Button>
                                </div>
                            </div>
                        ))}
                        <div>
                            <Button
                                size="sm"
                                disabled={
                                    d.sections.length >= 20 ||
                                    d.sections.reduce(
                                        (sum, s) => sum + s.questions.length,
                                        0,
                                    ) >= 100
                                }
                                onClick={() =>
                                    update({
                                        ...d,
                                        sections: [
                                            ...d.sections,
                                            {
                                                id: newId(
                                                    's',
                                                    d.sections.map((s) => s.id),
                                                ),
                                                weight: 0,
                                                titles: local(locales),
                                                questions: [
                                                    newQuestion(
                                                        newId(
                                                            'q',
                                                            d.sections.flatMap(
                                                                (s) =>
                                                                    s.questions.map(
                                                                        (q) =>
                                                                            q.id,
                                                                    ),
                                                            ),
                                                        ),
                                                        locales,
                                                        10000,
                                                    ),
                                                ],
                                            },
                                        ],
                                    })
                                }
                            >
                                <Plus size={15} />
                                {t('Add section')}
                            </Button>
                        </div>
                    </fieldset>
                </Panel>
            </div>
            <div
                className="ew-tab-panel"
                role="tabpanel"
                id="assessment-policy"
                aria-labelledby="assessment-editor-tabs-tab-policy"
                hidden={tab !== 'policy'}
            >
                <Panel title={t('Assessment policy')}>
                    <fieldset
                        className="learning-form learning-assessment-fieldset"
                        disabled={readonly}
                    >
                        <label>
                            {t('Assessment type')}
                            <Combobox
                                label={t('Assessment type')}
                                value={d.kind}
                                options={Object.entries(kinds).map(
                                    ([value, label]) => ({
                                        value,
                                        label: t(label),
                                    }),
                                )}
                                onChange={(kind) =>
                                    update({
                                        ...d,
                                        kind: kind as Definition['kind'],
                                    })
                                }
                            />
                        </label>
                        <label>
                            {t('Maximum attempts')}
                            <input
                                type="number"
                                min={1}
                                max={20}
                                value={d.max_attempts}
                                onChange={(e) =>
                                    update({
                                        ...d,
                                        max_attempts: Number(e.target.value),
                                    })
                                }
                            />
                        </label>
                        <label>
                            {t('Time limit')} ({t('Minutes')})
                            <input
                                type="number"
                                min={1}
                                max={1440}
                                placeholder={t('Unlimited')}
                                value={d.time_limit_minutes ?? ''}
                                onChange={(e) =>
                                    update({
                                        ...d,
                                        time_limit_minutes:
                                            e.target.value === ''
                                                ? null
                                                : Number(e.target.value),
                                    })
                                }
                            />
                        </label>
                        <label>
                            {t('Pass threshold')} (%)
                            <input
                                type="number"
                                min={0}
                                max={100}
                                step={0.01}
                                value={
                                    d.pass_threshold === null
                                        ? ''
                                        : d.pass_threshold / 100
                                }
                                onChange={(e) =>
                                    update({
                                        ...d,
                                        pass_threshold:
                                            e.target.value === ''
                                                ? null
                                                : Math.round(
                                                      Number(e.target.value) *
                                                          100,
                                                  ),
                                    })
                                }
                            />
                        </label>
                        <label>
                            {t('Results release')}
                            <Combobox
                                label={t('Results release')}
                                value={d.feedback}
                                options={[
                                    {
                                        value: 'immediate',
                                        label: t('After grading'),
                                    },
                                    {
                                        value: 'reviewed',
                                        label: t('Explicit release'),
                                    },
                                ]}
                                onChange={(feedback) =>
                                    update({
                                        ...d,
                                        feedback:
                                            feedback as Definition['feedback'],
                                    })
                                }
                            />
                        </label>
                        <p className="learning-hint">
                            {t(
                                'Published weights must total 100% at every level. Summative assessments need an explicit pass threshold.',
                            )}
                        </p>
                    </fieldset>
                </Panel>
            </div>
            <div
                className="ew-tab-panel"
                role="tabpanel"
                id="assessment-translation"
                aria-labelledby="assessment-editor-tabs-tab-translation"
                hidden={tab !== 'translation'}
            >
                <Panel title={t('Translation review')}>
                    <ul className="learning-list">
                        {locales.map((lang) => (
                            <li key={lang}>
                                <strong>{lang.toUpperCase()}</strong>
                                <span>
                                    {
                                        fields.filter((field) =>
                                            field[lang]?.trim(),
                                        ).length
                                    }{' '}
                                    / {fields.length} {t('Text fields')}
                                </span>
                            </li>
                        ))}
                    </ul>
                    {!readonly && locale !== source && (
                        <Button
                            onClick={() =>
                                update({
                                    ...d,
                                    titles: copy(d.titles),
                                    instructions: copy(d.instructions),
                                    sections: d.sections.map((s) => ({
                                        ...s,
                                        titles: copy(s.titles),
                                        questions: s.questions.map((q) => ({
                                            ...q,
                                            prompts: copy(q.prompts),
                                            choices: q.choices.map((c) => ({
                                                ...c,
                                                labels: copy(c.labels),
                                            })),
                                            rubric: q.rubric.map((r) => ({
                                                ...r,
                                                labels: copy(r.labels),
                                            })),
                                        })),
                                    })),
                                })
                            }
                        >
                            {t('Copy source for translation')}
                        </Button>
                    )}
                </Panel>
            </div>
            {!readonly && (
                <div className="learning-assessment-tools learning-form">
                    {Object.values(form.errors).map((error, i) => (
                        <p key={i} role="alert">
                            {typeof error === 'string' ? error : ''}
                        </p>
                    ))}
                    <div className="learning-actions">
                        <Button
                            loading={form.processing}
                            onClick={() =>
                                form.post(base, { preserveScroll: true })
                            }
                        >
                            {t('Save draft')}
                        </Button>
                        {draft && (
                            <Button
                                variant="primary"
                                disabled={form.isDirty}
                                onClick={() => {
                                    setPublishError('');
                                    setPublish(true);
                                }}
                            >
                                {t('Publish assessment')}
                            </Button>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
