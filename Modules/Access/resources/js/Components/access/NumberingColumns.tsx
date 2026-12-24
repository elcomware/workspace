import { useT, type Translate } from '@/lib/i18n';
import { StatusChip } from '@/components/design-system/Controls';
import type { DataColumn } from '@/components/design-system/DataTable';
import { partsOf, resetName, type Scheme } from './numbering-helpers';

export function PatternChips({
    pattern,
    scopeLabel,
}: {
    pattern: string;
    scopeLabel: string | null;
}) {
    const { t } = useT();
    return (
        <span className="nm-pattern" aria-label={pattern}>
            {partsOf(t, pattern, scopeLabel).map((part, index) =>
                part.kind === 'token' ? (
                    <StatusChip
                        key={index}
                        label={t('Pattern part')}
                        value={part.label}
                        className="nm-chip"
                    />
                ) : (
                    <span key={index} className="nm-literal">
                        {part.text}
                    </span>
                ),
            )}
        </span>
    );
}

export function buildNumberingColumns(
    t: Translate,
    select: (id: number) => void,
    phone: boolean,
): DataColumn<Scheme>[] {
    return [
        {
            key: 'label',
            label: t('Record type'),
            value: (r) => r.label,
            render: (r) => (
                <button
                    type="button"
                    className="dt-link nm-type-link"
                    onClick={() => select(r.id)}
                >
                    <strong>{r.label}</strong>
                    {r.legal_entity_name && (
                        <span className="nm-example">
                            {r.legal_entity_name}
                        </span>
                    )}
                    {r.availability === 'planned' && (
                        <StatusChip
                            label={t('Pattern status')}
                            value={t('Not in use')}
                            className="nm-chip"
                        />
                    )}
                    {r.availability === 'connected' &&
                        !r.is_default &&
                        r.legal_entity_id === null && (
                            <StatusChip
                                label={t('Pattern status')}
                                value={t('Changed')}
                                className="nm-chip is-accent"
                            />
                        )}
                </button>
            ),
        },
        {
            key: 'pattern',
            label: t('Pattern'),
            value: (r) => r.pattern,
            sortable: false,
            hidden: phone,
            render: (r) => (
                <PatternChips pattern={r.pattern} scopeLabel={r.scope_label} />
            ),
        },
        {
            key: 'reset',
            label: t('Restarts'),
            value: (r) => t(resetName(r.reset)),
            filter: true,
            hidden: phone,
            render: (r) => (
                <span className="nm-applies">{t(resetName(r.reset))}</span>
            ),
        },
        {
            key: 'next',
            label: t('Next number'),
            value: (r) => r.next_number,
            render: (r) =>
                r.availability === 'planned' ? (
                    <span className="nm-muted">—</span>
                ) : (
                    <span className="nm-next">
                        <span className="nm-reference">{r.next_number}</span>
                        {r.scope_label && (
                            <span className="nm-example">{t('example')}</span>
                        )}
                    </span>
                ),
        },
        {
            key: 'applies',
            label: t('Applies to'),
            value: (r) => r.legal_entity_name ?? t('Whole organisation'),
            filter: true,
            // The entity name is already shown under the record type; this column is for filtering.
            hidden: true,
            render: (r) => (
                <span className="nm-applies">
                    {r.legal_entity_name ?? t('Whole organisation')}
                </span>
            ),
        },
    ];
}
