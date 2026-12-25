import { useState } from 'react';
import { MediaPicker } from '@/components/design-system/MediaPicker';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { msg, useT } from '@/lib/i18n';
import { Plus, Trash2, FileText, ExternalLink } from 'lucide-react';
import type { TeachingContent } from './types';

const levels = {
    remember: msg('Remember'),
    understand: msg('Understand'),
    apply: msg('Apply'),
    analyse: msg('Analyse'),
    evaluate: msg('Evaluate'),
    create: msg('Create'),
};
const stages = {
    diagnose: msg('Diagnose'),
    teach: msg('Teach'),
    practice: msg('Practise'),
    check: msg('Check understanding'),
    demonstrate: msg('Demonstrate'),
};
const resourceKinds = {
    document: msg('Document'),
    video: msg('Video'),
    audio: msg('Audio'),
    website: msg('Website'),
    worksheet: msg('Worksheet'),
};

export function TeachingPlan({
    content,
    onChange,
}: {
    content: TeachingContent;
    onChange: (value: TeachingContent) => void;
}) {
    const { t } = useT();
    return (
        <div className="learning-form">
            <h3>{t('Learning outcomes')}</h3>
            <p className="learning-hint">
                {t('What should the learner be able to do?')}
            </p>
            {content.outcomes.map((row, index) => (
                <div className="learning-plan-row" key={index}>
                    <Combobox
                        label={t('Bloom level')}
                        value={row.level}
                        options={Object.entries(levels).map(
                            ([value, label]) => ({ value, label: t(label) }),
                        )}
                        onChange={(level) =>
                            onChange({
                                ...content,
                                outcomes: content.outcomes.map((item, i) =>
                                    i === index ? { ...item, level } : item,
                                ),
                            })
                        }
                    />
                    <input
                        aria-label={t('Learning outcome')}
                        maxLength={500}
                        value={row.text}
                        onChange={(e) =>
                            onChange({
                                ...content,
                                outcomes: content.outcomes.map((item, i) =>
                                    i === index
                                        ? { ...item, text: e.target.value }
                                        : item,
                                ),
                            })
                        }
                    />
                    <Button
                        variant="icon"
                        aria-label={t('Remove outcome')}
                        onClick={() =>
                            onChange({
                                ...content,
                                outcomes: content.outcomes.filter(
                                    (_, i) => i !== index,
                                ),
                            })
                        }
                    >
                        <Trash2 size={15} />
                    </Button>
                </div>
            ))}
            <div>
                <Button
                    size="sm"
                    disabled={content.outcomes.length >= 20}
                    onClick={() =>
                        onChange({
                            ...content,
                            outcomes: [
                                ...content.outcomes,
                                { level: 'apply', text: '' },
                            ],
                        })
                    }
                >
                    <Plus size={15} />
                    {t('Add outcome')}
                </Button>
            </div>
            <h3>{t('Teaching sequence')}</h3>
            <p className="learning-hint">
                {t(
                    'Plan diagnosis, teaching, practice and evidence in the order you need.',
                )}
            </p>
            {content.activities.map((row, index) => (
                <div className="learning-plan-activity" key={index}>
                    <div className="learning-plan-row">
                        <Combobox
                            label={t('Teaching stage')}
                            value={row.stage}
                            options={Object.entries(stages).map(
                                ([value, label]) => ({
                                    value,
                                    label: t(label),
                                }),
                            )}
                            onChange={(stage) =>
                                onChange({
                                    ...content,
                                    activities: content.activities.map(
                                        (item, i) =>
                                            i === index
                                                ? { ...item, stage }
                                                : item,
                                    ),
                                })
                            }
                        />
                        <label className="learning-duration">
                            {t('Minutes')}
                            <input
                                type="number"
                                min={1}
                                max={480}
                                value={row.minutes}
                                onChange={(e) =>
                                    onChange({
                                        ...content,
                                        activities: content.activities.map(
                                            (item, i) =>
                                                i === index
                                                    ? {
                                                          ...item,
                                                          minutes: Number(
                                                              e.target.value,
                                                          ),
                                                      }
                                                    : item,
                                        ),
                                    })
                                }
                            />
                        </label>
                        <Button
                            variant="icon"
                            aria-label={t('Remove activity')}
                            onClick={() =>
                                onChange({
                                    ...content,
                                    activities: content.activities.filter(
                                        (_, i) => i !== index,
                                    ),
                                })
                            }
                        >
                            <Trash2 size={15} />
                        </Button>
                    </div>
                    <textarea
                        aria-label={t('Teaching activity')}
                        rows={3}
                        maxLength={1000}
                        value={row.text}
                        onChange={(e) =>
                            onChange({
                                ...content,
                                activities: content.activities.map((item, i) =>
                                    i === index
                                        ? { ...item, text: e.target.value }
                                        : item,
                                ),
                            })
                        }
                    />
                </div>
            ))}
            <div>
                <Button
                    size="sm"
                    disabled={content.activities.length >= 30}
                    onClick={() =>
                        onChange({
                            ...content,
                            activities: [
                                ...content.activities,
                                { stage: 'teach', minutes: 15, text: '' },
                            ],
                        })
                    }
                >
                    <Plus size={15} />
                    {t('Add activity')}
                </Button>
            </div>
        </div>
    );
}

