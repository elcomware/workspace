import { router, usePage } from '@inertiajs/react';
import { Newspaper } from 'lucide-react';
import { useT } from '@/lib/i18n';
import { CMS, type CmsProps } from '@/components/design-system/CMS';
import type { Entry, Lang } from '@/components/design-system/cmsModel';
import type { Props } from '../../types';

type CmsData = {
    entries: Entry[];
    urls: Record<string, Partial<Record<Lang, string>>>;
    home: Partial<Record<Lang, string | null>>;
};

/** Website CMS (prototype office/CMS.tsx, view "cms"): pages, services, showcases and articles in English and French. */
export function CmsScreen({ organization, capabilities }: Props) {
    const { t } = useT();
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

    return (
        <div className="publishing-cms-entry" data-workspace="publishing">
            <header className="publishing-register-heading">
                <span className="v-icon-tile">
                    <Newspaper size={23} aria-hidden="true" />
                </span>
                <h1>{t('Manage website content')}</h1>
            </header>
            <CMS
                view="cms"
                entries={cms.entries}
                id={open}
                member={String(page.props.auth.user.id)}
                go={go}
                onSave={onSave}
                liveUrl={(entry, lang) => cms.urls[entry.id]?.[lang] ?? '#'}
                homeUrl={(lang) => cms.home[lang] ?? 'about:blank'}
                canPublish={capabilities.publish}
            />
        </div>
    );
}
