import {
    BookOpenText,
    ExternalLink,
    Globe2,
    Image,
    Layers,
    Monitor,
} from 'lucide-react';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Button } from './Button';
import { Panel } from './Panel';
import {
    CMS_LANGUAGES,
    CMS_LANGUAGE_NAMES,
    cmsCopyComplete,
    cmsLocaleStatus,
} from './cms-locales';
import {
    serviceNames,
    type Content,
    type Entry,
    type EntryKind,
} from './cmsModel';

export function CmsPublicationPanel({
    item,
    content,
    kind,
}: {
    item?: Entry;
    content: Content;
    kind: EntryKind;
}) {
    const { t } = useT();
    const format = useFormat();
    const ready = CMS_LANGUAGES.filter((lang) =>
        cmsCopyComplete(content[lang], kind),
    ).length;
    const localeLabels = {
        published: 'Published',
        draft: 'Draft',
        missing: 'Translation pending',
    } as const;
    return (
        <Panel
            className="cms-wb-publication"
            title={
                <span className="cms-wb-panel-title">
                    <Layers size={18} />
                    {t('Publication')}
                </span>
            }
            actions={
                <span
                    className="cms-wb-status"
                    data-status={item?.published ? 'published' : 'draft'}
                >
                    {t(item?.published ? 'Published' : 'Draft')}
                </span>
            }
        >
            {CMS_LANGUAGES.map((lang) => {
                const state =
                    cmsLocaleStatus(content, item?.published, lang) ??
                    'missing';
                return (
                    <div className="cms-wb-meta-row" key={lang}>
                        <Globe2 size={15} />
                        <span>
                            {t(CMS_LANGUAGE_NAMES[lang])} ({lang.toUpperCase()})
                        </span>
                        <span className="cms-wb-status" data-status={state}>
                            {t(localeLabels[state])}
                        </span>
                    </div>
                );
            })}
            <div className="cms-wb-meta-row">
                <BookOpenText size={15} />
                <span>{t('Translations ready')}</span>
                <b>
                    {format.number(ready)} /{' '}
                    {format.number(CMS_LANGUAGES.length)}
                </b>
            </div>
            {item && (
                <div className="cms-wb-meta-row">
                    <span>{t('Last saved')}</span>
                    <time dateTime={item.updated}>
                        {format.dateTime(item.updated)}
                    </time>
                </div>
            )}
            <p className="cms-wb-publication-note">
                {t('Drafts stay private until published.')}
            </p>
        </Panel>
    );
}

export function CmsContentInspector({
    item,
    content,
    kind,
    coverUrl,
    changeTab,
}: {
    item?: Entry;
    content: Content;
    kind: EntryKind;
    coverUrl: string;
    changeTab: (index: number) => void;
}) {
    const { t } = useT();
    return (
        <aside
            className="cms-wb-editor-inspector"
            aria-label={t('Publication')}
        >
            <CmsPublicationPanel item={item} content={content} kind={kind} />
            <Panel
                className="cms-wb-design-assets"
                title={
                    <span className="cms-wb-panel-title">
                        <Image size={18} />
                        {t('Design assets')}
                    </span>
                }
            >
                <div className="cms-wb-cover">
                    <img src={coverUrl} alt="" />
                </div>
                <div className="cms-wb-meta-row">
                    <Image size={15} />
                    <span>{t('Cover image')}</span>
                    <Button size="sm" onClick={() => changeTab(1)}>
                        {t('Edit in Design')}
                    </Button>
                </div>
                {['article', 'work', 'offer'].includes(kind) && (
                    <div className="cms-wb-meta-row">
                        <Layers size={15} />
                        <span>{t('Related service')}</span>
                        <b>{t(serviceNames[content.service])}</b>
                    </div>
                )}
                <div className="cms-wb-meta-row">
                    <BookOpenText size={15} />
                    <span>{t('Content icon')}</span>
                    <b>{content.icon || 'layers'}</b>
                </div>
                <div className="cms-wb-meta-row">
                    <Image size={15} />
                    <span>{t('Choose SEO / OG image')}</span>
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => changeTab(1)}
                    >
                        <ExternalLink size={14} />
                        {t('Design')}
                    </Button>
                </div>
            </Panel>
            <Button
                size="sm"
                className="cms-wb-preview-editor-link"
                onClick={() => changeTab(2)}
            >
                <Monitor size={16} />
                {t('Preview')} <ExternalLink size={14} />
            </Button>
        </aside>
    );
}