export function CourseCover({
    content,
    onChange,
    mediaLibrary,
}: {
    content: TeachingContent;
    onChange: (value: TeachingContent) => void;
    mediaLibrary: number | null;
}) {
    const { t } = useT();
    const [open, setOpen] = useState(false);
    return (
        <section className="learning-form learning-cover-editor">
            <h3>{t('Cover image')}</h3>
            <div className="learning-toolbar">
                {content.cover && <strong>{content.cover.title}</strong>}
                <Button
                    size="sm"
                    disabled={!mediaLibrary}
                    onClick={() => setOpen(true)}
                >
                    {t('Choose cover image')}
                </Button>
                {content.cover && (
                    <Button
                        size="sm"
                        onClick={() => onChange({ ...content, cover: null })}
                    >
                        {t('Remove')}
                    </Button>
                )}
            </div>
            {mediaLibrary && (
                <MediaPicker
                    open={open}
                    onClose={() => setOpen(false)}
                    spaceKey="learning"
                    libraryId={mediaLibrary}
                    modern
                    accept="image"
                    title={t('Choose cover image')}
                    onSelect={(items) => {
                        const item = items[0];
                        if (item && item.library_id === mediaLibrary)
                            onChange({
                                ...content,
                                cover: { item_id: item.id, title: item.title },
                            });
                        setOpen(false);
                    }}
                />
            )}
        </section>
    );
}

