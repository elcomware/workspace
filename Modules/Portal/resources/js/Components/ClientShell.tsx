import { useT, msg } from '@/lib/i18n';
import { type Formatter } from '@/lib/format';
import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    FolderKanban,
    LayoutDashboard,
    House,
    FolderOpen,
    MessageSquare,
    LifeBuoy,
    ReceiptText,
    Check,
} from 'lucide-react';
import { WorkspaceShell } from '@/components/workspace/workspace-shell';
import type { WorkspaceNavigation } from '@/components/workspace/navigation';

export type Summary = {
    id: string;
    code: string;
    name: string;
    client: string;
    owner: string;
    stage: string;
    due: string | null;
    tasksDone: number;
    tasksTotal: number;
};

export function date(formatter: Formatter, iso: string | null, time = false) {
    return !iso
        ? 'To be agreed'
        : time
          ? formatter.dateTime(iso)
          : formatter.date(iso.slice(0, 10));
}

export const initials = (name: string) =>
    name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0])
        .join('')
        .toUpperCase();

type ProjectLink = { url: string; name: string };
const sections = [
    ['summary', msg('Overview'), House],
    ['files', msg('Files'), FolderOpen],
    ['messages', msg('Messages'), MessageSquare],
    ['support', msg('Support'), LifeBuoy],
    ['invoices', msg('Invoices'), ReceiptText],
] as const;
const accountViews: readonly string[] = ['support', 'invoices'];

export function projectView(url: string) {
    const value = new URL(url, 'http://localhost').searchParams.get('view');
    return sections.find(([key]) => key === value)?.[0] ?? 'summary';
}

export function ClientShell({
    title,
    children,
    projects,
    project,
    counts = {},
}: {
    title: string;
    children: ReactNode;
    projects: ProjectLink[];
    project?: string;
    counts?: Record<string, number>;
}) {
    const { t } = useT();
    const current = projects.find((p) => p.url === project) ?? projects[0];
    const navigation: WorkspaceNavigation = {
        home: '/portal',
        label: t('Client portal'),
        brand: t('Client portal'),
        role: t('Client'),
        search: t('Search portal'),
        preferenceKey: 'ew-client-sidebar',
        expanded: current?.name ?? t('Project'),
        sections: [
            {
                name: '',
                links: [
                    {
                        key: 'home',
                        exactOnly: true,
                        href: '/portal',
                        label: t('Dashboard'),
                        icon: LayoutDashboard,
                        ownHeading: true,
                    },
                ],
            },
        ],
        searchItems: projects.map((p) => ({
            key: p.url,
            label: p.name,
            group: t('Projects'),
            href: p.url,
        })),
    };
    if (current) {
        const link = ([key, label, icon]: (typeof sections)[number]) => ({
            key,
            label: t(label),
            icon,
            href:
                key === 'summary' ? current.url : current.url + '?view=' + key,
            badge: counts[key],
            ownHeading: true,
        });
        navigation.sections.push(
            {
                name: current.name,
                links: sections
                    .filter(([key]) => !accountViews.includes(key))
                    .map(link),
            },
            {
                name: t('Help & billing'),
                links: sections
                    .filter(([key]) => accountViews.includes(key))
                    .map(link),
            },
        );
        if (projects.length > 1)
            navigation.sections.push({
                name: t('Your projects'),
                links: projects.map((p) => ({
                    key: 'project-' + p.url,
                    label: p.name,
                    href: p.url,
                    icon: FolderKanban,
                    exactOnly: true,
                })),
            });
        navigation.alert = {
            href: current.url + '?view=files&filter=pending',
            label: t('Pending reviews'),
            title: t('Pending reviews'),
            active: counts.files > 0,
        };
        if (projects.length > 1)
            navigation.switcher = {
                label: t('Project'),
                value: current.url,
                options: projects.map((p) => ({
                    value: p.url,
                    label: p.name,
                    href: p.url,
                })),
            };
    }
    return (
        <WorkspaceShell navigation={navigation}>
            <Head title={title} />
            {children}
        </WorkspaceShell>
    );
}

export function Progress({
    project: p,
    compact = false,
}: {
    project: Summary;
    compact?: boolean;
}) {
    const progress = p.tasksTotal
        ? Math.round((100 * p.tasksDone) / p.tasksTotal)
        : 0;
    const stages = ['Discover', 'Develop', 'Deploy', 'Complete'];
    return (
        <div className="cp-journey client-progress">
            {!compact && (
                <ol aria-label="Delivery stages">
                    {stages.map((stage, index) => {
                        const current = p.stage === stage;
                        const past = stages.indexOf(p.stage) > index;
                        return (
                            <li
                                key={stage}
                                data-reached={past || current}
                                aria-current={current ? 'step' : undefined}
                            >
                                <span>
                                    {past ||
                                    (current && stage === 'Complete') ? (
                                        <Check />
                                    ) : (
                                        index + 1
                                    )}
                                </span>
                                {stage}
                            </li>
                        );
                    })}
                </ol>
            )}
            {p.tasksTotal > 0 ? (
                <>
                    <div className="cp-split">
                        <small>
                            {p.tasksDone} of {p.tasksTotal} tasks complete
                        </small>
                        <strong>{progress}%</strong>
                    </div>
                    <progress
                        value={progress}
                        max={100}
                        aria-label={p.name + ' tasks complete'}
                    />
                </>
            ) : (
                <small>
                    {p.stage === 'Complete'
                        ? 'Handover complete'
                        : 'Your team is planning the work.'}
                </small>
            )}
        </div>
    );
}
