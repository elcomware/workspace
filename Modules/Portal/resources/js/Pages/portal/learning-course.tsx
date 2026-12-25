import { Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    BookOpen,
    BookOpenCheck,
    CheckCircle2,
    LockKeyhole,
    ClipboardCheck,
    Download,
    ExternalLink,
    Layers3,
    LibraryBig,
    Target,
    FolderOpen,
    PlayCircle,
    FileText,
    Headphones,
    NotebookPen,
    Save,
    CalendarDays,
    Clock3,
} from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { LearningArtwork } from '@/components/design-system/LearningArtwork';
import { Combobox } from '@/components/design-system/Controls';
import { SplitPane } from '@/components/design-system/SplitPane';
import {
    Tree,
    TreeRow,
    TreeToolbar,
    useTreeState,
} from '@/components/design-system/CollapsibleTree';
import { RichText, RichEditor } from '@/components/design-system/RichEditor';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { useEffect, useRef, useState } from 'react';
import { useFormat } from '@/lib/format';
import { validLink } from '@/components/design-system/documentMarkup';
import {
    LearningCompletionEvidence,
    type CompletionView,
} from '@/components/design-system/LearningCompletionEvidence';
import { useT } from '@/lib/i18n';
import { ClientShell } from '../../Components/ClientShell';
import '@Modules/Portal/resources/css/learning-player.css';

