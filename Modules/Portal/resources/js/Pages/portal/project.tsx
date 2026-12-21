import { useFormat } from '@/lib/format';
import { ClientShell, projectView, date } from '../../Components/ClientShell';
import { ConversationPoll } from '@/components/v11/SupportThread';
import { Link, router, usePage } from '@inertiajs/react';
import { MessageSquare, Plus, ShieldCheck, CalendarDays } from 'lucide-react';
import { FilesView } from '../../Components/project/FilesView';
import { MessagesView } from '../../Components/project/MessagesView';
import { SupportView } from '../../Components/project/SupportView';
import { InvoicesView } from '../../Components/project/InvoicesView';
import { ProjectOverview } from '../../Components/overview/ProjectOverview';
import type { Props } from '../../Components/project/types';
export default function ClientProject(props: Props) {
    const {
        organization,
        project: p,
        projects,
        access,
        files,
        tickets,
    } = props;
    const formatter = useFormat();
    const page = usePage();
    const params = new URL(page.url, 'http://localhost').searchParams;
    const base = '/portal/' + organization.slug + '/projects/';
    const url = base + p.id;
    const view = projectView(page.url);
    const current = params.get('open');
    const filter = params.get('filter');
    const readOnly = !!page.props.readOnly;
    return (
        <ClientShell
            title={p.name}
            project={url}
            projects={projects.map((other) => ({
                name: other.name,
                url: base + other.id,
            }))}
            counts={{
                files: files.filter((f) => f.status === 'Pending').length,
                support: tickets.filter((t) => t.status !== 'Resolved').length,
                invoices: props.invoices.filter((i) => i.balance > 0).length,
            }}
        >
            <div
                inert={readOnly}
                className="db-root client-dashboard"
                data-workspace="clients"
            >
                {view === 'support' && !readOnly && <ConversationPoll />}
                <div className="db-row db-title">
                    <h1>{p.name}</h1>
                    <div className="db-actions">
                        <Link href={url + '?view=messages'}>
                            <MessageSquare size={16} />
                            Message team
                        </Link>
                        <button
                            onClick={() =>
                                router.get(url + '?view=support&open=new')
                            }
                        >
                            <Plus size={17} />
                            New request
                        </button>
                    </div>
                </div>
                <div className="client-meta">
                    <span>
                        {p.client} · {p.code}
                    </span>
                    <span>
                        <ShieldCheck size={15} />
                        {access.canApprove ? 'Approver' : 'Reviewer'}
                        {access.expires
                            ? ' until ' + date(formatter, access.expires)
                            : ''}
                    </span>
                    <span>
                        <CalendarDays size={15} />
                        Target delivery · {date(formatter, p.due)}
                    </span>
                </div>
                <div className="ewcp client-space">
                    {view === 'summary' && (
                        <ProjectOverview {...props} url={url} />
                    )}{' '}
                    {view === 'files' && (
                        <FilesView
                            {...props}
                            url={url}
                            current={current}
                            filter={filter}
                        />
                    )}{' '}
                    {view === 'messages' && (
                        <MessagesView {...props} url={url} />
                    )}{' '}
                    {view === 'support' && (
                        <SupportView
                            {...props}
                            url={url}
                            current={current}
                            filter={filter}
                        />
                    )}{' '}
                    {view === 'invoices' && (
                        <InvoicesView {...props} url={url} current={current} />
                    )}
                </div>
            </div>
        </ClientShell>
    );
}
