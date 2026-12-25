import { Head, router, usePage } from '@inertiajs/react';
import { CMS, type CmsProps } from '@/components/design-system/CMS';
import type { Entry, Lang } from '@/components/design-system/cmsModel';
import { OfferEditorView } from '../../Components/catalogue/OfferEditorView';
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
    liveOfferUrls: Record<string, Partial<Record<Lang, string>>>;
    publicPricingUrls: Partial<Record<Lang, string>>;
    capabilities: { manage: boolean };
};

/** Offers & pricing (prototype office/CMS.tsx, view "offers"). */
export default function CatalogueIndex({
    organization,
    entries,
    offers,
    serviceGroups,
    liveOfferUrls,
    publicPricingUrls,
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
                onSuccess: (savedPage: { url: string }) => {
                    const target = new URL(
                        savedPage.url,
                        window.location.origin,
                    );
                    for (const [key, value] of new URLSearchParams(query))
                        if (key !== 'open') target.searchParams.set(key, value);
                    router.replace({
                        url: target.pathname + target.search,
                        preserveState: true,
                        preserveScroll: true,
                    });
                    resolve(true);
                },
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

    const links = liveOfferUrls ?? {};
    const pricing = publicPricingUrls ?? {};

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
                    canManage={capabilities.manage}
                    liveOfferUrls={links}
                    publicPricingUrls={pricing}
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
                liveUrl={(entry, lang) => links[entry.id]?.[lang] ?? ''}
                homeUrl={() => ''}
                offerEditor={OfferEditorView}
                canPublish={capabilities.manage}
            />
        </>
    );
}

CatalogueIndex.layout = {
    breadcrumbs: [{ title: 'Offers & pricing', href: '#' }],
};