type Node = {
    id: number;
    parentId: number | null;
    kind: 'programme' | 'course' | 'module' | 'unit' | 'lesson';
    title: string;
    completed: boolean;
    durationMinutes?: number | null;
    locked?: boolean;
    required?: boolean;
    prerequisites?: number[];
};
type Selected = {
    id: number;
    kind: Node['kind'];
    title: string;
    notes: string;
    format: 'plain' | 'rich';
    completed: boolean;
    outcomes: { level: string; text: string }[];
    assessments?: { id: number; title: string; kind: string }[];
    resources: { title: string; kind: string; url: string }[];
    personalNote: {
        body: string;
        revision: number;
        updatedAt: string | null;
    } | null;
    nativeResources: {
        title: string;
        caption: string | null;
        transcript: string | null;
        index: number;
        downloadUrl: string;
        bytes: number | null;
        tracks: { locale: string; url: string }[];
        playback: { kind: 'video' | 'audio'; url: string; mime: string } | null;
    }[];
};
type Course = {
    id: number;
    coverUrl: string | null;
    title: string;
    locale: string;
    locales: string[];
    tree: Node[];
    completed: number;
    total: number;
    completion: CompletionView;
    selected: Selected;
    path: {
        startsAt: string;
        endsAt: string | null;
        nextLessonId: number | null;
        nextSession: {
            id: number;
            title: string;
            startsAt: string;
            endsAt: string;
            href: string;
        } | null;
    } | null;
};
type Props = {
    course: Course;
    projects: { url: string; name: string }[];
    commerceOrdersUrl: string | null;
};
const icons = {
    programme: Layers3,
    course: BookOpen,
    module: Layers3,
    unit: LibraryBig,
    lesson: BookOpenCheck,
};
function CourseOutline({
    course,
    select,
}: {
    course: Course;
    select: (id: number) => void;
}) {
    const { t } = useT(),
        children = new Map<number | null, Node[]>();
    for (const node of course.tree) {
        const rows = children.get(node.parentId) ?? [];
        rows.push(node);
        children.set(node.parentId, rows);
    }
    const counts = new Map<number, { done: number; total: number }>();
    const count = (node: Node): { done: number; total: number } => {
        const cached = counts.get(node.id);
        if (cached) return cached;
        const result =
            node.kind === 'lesson'
                ? { done: node.completed ? 1 : 0, total: 1 }
                : (children.get(node.id) ?? []).reduce(
                      (acc, child) => {
                          const c = count(child);
                          return {
                              done: acc.done + c.done,
                              total: acc.total + c.total,
                          };
                      },
                      { done: 0, total: 0 },
                  );
        counts.set(node.id, result);
        return result;
    };
    const tree = useTreeState(
        'client-course-' + course.id,
        course.tree
            .filter((node) => children.has(node.id))
            .map((node) => String(node.id)),
    );
    const rows = (parent: number | null, depth: number): React.ReactNode[] =>
        (children.get(parent) ?? []).flatMap((node) => {
            const expandable = children.has(node.id),
                Icon = icons[node.kind];
            return [
                <TreeRow
                    key={node.id}
                    id={String(node.id)}
                    parentId={
                        node.parentId === null
                            ? undefined
                            : String(node.parentId)
                    }
                    depth={depth}
                    name={
                        node.title +
                        (node.completed ? ' · ' + t('Lesson complete') : '') +
                        (node.locked ? ' · ' + t('Locked lesson') : '') +
                        (node.required === false
                            ? ' · ' + t('Optional lesson')
                            : '')
                    }
                    label={
                        <span
                            title={
                                node.locked
                                    ? t(
                                          'Complete earlier required lessons before this lesson unlocks.',
                                      ) +
                                      ' ' +
                                      (node.prerequisites ?? [])
                                          .map(
                                              (id) =>
                                                  course.tree.find(
                                                      (row) => row.id === id,
                                                  )?.title,
                                          )
                                          .filter(Boolean)
                                          .join(', ')
                                    : node.title
                            }
                        >
                            {node.title}
                        </span>
                    }
                    icon={
                        <span
                            className="v-icon-tile is-sm"
                            data-course-kind={node.kind}
                        >
                            <Icon size={15} />
                        </span>
                    }
                    selected={node.id === course.selected.id}
                    disabled={node.locked}
                    muted={node.locked}
                    open={expandable ? tree.isOpen(String(node.id)) : undefined}
                    onToggle={(open) => tree.setOpen(String(node.id), open)}
                    onSelect={() => select(node.id)}
                    trailing={
                        node.kind === 'lesson' ? (
                            <span className="client-lesson-tree-detail">
                                {node.durationMinutes ? (
                                    <small>
                                        {node.durationMinutes} {t('min')}
                                    </small>
                                ) : null}
                                {node.required === false ? (
                                    <small>{t('Optional')}</small>
                                ) : null}
                                {node.locked ? (
                                    <LockKeyhole size={15} aria-hidden="true" />
                                ) : node.completed ? (
                                    <CheckCircle2
                                        size={15}
                                        aria-hidden="true"
                                    />
                                ) : null}
                            </span>
                        ) : course.path && expandable ? (
                            <small>
                                {count(node).done} / {count(node).total}
                            </small>
                        ) : null
                    }
                />,
                ...(expandable && tree.isOpen(String(node.id))
                    ? rows(node.id, depth + 1)
                    : []),
            ];
        });
    const roots = children.get(null) ?? [];
    return (
        <Panel
            title={t('Course outline')}
            actions={<TreeToolbar state={tree} />}
        >
            <Tree label={t('Course outline')}>
                {roots.length === 1 && roots[0].kind === 'course'
                    ? rows(roots[0].id, 0)
                    : rows(null, 0)}
            </Tree>
        </Panel>
    );
}
function PersonalNote({ course }: { course: Course }) {
    const { t } = useT(),
        f = useFormat();
    const original = course.selected.personalNote!;
    const [saved, setSaved] = useState(original),
        [draft, setDraft] = useState(original.body),
        [busy, setBusy] = useState(false),
        [error, setError] = useState(''),
        [pending, setPending] = useState<string | null>(null);
    const allow = useRef(false),
        dirty = draft !== saved.body;
    useEffect(() => {
        if (!dirty) return;
        const off = router.on('before', ({ detail: { visit } }) => {
            if (visit.prefetch || visit.method !== 'get') return;
            if (allow.current) {
                allow.current = false;
                return;
            }
            const url = new URL(visit.url, window.location.origin);
            if (url.origin !== window.location.origin) return false;
            setPending(url.pathname + url.search + url.hash);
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
    }, [dirty]);
    const save = async () => {
        if (!dirty || busy) return;
        setBusy(true);
        setError('');
        const body = draft;
        try {
            const token =
                document.cookie
                    .split('; ')
                    .find((c) => c.startsWith('XSRF-TOKEN='))
                    ?.slice('XSRF-TOKEN='.length) ?? '';
            const response = await fetch(
                '/portal/learning/' +
                    course.id +
                    '/lessons/' +
                    course.selected.id +
                    '/note',
                {
                    method: 'PATCH',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': decodeURIComponent(token),
                    },
                    body: JSON.stringify({ body, revision: saved.revision }),
                },
            );
            if (!response.ok) {
                if (response.status === 422) {
                    const payload = await response.json();
                    const message =
                        payload.errors?.revision?.[0] ??
                        payload.errors?.body?.[0];
                    setError(
                        typeof message === 'string'
                            ? message
                            : t('Could not save your note.'),
                    );
                } else setError(t('Could not save your note.'));
                return;
            }
            const note = await response.json();
            setSaved(note);
        } catch {
            setError(t('Could not save your note.'));
        } finally {
            setBusy(false);
        }
    };
    return (
        <Panel
            className="client-personal-note"
            title={
                <span className="client-lesson-rail-title">
                    <NotebookPen size={18} />
                    {t('My notes')}
                </span>
            }
        >
            <RichEditor
                compact
                label={t('My notes')}
                maxLength={12000}
                value={draft}
                onChange={setDraft}
            />
            {error && (
                <p role="alert" className="client-note-error">
                    {error}
                </p>
            )}
            <div className="client-note-footer">
                <small>
                    {dirty
                        ? t('Unsaved changes')
                        : saved.updatedAt
                          ? f.dateTime(saved.updatedAt)
                          : t('Private to you')}
                </small>
                <Button
                    size="sm"
                    variant="primary"
                    loading={busy}
                    disabled={!dirty}
                    onClick={save}
                >
                    <Save size={14} />
                    {dirty ? t('Save note') : t('Saved')}
                </Button>
            </div>
            {pending && (
                <NativeModalFrame
                    aria-label={t('Discard unsaved changes?')}
                    onRequestClose={() => setPending(null)}
                >
                    <div className="client-note-confirm">
                        <h2>{t('Discard unsaved changes?')}</h2>
                        <p>{t('Your unsaved changes will be lost.')}</p>
                        <div className="client-learning-actions">
                            <Button
                                data-dialog-initial-focus
                                onClick={() => setPending(null)}
                            >
                                {t('Cancel')}
                            </Button>
                            <Button
                                variant="primary"
                                onClick={() => {
                                    const target = pending;
                                    setPending(null);
                                    allow.current = true;
                                    router.visit(target);
                                }}
                            >
                                {t('Discard changes')}
                            </Button>
                        </div>
                    </div>
                </NativeModalFrame>
            )}
        </Panel>
    );
}
function Lesson({ course }: { course: Course }) {
    const { t } = useT(),
        p = course.selected;
    const base = '/portal/learning/' + course.id;
    const playables = p.nativeResources.filter((row) => row.playback !== null);
    return (
        <div className="client-lesson-layout">
            <Panel className="client-lesson-body">
                <header className="client-lesson-heading">
                    <h1>{p.title}</h1>
                    {p.completed && (
                        <span className="client-lesson-status">
                            <CheckCircle2 size={16} />
                            {t('Lesson complete')}
                        </span>
                    )}
                </header>
                {p.outcomes.length > 0 && (
                    <section className="client-learning-outcomes client-lesson-objectives">
                        <span className="v-icon-tile tone-warning">
                            <Target size={23} />
                        </span>
                        <div>
                            <h3>{t('Learning outcomes')}</h3>
                            <ul>
                                {p.outcomes.map((row, i) => (
                                    <li key={i}>{row.text}</li>
                                ))}
                            </ul>
                        </div>
                    </section>
                )}
                {p.notes && (
                    <article className="client-learning-note">
                        <h3>{t('Lesson notes')}</h3>
                        {p.format === 'rich' ? (
                            <RichText value={p.notes} />
                        ) : (
                            <p>{p.notes}</p>
                        )}
                    </article>
                )}
                {playables.map(
                    (row) =>
                        row.playback && (
                            <section
                                key={row.index}
                                className="client-lesson-media"
                            >
                                <h3>{row.title}</h3>
                                {row.playback.kind === 'video' ? (
                                    <video
                                        controls
                                        playsInline
                                        preload="metadata"
                                        aria-label={row.title}
                                        src={row.playback.url}
                                    >
                                        {row.tracks.map((track) => (
                                            <track
                                                key={track.locale}
                                                kind="captions"
                                                src={track.url}
                                                srcLang={track.locale}
                                                label={track.locale.toUpperCase()}
                                            />
                                        ))}
                                    </video>
                                ) : (
                                    <audio
                                        controls
                                        preload="metadata"
                                        aria-label={row.title}
                                        src={row.playback.url}
                                    />
                                )}
                                {row.caption && <p>{row.caption}</p>}
                                {row.transcript && (
                                    <details>
                                        <summary>
                                            <FileText size={15} />
                                            {t('Transcript')}
                                        </summary>
                                        <p>{row.transcript}</p>
                                    </details>
                                )}
                            </section>
                        ),
                )}
                {!!p.assessments?.length && (
                    <section className="client-lesson-practice">
                        <h3>{t('Assessments')}</h3>
                        {p.assessments.map((a) => (
                            <Link
                                className="client-lesson-action"
                                key={a.id}
                                href={
                                    base +
                                    '/assessments/' +
                                    a.id +
                                    '?locale=' +
                                    encodeURIComponent(course.locale)
                                }
                            >
                                <span className="v-icon-tile tone-info">
                                    <ClipboardCheck size={18} />
                                </span>
                                <strong>{a.title}</strong>
                                <span>
                                    {t('Open assessment')}{' '}
                                    <ArrowRight size={15} />
                                </span>
                            </Link>
                        ))}
                    </section>
                )}
                <div className="client-learning-actions client-lesson-footer">
                    <span className="client-learning-spacer" />
                    {p.kind === 'lesson' && !p.completed && (
                        <Button
                            variant="primary"
                            onClick={() =>
                                router.post(
                                    base + '/lessons/' + p.id + '/complete',
                                    { locale: course.locale },
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <CheckCircle2 size={16} />
                            {t('Mark complete')}
                        </Button>
                    )}
                </div>
            </Panel>
            <aside className="client-lesson-rail">
                <Panel
                    title={
                        <span className="client-lesson-rail-title">
                            <FolderOpen size={18} />
                            {t('Lesson resources')}
                        </span>
                    }
                >
                    {!p.resources.length && !p.nativeResources.length && (
                        <p>{t('No resources attached.')}</p>
                    )}
                    {p.nativeResources.map((row) => (
                        <section
                            className="client-lesson-resource-row"
                            key={row.index}
                        >
                            <span className="v-icon-tile is-sm">
                                {row.playback?.kind === 'video' ? (
                                    <PlayCircle size={16} />
                                ) : row.playback?.kind === 'audio' ? (
                                    <Headphones size={16} />
                                ) : (
                                    <FileText size={16} />
                                )}
                            </span>
                            <span>
                                <strong>{row.title}</strong>
                                {row.caption && <small>{row.caption}</small>}
                                {row.transcript && !row.playback && (
                                    <details>
                                        <summary>{t('Transcript')}</summary>
                                        <p>{row.transcript}</p>
                                    </details>
                                )}
                            </span>
                            <a
                                className="v-button v-secondary v-size-sm"
                                href={row.downloadUrl}
                                aria-label={t('Download') + ': ' + row.title}
                            >
                                <Download size={15} />
                            </a>
                        </section>
                    ))}
                    {p.resources.map(
                        (row, i) =>
                            validLink(row.url) && (
                                <section
                                    className="client-lesson-resource-row"
                                    key={i}
                                >
                                    <span className="v-icon-tile is-sm">
                                        <ExternalLink size={16} />
                                    </span>
                                    <span>
                                        <strong>{row.title}</strong>
                                    </span>
                                    <a
                                        className="v-button v-secondary v-size-sm"
                                        href={validLink(row.url)}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        aria-label={
                                            t('Open resource') +
                                            ': ' +
                                            row.title
                                        }
                                    >
                                        <ExternalLink size={15} />
                                    </a>
                                </section>
                            ),
                    )}
                </Panel>
                {p.personalNote !== null && <PersonalNote course={course} />}
            </aside>
        </div>
    );
}
function CoursePath({
    course,
    select,
}: {
    course: Course;
    select: (id: number, locale?: string) => void;
}) {
    const { t } = useT(),
        f = useFormat(),
        path = course.path!,
        selected = course.selected;
    const next = course.tree.find((node) => node.id === path.nextLessonId);
    return (
        <div className="client-course-path">
            <Panel className="client-course-path-hero">
                <div className="client-course-path-intro">
                    <LearningArtwork url={course.coverUrl} />
                    <div>
                        <h1>{course.title}</h1>
                        {selected.notes &&
                            (selected.format === 'rich' ? (
                                <RichText value={selected.notes} />
                            ) : (
                                <p className="learning-review-plain">
                                    {selected.notes}
                                </p>
                            ))}
                        <small>
                            {t('Content language')}:{' '}
                            {course.locale.toUpperCase()}
                        </small>
                    </div>
                </div>
                <div className="client-course-path-continue">
                    <div className="client-learning-facts">
                        <strong>
                            {course.completed} / {course.total}{' '}
                            {t('Lessons completed')}
                        </strong>
                        <progress
                            aria-label={t('Lessons completed')}
                            max={Math.max(1, course.total)}
                            value={course.completed}
                        />
                        <small>
                            <Clock3 size={15} /> {f.date(path.startsAt)}
                            {path.endsAt ? ' – ' + f.date(path.endsAt) : ''}
                        </small>
                    </div>
                    {next && (
                        <Button
                            variant="primary"
                            size="sm"
                            onClick={() => select(next.id)}
                        >
                            <PlayCircle size={17} />
                            {t('Continue learning')}
                        </Button>
                    )}
                    <Combobox
                        label={t('Content language')}
                        value={course.locale}
                        options={course.locales.map((locale) => ({
                            value: locale,
                            label: locale.toUpperCase(),
                        }))}
                        onChange={(locale) => select(selected.id, locale)}
                    />
                </div>
            </Panel>
            <div className="client-course-path-grid">
                <CourseOutline course={course} select={select} />
                <aside className="client-course-path-rail">
                    {selected.outcomes.length > 0 && (
                        <Panel
                            title={
                                <span className="learning-review-title">
                                    <span data-tone="green">
                                        <Target size={19} />
                                    </span>
                                    {t('Learning outcomes')}
                                </span>
                            }
                        >
                            <ul className="client-course-path-outcomes">
                                {selected.outcomes.map((outcome, index) => (
                                    <li key={index}>
                                        <CheckCircle2 size={15} />
                                        {outcome.text}
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}
                    {next && (
                        <Panel title={t('Next lesson')}>
                            <Link
                                className="client-learning-link"
                                href={
                                    '/portal/learning/' +
                                    course.id +
                                    '?node=' +
                                    next.id +
                                    '&locale=' +
                                    encodeURIComponent(course.locale)
                                }
                            >
                                {next.title}
                                <ArrowRight size={15} />
                            </Link>
                        </Panel>
                    )}
                    <Panel
                        title={
                            <span className="learning-review-title">
                                <span data-tone="purple">
                                    <CalendarDays size={19} />
                                </span>
                                {t('Upcoming sessions')}
                            </span>
                        }
                    >
                        {path.nextSession ? (
                            <>
                                <strong>{path.nextSession.title}</strong>
                                <p>
                                    {f.dateTime(path.nextSession.startsAt)} –{' '}
                                    {f.dateTime(path.nextSession.endsAt)}
                                </p>
                                <Link
                                    className="client-learning-link"
                                    href={path.nextSession.href}
                                >
                                    {t('View details')}
                                </Link>
                            </>
                        ) : (
                            <p>{t('No upcoming learning sessions')}</p>
                        )}
                        <Link
                            className="client-learning-link"
                            href="/portal/learning/calendar"
                        >
                            {t('Calendar')}
                        </Link>
                    </Panel>
                    <LearningCompletionEvidence evidence={course.completion} />
                </aside>
            </div>
        </div>
    );
}
export default function LearningCourse({
    course,
    projects,
    commerceOrdersUrl,
}: Props) {
    const { t } = useT(),
        base = '/portal/learning/' + course.id;
    const lessons = course.tree.filter((node) => node.kind === 'lesson');
    const idx = lessons.findIndex((node) => node.id === course.selected.id);
    const select = (id: number, locale = course.locale) =>
        router.get(base, { node: id, locale }, { preserveScroll: true });
    return (
        <ClientShell
            title={course.title}
            projects={projects}
            commerceOrdersUrl={commerceOrdersUrl}
            learningUrl="/portal/learning"
        >
            <div className="client-learning-workspace client-course-workspace">
                {course.path ? (
                    <>
                        <Link
                            href="/portal/learning"
                            className="client-learning-link"
                        >
                            <ArrowLeft size={16} />
                            {t('My learning')}
                        </Link>
                        <CoursePath course={course} select={select} />
                    </>
                ) : (
                    <>
                        <div className="client-learning-title">
                            <Link
                                href="/portal/learning"
                                className="client-learning-link"
                            >
                                <ArrowLeft size={16} />
                                {t('My learning')}
                            </Link>
                            {course.coverUrl && (
                                <LearningArtwork
                                    className="client-learning-course-cover"
                                    url={course.coverUrl}
                                />
                            )}
                            <h1>
                                <Link
                                    href={
                                        base +
                                        '?node=' +
                                        course.tree[0].id +
                                        '&locale=' +
                                        encodeURIComponent(course.locale)
                                    }
                                >
                                    {course.title}
                                </Link>
                            </h1>
                            <span className="client-learning-spacer" />
                            <div className="client-learning-facts client-lesson-top-progress">
                                <strong>
                                    {course.completed} / {course.total}{' '}
                                    {t('Lessons completed')}
                                </strong>
                                <progress
                                    aria-label={t('Lessons completed')}
                                    max={Math.max(1, course.total)}
                                    value={course.completed}
                                />
                            </div>
                            <Combobox
                                label={t('Content language')}
                                value={course.locale}
                                options={course.locales.map((locale) => ({
                                    value: locale,
                                    label: locale.toUpperCase(),
                                }))}
                                onChange={(locale) =>
                                    select(course.selected.id, locale)
                                }
                            />
                            <Button
                                size="sm"
                                disabled={
                                    idx <= 0 || !!lessons[idx - 1]?.locked
                                }
                                onClick={() =>
                                    idx > 0 && select(lessons[idx - 1].id)
                                }
                            >
                                <ArrowLeft size={15} />
                                {t('Previous lesson')}
                            </Button>
                            <Button
                                size="sm"
                                variant="primary"
                                disabled={
                                    idx < 0 ||
                                    idx >= lessons.length - 1 ||
                                    !!lessons[idx + 1]?.locked
                                }
                                title={
                                    lessons[idx + 1]?.locked
                                        ? t(
                                              'Complete earlier required lessons before this lesson unlocks.',
                                          )
                                        : undefined
                                }
                                onClick={() =>
                                    idx >= 0 &&
                                    idx < lessons.length - 1 &&
                                    select(lessons[idx + 1].id)
                                }
                            >
                                {t('Next lesson')}
                                <ArrowRight size={15} />
                            </Button>
                        </div>
                        {course.completion?.rule !== 'none' &&
                            course.completion && (
                                <details className="learning-evidence-summary">
                                    <summary>
                                        <strong>
                                            {t('Completion evidence')}
                                        </strong>{' '}
                                        ·{' '}
                                        {t(
                                            course.completion.eligible
                                                ? 'Requirements met'
                                                : 'Requirements outstanding',
                                        )}{' '}
                                        · {course.completion.lessons.completed}/
                                        {course.completion.lessons.required}{' '}
                                        {t('Lessons completed')}
                                    </summary>
                                    <LearningCompletionEvidence
                                        evidence={course.completion}
                                    />
                                </details>
                            )}
                        <SplitPane
                            id={'client-learning-' + course.id}
                            defaultSize={25}
                            collapsibleStart
                            startLabel={t('Learning path')}
                            endLabel={t('Lesson')}
                            start={
                                <CourseOutline
                                    course={course}
                                    select={select}
                                />
                            }
                            end={
                                <Lesson
                                    key={
                                        course.selected.id + ':' + course.locale
                                    }
                                    course={course}
                                />
                            }
                        />
                    </>
                )}
            </div>
        </ClientShell>
    );
}
