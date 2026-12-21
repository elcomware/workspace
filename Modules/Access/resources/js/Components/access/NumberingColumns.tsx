import { StatusChip } from '@/components/v11/Controls';
import type { DataColumn } from '@/components/v11/DataTable';
import { partsOf, resetName, type Scheme } from './numbering-helpers';

export function PatternChips({
    pattern,
    scopeLabel,
}: {
    pattern: string;
    scopeLabel: string | null;
}) {
    return (
        <span className="nm-pattern" aria-label={pattern}>
            {partsOf(pattern, scopeLabel).map((part, index) =>
                part.kind === 'token' ? (
                    <StatusChip
                        key={index}
                        label="Pattern part"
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
    select: (id: number) => void,
    phone: boolean,
): DataColumn<Scheme>[] {
    return [
        {
            key: 'label',
            label: 'Record type',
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
                    {!r.is_default && r.legal_entity_id === null && (
                        <StatusChip
                            label="Pattern status"
                            value="Changed"
                            className="nm-chip is-accent"
                        />
                    )}
                </button>
            ),
        },
        {
            key: 'pattern',
            label: 'Pattern',
            value: (r) => r.pattern,
            sortable: false,
            hidden: phone,
            render: (r) => (
                <PatternChips pattern={r.pattern} scopeLabel={r.scope_label} />
            ),
        },
        {
            key: 'reset',
            label: 'Restarts',
            value: (r) => resetName(r.reset),
            filter: true,
            hidden: phone,
            render: (r) => (
                <span className="nm-applies">{resetName(r.reset)}</span>
            ),
        },
        {
            key: 'next',
            label: 'Next number',
            value: (r) => r.next_number,
            render: (r) => (
                <span className="nm-next">
                    {r.next_number}
                    {r.scope_label && (
                        <span className="nm-example"> example</span>
                    )}
                </span>
            ),
        },
        {
            key: 'applies',
            label: 'Applies to',
            value: (r) => r.legal_entity_name ?? 'Whole organisation',
            filter: true,
            // The entity name is already shown under the record type; this column is for filtering.
            hidden: true,
            render: (r) => (
                <span className="nm-applies">
                    {r.legal_entity_name ?? 'Whole organisation'}
                </span>
            ),
        },
    ];
}