export function LessonResources({
    content,
    onChange,
    mediaLibrary,
    canPrepareMedia,
    prepareMedia,
    dirty,
}: {
    content: TeachingContent;
    onChange: (content: TeachingContent) => void;
    mediaLibrary: number | null;
    canPrepareMedia: boolean;
    prepareMedia: () => void;
    dirty: boolean;
}) {
    const { t } = useT();
    const [picker, setPicker] = useState(false);
    const native = content.native_resources ?? [];
    const updateNative = (
        index: number,
        values: Partial<(typeof native)[number]>,
    ) =>
        onChange({
            ...content,
            native_resources: native.map((item, i) =>
                i === index ? { ...item, ...values } : item,
            ),
        });
    return (
        <div className="learning-form">
            <h3>{t('Private learning files')}</h3>
            {mediaLibrary ? (
                <>
                    <div className="learning-toolbar">
                        <Button
                            size="sm"
                            disabled={native.length >= 20}
                            onClick={() => setPicker(true)}
                        >
                            <Plus size={15} />
                            {t('Choose learning file')}
                        </Button>
                        <a
                            className="learning-link"
                            href={'/media/' + mediaLibrary}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            {t('Open media library')} <ExternalLink size={14} />
                        </a>
                    </div>
                    <MediaPicker
                        open={picker}
                        onClose={() => setPicker(false)}
                        spaceKey="learning"
                        libraryId={mediaLibrary}
                        modern
                        title={t('Choose learning file')}
                        onSelect={(items) => {
                            const item = items[0];
                            if (
                                item &&
                                item.library_id === mediaLibrary &&
                                !native.some((x) => x.item_id === item.id)
                            )
                                onChange({
                                    ...content,
                                    native_resources: [
                                        ...native,
                                        { item_id: item.id, title: item.title },
                                    ],
                                });
                            setPicker(false);
                        }}
                    />
                </>
            ) : (
                <>
                    <p className="learning-hint">
                        {t(
                            'A private learning media space is required for stored files.',
                        )}
                    </p>
                    {canPrepareMedia && (
                        <div>
                            <Button
                                size="sm"
                                disabled={dirty}
                                onClick={prepareMedia}
                            >
                                {t('Prepare learning media')}
                            </Button>
                        </div>
                    )}
                </>
            )}
            {native.map((row, index) => (
                <div className="learning-plan-activity" key={row.item_id}>
                    <div className="learning-native-row">
                        <FileText size={17} />
                        <input
                            aria-label={t('Resource title')}
                            maxLength={180}
                            value={row.title}
                            onChange={(e) =>
                                updateNative(index, { title: e.target.value })
                            }
                        />
                        <Button
                            variant="icon"
                            aria-label={t('Remove resource')}
                            onClick={() =>
                                onChange({
                                    ...content,
                                    native_resources: native.filter(
                                        (_, i) => i !== index,
                                    ),
                                })
                            }
                        >
                            <Trash2 size={15} />
                        </Button>
                    </div>
                    <label>
                        {t('Caption')}
                        <input
                            maxLength={500}
                            value={row.caption ?? ''}
                            onChange={(e) =>
                                updateNative(index, { caption: e.target.value })
                            }
                        />
                    </label>
                    <label>
                        {t('Transcript')}
                        <textarea
                            rows={3}
                            maxLength={16000}
                            value={row.transcript ?? ''}
                            onChange={(e) =>
                                updateNative(index, {
                                    transcript: e.target.value,
                                })
                            }
                        />
                    </label>
                </div>
            ))}
            <h3>{t('External resources')}</h3>
            <p className="learning-hint">
                {t(
                    'Add approved external learning resources. Links are opened by the learner, not fetched by the server.',
                )}
            </p>
            {content.resources.map((row, index) => (
                <div className="learning-plan-activity" key={index}>
                    <div className="learning-plan-row">
                        <Combobox
                            label={t('Resource type')}
                            value={row.kind}
                            options={Object.entries(resourceKinds).map(
                                ([value, label]) => ({
                                    value,
                                    label: t(label),
                                }),
                            )}
                            onChange={(kind) =>
                                onChange({
                                    ...content,
                                    resources: content.resources.map(
                                        (item, i) =>
                                            i === index
                                                ? { ...item, kind }
                                                : item,
                                    ),
                                })
                            }
                        />
                        <input
                            aria-label={t('Resource title')}
                            maxLength={180}
                            value={row.title}
                            onChange={(e) =>
                                onChange({
                                    ...content,
                                    resources: content.resources.map(
                                        (item, i) =>
                                            i === index
                                                ? {
                                                      ...item,
                                                      title: e.target.value,
                                                  }
                                                : item,
                                    ),
                                })
                            }
                        />
                        <Button
                            variant="icon"
                            aria-label={t('Remove resource')}
                            onClick={() =>
                                onChange({
                                    ...content,
                                    resources: content.resources.filter(
                                        (_, i) => i !== index,
                                    ),
                                })
                            }
                        >
                            <Trash2 size={15} />
                        </Button>
                    </div>
                    <input
                        aria-label={t('Resource URL')}
                        type="url"
                        maxLength={1500}
                        value={row.url}
                        placeholder="https://"
                        onChange={(e) =>
                            onChange({
                                ...content,
                                resources: content.resources.map((item, i) =>
                                    i === index
                                        ? { ...item, url: e.target.value }
                                        : item,
                                ),
                            })
                        }
                    />
                </div>
            ))}
            <div>
                <Button
                    size="sm"
                    disabled={content.resources.length >= 20}
                    onClick={() =>
                        onChange({
                            ...content,
                            resources: [
                                ...content.resources,
                                { kind: 'document', title: '', url: '' },
                            ],
                        })
                    }
                >
                    <Plus size={15} />
                    {t('Add resource')}
                </Button>
            </div>
        </div>
    );
}

export function TeachingSummary({ content }: { content: TeachingContent }) {
    const { t } = useT();
    return (
        <div className="learning-form">
            {content.outcomes.length > 0 && (
                <div>
                    <strong>{t('Learning outcomes')}</strong>
                    <ul>
                        {content.outcomes.map((r, i) => (
                            <li key={i}>
                                {t(levels[r.level as keyof typeof levels])}:{' '}
                                {r.text}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            {content.activities.length > 0 && (
                <div>
                    <strong>{t('Teaching sequence')}</strong>
                    <ol>
                        {content.activities.map((r, i) => (
                            <li key={i}>
                                {t(stages[r.stage as keyof typeof stages])} ·{' '}
                                {r.minutes} {t('Minutes')}: {r.text}
                            </li>
                        ))}
                    </ol>
                </div>
            )}
            {(content.native_resources?.length ?? 0) > 0 && (
                <div>
                    <strong>{t('Private learning files')}</strong>
                    <ul>
                        {content.native_resources!.map((row) => (
                            <li key={row.item_id}>
                                {row.title}
                                {row.caption && <p>{row.caption}</p>}
                                {row.transcript && <p>{row.transcript}</p>}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            {content.resources.length > 0 && (
                <div>
                    <strong>{t('Resources')}</strong>
                    <ul>
                        {content.resources.map((r, i) => (
                            <li key={i}>
                                {t(
                                    resourceKinds[
                                        r.kind as keyof typeof resourceKinds
                                    ],
                                )}
                                : {r.title}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </div>
    );
}
