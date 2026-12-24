import { Building2 } from 'lucide-react';
import { type Translate } from '@/lib/i18n';
import { StatusChip } from '@/components/design-system/Controls';
import type { DataColumn } from '@/components/design-system/DataTable';
import { countryName, legalFormName, ruleLabel } from './entity-helpers';
import type { CountryChoice, Entity } from './types';

export function buildEntityColumns(
    t: Translate,
    countries: CountryChoice[],
    selectEntity: (id: number) => void,
    selectedId: number | null,
): DataColumn<Entity>[] {
    return [
        {
            key: 'name',
            label: t('Legal entity'),
            value: (r) => r.name,
            phone: 'title',
            render: (r) => (
                <button
                    type="button"
                    className="dt-link le-name-link"
                    aria-current={r.id === selectedId ? 'true' : undefined}
                    onClick={() => selectEntity(r.id)}
                >
                    <span className="v-icon-tile is-sm" aria-hidden="true">
                        <Building2 size={14} />
                    </span>
                    <span className="le-name-text">
                        <strong>{r.name}</strong>
                        {r.is_primary && (
                            <StatusChip
                                label={t('Entity status')}
                                value={t('Primary')}
                                className="le-chip is-accent"
                            />
                        )}
                    </span>
                </button>
            ),
        },
        {
            key: 'country',
            label: t('Country'),
            value: (r) => countryName(countries, r.country),
            filter: true,
            phone: 'meta',
        },
        {
            key: 'currency',
            label: t('Currency'),
            value: (r) => r.currency,
            phone: 'meta',
        },
        {
            key: 'rules',
            label: t('Rules status'),
            value: (r) =>
                ruleLabel(
                    t,
                    countries.find((c) => c.code === r.pack_code)?.verified ??
                        false,
                ),
            filter: true,
            phone: 'meta',
            render: (r) => {
                const verified =
                    countries.find((c) => c.code === r.pack_code)?.verified ??
                    false;
                return (
                    <StatusChip
                        label={t('Rules status')}
                        value={ruleLabel(t, verified)}
                        className={
                            'le-chip ' + (verified ? 'is-good' : 'is-warn')
                        }
                    />
                );
            },
        },
        {
            key: 'legal_form',
            label: t('Legal form'),
            value: (r) => legalFormName(t, r.legal_form),
            filter: true,
            hidden: true,
        },
        {
            key: 'tax_id',
            label: t('Tax ID'),
            value: (r) => r.tax_id ?? '',
            hidden: true,
            render: (r) => r.tax_id || '—',
        },
    ];
}
