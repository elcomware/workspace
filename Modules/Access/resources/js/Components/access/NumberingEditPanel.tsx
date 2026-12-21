import { router } from '@inertiajs/react';
import { Hash, RotateCcw, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/components/v11/Button';
import { Combobox, StatusChip } from '@/components/v11/Controls';
import { HelpTip } from '@/components/v11/HelpTip';
import { Panel } from '@/components/v11/Panel';
import { useFormat } from '@/lib/format';
import { PatternChips } from './NumberingColumns';
import {
    expandPattern,
    fiscalYearOf,
    insertableTokens,
    patternProblem,
    RESETS,
    resetName,
    type NumberingEntity,
    type Scheme,
} from './numbering-helpers';

function previewFor(
    scheme: Scheme,
    pattern: string,
    reset: string,
    startAt: number,
    entities: NumberingEntity[],
    when: Date,
    nextYear: boolean,
): string {
    const entity =
        entities.find((e) => e.id === scheme.legal_entity_id) ??
        entities.find((e) => e.is_primary);
    const sequence = nextYear
        ? reset === 'never'
            ? scheme.next_sequence
            : startAt
        : reset === scheme.reset
          ? scheme.next_sequence
          : startAt;
    return expandPattern(
        pattern,
        sequence,
        when,
        fiscalYearOf(when, entity?.fiscal_year_start_month ?? 1),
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
    const f = useFormat();
    const input = useRef<HTMLInputElement>(null);
    const [pattern, setPattern] = useState(scheme.pattern);
    const [reset, setReset] = useState(scheme.reset);
    const [startAt, setStartAt] = useState(String(scheme.start_at));
    const [entityChoice, setEntityChoice] = useState('');
    const [saving, setSaving] = useState(false);
    const [serverError, setServerError] = useState<string | null>(null);

    const startNumber = Math.max(1, Number(startAt) || 1);
    const problem = patternProblem(pattern, reset);
    const changed =
        pattern !== scheme.pattern ||
        reset !== scheme.reset ||
        startNumber !== scheme.start_at;

    const now = new Date();
    const january = new Date(now.getFullYear() + 1, 0, 1);
    const today = previewFor(
        scheme,
        pattern,
        reset,
        startNumber,
        entities,
        now,
        false,
    );
    const nextYear = previewFor(
        scheme,
        pattern,
        reset,
        startNumber,
        entities,
        january,
        true,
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
                        Object.values(errors)[0] ?? 'Could not save.',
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
    const appliesTo = scheme.legal_entity_name ?? 'The whole organisation';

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
                        label="Pattern status"
                        value="Ready-made"
                        className="nm-chip"
                    />
                )}
            </div>

            <div className="nm-fields">
                <div className="nm-field nm-wide">
                    <span>
                        Pattern (advanced){' '}
                        <HelpTip label="Pattern">
                            Letters, digits and the signs - / . _ are copied as
                            typed. The coloured parts change for every record.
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
                                aria-label="Pattern (advanced)"
                                value={pattern}
                                maxLength={80}
                                spellCheck={false}
                                onChange={(e) => setPattern(e.target.value)}
                            />
                            <span
                                className="nm-tokens"
                                role="group"
                                aria-label="Add a part"
                            >
                                {insertableTokens(scheme.scope_label).map(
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
                    <span>Numbers start again</span>
                    {canEdit ? (
                        <Combobox
                            label="Numbers start again"
                            value={reset}
                            options={RESETS}
                            onChange={setReset}
                        />
                    ) : (
                        <span className="nm-value">
                            {resetName(scheme.reset)}
                        </span>
                    )}
                </div>

                <div className="nm-field">
                    <span>First number</span>
                    {canEdit ? (
                        <input
                            className="nm-input"
                            aria-label="First number"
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
                            Locked: a number has already been used.
                        </span>
                    )}
                </div>
            </div>

            <div className="nm-preview" aria-live="polite">
                <div>
                    <span className="nm-muted">Next number today</span>
                    <strong>{today}</strong>
                </div>
                <div>
                    <span className="nm-muted">On {f.date(january)}</span>
                    <strong>{nextYear}</strong>
                </div>
                {scheme.scope_label && (
                    <span className="nm-muted nm-wide">
                        Shown with the example{' '}
                        {scheme.scope_label.toLowerCase()} ABC.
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
                            Save pattern
                        </Button>
                        {isOverride ? (
                            <Button variant="ghost" onClick={restore}>
                                <Trash2 size={14} /> Use the organisation
                                pattern
                            </Button>
                        ) : (
                            !scheme.is_default && (
                                <Button variant="ghost" onClick={restore}>
                                    <RotateCcw size={14} /> Restore default
                                </Button>
                            )
                        )}
                    </div>
                    <p className="nm-muted">
                        New records will use this pattern. Existing references
                        stay as they are.
                    </p>
                    {serverError && (
                        <p className="nm-error" role="alert">
                            {serverError}
                        </p>
                    )}
                </>
            ) : (
                <p className="nm-muted">
                    Only people who manage the organisation can change patterns.
                </p>
            )}

            {canEdit &&
                scheme.per_entity &&
                !isOverride &&
                freeEntities.length > 0 && (
                    <div className="nm-override">
                        <span className="nm-field-title">
                            Own pattern for a legal entity
                        </span>
                        <div className="nm-override-row">
                            <Combobox
                                label="Legal entity"
                                value={entityChoice}
                                placeholder="Choose an entity"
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
                                Add entity pattern
                            </Button>
                        </div>
                        <p className="nm-muted">
                            The entity starts with the organisation pattern, and
                            you can then change it. Save any change above first.
                        </p>
                    </div>
                )}
        </Panel>
    );
}
