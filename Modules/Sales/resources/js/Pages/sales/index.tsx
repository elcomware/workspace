import '@Modules/Sales/resources/css/sales.css';

import { Head, router, usePage } from '@inertiajs/react';
import { useView } from '@/hooks/use-view';
import { ContactWorkbench } from '../../Components/contact-workbench';
import { Directory } from '../../Components/directory';
import { LeadDetail } from '../../Components/lead-detail';
import { Proposal, Proposals } from '../../Components/proposals';
import {
    firstError,
    visit,
    type Ctx,
    type SalesProps,
} from '../../Components/sales-model';

const titles = {
    crm: 'Sales pipeline',
    contacts: 'Contacts',
    proposals: 'Proposals',
};

export default function SalesIndex(props: SalesProps) {
    const [view] = useView(['crm', 'contacts', 'proposals'] as const, 'crm');
    const { url } = usePage();
    const query = new URLSearchParams(
        url.includes('?') ? url.slice(url.indexOf('?') + 1) : '',
    );
    const id = query.get('open') ?? '';
    const org = '/work/' + props.organization.slug;
    const base = org + '/sales';

    const c: Ctx = {
        ...props,
        base,
        view,
        go: (target, open) => {
            const outside: Record<string, string> = {
                inbox: org + '/communications',
                projects: org + '/delivery' + (open ? '?project=' + open : ''),
                finance: org + '/finance',
            };
            if (outside[target]) return visit(outside[target]);
            const params = new URLSearchParams();
            if (target === 'contacts' || target === 'proposals')
                params.set('view', target);
            if (open) params.set('open', open);
            const search = params.toString();
            visit(base + (search ? '?' + search : ''));
        },
        post: (path, data, done) => {
            router.post(base + path, data as never, {
                preserveScroll: true,
                onSuccess: () => done?.(true, ''),
                onError: (errors) => done?.(false, firstError(errors)),
            });
        },
    };

    const quote =
        view === 'proposals'
            ? props.quotes.find((q) => q.id === id)
            : undefined;
    const lead = props.leads.find((l) => l.id === (quote?.leadId || id));
    const activeQuote =
        lead &&
        props.quotes
            .filter((q) => q.leadId === lead.id)
            .sort((a, b) => b.created.localeCompare(a.created))
            .find(
                (q) =>
                    q.status === 'Draft' ||
                    q.status === 'Shared' ||
                    q.status === 'Accepted',
            );

    return (
        <>
            <Head title={titles[view]} />
            <div className="sales-root" key={view + '-' + id}>
                {view === 'proposals' ? (
                    lead ? (
                        <Proposal c={c} l={lead} quote={quote || activeQuote} />
                    ) : (
                        <Proposals c={c} />
                    )
                ) : lead ? (
                    <LeadDetail c={c} l={lead} />
                ) : view === 'contacts' ? (
                    <ContactWorkbench c={c} />
                ) : (
                    <Directory c={c} />
                )}
            </div>
        </>
    );
}
