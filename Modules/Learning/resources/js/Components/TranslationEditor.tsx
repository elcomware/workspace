import { Button } from '@/components/design-system/Button';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { RichEditor, RichText } from '@/components/design-system/RichEditor';
import { escaped } from '@/components/design-system/documentMarkup';
import {
    CourseCover,
    TeachingPlan,
    LessonResources,
    TeachingSummary,
} from './TeachingPlan';
import { Panel } from '@/components/design-system/Panel';
import { AuthorInspector } from './AuthorInspector';
import { Target } from 'lucide-react';
import { TabList } from '@/components/design-system/TabList';
import { useT } from '@/lib/i18n';
import { router, useForm } from '@inertiajs/react';
import { useEffect, useId, useRef, useState } from 'react';
import { kindLabels, stateLabels } from './labels';
import type { AuthorPreview, Selected, TeachingContent } from './types';
import { LearningArtwork } from '@/components/design-system/LearningArtwork';

function SavedMediaPreview({ items }: { items: AuthorPreview[] }) {
    const { t } = useT();
    if (!items.length) return null;
    return (
        <div className="learning-author-media-preview">
            {items.slice(0, 2).map((item) => (
                <figure key={item.index}>
                    <figcaption>
                        {item.title} · {t('Saved resource')}
                    </figcaption>
                    {item.kind === 'image' ? (
                        <img
                            src={item.url}
                            loading="lazy"
                            decoding="async"
                            alt={item.title}
                        />
                    ) : item.kind === 'video' ? (
                        <video
                            src={item.url}
                            aria-label={item.title}
                            controls
                            playsInline
                            preload="metadata"
                        />
                    ) : (
                        <audio
                            src={item.url}
                            aria-label={item.title}
                            controls
                            preload="metadata"
                        />
                    )}
                </figure>
            ))}
        </div>
    );
}
export function TranslationEditor({
    selected,
    rootCover,
    locale,
    locales,
    base,
    onDirtyChange,
    mediaLibrary,
    canPrepareMedia,
}: {
    selected: Selected;
    rootCover: string | null;
    locale: string;
    locales: string[];
    base: string;
    onDirtyChange: (dirty: boolean) => void;
    mediaLibrary: number | null;
    canPrepareMedia: boolean;
}) {
    const { t } = useT();
    const titleId = useId(),
        notesId = useId();
    const [tab, setTab] = useState<
        'content' | 'teaching' | 'resources' | 'translation'
    >('content');
    const emptyContent: TeachingContent = {
        format: 'plain',
        outcomes: [],
        activities: [],
        resources: [],
    };
    const form = useForm({
        locale,
        title: selected.translation?.title ?? '',
        notes: selected.translation?.notes ?? '',
        content: selected.translation?.content ?? emptyContent,
        revision: selected.translation?.revision ?? 0,
    });
    const [pending, setPending] = useState<string | null>(null);
    const allow = useRef(false);
    useEffect(() => {
        onDirtyChange(form.isDirty);
        return () => onDirtyChange(false);
    }, [form.isDirty, onDirtyChange]);
    useEffect(() => {
        if (!form.isDirty) return;
        const remove = router.on('before', ({ detail: { visit } }) => {
            if (visit.prefetch || visit.method !== 'get') return;
            if (allow.current) {
                allow.current = false;
                return;
            }
            const url = new URL(visit.url, window.location.origin);
            if (url.origin !== window.location.origin) return false;
            setPending(url.pathname + url.search + url.hash);
            return false;
        });
        const before = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', before);
        return () => {
            remove();
            window.removeEventListener('beforeunload', before);
        };
    }, [form.isDirty]);
    const current = selected.translation;
    const canReview =
        current &&
        ['draft', 'reviewed'].includes(current.state) &&
        !form.isDirty;
    const saveDraft = () =>
        form.put(base + '/nodes/' + selected.id + '/translation', {
            preserveScroll: true,
        });
    const errors = Object.values(form.errors).map((error, i) => (
        <p key={i} role="alert">
            {error}
        </p>
    ));
    const detailActions = (
        <div className="learning-actions">
            <Button
                variant="primary"
                loading={form.processing}
                onClick={saveDraft}
            >
                {t('Save draft')}
            </Button>
        </div>
    );
    return (
        <div
            className="learning-author-editor-layout"
            data-kind={selected.kind}
            data-section={tab}
        >
            <div className="ew-tab-frame learning-author-editor">
                {pending && (
                    <NativeModalFrame
                        className="learning-modal"
                        aria-label={t('Discard unsaved changes?')}
                        onRequestClose={() => setPending(null)}
                    >
                        <div className="learning-form">
                            <h2>{t('Discard unsaved changes?')}</h2>
                            <p>{t('Your unsaved changes will be lost.')}</p>
                            <div className="learning-actions">
                                <Button
                                    data-dialog-initial-focus
                                    onClick={() => setPending(null)}
                                >
                                    {t('Cancel')}
                                </Button>
                                <Button
                                    variant="primary"
                                    onClick={() => {
                                        const target = pending;
                                        setPending(null);
                                        allow.current = true;
                                        router.visit(target);
                                    }}
                                >
                                    {t('Discard changes')}
                                </Button>
                            </div>
                        </div>
                    </NativeModalFrame>
                )}
                <TabList
                    id="learning-editor-tabs"
                    label={t('Editor sections')}
                    attached
                    value={tab}
                    onChange={setTab}
                    items={[
                        {
                            id: 'content',
                            label: t('Content'),
                            panelId: 'learning-content',
                        },
                        {
                            id: 'teaching',
                            label: t('Teaching plan'),
                            panelId: 'learning-teaching',
                        },
                        {
                            id: 'resources',
                            label: t('Resources'),
                            panelId: 'learning-resources',
                        },
                        {
                            id: 'translation',
                            label: t('Translation review'),
                            panelId: 'learning-translation',
                        },
                    ]}
                />
                <div
                    className="ew-tab-panel"
                    role="tabpanel"
                    id="learning-content"
                    aria-labelledby="learning-editor-tabs-tab-content"
                    hidden={tab !== 'content'}
                >
                    <Panel
                        title={
                            <>
                                {t(kindLabels[selected.kind])} ·{' '}
                                {locale.toUpperCase()}
                            </>
                        }
                        description={t(
                            stateLabels[current?.state ?? 'missing'],
                        )}
                    >
                        <form
                            className="learning-form"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.put(
                                    base +
                                        '/nodes/' +
                                        selected.id +
                                        '/translation',
                                    { preserveScroll: true },
                                );
                            }}
                        >
                            {selected.kind !== 'lesson' && rootCover && (
                                <div className="learning-author-module-art">
                                    <LearningArtwork url={rootCover} />
                                    <span>
                                        <strong>
                                            {form.data.title ||
                                                t(kindLabels[selected.kind])}
                                        </strong>
                                        <small>{t('Programme artwork')}</small>
                                    </span>
                                </div>
                            )}
                            <div className="learning-field">
                                <label htmlFor={titleId}>{t('Title')}</label>
                                <input
                                    id={titleId}
                                    required
                                    maxLength={180}
                                    value={form.data.title}
                                    onChange={(e) =>
                                        form.setData('title', e.target.value)
                                    }
                                />
                            </div>
                            {form.data.content.outcomes.length > 0 && (
                                <div className="learning-author-outcome-callout">
                                    <span className="v-icon-tile tone-warning">
                                        <Target size={20} />
                                    </span>
                                    <div>
                                        <strong>
                                            {t('Learning outcomes')}
                                        </strong>
                                        <ul>
                                            {form.data.content.outcomes.map(
                                                (r, i) => (
                                                    <li key={i}>{r.text}</li>
                                                ),
                                            )}
                                        </ul>
                                    </div>
                                </div>
                            )}
                            <div className="learning-field">
                                {form.data.content.format === 'plain' &&
                                    selected.kind !== 'lesson' && (
                                        <label htmlFor={notesId}>
                                            {t('Learning notes')}
                                        </label>
                                    )}
                                {form.data.content.format === 'rich' ||
                                selected.kind === 'lesson' ? (
                                    <RichEditor
                                        label={t('Learning notes')}
                                        value={
                                            form.data.content.format === 'rich'
                                                ? form.data.notes
                                                : escaped(form.data.notes)
                                        }
                                        maxLength={16000}
                                        onChange={(notes) =>
                                            form.setData({
                                                ...form.data,
                                                notes,
                                                content: {
                                                    ...form.data.content,
                                                    format: 'rich',
                                                },
                                            })
                                        }
                                    />
                                ) : (
                                    <>
                                        <textarea
                                            id={notesId}
                                            rows={3}
                                            value={form.data.notes}
                                            onChange={(e) =>
                                                form.setData(
                                                    'notes',
                                                    e.target.value,
                                                )
                                            }
                                            maxLength={16000}
                                        />
                                        <div>
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    form.setData({
                                                        ...form.data,
                                                        notes: escaped(
                                                            form.data.notes,
                                                        ),
                                                        content: {
                                                            ...form.data
                                                                .content,
                                                            format: 'rich',
                                                        },
                                                    })
                                                }
                                            >
                                                {t('Use rich text')}
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </div>
                            {tab === 'content' && (
                                <SavedMediaPreview
                                    items={selected.previewResources}
                                />
                            )}
                            {Object.values(form.errors).map((error, i) => (
                                <p key={i} role="alert">
                                    {error}
                                </p>
                            ))}
                            <div className="learning-actions">
                                {canReview && current.state !== 'reviewed' && (
                                    <Button
                                        onClick={() =>
                                            router.post(
                                                base +
                                                    '/nodes/' +
                                                    selected.id +
                                                    '/review',
                                                {
                                                    locale,
                                                    revision: current.revision,
                                                },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {t('Mark reviewed')}
                                    </Button>
                                )}
                                <Button
                                    variant="primary"
                                    type="submit"
                                    loading={form.processing}
                                >
                                    {t('Save draft')}
                                </Button>
                            </div>
                        </form>
                    </Panel>
                </div>
                <div
                    className="ew-tab-panel"
                    role="tabpanel"
                    id="learning-teaching"
                    aria-labelledby="learning-editor-tabs-tab-teaching"
                    hidden={tab !== 'teaching'}
                >
                    <Panel title={t('Teaching plan')}>
                        <TeachingPlan
                            content={form.data.content}
                            onChange={(content) =>
                                form.setData('content', content)
                            }
                        />
                        {errors}
                        {detailActions}
                    </Panel>
                </div>
                <div
                    className="ew-tab-panel"
                    role="tabpanel"
                    id="learning-resources"
                    aria-labelledby="learning-editor-tabs-tab-resources"
                    hidden={tab !== 'resources'}
                >
                    <Panel title={t('Resources')}>
                        {['programme', 'course'].includes(selected.kind) && (
                            <CourseCover
                                content={form.data.content}
                                onChange={(content) =>
                                    form.setData('content', content)
                                }
                                mediaLibrary={mediaLibrary}
                            />
                        )}
                        <LessonResources
                            locales={locales}
                            content={form.data.content}
                            onChange={(content) =>
                                form.setData('content', content)
                            }
                            mediaLibrary={mediaLibrary}
                            canPrepareMedia={canPrepareMedia}
                            prepareMedia={() =>
                                router.post(
                                    base + '/media/prepare',
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                            dirty={form.isDirty}
                        />
                        {errors}
                        {detailActions}
                    </Panel>
                </div>
                <div
                    className="ew-tab-panel"
                    role="tabpanel"
                    id="learning-translation"
                    aria-labelledby="learning-editor-tabs-tab-translation"
                    hidden={tab !== 'translation'}
                >
                    <Panel
                        title={t('Translation review')}
                        description={t(
                            'One structure, reviewed content per language.',
                        )}
                    >
                        {selected.source &&
                            locale !== selected.sourceLocale && (
                                <div className="learning-compare">
                                    <div
                                        className="learning-source"
                                        lang={selected.sourceLocale}
                                    >
                                        <strong>
                                            {t('Source content')} ·{' '}
                                            {selected.sourceLocale.toUpperCase()}
                                        </strong>
                                        <h3>{selected.source.title}</h3>
                                        {selected.source.content?.format ===
                                        'rich' ? (
                                            <RichText
                                                value={selected.source.notes}
                                            />
                                        ) : (
                                            <p>{selected.source.notes}</p>
                                        )}
                                        {tab === 'translation' && (
                                            <SavedMediaPreview
                                                items={
                                                    selected.sourcePreviewResources
                                                }
                                            />
                                        )}
                                        {selected.source.content && (
                                            <TeachingSummary
                                                content={
                                                    selected.source.content
                                                }
                                            />
                                        )}
                                    </div>
                                    <div
                                        className="learning-source"
                                        lang={locale}
                                    >
                                        <strong>
                                            {t('Content')} ·{' '}
                                            {locale.toUpperCase()}
                                        </strong>
                                        <h3>
                                            {current?.title ??
                                                t('Missing translation')}
                                        </h3>
                                        {current?.content?.format === 'rich' ? (
                                            <RichText value={current.notes} />
                                        ) : (
                                            <p>{current?.notes}</p>
                                        )}
                                        {tab === 'translation' && (
                                            <SavedMediaPreview
                                                items={
                                                    selected.previewResources
                                                }
                                            />
                                        )}
                                        {current?.content && (
                                            <TeachingSummary
                                                content={current.content}
                                            />
                                        )}
                                        <Button
                                            size="sm"
                                            onClick={() => setTab('content')}
                                        >
                                            {t('Edit')}
                                        </Button>
                                    </div>
                                </div>
                            )}
                        {locale !== selected.sourceLocale &&
                            selected.source && (
                                <div className="learning-actions">
                                    <Button
                                        onClick={() => {
                                            form.setData({
                                                locale,
                                                revision:
                                                    current?.revision ?? 0,
                                                title: selected.source!.title,
                                                notes: selected.source!.notes,
                                                content:
                                                    selected.source!.content ??
                                                    emptyContent,
                                            });
                                            setTab('content');
                                        }}
                                    >
                                        {t('Copy source for translation')}
                                    </Button>
                                </div>
                            )}
                    </Panel>
                </div>
            </div>
            <AuthorInspector
                selected={selected}
                locale={locale}
                content={form.data.content}
                onChange={(content) => form.setData('content', content)}
                section={tab}
                openTeaching={() => setTab('teaching')}
                openResources={() => setTab('resources')}
            />
        </div>
    );
}
