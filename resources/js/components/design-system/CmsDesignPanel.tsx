import { useState } from 'react';
import {
    ChevronDown,
    Image,
    LayoutPanelTop,
    Images,
    Play,
    Columns2,
    Layers,
    X,
} from 'lucide-react';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { siteImage, slotUrl } from '@/lib/media-slots';
import { Glyph } from '@/pages/site/components/Glyph';
import { icons } from '@/pages/site/lib/icons';
import { Button } from './Button';
import { Combobox } from './Controls';
import { HelpTip } from './HelpTip';
import { MediaPicker, type MediaRef } from './MediaPicker';
import { Panel } from './Panel';
import { CmsPublicationPanel } from './CmsContentInspector';
import {
    serviceNames,
    type Content,
    type Entry,
    type EntryKind,
    type HeroStyle,
    type Lang,
    type Service,
} from './cmsModel';

const heroChoices = [
    { value: 'film', label: 'Studio film', icon: Play },
    { value: 'gallery', label: 'Slideshow', icon: Images },
    { value: 'cover', label: 'Still image', icon: Image },
    { value: 'split', label: 'Editorial split', icon: Columns2 },
] as const satisfies readonly {
    value: HeroStyle;
    label: string;
    icon: typeof Play;
}[];

function MediaAsset({
    title,
    chooseLabel,
    media,
    fallback,
    disabled,
    change,
}: {
    title: string;
    chooseLabel: string;
    media?: MediaRef | null;
    fallback?: string;
    disabled: boolean;
    change: (value: MediaRef | null) => void;
}) {
    const { t } = useT();
    const [open, setOpen] = useState(false);
    const src = media?.url || fallback;
    return (
        <Panel
            className="cms-design-asset"
            title={
                <span className="cms-wb-panel-title">
                    <Image size={18} />
                    {title}
                </span>
            }
        >
            {src ? (
                <div className="cms-design-media">
                    <img src={src} alt="" />
                    {!media && <span>{t('Current source image')}</span>}
                </div>
            ) : (
                <div className="cms-design-media-empty">
                    <Image size={28} aria-hidden="true" />
                    <span>{t('No image selected')}</span>
                </div>
            )}
            <div className="cms-design-asset-actions">
                <Button
                    size="sm"
                    disabled={disabled}
                    onClick={() => setOpen(true)}
                >
                    <Images size={15} />{' '}
                    {media ? t('Change image') : chooseLabel}
                </Button>
                {media && (
                    <Button
                        size="sm"
                        variant="ghost"
                        disabled={disabled}
                        onClick={() => change(null)}
                    >
                        <X size={15} /> {t('Clear')}
                    </Button>
                )}
            </div>
            {open && (
                <MediaPicker
                    open={open}
                    title={chooseLabel}
                    multiple={false}
                    spaceKey="website"
                    accept="image"
                    onClose={() => setOpen(false)}
                    onSelect={(items) => {
                        const item = items[0];
                        if (item)
                            change({
                                id: item.id,
                                title: item.title,
                                public_url: item.public_url,
                                url:
                                    item.public_url ||
                                    '/media/items/' + item.id + '/preview',
                            });
                    }}
                />
            )}
        </Panel>
    );
}

