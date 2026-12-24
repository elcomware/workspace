import { useT } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { Hash, RotateCcw, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox, StatusChip } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { PatternChips } from './NumberingColumns';
import {
    expandPattern,
    insertableTokens,
    patternProblem,
    RESETS,
    resetName,
    type NumberingEntity,
    type NumberingSample,
    type Scheme,
} from './numbering-helpers';

function previewFor(
    scheme: Scheme,
    pattern: string,
    reset: string,
    startAt: number,
    entity: NumberingEntity | undefined,
    sample: NumberingSample | null,
): string {
    if (
        !sample ||
        ((reset === 'fiscal_year' || pattern.includes('{FY}')) &&
            sample.year === null)
    )
        return '—';
    const sameScope =
        scheme.document_type !== 'project' ||
        scheme.pattern.includes('{SCOPE}') === pattern.includes('{SCOPE}');
    const sequence =
        reset === scheme.reset &&
        sameScope &&
        (scheme.used || startAt === scheme.start_at)
            ? (sample.sequence ?? startAt)
            : startAt;
    return expandPattern(
        pattern,
        sequence,
        sample.date,
        sample.year ?? 0,
        entity?.code ?? '',
        scheme.scope_label ? 'ABC' : '',
    );
}

export function NumberingEditPanel({
    scheme,
    schemes,
    entities,
    canEdit,
    base,
    onCreated,
}: {
    scheme: Scheme;
    schemes: Scheme[];
    entities: NumberingEntity[];
    canEdit: boolean;
    base: string;
    onCreated: (documentType: string, legalEntityId: number) => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const input = useRef<HTMLInputElement>(null);
    const [pattern, setPattern] = useState(scheme.pattern);
    const [reset, setReset] = useState(scheme.reset);
    const [startAt, setStartAt] = useState(String(scheme.start_at));
    const [entityChoice, setEntityChoice] = useState('');
    const [saving, setSaving] = useState(false);
    const [serverError, setServerError] = useState<string | null>(null);

    const startNumber = Math.max(1, Number(startAt) || 1);
    const problem = patternProblem(t, pattern, reset);
    const changed =
        pattern !== scheme.pattern ||
        reset !== scheme.reset ||
        startNumber !== scheme.start_at;

    const previewEntity =
        scheme.legal_entity_id === null
            ? entities.find((entity) => entity.is_primary)
            : entities.find((entity) => entity.id === scheme.legal_entity_id);
    const later =
        reset === 'fiscal_year'
            ? scheme.samples.fiscal
            : scheme.samples.calendar;
    const today = previewFor(
        scheme,
        pattern,
        reset,
        startNumber,
        previewEntity,
        scheme.samples.today,
    );
    const nextYear = previewFor(
        scheme,
        pattern,
        reset,
        startNumber,
        previewEntity,
        later,
    );

    const taken = new Set(
        schemes
            .filter(
                (s) =>
                    s.document_type === scheme.document_type &&
                    s.legal_entity_id !== null,
            )
            .map((s) => s.legal_entity_id),
    );
    const freeEntities = entities.filter((e) => !taken.has(e.id));

    function insert(token: string) {
        const field = input.current;
        const start = field?.selectionStart ?? pattern.length;
        const end = field?.selectionEnd ?? pattern.length;
        const next = pattern.slice(0, start) + token + pattern.slice(end);
        setPattern(next);
        window.requestAnimationFrame(() => {
            field?.focus();
            field?.setSelectionRange(
                start + token.length,
                start + token.length,
            );
        });
    }

    function save(entityId: number | null, values = { pattern, reset }) {
        setSaving(true);
        setServerError(null);
        router.put(
            `${base}/numbering/${scheme.document_type}`,
            {
                pattern: values.pattern,
                reset: values.reset,
                start_at: startNumber,
                legal_entity_id: entityId,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    if (
                        entityId !== null &&
                        entityId !== scheme.legal_entity_id
                    ) {
                        onCreated(scheme.document_type, entityId);
                    }
                },
                onError: (errors) =>
                    setServerError(
                        Object.values(errors)[0] ?? t('Could not save.'),
                    ),
                onFinish: () => setSaving(false),
            },
        );
    }

    function restore() {
        setSaving(true);
        router.delete(`${base}/numbering/${scheme.document_type}`, {
            data: { legal_entity_id: scheme.legal_entity_id },
            preserveScroll: true,
            onFinish: () => setSaving(false),
        });
    }

    const isOverride = scheme.legal_entity_id !== null;
    const appliesTo = scheme.legal_entity_name ?? t('The whole organisation');

    return (
        <Panel className="nm-stack">
            <div className="nm-head">
                <span className="v-icon-tile is-sm">
                    <Hash size={16} />
                </span>
                <div>
                    <h2>{scheme.label}</h2>
                    <p className="nm-muted">{appliesTo}</p>
                </div>
                {scheme.is_default && !isOverride && (
                    <StatusChip
                        label={t('Pattern status')}
                        value={t('Ready-made')}
                        className="nm-chip"
                    />
                )}
            </div>

            <div className="nm-fields">
                <div className="nm-field nm-wide">
                    <span>
                        {t('Pattern (advanced)')}{' '}
                        <HelpTip label={t('Pattern')}>
                            {t(
                                'Letters, digits and the signs - / . _ are copied as typed. The coloured parts change for every record.',
                            )}
                        </HelpTip>
                    </span>
                    {canEdit ? (
                        <>
                            <PatternChips
                                pattern={pattern}
                                scopeLabel={scheme.scope_label}
                            />
                            <input
                                ref={input}
                                className="nm-input"
                                aria-label={t('Pattern (advanced)')}
                                value={pattern}
                                maxLength={80}
                                spellCheck={false}
                                onChange={(e) => setPattern(e.target.value)}
                            />
                            <span
                                className="nm-tokens"
                                role="group"
                                aria-label={t('Add a part')}
                            >
                                {insertableTokens(t, scheme.scope_label).map(
                                    (t) => (
                                        <Button
                                            key={t.token}
                                            size="sm"
                                            onClick={() => insert(t.token)}
                                        >
                                            + {t.label}
                                        </Button>
                                    ),
                                )}
                            </span>
                        </>
                    ) : (
                        <PatternChips
                            pattern={scheme.pattern}
                            scopeLabel={scheme.scope_label}
                        />
                    )}
                    {problem && canEdit && (
                        <span className="nm-error" role="alert">
                            {problem}
                        </span>
                    )}
                </div>

                <div className="nm-field">
                    <span>{t('Numbers start again')}</span>
                    {canEdit ? (
                        <Combobox
                            label={t('Numbers start again')}
                            value={reset}
                            options={RESETS.map((option) => ({
                                ...option,
                                label: t(option.label),
                            }))}
                            onChange={setReset}
                        />
                    ) : (
                        <span className="nm-value">
                            {t(resetName(scheme.reset))}
                        </span>
                    )}
                </div>

                <div className="nm-field">
                    <span>{t('First number')}</span>
                    {canEdit ? (
                        <input
                            className="nm-input"
                            aria-label={t('First number')}
                            type="number"
                            min={1}
                            max={99999999}
                            value={startAt}
                            disabled={scheme.used}
                            onChange={(e) => setStartAt(e.target.value)}
                        />
                    ) : (
                        <span className="nm-value">{scheme.start_at}</span>
                    )}
                    {scheme.used && (
                        <span className="nm-muted">
                            {t('Locked: a number has already been used.')}
                        </span>
                    )}
                </div>
            </div>

            <div className="nm-preview" aria-live="polite">
                <div>
                    <span className="nm-muted">{t('Next number today')}</span>
                    <strong>{today}</strong>
                </div>
                <div>
                    <span className="nm-muted">
                        {later
                            ? t('On :date', { date: f.date(later.date) })
                            : t('Next fiscal year')}
                    </span>
                    <strong>{nextYear}</strong>
                </div>
                {scheme.legal_entity_id === null &&
                    previewEntity &&
                    (reset === 'fiscal_year' ||
                        pattern.includes('{FY}') ||
                        pattern.includes('{ENTITY}')) && (
                        <span className="nm-muted nm-wide">
                            {t('Example for :entity', {
                                entity: previewEntity.name,
                            })}
                        </span>
                    )}
                {(today === '—' || nextYear === '—') && (
                    <span className="nm-muted nm-wide">
                        {t(
                            'No accounting year is recorded for this reference date.',
                        )}
                    </span>
                )}
                {scheme.scope_label && (
                    <span className="nm-muted nm-wide">
                        {t('Example with :scope ABC.', {
                            scope: scheme.scope_label.toLowerCase(),
                        })}
                    </span>
                )}
            </div>

            {canEdit ? (
                <>
                    <div className="nm-actions">
                        <Button
                            variant="primary"
                            loading={saving}
                            disabled={!changed || problem !== null}
                            onClick={() => save(scheme.legal_entity_id)}
                        >
                            {t('Save pattern')}
                        </Button>
                        {isOverride ? (
                            <Button variant="ghost" onClick={restore}>
                                <Trash2 size={14} />
                                {t('Use the organisation pattern')}
                            </Button>
                        ) : (
                            !scheme.is_default && (
                                <Button variant="ghost" onClick={restore}>
                                    <RotateCcw size={14} />
                                    {t('Restore default')}
                                </Button>
                            )
                        )}
                    </div>
                    <p className="nm-muted">
                        {t(
                            'New records will use this pattern. Existing references stay as they are.',
                        )}
                    </p>
                    {serverError && (
                        <p className="nm-error" role="alert">
                            {serverError}
                        </p>
                    )}
                </>
            ) : (
                <p className="nm-muted">
                    {t(
                        'Only people who manage the organisation can change patterns.',
                    )}
                </p>
            )}

            {canEdit &&
                scheme.per_entity &&
                !isOverride &&
                freeEntities.length > 0 && (
                    <div className="nm-override">
                        <span className="nm-field-title">
                            {t('Own pattern for a legal entity')}
                        </span>
                        <div className="nm-override-row">
                            <Combobox
                                label={t('Legal entity')}
                                value={entityChoice}
                                placeholder={t('Choose an entity')}
                                options={freeEntities.map((e) => ({
                                    value: String(e.id),
                                    label: `${e.name} (${e.code})`,
                                }))}
                                onChange={setEntityChoice}
                            />
                            <Button
                                disabled={entityChoice === '' || changed}
                                onClick={() =>
                                    save(Number(entityChoice), {
                                        pattern: scheme.pattern,
                                        reset: scheme.reset,
                                    })
                                }
                            >
                                {t('Add entity pattern')}
                            </Button>
                        </div>
                        <p className="nm-muted">
                            {t(
                                'The entity starts with the organisation pattern, and you can then change it. Save any change above first.',
                            )}
                        </p>
                    </div>
                )}
        </Panel>
    );
}
