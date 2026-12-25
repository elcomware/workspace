import { router, usePage } from '@inertiajs/react';
import { CMS, type CmsProps } from '@/components/design-system/CMS';
import type { Entry, Lang } from '@/components/design-system/cmsModel';
import type { Props } from '../../types';
import { CmsRegister } from './cms-register';
import '@Modules/Publishing/resources/css/cms-premium.css';

type CmsData = {
    entries: Entry[];
    urls: Record<string, Partial<Record<Lang, string>>>;
    home: Partial<Record<Lang, string | null>>;
    proofHome?: Partial<Record<Lang, string>>;
};

/** Website CMS (prototype office/CMS.tsx, view "cms"): pages, services, showcases and articles in English and French. */
export function CmsScreen({ organization, capabilities }: Props) {
    const page = usePage<{ cms: CmsData; auth: { user: { id: number } } }>();
    const { cms } = page.props;
    const base = `/work/${organization.slug}/publishing`;
    const query = page.url.includes('?')
        ? page.url.slice(page.url.indexOf('?') + 1)
        : '';
    const open = new URLSearchParams(query).get('open');

    const go: CmsProps['go'] = (_view, id) =>
        router.get(base, id ? { open: id } : {}, { preserveScroll: false });

    const onSave: CmsProps['onSave'] = ({ id, kind, content, action }) =>
        new Promise((resolve) => {
            const data = { kind, action, content };
            const options = {
                preserveScroll: true,
                onSuccess: () => resolve(true),
                onError: () => resolve(false),
            };
            if (id) router.put(`${base}/entries/${id}`, data, options);
            else router.post(`${base}/entries`, data, options);
        });

    const editorOpen =
        open &&
        (open === 'new-work' ||
            open === 'new-article' ||
            cms.entries.some(
                (entry) => entry.id === open && entry.kind !== 'offer',
            ));

    const shared = {
        entries: cms.entries,
        member: String(page.props.auth.user.id),
        go,
        liveUrl: (entry: Entry, lang: Lang) => cms.urls[entry.id]?.[lang] ?? '',
        homeUrl: (lang: Lang) => cms.home[lang] ?? '',
        proofHomeUrl: (lang: Lang) => cms.proofHome?.[lang] ?? '',
    };

    return (
        <div className="publishing-cms-entry" data-workspace="publishing">
            {editorOpen && open && capabilities.manage ? (
                <CMS
                    {...shared}
                    view="cms"
                    id={open}
                    onSave={onSave}
                    canPublish={capabilities.publish}
                />
            ) : (
                <CmsRegister
                    {...shared}
                    scope={organization.slug}
                    canManage={capabilities.manage}
                />
            )}
        </div>
    );
}
