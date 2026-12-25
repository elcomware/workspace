import { ClientShell } from '../../Components/ClientShell';
import { Button } from '@/components/design-system/Button';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { Panel } from '@/components/design-system/Panel';
import { RichEditor } from '@/components/design-system/RichEditor';
import { Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ClipboardCheck,
    Clock3,
    Upload,
    Download,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useT, msg } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import '@Modules/Portal/resources/css/learning-player.css';

type Question = {
    id: string;
    type: 'single' | 'multiple' | 'short' | 'rich' | 'file';
    weight: number;
    prompt: string;
    choices: { id: string; label: string }[];
    rubric: { id: string; label: string; weight: number }[];
};
type Section = {
    id: string;
    title: string;
    weight: number;
    questions: Question[];
};
type Evidence = { key: string; question: string; name: string; bytes: number };
type Attempt = {
    id: number;
    number: number;
    state: 'started' | 'expired' | 'pending_marking' | 'graded';
    deadline: string | null;
    released: boolean;
    score?: number;
    passed?: boolean | null;
    feedback?: string | null;
    draftAnswers?: Record<string, string | string[]>;
    draftRevision?: number;
    gradeRevision?: number;
    evidenceFiles?: Evidence[];
};
type Assessment = {
    grantId: number;
    versionId: number;
    lessonId: number;
    title: string;
    instructions: string;
    locale: string;
    kind: 'diagnostic' | 'formative' | 'summative';
    maxAttempts: number;
    timeLimit: number | null;
    passThreshold: number | null;
    canStart: boolean;
    attempt: Attempt | null;
    sections?: Section[];
};
const kinds = {
    diagnostic: msg('Diagnostic assessment'),
    formative: msg('Formative assessment'),
    summative: msg('Summative assessment'),
};
function EvidencePicker({
    disabled,
    busy,
    onFile,
}: {
    disabled: boolean;
    busy: boolean;
    onFile: (file: File) => void;
}) {
    const { t } = useT();
    const input = useRef<HTMLInputElement>(null);
    return (
        <div className="client-learning-title">
            <input
                ref={input}
                hidden
                type="file"
                accept=".pdf,.png,.jpg,.jpeg,application/pdf,image/png,image/jpeg"
                aria-label={t('Upload evidence')}
                disabled={disabled}
                onChange={(event) => {
                    const file = event.target.files?.[0];
                    if (file) onFile(file);
                    event.target.value = '';
                }}
            />
            <Button
                size="sm"
                disabled={disabled}
                loading={busy}
                onClick={() => input.current?.click()}
            >
                <Upload size={15} />
                {t('Upload evidence')}
            </Button>
            <small>{t('PDF, PNG or JPEG · up to 8 MB')}</small>
        </div>
    );
}
function AttemptForm({
    assessment,
    base,
}: {
    assessment: Assessment;
    base: string;
}) {
    const { t } = useT();
    const sections = assessment.sections ?? [];
    const initial = Object.fromEntries(
        sections.flatMap((section) =>
            section.questions.map((q) => [
                q.id,
                q.type === 'single' || q.type === 'multiple' ? [] : '',
            ]),
        ),
    );
    const form = useForm<{ answers: Record<string, string | string[]> }>({
        answers: { ...initial, ...assessment.attempt?.draftAnswers },
    });
    const [saving, setSaving] = useState(false),
        [draftMessage, setDraftMessage] = useState(''),
        [leave, setLeave] = useState<string | null>(null),
        [evidence, setEvidence] = useState<Evidence[]>(
            assessment.attempt?.evidenceFiles ?? [],
        ),
        [uploading, setUploading] = useState<string | null>(null),
        [uploadError, setUploadError] = useState('');

    const allow = useRef(false);
    useEffect(() => {
        if (!form.isDirty) return;
        const off = router.on('before', ({ detail: { visit } }) => {
            if (visit.method !== 'get' || visit.prefetch) return;
            if (allow.current) {
                allow.current = false;
                return;
            }
            const target = new URL(visit.url, window.location.origin);
            if (target.origin !== window.location.origin) return false;
            setLeave(target.pathname + target.search + target.hash);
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
    const [now, setNow] = useState(Date.now());
    const deadline = assessment.attempt?.deadline
        ? new Date(assessment.attempt.deadline).getTime()
        : null;
    useEffect(() => {
        if (deadline === null) return;
        const timer = window.setInterval(() => setNow(Date.now()), 1000);
        return () => window.clearInterval(timer);
    }, [deadline]);
    const seconds =
        deadline === null
            ? null
            : Math.max(0, Math.ceil((deadline - now) / 1000));
    const change = (id: string, value: string | string[]) =>
        form.setData((data) => ({
            ...data,
            answers: { ...data.answers, [id]: value },
        }));
    const evidenceUrl =
        base + '/attempts/' + assessment.attempt?.id + '/evidence';
    const upload = async (question: string, file: File) => {
        setUploading(question);
        setUploadError('');
        const body = new FormData();
        body.set('question', question);
        body.set('file', file);
        const csrf = decodeURIComponent(
            document.cookie
                .split('; ')
                .find((item) => item.startsWith('XSRF-TOKEN='))
                ?.slice('XSRF-TOKEN='.length) ?? '',
        );
        try {
            const response = await fetch(evidenceUrl, {
                method: 'POST',
                body,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf },
            });
            if (!response.ok) {
                if (response.status === 422) {
                    const problem = await response.json();
                    const message =
                        problem.errors?.evidence?.[0] ??
                        problem.errors?.file?.[0];
                    if (typeof message === 'string') {
                        setUploadError(message);
                        return;
                    }
                }
                throw new Error('Upload failed');
            }
            const row: Evidence = await response.json();
            setEvidence((rows) => [
                row,
                ...rows.filter((old) => old.key !== row.key),
            ]);
            change(question, row.key);
        } catch {
            setUploadError(
                t(
                    'Choose a PDF, PNG or JPEG up to 8 MB for this active attempt.',
                ),
            );
        } finally {
            setUploading(null);
        }
    };
    const saveDraft = () => {
        const snapshot = structuredClone(form.data.answers);
        setSaving(true);
        setDraftMessage('');
        router.put(
            base + '/attempts/' + assessment.attempt?.id + '/draft',
            {
                answers: snapshot,
                revision: assessment.attempt?.draftRevision ?? 0,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    form.setDefaults({ answers: snapshot });
                    setDraftMessage(t('Draft saved'));
                },
                onError: (errors) =>
                    setDraftMessage(
                        String(
                            Object.values(errors)[0] ??
                                t('Unable to save draft'),
                        ),
                    ),
                onFinish: () => setSaving(false),
            },
        );
    };
    return (
        <form
            className="client-learning-assessment-form"
            onSubmit={(e) => {
                e.preventDefault();
                if (seconds !== 0 && uploading === null)
                    form.post(
                        base +
                            '/attempts/' +
                            assessment.attempt?.id +
                            '/submit',
                    );
            }}
        >
            {leave && (
                <NativeModalFrame
                    className="client-learning-leave"
                    aria-label={t('Discard unsaved changes?')}
                    onRequestClose={() => setLeave(null)}
                >
                    <h2>{t('Discard unsaved changes?')}</h2>
                    <p>{t('Your unsaved changes will be lost.')}</p>
                    <div className="client-learning-actions">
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
            {seconds !== null && (
                <div className="client-learning-timer" role="status">
                    <Clock3 size={17} /> {t('Time remaining')}:{' '}
                    {Math.floor(seconds / 60)}:
                    {String(seconds % 60).padStart(2, '0')}
                </div>
            )}
            {sections.map((section) => (
                <Panel
                    key={section.id}
                    title={section.title}
                    description={section.weight / 100 + '%'}
                >
                    {section.questions.map((q, index) => (
                        <fieldset
                            className="client-learning-question"
                            key={q.id}
                        >
                            <legend>
                                {index + 1}. {q.prompt}
                            </legend>
                            {q.choices.map((c) => (
                                <label className="vc-check-field" key={c.id}>
                                    <input
                                        type={
                                            q.type === 'single'
                                                ? 'radio'
                                                : 'checkbox'
                                        }
                                        name={q.id}
                                        checked={
                                            Array.isArray(
                                                form.data.answers[q.id],
                                            ) &&
                                            (
                                                form.data.answers[
                                                    q.id
                                                ] as string[]
                                            ).includes(c.id)
                                        }
                                        onChange={(e) => {
                                            const selected = Array.isArray(
                                                form.data.answers[q.id],
                                            )
                                                ? (form.data.answers[
                                                      q.id
                                                  ] as string[])
                                                : [];
                                            change(
                                                q.id,
                                                q.type === 'single'
                                                    ? [c.id]
                                                    : e.target.checked
                                                      ? [...selected, c.id]
                                                      : selected.filter(
                                                            (id) => id !== c.id,
                                                        ),
                                            );
                                        }}
                                    />
                                    {c.label}
                                </label>
                            ))}
                            {q.type === 'short' && (
                                <textarea
                                    aria-label={q.prompt}
                                    rows={3}
                                    maxLength={2000}
                                    value={String(
                                        form.data.answers[q.id] ?? '',
                                    )}
                                    onChange={(e) =>
                                        change(q.id, e.target.value)
                                    }
                                />
                            )}
                            {q.type === 'rich' && (
                                <RichEditor
                                    label={q.prompt}
                                    value={String(
                                        form.data.answers[q.id] ?? '',
                                    )}
                                    maxLength={64000}
                                    onChange={(value) => change(q.id, value)}
                                />
                            )}
                            {q.type === 'file' && (
                                <div className="client-learning-resource">
                                    <EvidencePicker
                                        disabled={
                                            uploading !== null || seconds === 0
                                        }
                                        busy={uploading === q.id}
                                        onFile={(file) =>
                                            void upload(q.id, file)
                                        }
                                    />
                                    {uploading === q.id && (
                                        <p role="status">{t('Uploading…')}</p>
                                    )}
                                    {uploadError && (
                                        <p role="alert">{uploadError}</p>
                                    )}
                                    {evidence
                                        .filter((row) => row.question === q.id)
                                        .map((row) => (
                                            <div
                                                className="client-learning-title"
                                                key={row.key}
                                            >
                                                <label className="vc-check-field">
                                                    <input
                                                        type="radio"
                                                        name={q.id}
                                                        checked={
                                                            form.data.answers[
                                                                q.id
                                                            ] === row.key
                                                        }
                                                        onChange={() =>
                                                            change(
                                                                q.id,
                                                                row.key,
                                                            )
                                                        }
                                                    />
                                                    {row.name}
                                                </label>
                                                <span className="client-learning-spacer" />
                                                <a
                                                    className="client-learning-link"
                                                    href={
                                                        evidenceUrl +
                                                        '/' +
                                                        row.key
                                                    }
                                                >
                                                    <Download size={15} />{' '}
                                                    {t('Download')}
                                                </a>
                                            </div>
                                        ))}
                                </div>
                            )}
                            {q.rubric.length > 0 && (
                                <details>
                                    <summary>{t('Marking criteria')}</summary>
                                    <ul>
                                        {q.rubric.map((r) => (
                                            <li key={r.id}>
                                                {r.label} · {r.weight / 100}%
                                            </li>
                                        ))}
                                    </ul>
                                </details>
                            )}
                        </fieldset>
                    ))}
                </Panel>
            ))}
            {Object.values(form.errors).map((error, i) => (
                <p role="alert" key={i}>
                    {typeof error === 'string' ? error : ''}
                </p>
            ))}
            <div className="client-learning-actions">
                {draftMessage && <span role="status">{draftMessage}</span>}
                <Button
                    onClick={saveDraft}
                    disabled={
                        seconds === 0 ||
                        saving ||
                        uploading !== null ||
                        !form.isDirty
                    }
                    loading={saving}
                >
                    {t('Save draft')}
                </Button>
                <Button
                    variant="primary"
                    type="submit"
                    disabled={seconds === 0 || saving || uploading !== null}
                    loading={form.processing}
                >
                    {t('Submit assessment')}
                </Button>
            </div>
        </form>
    );
}
export default function LearningAssessment({
    assessment,
    projects,
    commerceOrdersUrl,
}: {
    assessment: Assessment;
    projects: { url: string; name: string }[];
    commerceOrdersUrl: string | null;
}) {
    const { t } = useT(),
        f = useFormat(),
        base =
            '/portal/learning/' +
            assessment.grantId +
            '/assessments/' +
            assessment.versionId;
    const attempt = assessment.attempt;
    return (
        <ClientShell
            title={assessment.title}
            projects={projects}
            commerceOrdersUrl={commerceOrdersUrl}
            learningUrl="/portal/learning"
        >
            <div className="client-learning-workspace">
                <div className="client-learning-title">
                    <Link
                        href={
                            '/portal/learning/' +
                            assessment.grantId +
                            '?node=' +
                            assessment.lessonId +
                            '&locale=' +
                            assessment.locale
                        }
                        className="client-learning-link"
                    >
                        <ArrowLeft size={15} />
                        {t('Back to lesson')}
                    </Link>
                    <h1>{assessment.title}</h1>
                </div>
                <Panel
                    title={
                        <span className="client-learning-title">
                            <ClipboardCheck size={21} />
                            {t(kinds[assessment.kind])}
                        </span>
                    }
                    description={assessment.instructions}
                >
                    <div className="client-learning-facts">
                        <span>
                            {t('Maximum attempts')}: {assessment.maxAttempts}
                        </span>
                        {assessment.timeLimit !== null && (
                            <span>
                                {t('Time limit')}: {assessment.timeLimit}{' '}
                                {t('Minutes')}
                            </span>
                        )}
                        {assessment.passThreshold !== null && (
                            <span>
                                {t('Pass threshold')}:{' '}
                                {assessment.passThreshold / 100}%
                            </span>
                        )}
                    </div>
                    {attempt?.state === 'pending_marking' && (
                        <p>{t('Submitted. Awaiting marking.')}</p>
                    )}
                    {attempt?.state === 'graded' && !attempt.released && (
                        <p>{t('Marked. Awaiting results release.')}</p>
                    )}
                    {attempt?.state === 'expired' && (
                        <p>{t('This attempt has expired.')}</p>
                    )}
                    {attempt?.released && (
                        <div className="client-learning-result">
                            <strong>
                                {f.number((attempt.score ?? 0) / 100)}%
                            </strong>
                            {attempt.passed !== null && (
                                <span>
                                    {t(
                                        attempt.passed
                                            ? 'Passed'
                                            : 'Not passed',
                                    )}
                                </span>
                            )}
                            {(attempt.gradeRevision ?? 0) > 0 && (
                                <span>{t('Corrected result')}</span>
                            )}
                            {attempt.feedback && <p>{attempt.feedback}</p>}
                        </div>
                    )}
                    {assessment.canStart && (
                        <div className="client-learning-actions">
                            <Button
                                variant="primary"
                                onClick={() =>
                                    router.post(base + '/start', {
                                        locale: assessment.locale,
                                    })
                                }
                            >
                                {t(
                                    attempt
                                        ? 'Start another attempt'
                                        : 'Start assessment',
                                )}
                            </Button>
                        </div>
                    )}
                </Panel>
                {attempt?.state === 'started' && (
                    <AttemptForm
                        key={attempt.id}
                        assessment={assessment}
                        base={base}
                    />
                )}
            </div>
        </ClientShell>
    );
}
