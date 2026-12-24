import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { RecordFinder } from '../../Components/home/RecordFinder';
import {
    LayoutDashboard,
    ListChecks,
    Milestone,
    BookOpen,
    Grid3X3,
    ChartNoAxesCombined,
    Folder,
    Users,
    Settings2,
    Globe,
    Lock,
} from 'lucide-react';
import { WorkspaceNav } from '@/components/design-system/WorkspaceNav';
import { Head, Link, usePage } from '@inertiajs/react';
import { Tag } from '@/components/design-system/OperationsKit';
import { makeSend, isLate } from '../../Components/delivery/desk-model';
import type { Workspace } from '../../Components/home/model';
import { Health } from '../../Components/home/Health';
import Work from '../../Components/work/Work';
import Gates from '../../Components/gates/Gates';
import Matrix from '../../Components/registers/Matrix';
import Registers from '../../Components/registers/Registers';
import Overview from '../../Components/home/Overview';
import Budget from '../../Components/home/Budget';
import Client from '../../Components/home/Client';
import Files from '../../Components/home/Files';
import Settings from '../../Components/home/Settings';
import '@Modules/Delivery/resources/css/home.css';
const tabs = {
    overview: ['Overview', Overview],
    work: ['Work', Work],
    gates: ['Phases & gates', Gates],
    registers: ['Registers', Registers],
    matrix: ['Control matrix', Matrix],
    budget: ['Budget', Budget],
    files: ['Files', Files],
    client: ['Client', Client],
    settings: ['Settings', Settings],
} as const;
export default function DeliveryProject(
    props: Omit<Workspace, 'id' | 'send' | 'base'> & {
        projectId: string;
    },
) {
    const formatter = useFormat();
    const { t } = useT();
    const { url } = usePage();
    const query = new URLSearchParams(url.split('?')[1]);
    const base = '/work/' + props.organization.slug + '/delivery';
    const desk = {
        ...props,
        base,
        id: props.projectId,
        send: makeSend(base),
    };
    const project = props.projects.find((p) => p.id === desk.id);
    const tab =
        query.get('tab') ||
        (
            { board: 'work', client: 'client', control: 'matrix' } as Record<
                string,
                string
            >
        )[props.view] ||
        'overview';
    const [title, View] = Object.hasOwn(tabs, tab)
        ? tabs[tab as keyof typeof tabs]
        : tabs.overview;
    if (!project)
        return (
            <div className="op dx">
                <Head title="Portfolio" />
                <Link href={base}>{t('All projects')}</Link>
            </div>
        );
    const metrics = props.performance[project.id];
    const href = base + '?project=' + project.id + '&tab=';
    const tasks = props.tasks.filter(
        (t) => t.projectId === project.id && t.status !== 'Done',
    );
    const gates = props.gates.phases.map((p) => p.history[0]).filter(Boolean);
    const counts: Record<string, number> = {
        work: tasks.length,
        registers: props.gates.checks.filter(
            (r) =>
                ['Risk', 'Issue'].includes(r.kind) &&
                !['Done', 'Closed', 'Resolved', 'Verified'].includes(r.status),
        ).length,
        gates: gates.filter((g) => !g.decision).length,
        client:
            project.versions.filter((v) => v.shared && v.status === 'Pending')
                .length +
            gates.filter((g) => g.shared && g.approval && !g.response).length +
            props.registers.awaiting,
    };
    const icons = {
        overview: LayoutDashboard,
        work: ListChecks,
        gates: Milestone,
        registers: BookOpen,
        matrix: Grid3X3,
        budget: ChartNoAxesCombined,
        files: Folder,
        client: Users,
        settings: Settings2,
    };
    const items = (Object.keys(tabs) as (keyof typeof tabs)[]).map((key) => ({
        icon: icons[key],
        label: tabs[key][0],
        href: href + key,
        count: counts[key],
        active: key === tab,
    }));
    const lead =
        props.members.find((m) => m.id === project.owner)?.name ?? 'Unassigned';
    const dates =
        formatter.date(project.start) + ' – ' + formatter.date(project.due);
    return (
        <WorkspaceNav
            label="Project"
            storageKey={
                'delivery.rail.' + props.organization.id + '.' + props.me
            }
            switcher={{
                label: 'Switch project',
                choices: props.projects.map((p) => ({
                    ...p,
                    href: base + '?project=' + p.id + '&tab=' + tab,
                })),
                current: project.id,
                all: { label: 'All projects', href: base },
            }}
            tools={<RecordFinder {...desk} />}
            items={items.slice(0, -1)}
            footer={[
                {
                    label: project.clientAccess
                        ? 'Client access on'
                        : 'Internal only',
                    icon: project.clientAccess ? Globe : Lock,
                    href: href + 'client',
                },
                items[items.length - 1],
            ]}
        >
            <div className="op dx">
                <Head title={project.name + ' · ' + title} />
                <header className="dx-head">
                    <h1 title={project.name}>{project.name}</h1>
                    <span className="dx-code">{project.code}</span>
                    <Tag>{project.stage}</Tag>
                    <span
                        className="dx-meta"
                        title={[project.client, 'Lead · ' + lead, dates].join(
                            '  /  ',
                        )}
                    >
                        {project.client} · {lead} · {dates}
                    </span>
                    <Health
                        metrics={metrics}
                        late={tasks.some((t) => isLate(t, props.today))}
                    />
                    <div id="workspace-section-action" />
                </header>
                <div className="dx-body">
                    <View
                        key={project.id + tab}
                        {...desk}
                        project={project}
                        metrics={metrics}
                    />
                </div>
            </div>
        </WorkspaceNav>
    );
}
