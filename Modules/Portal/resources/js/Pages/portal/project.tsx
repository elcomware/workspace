import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    ClientShell,
    projectView,
    date,
    type StaffPreview,
} from '../../Components/ClientShell';
import { ConversationPoll } from '@/components/design-system/SupportThread';
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { MessageSquare, Plus, ShieldCheck, CalendarDays } from 'lucide-react';
import { FilesView } from '../../Components/project/FilesView';
import { MessagesView } from '../../Components/project/MessagesView';
import { SupportView } from '../../Components/project/SupportView';
import { InvoicesView } from '../../Components/project/InvoicesView';
import { hasAvailableAmounts } from '../../Components/billingDocument';
import { ProjectOverview } from '../../Components/overview/ProjectOverview';
import type { Props } from '../../Components/project/types';
function BrandImage({ src, slot }: { src: string; slot: 'logo' | 'cover' }) {
    const [missing, setMissing] = useState(false);
    if (missing) return null;
    return (
        <img
            alt=""
            className={'client-brand-' + slot}
            src={src}
            onError={() => setMissing(true)}
        />
    );
}

export default function ClientProject(props: Props) {
    const {
        organization,
        project: p,
        projects,
        access,
        branding,
        files,
        tickets,
    } = props;
    const formatter = useFormat();
    const { t } = useT();
    const page = usePage();
    const params = new URL(page.url, 'http://localhost').searchParams;
    const base = '/portal/' + organization.slug + '/projects/';
    const url = base + p.id;
    const view = projectView(page.url);
    const current = params.get('open');
    const filter = params.get('filter');
    const readOnly = !!page.props.readOnly;
    const staffPreview = readOnly
        ? (page.props.staffPreview as StaffPreview | undefined)
        : undefined;
    return (
        <ClientShell
            title={p.name}
            preview={staffPreview}
            project={url}
            projects={projects.map((other) => ({
                name: other.name,
                url: base + other.id,
            }))}
            counts={{
                files: files.filter((f) => f.status === 'Pending').length,
                support: tickets.filter((t) => t.status !== 'Resolved').length,
                ...(props.invoices.every(hasAvailableAmounts)
                    ? {
                          invoices: props.invoices.filter((i) => i.balance > 0)
                              .length,
                      }
                    : {}),
            }}
        >
            {readOnly && (
                <p role="status" className="v-panel">
                    {t('Staff preview. Client actions are disabled.')}
                </p>
            )}
            <div
                inert={readOnly}
                className="db-root client-dashboard"
                data-workspace="clients"
            >
                {view === 'support' && !readOnly && <ConversationPoll />}
                <div className="db-row db-title">
                    <div className="client-brand-title">
                        {branding?.logo && (
                            <BrandImage
                                key={branding.logo}
                                slot="logo"
                                src={branding.logo}
                            />
                        )}
                        <h1>{p.name}</h1>
                    </div>
                    {!readOnly && (
                        <div className="db-actions">
                            <Link href={url + '?view=messages'}>
                                <MessageSquare size={16} />
                                {t('Message team')}
                            </Link>
                            {view !== 'support' && (
                                <button
                                    onClick={() =>
                                        router.get(
                                            url + '?view=support&open=new',
                                        )
                                    }
                                >
                                    <Plus size={17} />
                                    {t('New request')}
                                </button>
                            )}
                        </div>
                    )}
                </div>
                <div className="client-meta">
                    <span>
                        {p.client} · {p.code}
                    </span>
                    <span>
                        <ShieldCheck size={15} />
                        {access.expires
                            ? t(':role until :date', {
                                  role: t(
                                      access.canApprove
                                          ? 'Approver'
                                          : 'Reviewer',
                                  ),
                                  date: date(formatter, access.expires),
                              })
                            : t(access.canApprove ? 'Approver' : 'Reviewer')}
                    </span>
                    <span>
                        <CalendarDays size={15} />
                        {t('Target delivery')} ·{' '}
                        {p.due ? date(formatter, p.due) : t('To be agreed')}
                    </span>
                </div>
                {view === 'summary' && branding?.cover && (
                    <BrandImage
                        key={branding.cover}
                        slot="cover"
                        src={branding.cover}
                    />
                )}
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
                            readOnly={readOnly}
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