export function CmsDesignPanel({
    item,
    kind,
    lang,
    content,
    fallback,
    disabled,
    change,
}: {
    item?: Entry;
    kind: EntryKind;
    lang: Lang;
    content: Content;
    fallback: string;
    disabled: boolean;
    change: (content: Content) => void;
}) {
    const { t } = useT();
    const format = useFormat();
    const home = kind === 'home';
    const preview = content.cover?.url || fallback || siteImage('studio', 640);
    const presentation = content.heroStyle ?? 'film';
    const details = (
        <Panel
            className="cms-design-settings"
            title={
                <span className="cms-wb-panel-title">
                    <Layers size={18} />
                    {t('Content details')}
                </span>
            }
        >
            {['article', 'work'].includes(kind) && (
                <div className="cms-design-related">
                    <span>{t('Related service')}</span>
                    <Combobox
                        label={t('Related service')}
                        value={content.service}
                        disabled={disabled}
                        options={Object.entries(serviceNames).map(
                            ([value, label]) => ({ value, label: t(label) }),
                        )}
                        onChange={(value) =>
                            change({ ...content, service: value as Service })
                        }
                    />
                </div>
            )}
            <details className="cms-symbols">
                <summary>
                    <Glyph name={content.icon || 'layers'} size={22} />
                    {t('Content icon')}{' '}
                    <strong>{content.icon || 'layers'}</strong>
                    <ChevronDown size={16} />
                </summary>
                <div role="group" aria-label={t('Select an icon')}>
                    {Object.keys(icons).map((name) => (
                        <button
                            key={name}
                            type="button"
                            disabled={disabled}
                            aria-label={t('Use icon :name', { name })}
                            title={name}
                            aria-pressed={content.icon === name}
                            onClick={() => change({ ...content, icon: name })}
                        >
                            <Glyph name={name} size={20} />
                        </button>
                    ))}
                </div>
            </details>
        </Panel>
    );
    const images = (
        <>
            <MediaAsset
                title={t('Cover image')}
                chooseLabel={t('Choose cover image')}
                media={content.cover}
                fallback={fallback}
                disabled={disabled}
                change={(cover) => change({ ...content, cover })}
            />
            <MediaAsset
                title={t('SEO / sharing image')}
                chooseLabel={t('Choose SEO / OG image')}
                media={content.og}
                disabled={disabled}
                change={(og) => change({ ...content, og })}
            />
        </>
    );
    return (
        <div className="cms-design-workbench" data-home={home}>
            <div className="cms-design-column">
                {home ? (
                    <>
                        <Panel
                            className="cms-design-settings"
                            title={
                                <span className="cms-wb-panel-title">
                                    <LayoutPanelTop size={18} />
                                    {t('Homepage hero')}
                                </span>
                            }
                        >
                            <fieldset
                                className="cms-hero-choices"
                                disabled={disabled}
                            >
                                <legend>
                                    {t('Presentation')}{' '}
                                    <HelpTip label={t('Choosing a hero')}>
                                        {t(
                                            'The film loops silently and respects reduced motion. For the other layouts, select an opening photograph below. The slideshow also includes published services.',
                                        )}
                                    </HelpTip>
                                </legend>
                                <div className="cms-hero-radio">
                                    {heroChoices.map(
                                        ({ value, label, icon: Icon }) => (
                                            <label
                                                key={value}
                                                data-selected={
                                                    presentation === value
                                                }
                                            >
                                                <span
                                                    className={
                                                        'cms-hero-example cms-hero-' +
                                                        value
                                                    }
                                                >
                                                    {(value === 'film'
                                                        ? slotUrl(
                                                              'site.film.home.poster',
                                                          ) || preview
                                                        : preview) && (
                                                        <img
                                                            src={
                                                                value === 'film'
                                                                    ? slotUrl(
                                                                          'site.film.home.poster',
                                                                      ) ||
                                                                      preview
                                                                    : preview
                                                            }
                                                            alt=""
                                                        />
                                                    )}
                                                    <Icon
                                                        size={21}
                                                        aria-hidden="true"
                                                    />
                                                </span>
                                                <span>
                                                    <input
                                                        type="radio"
                                                        name="cms-hero-style"
                                                        value={value}
                                                        checked={
                                                            presentation ===
                                                            value
                                                        }
                                                        onChange={() =>
                                                            change({
                                                                ...content,
                                                                heroStyle:
                                                                    value,
                                                            })
                                                        }
                                                    />{' '}
                                                    {t(label)}
                                                </span>
                                            </label>
                                        ),
                                    )}
                                </div>
                            </fieldset>
                            {presentation !== 'split' && (
                                <div className="cms-design-shade">
                                    <div className="cms-design-shade-control">
                                        <label htmlFor="cms-hero-shade">
                                            {t('Text backdrop')}{' '}
                                            <b>
                                                {format.number(
                                                    content.heroShade ?? 64,
                                                )}
                                                %
                                            </b>
                                        </label>
                                        <input
                                            id="cms-hero-shade"
                                            type="range"
                                            min={30}
                                            max={85}
                                            value={content.heroShade ?? 64}
                                            disabled={disabled}
                                            onChange={(event) =>
                                                change({
                                                    ...content,
                                                    heroShade:
                                                        +event.target.value,
                                                })
                                            }
                                        />
                                    </div>
                                    {(presentation === 'film'
                                        ? slotUrl('site.film.home.poster') ||
                                          preview
                                        : preview) && (
                                        <div
                                            className="cms-design-shade-sample"
                                            aria-hidden="true"
                                        >
                                            <img
                                                src={
                                                    presentation === 'film'
                                                        ? slotUrl(
                                                              'site.film.home.poster',
                                                          ) || preview
                                                        : preview
                                                }
                                                alt=""
                                            />
                                            <span
                                                style={{
                                                    opacity:
                                                        (content.heroShade ??
                                                            64) / 100,
                                                }}
                                            />
                                            <b>
                                                {content[lang].title ||
                                                    t('Untitled')}
                                            </b>
                                        </div>
                                    )}
                                </div>
                            )}
                        </Panel>
                        {details}
                    </>
                ) : (
                    images
                )}
            </div>
            <div className="cms-design-column">
                {home ? (
                    <CmsPublicationPanel
                        item={item}
                        content={content}
                        kind={kind}
                    />
                ) : (
                    details
                )}
                {home ? (
                    images
                ) : (
                    <CmsPublicationPanel
                        item={item}
                        content={content}
                        kind={kind}
                    />
                )}
            </div>
        </div>
    );
}
