import { type Translate } from '@/lib/i18n';
import { StatusChip } from '@/components/design-system/Controls';
import type { DataColumn } from '@/components/design-system/DataTable';
import { countryName, legalFormName, ruleLabel } from './entity-helpers';
import type { CountryChoice, Entity } from './types';

export function buildEntityColumns(
    t: Translate,
    countries: CountryChoice[],
    selectEntity: (id: number) => void,
): DataColumn<Entity>[] {
    return [
        {
            key: 'name',
            label: t('Name'),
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
                            label={t('Entity status')}
                            value={t('Primary')}
                            className="le-chip is-accent"
                        />
                    )}
                </button>
            ),
        },
        {
            key: 'country',
            label: t('Country and rules'),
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
                            label={t('Rules status')}
                            value={ruleLabel(t, verified)}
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
            label: t('Legal form'),
            value: (r) => legalFormName(t, r.legal_form),
            filter: true,
        },
        {
            key: 'currency',
            label: t('Currency'),
            value: (r) => r.currency,
            hidden: true,
        },
        {
            key: 'tax_id',
            label: t('Tax ID'),
            value: (r) => r.tax_id ?? '',
            render: (r) => r.tax_id || '—',
        },
    ];
}
