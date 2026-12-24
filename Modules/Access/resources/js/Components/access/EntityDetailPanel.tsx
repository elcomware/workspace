import { Link } from '@inertiajs/react';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Archive, Building2, Check } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import {
    Combobox,
    InlineText,
    StatusChip,
} from '@/components/design-system/Controls';
import { Panel } from '@/components/design-system/Panel';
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
    calendarsHref,
    countries,
    legalForms,
    saveField,
    onMakePrimary,
    onOpenArchive,
}: {
    selected: Entity;
    organizationName: string;
    calendarsHref: string | null;
    countries: CountryChoice[];
    legalForms: string[];
    saveField: SaveField;
    onMakePrimary: (entity: Entity) => void;
    onOpenArchive: (entity: Entity) => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const accounting = selected.accounting_calendar;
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
                            label={t('Entity status')}
                            value={t('Primary')}
                            className="le-chip is-accent"
                        />
                    )}
                    {!selected.is_primary && (
                        <Button
                            size="sm"
                            onClick={() => onMakePrimary(selected)}
                        >
                            <Check size={14} />
                            {t('Make primary')}
                        </Button>
                    )}
                </div>
            </div>

            <Panel
                className="le-detail-group"
                aria-label={t('Entity identity')}
            >
                <h3>{t('Entity identity')}</h3>
                <div className="le-fields">
                    <div className="le-field">
                        <span>{t('Name')}</span>
                        <span className="le-inline">
                            <InlineText
                                label={t('Name')}
                                value={selected.name}
                                required
                                onChange={(next) =>
                                    saveField(
                                        selected,
                                        t('Legal entity name saved'),
                                        { name: next },
                                        { name: selected.name },
                                    )
                                }
                            />
                        </span>
                    </div>
                    <div className="le-field">
                        <span>{t('Country')}</span>
                        <Combobox
                            label={t('Country')}
                            value={selected.country}
                            options={countries.map((c) => ({
                                value: c.code,
                                label: `${c.name} (${c.code})`,
                            }))}
                            onChange={(next) =>
                                saveField(
                                    selected,
                                    t('Legal entity country saved'),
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
                        <span>{t('Legal form')}</span>
                        <Combobox
                            label={t('Legal form')}
                            value={selected.legal_form}
                            options={legalForms.map((f) => ({
                                value: f,
                                label: legalFormName(t, f),
                            }))}
                            onChange={(next) =>
                                saveField(
                                    selected,
                                    t('Legal form saved'),
                                    { legal_form: next },
                                    { legal_form: selected.legal_form },
                                )
                            }
                        />
                    </div>
                    <div className="le-field">
                        <span>{t('Currency')}</span>
                        <span className="le-inline">
                            <InlineText
                                label={t('Currency')}
                                value={selected.currency}
                                required
                                onChange={(next) =>
                                    saveField(
                                        selected,
                                        t('Currency saved'),
                                        { currency: next.toUpperCase() },
                                        { currency: selected.currency },
                                    )
                                }
                            />
                        </span>
                    </div>
                </div>
            </Panel>

            <Panel className="le-detail-group" aria-label={t('Registration')}>
                <h3>{t('Registration')}</h3>
                <div className="le-fields">
                    <div className="le-field">
                        <span>{t('Tax ID (NIF)')}</span>
                        <span className="le-inline">
                            <InlineText
                                label={t('Tax ID')}
                                value={selected.tax_id ?? ''}
                                placeholder={t('Add tax ID')}
                                onChange={(next) =>
                                    saveField(
                                        selected,
                                        t('Tax ID saved'),
                                        { tax_id: next || null },
                                        { tax_id: selected.tax_id },
                                    )
                                }
                            />
                        </span>
                    </div>
                    <div className="le-field">
                        <span>{t('Trade register (RCCM)')}</span>
                        <span className="le-inline">
                            <InlineText
                                label={t('Trade register')}
                                value={selected.registration_number ?? ''}
                                placeholder={t('Add trade register')}
                                onChange={(next) =>
                                    saveField(
                                        selected,
                                        t('Trade register saved'),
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
                        <span>{t('Address')}</span>
                        <span className="le-inline">
                            <InlineText
                                label={t('Address')}
                                value={selected.address ?? ''}
                                multiline
                                placeholder={t('Add address')}
                                onChange={(next) =>
                                    saveField(
                                        selected,
                                        t('Address saved'),
                                        { address: next || null },
                                        { address: selected.address },
                                    )
                                }
                            />
                        </span>
                    </div>
                </div>
            </Panel>

            <Panel className="le-detail-group" aria-label={t('Country rules')}>
                <h3>{t('Country rules')}</h3>
                <div className="le-fields">
                    <div className="le-field">
                        <span>{t('Rules')}</span>
                        <div className="le-readonly">
                            <span>
                                {countryName(countries, selected.pack_code)} ·{' '}
                                {selected.pack_code}
                            </span>
                            <StatusChip
                                label={t('Rules status')}
                                value={ruleLabel(t, rulesVerified)}
                                className={
                                    'le-chip ' +
                                    (rulesVerified ? 'is-good' : 'is-warn')
                                }
                            />
                        </div>
                    </div>
                    <div className="le-field">
                        <span>
                            {t(
                                accounting.state === 'unconfirmed'
                                    ? 'Fiscal year start month'
                                    : accounting.state === 'projected'
                                      ? 'Projected accounting year'
                                      : 'Current accounting year',
                            )}
                        </span>
                        <div className="le-accounting-value">
                            <strong>
                                {accounting.current
                                    ? `${f.date(accounting.current.start)} – ${f.date(accounting.current.end)}`
                                    : accounting.state === 'unconfirmed'
                                      ? t(
                                            MONTHS[
                                                selected.fiscal_year_start_month -
                                                    1
                                            ],
                                        )
                                      : t('Fiscal year not recorded')}
                            </strong>
                            {accounting.state === 'unconfirmed' && (
                                <small>
                                    {t('Accounting year not confirmed')}
                                </small>
                            )}
                            {calendarsHref && (
                                <Link href={calendarsHref}>
                                    {t('View calendars')}
                                </Link>
                            )}
                        </div>
                    </div>
                </div>
            </Panel>

            <div className="le-actions">
                {selected.is_primary ? (
                    <p className="le-muted">
                        {t(
                            'The primary legal entity cannot be archived. Make another entity primary first.',
                        )}
                    </p>
                ) : (
                    <Button
                        variant="danger"
                        size="sm"
                        onClick={() => onOpenArchive(selected)}
                    >
                        <Archive size={14} />
                        {t('Archive entity')}
                    </Button>
                )}
            </div>
        </Panel>
    );
}
