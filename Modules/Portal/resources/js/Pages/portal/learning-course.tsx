import { Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    BookOpen,
    BookOpenCheck,
    CheckCircle2,
    ClipboardCheck,
    Download,
    ExternalLink,
    Layers3,
    LibraryBig,
} from 'lucide-react';
import { useState } from 'react';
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
import { RichText } from '@/components/design-system/RichEditor';
import { validLink } from '@/components/design-system/documentMarkup';
import { TabList } from '@/components/design-system/TabList';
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
    nativeResources: {
        title: string;
        caption: string | null;
        transcript: string | null;
        index: number;
        downloadUrl: string;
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
                        (node.completed ? ' · ' + t('Lesson complete') : '')
                    }
                    label={<span title={node.title}>{node.title}</span>}
                    icon={
                        <span className="v-icon-tile is-sm">
                            <Icon size={15} />
                        </span>
                    }
                    selected={node.id === course.selected.id}
                    open={expandable ? tree.isOpen(String(node.id)) : undefined}
                    onToggle={(open) => tree.setOpen(String(node.id), open)}
                    onSelect={() => select(node.id)}
                    trailing={
                        node.completed ? (
                            <CheckCircle2 size={15} aria-hidden="true" />
                        ) : null
                    }
                />,
                ...(expandable && tree.isOpen(String(node.id))
                    ? rows(node.id, depth + 1)
                    : []),
            ];
        });
    return (
        <Panel
            title={t('Learning path')}
            actions={<TreeToolbar state={tree} />}
        >
            <div className="client-learning-facts">
                <strong>
                    {course.completed} / {course.total} {t('Lessons completed')}
                </strong>
                <progress
                    aria-label={t('Lessons completed')}
                    max={Math.max(1, course.total)}
                    value={course.completed}
                />
            </div>
            <Tree label={t('Learning path')}>{rows(null, 0)}</Tree>
        </Panel>
    );
}
function Lesson({
    course,
    select,
}: {
    course: Course;
    select: (id: number) => void;
}) {
    const { t } = useT(),
        [tab, setTab] = useState<'lesson' | 'resources'>('lesson'),
        p = course.selected;
    const base = '/portal/learning/' + course.id,
        lessons = course.tree.filter((node) => node.kind === 'lesson'),
        idx = lessons.findIndex((node) => node.id === p.id);
    return (
        <div className="ew-tab-frame">
            <TabList
                id="client-lesson-tabs"
                label={t('Lesson sections')}
                attached
                value={tab}
                onChange={setTab}
                items={[
                    {
                        id: 'lesson',
                        label: t('Lesson'),
                        panelId: 'client-lesson-panel',
                    },
                    {
                        id: 'resources',
                        label: t('Resources'),
                        panelId: 'client-resources-panel',
                    },
                ]}
            />
            <div
                className="ew-tab-panel"
                role="tabpanel"
                id="client-lesson-panel"
                aria-labelledby="client-lesson-tabs-tab-lesson"
                hidden={tab !== 'lesson'}
            >
                <Panel
                    title={p.title}
                    description={
                        p.kind === 'lesson'
                            ? p.completed
                                ? t('Lesson complete')
                                : t('Lesson')
                            : undefined
                    }
                >
                    {p.outcomes.length > 0 && (
                        <section className="client-learning-outcomes">
                            <h3>{t('Learning outcomes')}</h3>
                            <ul>
                                {p.outcomes.map((row, i) => (
                                    <li key={i}>{row.text}</li>
                                ))}
                            </ul>
                        </section>
                    )}
                    <article className="client-learning-note">
                        {p.format === 'rich' ? (
                            <RichText value={p.notes} />
                        ) : (
                            <p>{p.notes}</p>
                        )}
                    </article>
                    {!!p.assessments?.length && (
                        <section className="client-learning-outcomes">
                            <h3>{t('Assessments')}</h3>
                            {p.assessments.map((assessment) => (
                                <Link
                                    key={assessment.id}
                                    className="client-learning-link"
                                    href={
                                        base +
                                        '/assessments/' +
                                        assessment.id +
                                        '?locale=' +
                                        encodeURIComponent(course.locale)
                                    }
                                >
                                    <ClipboardCheck
                                        size={16}
                                        aria-hidden="true"
                                    />
                                    {assessment.title}
                                </Link>
                            ))}
                        </section>
                    )}
                    <div className="client-learning-actions">
                        {idx > 0 && (
                            <Button
                                size="sm"
                                onClick={() => select(lessons[idx - 1].id)}
                            >
                                <ArrowLeft size={15} />
                                {t('Previous lesson')}
                            </Button>
                        )}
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
                        {idx >= 0 && idx < lessons.length - 1 && (
                            <Button
                                size="sm"
                                onClick={() => select(lessons[idx + 1].id)}
                            >
                                {t('Next lesson')}
                                <ArrowRight size={15} />
                            </Button>
                        )}
                    </div>
                </Panel>
            </div>
            <div
                className="ew-tab-panel"
                role="tabpanel"
                id="client-resources-panel"
                aria-labelledby="client-lesson-tabs-tab-resources"
                hidden={tab !== 'resources'}
            >
                <Panel title={t('Resources')}>
                    {p.resources.length === 0 &&
                        p.nativeResources.length === 0 && (
                            <p>{t('No resources attached.')}</p>
                        )}
                    {p.nativeResources.map((row) => (
                        <section
                            className="client-learning-resource"
                            key={row.index}
                        >
                            <strong>{row.title}</strong>
                            {row.caption && <p>{row.caption}</p>}
                            {row.transcript && (
                                <details>
                                    <summary>{t('Transcript')}</summary>
                                    <p>{row.transcript}</p>
                                </details>
                            )}
                            <a
                                className="client-learning-link"
                                href={row.downloadUrl}
                            >
                                <Download size={15} />
                                {t('Download')}
                            </a>
                        </section>
                    ))}
                    {p.resources.map(
                        (row, index) =>
                            validLink(row.url) && (
                                <section
                                    className="client-learning-resource"
                                    key={index}
                                >
                                    <strong>{row.title}</strong>
                                    <a
                                        className="client-learning-link"
                                        href={validLink(row.url)}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        <ExternalLink size={15} />
                                        {t('Open resource')}
                                    </a>
                                </section>
                            ),
                    )}
                </Panel>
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
    const select = (id: number, locale = course.locale) =>
        router.get(base, { node: id, locale }, { preserveScroll: true });
    return (
        <ClientShell
            title={course.title}
            projects={projects}
            commerceOrdersUrl={commerceOrdersUrl}
            learningUrl="/portal/learning"
        >
            <div className="client-learning-workspace">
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
                    <h1>{course.title}</h1>
                    <span className="client-learning-spacer" />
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
                </div>
                {course.completion?.rule !== 'none' && course.completion && (
                    <details className="learning-evidence-summary">
                        <summary>
                            <strong>{t('Completion evidence')}</strong> ·{' '}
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
                    defaultSize={29}
                    collapsibleStart
                    startLabel={t('Learning path')}
                    endLabel={t('Lesson')}
                    start={<CourseOutline course={course} select={select} />}
                    end={
                        <Lesson
                            key={course.selected.id + ':' + course.locale}
                            course={course}
                            select={select}
                        />
                    }
                />
            </div>
        </ClientShell>
    );
}
