import { StatusChip } from '@/components/v11/Controls';
import type { DataColumn } from '@/components/v11/DataTable';
import { countryName, legalFormName, ruleLabel } from './entity-helpers';
import type { CountryChoice, Entity } from './types';

export function buildEntityColumns(
    countries: CountryChoice[],
    selectEntity: (id: number) => void,
): DataColumn<Entity>[] {
    return [
        {
            key: 'name',
            label: 'Name',
            value: (r) => r.name,
            render: (r) => (
                <button
                    type="button"
                    className="dt-link le-name-link"
                    onClick={() => selectEntity(r.id)}
                >
                    <strong>{r.name}</strong>
                    {r.is_primary && (
                        <StatusChip
                            label="Entity status"
                            value="Primary"
                            className="le-chip is-accent"
                        />
                    )}
                </button>
            ),
        },
        {
            key: 'country',
            label: 'Country and rules',
            value: (r) => countryName(countries, r.country),
            filter: true,
            render: (r) => {
                const verified =
                    countries.find((c) => c.code === r.pack_code)?.verified ??
                    false;
                return (
                    <span className="le-cell-stack">
                        <span>{countryName(countries, r.country)}</span>
                        <StatusChip
                            label="Rules status"
                            value={ruleLabel(verified)}
                            className={
                                'le-chip ' + (verified ? 'is-good' : 'is-warn')
                            }
                        />
                    </span>
                );
            },
        },
        {
            key: 'legal_form',
            label: 'Legal form',
            value: (r) => legalFormName(r.legal_form),
            filter: true,
        },
        {
            key: 'currency',
            label: 'Currency',
            value: (r) => r.currency,
            hidden: true,
        },
        {
            key: 'tax_id',
            label: 'Tax ID',
            value: (r) => r.tax_id ?? '',
            render: (r) => r.tax_id || '—',
        },
    ];
}
