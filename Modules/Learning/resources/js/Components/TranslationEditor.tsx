import { Button } from '@/components/design-system/Button';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { Panel } from '@/components/design-system/Panel';
import { TabList } from '@/components/design-system/TabList';
import { useT } from '@/lib/i18n';
import { router, useForm } from '@inertiajs/react';
import { useEffect, useId, useRef, useState } from 'react';
import { kindLabels, stateLabels } from './labels';
import type { Selected } from './types';

export function TranslationEditor({
    selected,
    locale,
    base,
    onDirtyChange,
}: {
    selected: Selected;
    locale: string;
    base: string;
    onDirtyChange: (dirty: boolean) => void;
}) {
    const { t } = useT();
    const titleId = useId(),
        notesId = useId();
    const [tab, setTab] = useState<'content' | 'translation'>('content');
    const form = useForm({
        locale,
        title: selected.translation?.title ?? '',
        notes: selected.translation?.notes ?? '',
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
    return (
        <div className="ew-tab-frame">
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
                    description={t(stateLabels[current?.state ?? 'missing'])}
                >
                    <form
                        className="learning-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.put(
                                base + '/nodes/' + selected.id + '/translation',
                                { preserveScroll: true },
                            );
                        }}
                    >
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
                        <div className="learning-field">
                            <label htmlFor={notesId}>
                                {t('Learning notes')}
                            </label>
                            <textarea
                                id={notesId}
                                rows={12}
                                value={form.data.notes}
                                onChange={(e) =>
                                    form.setData('notes', e.target.value)
                                }
                                maxLength={16000}
                            />
                        </div>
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
                    <ul className="learning-list">
                        {selected.statuses.map((row) => (
                            <li key={row.locale}>
                                <strong>{row.locale.toUpperCase()}</strong>
                                <span>
                                    {t(
                                        stateLabels[row.state] ??
                                            stateLabels.missing,
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                    {selected.source && locale !== selected.sourceLocale && (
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
                                <p>{selected.source.notes}</p>
                            </div>
                            <div className="learning-source" lang={locale}>
                                <strong>
                                    {t('Content')} · {locale.toUpperCase()}
                                </strong>
                                <h3>
                                    {current?.title ?? t('Missing translation')}
                                </h3>
                                <p>{current?.notes}</p>
                                <Button
                                    size="sm"
                                    onClick={() => setTab('content')}
                                >
                                    {t('Edit')}
                                </Button>
                            </div>
                        </div>
                    )}
                    {locale !== selected.sourceLocale && selected.source && (
                        <div className="learning-actions">
                            <Button
                                onClick={() => {
                                    form.setData({
                                        locale,
                                        revision: current?.revision ?? 0,
                                        title: selected.source!.title,
                                        notes: selected.source!.notes,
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
    );
}
