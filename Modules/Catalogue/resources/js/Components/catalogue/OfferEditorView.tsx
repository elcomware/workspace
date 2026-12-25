import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    BookOpenText,
    Check,
    ExternalLink,
    Eye,
    FileText,
    Gift,
    Handshake,
    History,
    Image,
    MessageSquare,
    Save,
    Settings,
    Globe2,
} from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { Panel } from '@/components/design-system/Panel';
import { HelpTip } from '@/components/design-system/HelpTip';
import { SplitPane } from '@/components/design-system/SplitPane';
import { CmsLocalePicker } from '@/components/design-system/CmsLocalePicker';
import {
    CMS_LANGUAGES,
    CMS_LANGUAGE_NAMES,
    cmsLocaleStatus,
    cmsCopyComplete,
} from '@/components/design-system/cms-locales';
import { status } from '@/components/design-system/CMS';
import {
    serviceNames,
    type Content,
    type Lang,
} from '@/components/design-system/cmsModel';
import type { CmsOfferEditorViewProps } from '@/components/design-system/CmsOfferEditor';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { productCategories, productCategory } from '@/lib/product-categories';
import { Glyph } from '@/pages/site/components/Glyph';
import { icons } from '@/pages/site/lib/icons';
import { OfferCover, OfferGlyph } from './OfferCatalogue';

const scope = [
    {
        key: 'before',
        title: 'Before we begin',
        icon: MessageSquare,
        hint: 'What will you review with the client before agreeing the scope?',
    },
    {
        key: 'deliverables',
        title: 'What you receive',
        icon: Gift,
        hint: 'Name the equipment, files, access or finished work you will hand over.',
    },
    {
        key: 'after',
        title: 'After handover',
        icon: Handshake,
        hint: 'What support is included? Specify any time limits or exclusions.',
    },
] as const;
const images = {
    kit: 'Brand kit',
    console: 'Console',
    atelier: 'Atelier',
    school: 'School',
    studio: 'Studio',
    identity: 'Identity',
    technology: 'Software',
    environment: 'Spaces',
} as const;
const services = ['identity', 'technology', 'environment'] as const;

function OfferPreview({
    content,
    language,
    t,
}: {
    content: Content;
    language: Lang;
    t: (key: string) => string;
}) {
    const f = useFormat();
    const copy = content[language];
    return (
        <article className="offer-preview-content" lang={language}>
            <OfferCover content={content} />
            <div className="offer-preview-title">
                <OfferGlyph content={content} />
                <div>
                    <h3>{copy.title || t('Untitled')}</h3>
                    {content.product_category && (
                        <small>
                            {t(
                                productCategories[content.product_category]
                                    .label,
                            )}
                        </small>
                    )}
                    <p>{copy.summary}</p>
                </div>
            </div>
            {content.price > 0 && (
                <div className="offer-preview-price">
                    <small>{t('Indicative starting price')}</small>
                    <strong>{f.money(content.price, 'XOF')}</strong>
                </div>
            )}
            {copy.body.trim() && (
                <div className="offer-preview-includes">
                    <strong>{t('Full list of inclusions')}</strong>
                    <ul>
                        {copy.body
                            .split('\n')
                            .map((line) => line.trim())
                            .filter(Boolean)
                            .map((line, i) => (
                                <li key={i}>{line}</li>
                            ))}
                    </ul>
                </div>
            )}
            {scope.map(
                ({ key, title, icon: Icon }) =>
                    copy[key] && (
                        <div className={'offer-scope-preview ' + key} key={key}>
                            <Icon size={19} />
                            <div>
                                <strong>{t(title)}</strong>
                                <p>{copy[key]}</p>
                            </div>
                        </div>
                    ),
            )}
        </article>
    );
}

