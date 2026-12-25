import { useState } from 'react';
import { Panel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import {
    Target,
    Clock3,
    BookOpen,
    Plus,
    X,
    Globe2,
    FileText,
    ClipboardCheck,
    LockKeyhole,
} from 'lucide-react';
import { useT } from '@/lib/i18n';
import { stateLabels } from './labels';
import type { Selected, TeachingContent } from './types';

export function AuthorInspector({
    selected,
    content,
    locale,
    onChange,
    section,
    openTeaching,
    openResources,
}: {
    selected: Selected;
    content: TeachingContent;
    locale: string;
    onChange: (content: TeachingContent) => void;
    section: string;
    openTeaching: () => void;
    openResources: () => void;
}) {
    const { t } = useT(),
        [competency, setCompetency] = useState('');
    const settings = content.settings ?? {},
        tags = settings.competencies ?? [],
        elapsed = content.activities.reduce((n, a) => n + a.minutes, 0);
    const update = (patch: NonNullable<TeachingContent['settings']>) =>
        onChange({ ...content, settings: { ...settings, ...patch } });
    const policy =
        locale === selected.sourceLocale
            ? settings
            : (selected.source?.content?.settings ?? {});
    const prerequisites = policy.prerequisites ?? [];
    const sourceEditable = locale === selected.sourceLocale;
    const add = () => {
        const value = competency.trim();
        if (
            value &&
            tags.length < 12 &&
            !tags.some((tag) => tag.toLowerCase() === value.toLowerCase())
        ) {
            update({ competencies: [...tags, value] });
            setCompetency('');
        }
    };
    const frameworks = [
        { value: '', label: t('Not set') },
        { value: 'test_teach_test', label: t('Test–teach–test') },
        { value: 'bloom', label: t('Bloom’s taxonomy') },
        { value: 'inquiry', label: t('Inquiry-based learning') },
        { value: 'direct', label: t('Direct instruction') },
        { value: 'workshop', label: t('Practical workshop') },
        { value: 'custom', label: t('Custom') },
    ];
    return (
        <aside className="learning-author-inspector">
            {section !== 'translation' && (
                <>
                    <Panel
                        title={
                            <span className="learning-author-panel-title">
                                <BookOpen size={16} />
                                {t(
                                    selected.kind === 'lesson'
                                        ? 'Lesson settings'
                                        : 'Learning design',
                                )}
                            </span>
                        }
                        className="learning-inspector-card"
                    >
                        <Combobox
                            label={t('Instructional framework')}
                            value={settings.framework ?? ''}
                            options={frameworks}
                            onChange={(value) =>
                                update({ framework: value || null })
                            }
                        />
                        <label className="learning-inspector-label">
                            <span>
                                <Clock3 size={14} />
                                {t('Estimated duration')}{' '}
                                <HelpTip label={t('Estimated duration')}>
                                    {t(
                                        'Leave blank to total the planned teaching activities.',
                                    )}
                                </HelpTip>
                            </span>
                            <div className="learning-duration-field">
                                <input
                                    type="number"
                                    min={1}
                                    max={480}
                                    value={settings.duration_minutes ?? ''}
                                    placeholder={
                                        elapsed ? String(elapsed) : '—'
                                    }
                                    onChange={(e) =>
                                        update({
                                            duration_minutes:
                                                e.target.value === ''
                                                    ? null
                                                    : Number(e.target.value),
                                        })
                                    }
                                />
                                <small>{t('min')}</small>
                            </div>
                        </label>
                        {elapsed > 0 && (
                            <small>
                                {t('Planned activity minutes')}: {elapsed}
                            </small>
                        )}
                    </Panel>
                    {selected.kind === 'lesson' && (
                        <Panel
                            title={
                                <span className="learning-author-panel-title">
                                    <LockKeyhole size={16} />
                                    {t('Lesson access')}
                                </span>
                            }
                            className="learning-inspector-card"
                        >
                            <label className="learning-inspector-label">
                                <span>{t('Lesson type')}</span>
                                <Combobox
                                    label={t('Lesson type')}
                                    value={
                                        policy.required === false
                                            ? 'optional'
                                            : 'required'
                                    }
                                    options={[
                                        {
                                            value: 'required',
                                            label: t('Required lesson'),
                                        },
                                        {
                                            value: 'optional',
                                            label: t('Optional lesson'),
                                        },
                                    ]}
                                    disabled={!sourceEditable}
                                    onChange={(value) =>
                                        update({
                                            required: value === 'required',
                                        })
                                    }
                                />
                            </label>
                            <span className="learning-inspector-label learning-inspector-inline">
                                {t('Prerequisites')}{' '}
                                <HelpTip label={t('Prerequisites')}>
                                    {t(
                                        'Complete earlier required lessons before this lesson unlocks.',
                                    )}
                                </HelpTip>
                            </span>
                            {prerequisites.length === 0 ? (
                                <small>{t('No prerequisites')}</small>
                            ) : (
                                <div className="learning-competency-tags">
                                    {prerequisites.map((id) => (
                                        <span key={id}>
                                            {selected.prerequisiteChoices.find(
                                                (row) => row.id === id,
                                            )?.title ?? t('Lesson') + ' ' + id}
                                            {sourceEditable && (
                                                <button
                                                    type="button"
                                                    aria-label={t(
                                                        'Remove prerequisite',
                                                    )}
                                                    onClick={() =>
                                                        update({
                                                            prerequisites:
                                                                prerequisites.filter(
                                                                    (value) =>
                                                                        value !==
                                                                        id,
                                                                ),
                                                        })
                                                    }
                                                >
                                                    <X size={13} />
                                                </button>
                                            )}
                                        </span>
                                    ))}
                                </div>
                            )}
                            {sourceEditable && (
                                <Combobox
                                    label={t('Add prerequisite')}
                                    value=""
                                    options={[
                                        {
                                            value: '',
                                            label: t('Choose earlier lesson'),
                                        },
                                        ...selected.prerequisiteChoices
                                            .filter(
                                                (row) =>
                                                    !prerequisites.includes(
                                                        row.id,
                                                    ),
                                            )
                                            .map((row) => ({
                                                value: String(row.id),
                                                label:
                                                    row.title ??
                                                    t('Lesson') + ' ' + row.id,
                                            })),
                                    ]}
                                    disabled={
                                        prerequisites.length >= 20 ||
                                        selected.prerequisiteChoices.every(
                                            (row) =>
                                                prerequisites.includes(row.id),
                                        )
                                    }
                                    onChange={(value) => {
                                        if (value)
                                            update({
                                                prerequisites: [
                                                    ...prerequisites,
                                                    Number(value),
                                                ],
                                            });
                                    }}
                                />
                            )}
                            {!sourceEditable && (
                                <small>
                                    {t(
                                        'Edit shared lesson access in the source language.',
                                    )}
                                </small>
                            )}
                        </Panel>
                    )}
                    <Panel
                        title={
                            <span className="learning-author-panel-title">
                                <Target size={16} />
                                {t('Learning outcomes')} (
                                {content.outcomes.length})
                            </span>
                        }
                        className="learning-inspector-card"
                    >
                        {content.outcomes.length > 0 ? (
                            <ul className="learning-inspector-outcomes">
                                {content.outcomes.map((r, i) => (
                                    <li key={i}>
                                        {r.text || t('Learning outcome')}
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="learning-hint">
                                {t('No learning outcomes yet.')}
                            </p>
                        )}
                        <Button size="sm" onClick={openTeaching}>
                            {t('Edit teaching plan')}
                        </Button>
                    </Panel>
                    <Panel
                        title={
                            <span className="learning-author-panel-title">
                                <ClipboardCheck size={16} />
                                {t('Competency tags')}
                            </span>
                        }
                        className="learning-inspector-card"
                    >
                        <div className="learning-competency-tags">
                            {tags.map((tag) => (
                                <span key={tag}>
                                    {tag}
                                    <button
                                        type="button"
                                        aria-label={t('Remove') + ': ' + tag}
                                        onClick={() =>
                                            update({
                                                competencies: tags.filter(
                                                    (v) => v !== tag,
                                                ),
                                            })
                                        }
                                    >
                                        <X size={13} />
                                    </button>
                                </span>
                            ))}
                        </div>
                        <div className="learning-competency-add">
                            <input
                                aria-label={t('Competency tag')}
                                placeholder={t('Add a competency')}
                                value={competency}
                                maxLength={100}
                                onChange={(e) => setCompetency(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        e.preventDefault();
                                        add();
                                    }
                                }}
                            />
                            <Button
                                size="sm"
                                disabled={
                                    !competency.trim() || tags.length >= 12
                                }
                                onClick={add}
                                aria-label={t('Add a competency')}
                            >
                                <Plus size={15} />
                            </Button>
                        </div>
                        <small>
                            {t(
                                'Author-defined labels for this learning content.',
                            )}
                        </small>
                    </Panel>
                </>
            )}
            <Panel
                title={
                    <span className="learning-author-panel-title">
                        <Globe2 size={16} />
                        {t('Translation status')}
                    </span>
                }
                className="learning-inspector-card"
            >
                {selected.statuses.map((s) => (
                    <div
                        key={s.locale}
                        className="learning-inspector-translation"
                        data-current={s.locale === locale}
                    >
                        <strong>{s.locale.toUpperCase()}</strong>
                        <span>
                            {t(stateLabels[s.state] ?? stateLabels.missing)}
                        </span>
                    </div>
                ))}
                {!selected.statuses.some((r) => r.locale === locale) && (
                    <div
                        className="learning-inspector-translation"
                        data-current="true"
                    >
                        <strong>{locale.toUpperCase()}</strong>
                        <span>{t('Missing')}</span>
                    </div>
                )}
            </Panel>
            <Panel
                title={
                    <span className="learning-author-panel-title">
                        <FileText size={16} />
                        {t('Resources')}
                    </span>
                }
                className="learning-inspector-card"
            >
                <div className="learning-inspector-translation">
                    <span>{t('Private learning files')}</span>
                    <strong>{content.native_resources?.length ?? 0}</strong>
                </div>
                <div className="learning-inspector-translation">
                    <span>{t('External resources')}</span>
                    <strong>{content.resources.length}</strong>
                </div>
                <div className="learning-inspector-translation">
                    <span>{t('Timed captions')}</span>
                    <strong>
                        {content.native_resources?.reduce(
                            (n, r) => n + (r.captions?.length ?? 0),
                            0,
                        ) ?? 0}
                    </strong>
                </div>
                <Button size="sm" onClick={openResources}>
                    {t('Edit resources')}
                </Button>
            </Panel>
        </aside>
    );
}
