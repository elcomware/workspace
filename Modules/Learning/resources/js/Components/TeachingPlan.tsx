import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { msg, useT } from '@/lib/i18n';
import { Plus, Trash2 } from 'lucide-react';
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

export function LessonResources({
    content,
    onChange,
}: {
    content: TeachingContent;
    onChange: (content: TeachingContent) => void;
}) {
    const { t } = useT();
    return (
        <div className="learning-form">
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
