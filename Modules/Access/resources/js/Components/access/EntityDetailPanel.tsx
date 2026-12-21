import { Archive, Building2, Check } from 'lucide-react';
import { Button } from '@/components/v11/Button';
import { Combobox, InlineText, StatusChip } from '@/components/v11/Controls';
import { Panel } from '@/components/v11/Panel';
import {
    countryName,
    legalFormName,
    MONTHS,
    ruleLabel,
} from './entity-helpers';
import type { CountryChoice, Entity } from './types';

type SaveField = (
    entity: Entity,
    label: string,
    payload: Record<string, string | number | null>,
    undo: Record<string, string | number | null>,
) => void;

export function EntityDetailPanel({
    selected,
    organizationName,
    countries,
    legalForms,
    saveField,
    onMakePrimary,
    onOpenArchive,
}: {
    selected: Entity;
    organizationName: string;
    countries: CountryChoice[];
    legalForms: string[];
    saveField: SaveField;
    onMakePrimary: (entity: Entity) => void;
    onOpenArchive: (entity: Entity) => void;
}) {
    const selectedRule = countries.find((c) => c.code === selected.pack_code);
    const rulesVerified = selectedRule?.verified ?? false;

    return (
        <Panel className="le-stack">
            <div className="le-detail-head">
                <div className="le-detail-title">
                    <span className="v-icon-tile is-sm">
                        <Building2 size={16} />
                    </span>
                    <div>
                        <h2>{selected.name}</h2>
                        <p className="le-muted">
                            {organizationName} ·{' '}
                            {countryName(countries, selected.country)}
                        </p>
                    </div>
                </div>
                <div className="le-chips">
                    {selected.is_primary && (
                        <StatusChip
                            label="Entity status"
                            value="Primary"
                            className="le-chip is-accent"
                        />
                    )}
                    {!selected.is_primary && (
                        <Button
                            size="sm"
                            onClick={() => onMakePrimary(selected)}
                        >
                            <Check size={14} /> Make primary
                        </Button>
                    )}
                </div>
            </div>

            <div className="le-fields">
                <div className="le-field">
                    <span>Name</span>
                    <span className="le-inline">
                        <InlineText
                            label="Name"
                            value={selected.name}
                            required
                            onChange={(next) =>
                                saveField(
                                    selected,
                                    'Legal entity name saved',
                                    { name: next },
                                    { name: selected.name },
                                )
                            }
                        />
                    </span>
                </div>
                <div className="le-field">
                    <span>Country</span>
                    <Combobox
                        label="Country"
                        value={selected.country}
                        options={countries.map((c) => ({
                            value: c.code,
                            label: `${c.name} (${c.code})`,
                        }))}
                        onChange={(next) =>
                            saveField(
                                selected,
                                'Legal entity country saved',
                                { country: next },
                                {
                                    country: selected.country,
                                    currency: selected.currency,
                                },
                            )
                        }
                    />
                </div>
                <div className="le-field">
                    <span>Legal form</span>
                    <Combobox
                        label="Legal form"
                        value={selected.legal_form}
                        options={legalForms.map((f) => ({
                            value: f,
                            label: legalFormName(f),
                        }))}
                        onChange={(next) =>
                            saveField(
                                selected,
                                'Legal form saved',
                                { legal_form: next },
                                { legal_form: selected.legal_form },
                            )
                        }
                    />
                </div>
                <div className="le-field">
                    <span>Currency</span>
                    <span className="le-inline">
                        <InlineText
                            label="Currency"
                            value={selected.currency}
                            required
                            onChange={(next) =>
                                saveField(
                                    selected,
                                    'Currency saved',
                                    { currency: next.toUpperCase() },
                                    { currency: selected.currency },
                                )
                            }
                        />
                    </span>
                </div>
                <div className="le-field">
                    <span>Fiscal year starts</span>
                    <Combobox
                        label="Fiscal year start month"
                        value={String(selected.fiscal_year_start_month)}
                        options={MONTHS.map((month, index) => ({
                            value: String(index + 1),
                            label: month,
                        }))}
                        onChange={(next) =>
                            saveField(
                                selected,
                                'Fiscal year start saved',
                                { fiscal_year_start_month: Number(next) },
                                {
                                    fiscal_year_start_month:
                                        selected.fiscal_year_start_month,
                                },
                            )
                        }
                    />
                </div>
                <div className="le-field">
                    <span>Tax ID (NIF)</span>
                    <span className="le-inline">
                        <InlineText
                            label="Tax ID"
                            value={selected.tax_id ?? ''}
                            placeholder="Add tax ID"
                            onChange={(next) =>
                                saveField(
                                    selected,
                                    'Tax ID saved',
                                    { tax_id: next || null },
                                    { tax_id: selected.tax_id },
                                )
                            }
                        />
                    </span>
                </div>
                <div className="le-field">
                    <span>Trade register (RCCM)</span>
                    <span className="le-inline">
                        <InlineText
                            label="Trade register"
                            value={selected.registration_number ?? ''}
                            placeholder="Add trade register"
                            onChange={(next) =>
                                saveField(
                                    selected,
                                    'Trade register saved',
                                    { registration_number: next || null },
                                    {
                                        registration_number:
                                            selected.registration_number,
                                    },
                                )
                            }
                        />
                    </span>
                </div>
                <div className="le-field">
                    <span>Rules</span>
                    <div className="le-readonly">
                        <span>
                            {countryName(countries, selected.pack_code)} ·{' '}
                            {selected.pack_code}
                        </span>
                        <StatusChip
                            label="Rules status"
                            value={ruleLabel(rulesVerified)}
                            className={
                                'le-chip ' +
                                (rulesVerified ? 'is-good' : 'is-warn')
                            }
                        />
                    </div>
                </div>
                <div className="le-field le-field-wide">
                    <span>Address</span>
                    <span className="le-inline">
                        <InlineText
                            label="Address"
                            value={selected.address ?? ''}
                            multiline
                            placeholder="Add address"
                            onChange={(next) =>
                                saveField(
                                    selected,
                                    'Address saved',
                                    { address: next || null },
                                    { address: selected.address },
                                )
                            }
                        />
                    </span>
                </div>
            </div>

            <div className="le-actions">
                {selected.is_primary ? (
                    <p className="le-muted">
                        The primary legal entity cannot be archived. Make
                        another entity primary first.
                    </p>
                ) : (
                    <Button
                        variant="danger"
                        size="sm"
                        onClick={() => onOpenArchive(selected)}
                    >
                        <Archive size={14} /> Archive entity
                    </Button>
                )}
            </div>
        </Panel>
    );
}
