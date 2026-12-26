import { useT, msg } from '@/lib/i18n';
import '../../css/portal.css';
import { type Formatter } from '@/lib/format';
import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    FolderKanban,
    LayoutDashboard,
    House,
    FolderOpen,
    MessageSquare,
    LifeBuoy,
    ReceiptText,
    ShoppingBag,
    Download,
    FilePenLine,
    Check,
    GraduationCap,
    CalendarDays,
    ClipboardCheck,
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

export type StaffPreview = {
    url: string;
    back: string;
    grant: string;
    backToDelivery?: boolean;
};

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
    preview,
    commerceOrdersUrl,
    learningUrl,
}: {
    title: string;
    children: ReactNode;
    projects: ProjectLink[];
    project?: string;
    counts?: Record<string, number>;
    preview?: StaffPreview;
    commerceOrdersUrl?: string | null;
    learningUrl?: string | null;
}) {
    const { t } = useT();
    const { props: portalProps, url: portalUrl } = usePage<{
        portalLearningUrl?: string | null;
        portalProjectLinks?: ProjectLink[];
        portalCommerceOrdersUrl?: string | null;
    }>();
    const sharedLearning = portalProps.portalLearningUrl;
    const projectLinks =
        !preview &&
        projects.length === 0 &&
        portalProps.portalProjectLinks?.length
            ? portalProps.portalProjectLinks
            : projects;
    const ordersUrl = commerceOrdersUrl ?? portalProps.portalCommerceOrdersUrl;
    const current =
        projectLinks.find((p) => p.url === project) ?? projectLinks[0];
    const myLearning = learningUrl ?? sharedLearning;
    const navigation: WorkspaceNavigation = {
        home: preview?.back ?? '/portal',
        label: t(preview ? 'Staff preview' : 'Client portal'),
        brand: t('Client portal'),
        role: t('Client'),
        search: t('Search portal'),
        preferenceKey: 'ew-client-sidebar',
        expanded:
            !preview && portalUrl.split('?')[0] === '/portal/documents'
                ? t('Documents')
                : preview
                  ? current?.name
                  : myLearning && portalUrl.split('?')[0] === '/portal'
                    ? t('Learning')
                    : current
                      ? t('Projects')
                      : ordersUrl
                        ? t('Purchases')
                        : t('Learning'),
        sections: [
            {
                name: '',
                links: [
                    {
                        key: 'home',
                        exactOnly: true,
                        href: preview?.back ?? '/portal',
                        label: t(
                            preview
                                ? preview.backToDelivery
                                    ? 'Back to Delivery'
                                    : 'Back to client spaces'
                                : 'Dashboard',
                        ),
                        icon: LayoutDashboard,
                        ownHeading: true,
                    },
                ],
            },
        ],
        searchItems: preview
            ? []
            : projectLinks.map((p) => ({
                  key: p.url,
                  label: p.name,
                  group: t('Projects'),
                  href: p.url,
              })),
    };
    if (!preview && myLearning)
        navigation.sections.push({
            name: t('Learning'),
            icon: GraduationCap,
            links: [
                {
                    key: 'client-learning',
                    label: t('My learning'),
                    icon: GraduationCap,
                    href: myLearning,
                    exactOnly: [
                        '/portal/learning/calendar',
                        '/portal/learning/results',
                    ].includes(portalUrl.split('?')[0]),
                    ownHeading: true,
                },
                {
                    key: 'client-learning-calendar',
                    label: t('Calendar'),
                    icon: CalendarDays,
                    href: '/portal/learning/calendar',
                    ownHeading: true,
                },
                {
                    key: 'client-learning-results',
                    label: t('Results'),
                    icon: ClipboardCheck,
                    href: '/portal/learning/results',
                    ownHeading: true,
                },
            ],
        });
    if (!preview && ordersUrl)
        navigation.sections.splice(1, 0, {
            name: t('Purchases'),
            icon: ShoppingBag,
            links: [
                {
                    key: 'commerce-orders',
                    label: t('Orders'),
                    icon: ShoppingBag,
                    href: ordersUrl,
                    ownHeading: true,
                },
                {
                    key: 'commerce-downloads',
                    label: t('Downloads'),
                    icon: Download,
                    href: '/portal/commerce/downloads',
                    ownHeading: true,
                },
            ],
        });
    if (current) {
        function destination(view: string, filter?: string) {
            const target = new URLSearchParams();
            if (preview) target.set('grant', preview.grant);
            if (view !== 'summary') target.set('view', view);
            if (filter) target.set('filter', filter);
            return (
                (preview?.url ?? current!.url) +
                (target.size ? '?' + target.toString() : '')
            );
        }
        const link = ([key, label, icon]: (typeof sections)[number]) => ({
            key,
            label: t(label),
            icon,
            href: destination(key),
            badge: counts[key],
            ownHeading: true,
        });
        navigation.sections.splice(1, 0, {
            name: preview ? current.name : t('Projects'),
            icon: FolderKanban,
            links: sections
                .filter(([key]) => !accountViews.includes(key))
                .map(link),
        });
        if (preview)
            navigation.sections.push({
                name: t('Help & billing'),
                links: sections
                    .filter(([key]) => accountViews.includes(key))
                    .map(link),
            });
        else
            navigation.sections.push(
                {
                    name: t('Documents'),
                    icon: FilePenLine,
                    links: sections
                        .filter(([key]) => key === 'invoices')
                        .map(link),
                },
                {
                    name: t('Support'),
                    icon: LifeBuoy,
                    links: sections
                        .filter(([key]) => key === 'support')
                        .map(link),
                },
            );
        navigation.alert = {
            href: destination('files', 'pending'),
            label: t('Pending reviews'),
            title: t('Pending reviews'),
            active: counts.files > 0,
        };
        if (!preview && projectLinks.length > 1)
            navigation.switcher = {
                label: t('Project'),
                value: current.url,
                options: projectLinks.map((p) => ({
                    value: p.url,
                    label: p.name,
                    href: p.url,
                })),
            };
    }
    if (!preview && ordersUrl) {
        const generated = {
            key: 'commerce-generations',
            label: t('Generated documents'),
            icon: FilePenLine,
            href: '/portal/commerce/generations',
            ownHeading: true,
        };
        const documents = navigation.sections.find(
            (section) => section.name === t('Documents'),
        );
        if (documents) documents.links.push(generated);
        else
            navigation.sections.push({
                name: t('Documents'),
                icon: FilePenLine,
                links: [generated],
            });
    }
    if (!preview && (myLearning || current || ordersUrl)) {
        const register = {
            key: 'document-register',
            label: t('Document register'),
            icon: FilePenLine,
            href: '/portal/documents',
            ownHeading: true,
        };
        const section = navigation.sections.find(
            (item) => item.name === t('Documents'),
        );
        if (section) section.links.unshift(register);
        else
            navigation.sections.push({
                name: t('Documents'),
                icon: FilePenLine,
                links: [register],
            });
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