export function OfferEditorView({
    item,
    draft,
    language,
    setLanguage,
    change,
    edit,
    changed,
    stale,
    saving,
    canManage,
    liveDraft,
    compare,
    setCompare,
    error,
    storageError,
    save,
    discard,
    keepEdits,
    goBack,
    liveUrl,
    formRef,
}: CmsOfferEditorViewProps) {
    const { t } = useT();
    const path = usePage().url.split('?')[0];
    const f = useFormat();
    const [previewLanguage, setPreviewLanguage] = useState<Lang>(language);
    const [confirm, setConfirm] = useState<'hide' | 'discard' | null>(null);
    const [restore, setRestore] = useState<Content | null>(null);
    const { cmsPreviewTranslations } = usePage<{
        cmsPreviewTranslations?: Record<Lang, Record<string, string>>;
    }>().props;
    const previewT = (key: string) =>
        cmsPreviewTranslations?.[previewLanguage]?.[key] ?? t(key);
    const copy = draft[language];
    const disabled = !canManage || saving;
    const localeOptions = CMS_LANGUAGES.map((code) => ({
        code,
        label: t(CMS_LANGUAGE_NAMES[code]) + ' (' + code.toUpperCase() + ')',
        status: cmsLocaleStatus(draft, item?.published, code),
    }));
    const link = liveUrl(language);
    const previewLink = liveUrl(previewLanguage);
    const selected = compare && item?.published ? item.published : draft;
    const heading =
        copy.title ||
        draft.en.title ||
        draft.fr.title ||
        t(item ? 'Untitled' : 'New offer');
    const field = (
        field: 'title' | 'summary' | 'body',
        key: string,
        rows?: number,
    ) => (
        <label className="offer-field">
            <span>
                {t(key)}
                {field !== 'body' && ' *'}
            </span>
            {rows ? (
                <textarea
                    name={field}
                    rows={rows}
                    maxLength={field === 'summary' ? 600 : 5000}
                    value={copy[field]}
                    onChange={(e) => edit(field, e.target.value)}
                    disabled={disabled}
                />
            ) : (
                <input
                    name={field}
                    maxLength={180}
                    value={copy[field]}
                    onChange={(e) => edit(field, e.target.value)}
                    disabled={disabled}
                />
            )}
        </label>
    );
    return (
        <div className="offer-workspace offer-editor">
            <div>
                <Button variant="ghost" size="sm" onClick={goBack}>
                    <ArrowLeft size={15} />
                    {t('Offers & pricing')}
                </Button>
                <span className="offer-editor-crumb">
                    {' '}
                    / {t(item ? 'Edit offer' : 'New offer')}
                </span>
            </div>
            <Panel className="offer-panel">
                <div className="offer-editor-heading">
                    <span className="offer-panel-title">
                        <OfferGlyph content={draft} />
                        <strong>{heading}</strong>
                    </span>
                    <div className="offer-actions">
                        {item && canManage && (
                            <Button
                                size="sm"
                                disabled={changed || saving}
                                onClick={() =>
                                    router.get(
                                        `${path}/offers/${item.id}/purchase-policy`,
                                    )
                                }
                            >
                                <Settings size={15} />
                                {t('Purchase options')}
                            </Button>
                        )}
                        {item && (
                            <>
                                <span
                                    className={
                                        'offer-status ' +
                                        (item.published
                                            ? 'is-live'
                                            : 'is-draft')
                                    }
                                >
                                    {t(status(item))}
                                </span>
                                <small>
                                    {t('Saved')} {f.dateTime(item.updated)}
                                </small>
                            </>
                        )}
                        {link && (
                            <a
                                className="v-button v-secondary v-size-sm"
                                href={link}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <ExternalLink size={15} />
                                {t('View live')}
                            </a>
                        )}
                    </div>
                </div>
            </Panel>
            <SplitPane
                id="offer-editor"
                defaultSize={54}
                min={40}
                max={68}
                stackBelow={840}
                startLabel={t('Offer content')}
                endLabel={t('Offer preview')}
                start={
                    <div className="offer-edit-start" ref={formRef}>
                        <Panel className="offer-panel">
                            <div className="offer-editor-heading">
                                <span className="offer-panel-title">
                                    <span className="offer-glyph">
                                        <FileText size={18} />
                                    </span>
                                    <strong>{t('Offer content')}</strong>
                                </span>
                                <CmsLocalePicker
                                    value={language}
                                    locales={localeOptions}
                                    onChange={setLanguage}
                                    label={t('Editing language')}
                                    showSummary
                                    progress={{
                                        completed: CMS_LANGUAGES.filter(
                                            (code) =>
                                                cmsCopyComplete(
                                                    draft[code],
                                                    'offer',
                                                ),
                                        ).length,
                                        total: CMS_LANGUAGES.length,
                                    }}
                                />
                            </div>
                            {field('title', 'Title')}
                            {field('summary', 'Summary', 2)}
                            {field('body', 'Included items, one per line', 3)}
                            {scope.map(({ key, title, icon: Icon, hint }) => (
                                <section
                                    className="offer-field-scope"
                                    key={key}
                                >
                                    <h3 className={key}>
                                        <Icon size={17} />
                                        {t(title)}{' '}
                                        <HelpTip label={t(title)}>
                                            {t(hint)}
                                        </HelpTip>
                                    </h3>
                                    <textarea
                                        name={key}
                                        rows={2}
                                        maxLength={500}
                                        value={copy[key] ?? ''}
                                        onChange={(e) =>
                                            edit(key, e.target.value)
                                        }
                                        disabled={disabled}
                                    />
                                </section>
                            ))}
                        </Panel>
                        <Panel
                            className="offer-panel"
                            title={
                                <span className="offer-panel-title">
                                    <span className="offer-glyph">
                                        <Settings size={18} />
                                    </span>
                                    {t('Offer details')}
                                </span>
                            }
                        >
                            <div className="offer-detail-fields">
                                <label>
                                    {t('Related service')} *
                                    <Combobox
                                        label={t('Related service')}
                                        value={draft.service}
                                        options={services.map((value) => ({
                                            value,
                                            label: t(serviceNames[value]),
                                        }))}
                                        onChange={(value) => {
                                            const service = services.find(
                                                (x) => x === value,
                                            );
                                            if (service)
                                                change({ ...draft, service });
                                        }}
                                        disabled={disabled}
                                    />
                                </label>
                                <label>
                                    {t('Product category')}
                                    <Combobox
                                        label={t('Product category')}
                                        value={
                                            draft.product_category ?? 'service'
                                        }
                                        options={[
                                            {
                                                value: 'service',
                                                label: t('Service offer'),
                                            },
                                            ...Object.entries(
                                                productCategories,
                                            ).map(([value, item]) => ({
                                                value,
                                                label: t(item.label),
                                            })),
                                        ]}
                                        onChange={(value) =>
                                            change({
                                                ...draft,
                                                product_category:
                                                    productCategory(value),
                                            })
                                        }
                                        disabled={disabled}
                                    />
                                    <small>
                                        {t(
                                            'Category is shown only after publishing; it does not enable checkout or downloads.',
                                        )}
                                    </small>
                                </label>
                                <label>
                                    {t('Starting fee in FCFA')} *
                                    <span className="offer-fee-input">
                                        <input
                                            name="price"
                                            type="number"
                                            min="0"
                                            max="999999999999"
                                            step="1"
                                            value={draft.price}
                                            disabled={disabled}
                                            onChange={(e) =>
                                                change({
                                                    ...draft,
                                                    price: Math.max(
                                                        0,
                                                        Number(
                                                            e.target.value,
                                                        ) || 0,
                                                    ),
                                                })
                                            }
                                        />
                                        <span>FCFA</span>
                                    </span>
                                    <small>
                                        {t(
                                            'Starting fee applies to all languages.',
                                        )}
                                    </small>
                                </label>
                                <details className="offer-icons">
                                    <summary>
                                        <Glyph name={draft.icon} size={20} />
                                        {t('Content icon')}
                                    </summary>
                                    <div
                                        role="group"
                                        aria-label={t('Select an icon')}
                                    >
                                        {Object.keys(icons).map((icon) => (
                                            <Button
                                                key={icon}
                                                variant={
                                                    draft.icon === icon
                                                        ? 'secondary'
                                                        : 'ghost'
                                                }
                                                size="sm"
                                                disabled={disabled}
                                                aria-label={t(
                                                    'Use icon :name',
                                                    { name: icon },
                                                )}
                                                title={icon}
                                                aria-pressed={
                                                    draft.icon === icon
                                                }
                                                onClick={() =>
                                                    change({ ...draft, icon })
                                                }
                                            >
                                                <Glyph name={icon} size={20} />
                                            </Button>
                                        ))}
                                    </div>
                                </details>
                                <label>
                                    <span className="offer-inline-label">
                                        <Image size={16} />
                                        {t('Cover image')}
                                    </span>
                                    <span className="offer-cover-picker">
                                        <OfferCover content={draft} />
                                        <Combobox
                                            label={t('Cover image')}
                                            value={draft.image}
                                            options={Object.entries(images).map(
                                                ([value, key]) => ({
                                                    value,
                                                    label: t(key),
                                                }),
                                            )}
                                            onChange={(image) =>
                                                change({ ...draft, image })
                                            }
                                            disabled={disabled}
                                        />
                                    </span>
                                    <small>
                                        {t(
                                            'Choose a website media slot for this offer.',
                                        )}
                                    </small>
                                </label>
                            </div>
                        </Panel>
                        <Panel className="offer-panel offer-save-panel">
                            {stale && (
                                <div className="offer-error" role="alert">
                                    {t(
                                        'The saved version changed while you were editing.',
                                    )}{' '}
                                    <Button size="sm" onClick={discard}>
                                        {t('Load saved version')}
                                    </Button>
                                    <Button size="sm" onClick={keepEdits}>
                                        {t('Keep my edits')}
                                    </Button>
                                </div>
                            )}
                            {storageError && (
                                <div className="offer-error" role="alert">
                                    {t(
                                        'This tab cannot store edits. Save before leaving this page.',
                                    )}
                                </div>
                            )}
                            {error && (
                                <div className="offer-error" role="alert">
                                    {error}
                                </div>
                            )}
                            {confirm ? (
                                <div className="offer-actions">
                                    <span>
                                        {t(
                                            confirm === 'hide'
                                                ? 'Confirm unpublish'
                                                : 'Discard unsaved changes?',
                                        )}
                                    </span>
                                    <Button onClick={() => setConfirm(null)}>
                                        {t('Cancel')}
                                    </Button>
                                    <Button
                                        variant="danger"
                                        onClick={() => {
                                            if (confirm === 'hide')
                                                void save('hide');
                                            else discard();
                                            setConfirm(null);
                                        }}
                                    >
                                        {t(
                                            confirm === 'hide'
                                                ? 'Unpublish'
                                                : 'Discard edits',
                                        )}
                                    </Button>
                                </div>
                            ) : (
                                <div className="offer-save-actions">
                                    {changed && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            disabled={disabled}
                                            onClick={() =>
                                                setConfirm('discard')
                                            }
                                        >
                                            {t('Discard edits')}
                                        </Button>
                                    )}
                                    <Button
                                        disabled={disabled || !changed || stale}
                                        onClick={() => void save('draft')}
                                    >
                                        <Save size={15} />
                                        {t('Save draft')}
                                    </Button>
                                    {item?.published && (
                                        <Button
                                            disabled={disabled || stale}
                                            onClick={() => setConfirm('hide')}
                                        >
                                            {t('Unpublish')}
                                        </Button>
                                    )}
                                    <Button
                                        variant="primary"
                                        disabled={
                                            disabled || stale || liveDraft
                                        }
                                        onClick={() => void save('publish')}
                                    >
                                        <Globe2 size={15} />
                                        {t('Publish')}
                                    </Button>
                                </div>
                            )}
                        </Panel>
                    </div>
                }
                end={
                    <Panel className="offer-panel offer-preview">
                        <div className="offer-editor-heading">
                            <span className="offer-panel-title">
                                <span className="offer-glyph">
                                    <Eye size={18} />
                                </span>
                                <strong>{t('Offer preview')}</strong>
                                <HelpTip label={t('Offer preview')}>
                                    {t(
                                        'Preview the catalogue content. Open the live offer to see its website layout.',
                                    )}
                                </HelpTip>
                            </span>
                            {item?.published && (
                                <div className="offer-actions">
                                    <Button
                                        size="sm"
                                        aria-pressed={!compare}
                                        variant={
                                            compare ? 'ghost' : 'secondary'
                                        }
                                        onClick={() => setCompare(false)}
                                    >
                                        {t('Draft')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        aria-pressed={compare}
                                        variant={
                                            compare ? 'secondary' : 'ghost'
                                        }
                                        onClick={() => setCompare(true)}
                                    >
                                        {t('Live')}
                                    </Button>
                                </div>
                            )}
                        </div>
                        <div className="offer-preview-toolbar">
                            <CmsLocalePicker
                                value={previewLanguage}
                                locales={localeOptions.map(
                                    ({ code, label }) => ({ code, label }),
                                )}
                                onChange={setPreviewLanguage}
                                label={t('Preview language')}
                            />
                            {previewLink && (
                                <a
                                    className="v-button v-ghost v-size-sm"
                                    href={previewLink}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    {t('View live')}
                                    <ExternalLink size={14} />
                                </a>
                            )}
                        </div>
                        <OfferPreview
                            content={selected}
                            language={previewLanguage}
                            t={previewT}
                        />
                        {item && (
                            <div className="offer-history">
                                <strong>
                                    <History size={15} />
                                    {t('Publication history')}
                                </strong>
                                {item.publishedAt && (
                                    <span>
                                        {f.dateTime(item.publishedAt)}{' '}
                                        <span className="offer-status is-live">
                                            <Check size={12} />
                                            {t('Published')}
                                        </span>
                                    </span>
                                )}
                                {!item.publishedAt && !item.history.length && (
                                    <small>
                                        <BookOpenText size={14} />
                                        {t('Draft')}
                                    </small>
                                )}
                                {item.history.map((version, i) => (
                                    <div key={i} className="offer-history-row">
                                        <span>{f.dateTime(version.at)}</span>
                                        <Button
                                            size="sm"
                                            disabled={disabled}
                                            onClick={() =>
                                                setRestore(version.content)
                                            }
                                        >
                                            {t('Restore')}
                                        </Button>
                                    </div>
                                ))}
                                {restore && (
                                    <div className="offer-actions">
                                        <span>
                                            {t(
                                                'Replace your unsaved edits with this version?',
                                            )}
                                        </span>
                                        <Button
                                            onClick={() => setRestore(null)}
                                        >
                                            {t('Cancel')}
                                        </Button>
                                        <Button
                                            variant="primary"
                                            onClick={() => {
                                                change(restore);
                                                setRestore(null);
                                            }}
                                        >
                                            {t('Restore')}
                                        </Button>
                                    </div>
                                )}
                            </div>
                        )}
                    </Panel>
                }
            />
        </div>
    );
}
