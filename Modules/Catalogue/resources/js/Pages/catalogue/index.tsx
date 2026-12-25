import { Head, router, usePage } from '@inertiajs/react';
import { CMS, type CmsProps } from '@/components/design-system/CMS';
import type { Entry } from '@/components/design-system/cmsModel';
import {
    OfferCatalogue,
    type OfferRecord,
    type OfferGroup,
} from '../../Components/catalogue/OfferCatalogue';
import '@Modules/Catalogue/resources/css/offers-premium.css';

type Props = {
    organization: { id: number; name: string; slug: string; currency: string };
    entries: Entry[];
    offers: OfferRecord[];
    serviceGroups: OfferGroup[];
    capabilities: { manage: boolean };
};

/** Offers & pricing (prototype office/CMS.tsx, view "offers"). */
export default function CatalogueIndex({
    organization,
    entries,
    offers,
    serviceGroups,
    capabilities,
}: Props) {
    const page = usePage<{ auth: { user: { id: number } } }>();
    const base = `/work/${organization.slug}/catalogue`;
    const query = page.url.includes('?')
        ? page.url.slice(page.url.indexOf('?') + 1)
        : '';
    const open = new URLSearchParams(query).get('open');

    const go: CmsProps['go'] = (_view, id) => {
        const params = new URLSearchParams(query);
        if (id) params.set('open', id);
        else params.delete('open');
        router.get(base + (params.size ? '?' + params.toString() : ''));
    };

    const onSave: CmsProps['onSave'] = ({ id, content, action }) =>
        new Promise((resolve) => {
            const options = {
                preserveScroll: true,
                onSuccess: () => resolve(true),
                onError: () => resolve(false),
            };
            if (id)
                router.put(
                    `${base}/entries/${id}`,
                    { action, content },
                    options,
                );
            else router.post(`${base}/entries`, { action, content }, options);
        });

    const site = `/site/${organization.slug}/en-GB/`;

    if (!open)
        return (
            <>
                <Head title={organization.name} />
                <OfferCatalogue
                    entries={entries}
                    offers={offers}
                    groups={serviceGroups}
                    base={base}
                    query={query}
                    currency={organization.currency}
                    canManage={capabilities.manage}
                />
            </>
        );

    return (
        <>
            <Head title={`Offers & pricing · ${organization.name}`} />
            <CMS
                view="offers"
                entries={entries}
                id={open}
                member={String(page.props.auth.user.id)}
                go={go}
                onSave={onSave}
                liveUrl={() => site}
                homeUrl={() => site}
                offersUrl={site}
                canPublish={capabilities.manage}
            />
        </>
    );
}

CatalogueIndex.layout = {
    breadcrumbs: [{ title: 'Offers & pricing', href: '#' }],
};
