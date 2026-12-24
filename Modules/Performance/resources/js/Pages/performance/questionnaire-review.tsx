import { Button } from '@/components/design-system/Button';
import { CheckboxField, Combobox } from '@/components/design-system/Controls';
import { Panel } from '@/components/design-system/Panel';
import { useT } from '@/lib/i18n';
import { Head, Link, useForm } from '@inertiajs/react';
import { ListChecks } from 'lucide-react';
import { lazy, Suspense } from 'react';
import {
    localized,
    type Definition,
    type Question,
} from './reviewTemplateTypes';
import './questionnaire-workbench.css';

const RichAnswer = lazy(() => import('./ReviewRichTextEditor'));

type Item = {
    assignment_id: number;
    subject_key: string;
    role: string;
    submitted: boolean;
};
type Answer = {
    question_key: string;
    value?: string | string[] | object;
    not_applicable?: true;
    reason?: string;
};
type Props = {
    organization: { slug: string };
    inbox: { items: Item[]; next: string | null } | null;
    assignment: (Item & { definition: Definition; can_submit: boolean }) | null;
    subjects: Record<string, string>;
    resultTarget?: number | null;
};

export default function QuestionnaireReview({
    organization,
    inbox,
    assignment,
    subjects,
    resultTarget,
}: Props) {
    const { t, locale } = useT();
    const base =
        '/work/' +
        organization.slug +
        '/performance/questionnaires/assignments';
    const form = useForm<{ answers: Answer[] }>({ answers: [] });
    const setAnswer = (key: string, value?: Omit<Answer, 'question_key'>) => {
        form.setData((draft) => ({
            answers: [
                ...draft.answers.filter((a) => a.question_key !== key),
                ...(value ? [{ question_key: key, ...value }] : []),
            ],
        }));
    };
    const error = (key: string) => (form.errors as Record<string, string>)[key];
    const label = (item: Item) =>
        subjects[item.subject_key] ?? item.subject_key;
    const renderAnswer = (q: Question, a?: Answer) => {
        const title = localized(q.label, locale);
        const value = a?.value;
        const set = (value?: Answer['value']) =>
            setAnswer(
                q.key,
                value === undefined || value === '' ? undefined : { value },
            );
        switch (q.type) {
            case 'single_choice':
                return (
                    <Combobox
                        label={title}
                        value={typeof value === 'string' ? value : ''}
                        placeholder={t('Choose an answer')}
                        onChange={(next) => set(next)}
                        options={[
                            { value: '', label: t('Choose an answer') },
                            ...(q.options ?? []).map((op) => ({
                                value: op.key,
                                label: localized(op.label, locale),
                            })),
                        ]}
                    />
                );
            case 'multiple_choice':
                return (
                    <div className="qw-stack">
                        {q.options?.map((op) => {
                            const selected = Array.isArray(value) ? value : [];
                            return (
                                <CheckboxField
                                    key={op.key}
                                    label={localized(op.label, locale)}
                                    checked={selected.includes(op.key)}
                                    onChange={(checked) => {
                                        const next = checked
                                            ? [...selected, op.key]
                                            : selected.filter(
                                                  (key) => key !== op.key,
                                              );
                                        set(next.length ? next : undefined);
                                    }}
                                />
                            );
                        })}
                    </div>
                );
            case 'rating':
            case 'numeric':
                return (
                    <input
                        aria-label={title}
                        type="number"
                        step={q.type === 'rating' ? '1' : '0.000001'}
                        min={q.numeric_rule?.minimum}
                        max={q.numeric_rule?.maximum}
                        value={typeof value === 'string' ? value : ''}
                        onChange={(e) => set(e.target.value)}
                    />
                );
            case 'short_text':
                return (
                    <textarea
                        aria-label={title}
                        maxLength={2000}
                        value={typeof value === 'string' ? value : ''}
                        onChange={(e) => set(e.target.value)}
                    />
                );
            case 'rich_text':
                return (
                    <Suspense fallback={<p>{t('Loading')}</p>}>
                        <RichAnswer label={title} onAnswer={set} />
                    </Suspense>
                );
        }
    };
    return (
        <div className="qw-stack" data-workspace="people">
            <Head title={t('My questionnaires')} />
            <header className="qw-head">
                <span className="v-icon-tile">
                    <ListChecks size={22} aria-hidden="true" />
                </span>
                <h1>{t('My questionnaires')}</h1>
            </header>
            {inbox && (
                <Panel
                    title={t('Assigned to me')}
                    actions={
                        <Link
                            className="qw-link"
                            href={base.replace(/assignments$/, 'results')}
                        >
                            {t('My review results')}
                        </Link>
                    }
                >
                    {inbox.items.length === 0 ? (
                        <p>{t('No questionnaires on this page.')}</p>
                    ) : (
                        <ul className="qw-rows">
                            {inbox.items.map((item) => (
                                <li key={item.assignment_id}>
                                    <Link
                                        href={base + '/' + item.assignment_id}
                                    >
                                        {label(item)}
                                    </Link>
                                    <span>
                                        {t(
                                            item.role === 'self'
                                                ? 'Self'
                                                : item.role === 'manager'
                                                  ? 'Manager'
                                                  : 'Peer',
                                        )}{' '}
                                        ·{' '}
                                        {t(
                                            item.submitted
                                                ? 'Submitted'
                                                : 'Pending',
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                    {inbox.next && (
                        <Link
                            className="qw-link"
                            href={
                                base +
                                '?after=' +
                                encodeURIComponent(inbox.next)
                            }
                        >
                            {t('Next page')}
                        </Link>
                    )}
                </Panel>
            )}
            {assignment && (
                <>
                    <Link className="qw-link" href={base}>
                        {t('Back to questionnaires')}
                    </Link>
                    {resultTarget != null && (
                        <Link
                            className="qw-link"
                            href={
                                base.replace(/\/assignments$/, '/results/') +
                                resultTarget
                            }
                        >
                            {t('View published result')}
                        </Link>
                    )}
                    <h2>
                        {localized(assignment.definition.name, locale)} ·{' '}
                        {label(assignment)}
                    </h2>
                    {assignment.submitted ? (
                        <Panel>
                            <p role="status">{t('Questionnaire submitted')}</p>
                        </Panel>
                    ) : !assignment.can_submit ? (
                        <Panel>
                            <p>{t('The review cycle is not open.')}</p>
                        </Panel>
                    ) : (
                        <form
                            className="qw-stack qw-form"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post(
                                    base + '/' + assignment.assignment_id,
                                );
                            }}
                        >
                            {assignment.definition.sections.map((section) => (
                                <Panel
                                    key={section.key}
                                    title={localized(section.label, locale)}
                                >
                                    {section.questions.map((q) => {
                                        const answer = form.data.answers.find(
                                            (a) => a.question_key === q.key,
                                        );
                                        return (
                                            <fieldset
                                                className="qw-question"
                                                key={q.key}
                                            >
                                                <legend>
                                                    {localized(q.label, locale)}{' '}
                                                    {q.required && (
                                                        <small>
                                                            ({t('Required')})
                                                        </small>
                                                    )}
                                                </legend>
                                                {q.na_policy !==
                                                    'not_allowed' && (
                                                    <label className="qw-check">
                                                        <input
                                                            type="checkbox"
                                                            checked={Boolean(
                                                                answer?.not_applicable,
                                                            )}
                                                            onChange={(e) =>
                                                                setAnswer(
                                                                    q.key,
                                                                    e.target
                                                                        .checked
                                                                        ? {
                                                                              not_applicable: true,
                                                                              reason: '',
                                                                          }
                                                                        : undefined,
                                                                )
                                                            }
                                                        />
                                                        {t('Not applicable')}
                                                    </label>
                                                )}
                                                {answer?.not_applicable ? (
                                                    <label>
                                                        {t('Reason')}
                                                        <textarea
                                                            required
                                                            maxLength={500}
                                                            value={
                                                                answer.reason ??
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                setAnswer(
                                                                    q.key,
                                                                    {
                                                                        not_applicable: true,
                                                                        reason: e
                                                                            .target
                                                                            .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </label>
                                                ) : (
                                                    renderAnswer(q, answer)
                                                )}
                                                {error('answers.' + q.key) && (
                                                    <p role="alert">
                                                        {error(
                                                            'answers.' + q.key,
                                                        )}
                                                    </p>
                                                )}
                                            </fieldset>
                                        );
                                    })}
                                </Panel>
                            ))}
                            {error('answers') && (
                                <p role="alert">{error('answers')}</p>
                            )}
                            <Button
                                type="submit"
                                variant="primary"
                                disabled={form.processing}
                            >
                                {t('Submit questionnaire')}
                            </Button>
                        </form>
                    )}
                </>
            )}
        </div>
    );
}
