import { useT } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { X } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/v11/Button';
import { Combobox } from '@/components/v11/Controls';
import { legalFormName, MONTHS } from './entity-helpers';
import type { CountryChoice } from './types';

export function AddEntityDialog({
    organization,
    countries,
    legalForms,
    base,
    onClose,
}: {
    organization: { currency: string };
    countries: CountryChoice[];
    legalForms: string[];
    base: string;
    onClose: () => void;
}) {
    const { t } = useT();
    const defaultCountry =
        countries.find((c) => c.code === 'TG')?.code ??
        countries[0]?.code ??
        '';
    const defaultLegalForm = legalForms.includes('SARL')
        ? 'SARL'
        : (legalForms[0] ?? 'OTHER');

    const form = useForm({
        name: '',
        country: defaultCountry,
        legal_form: defaultLegalForm,
        currency:
            countries.find((c) => c.code === defaultCountry)?.currency ??
            organization.currency,
        fiscal_year_start_month: 1,
        tax_id: '',
        registration_number: '',
        address: '',
    });

    function submitCreate(event: FormEvent) {
        event.preventDefault();
        form.post(`${base}/entities`, {
            preserveScroll: true,
            onSuccess: () => {
                onClose();
                form.reset();
            },
        });
    }

    return (
        <div className="le-modal-wrap">
            <button
                type="button"
                className="le-backdrop"
                aria-label={t('Close')}
                onClick={onClose}
            />
            <div
                className="le-dialog"
                role="dialog"
                aria-modal="true"
                aria-label={t('Add entity')}
            >
                <header className="le-dialog-head">
                    <h2>{t('Add entity')}</h2>
                    <Button
                        variant="icon"
                        size="sm"
                        aria-label={t('Close')}
                        onClick={onClose}
                    >
                        <X size={15} />
                    </Button>
                </header>
                <form className="le-form" onSubmit={submitCreate}>
                    <label className="le-field">
                        {t('Legal name')}
                        <input
                            className="le-input"
                            required
                            maxLength={160}
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                        />
                        {form.errors.name && (
                            <span className="le-error" role="alert">
                                {form.errors.name}
                            </span>
                        )}
                    </label>
                    <div className="le-form-row">
                        <div className="le-field">
                            <span>{t('Country')}</span>
                            <Combobox
                                label={t('Country')}
                                required
                                name="country"
                                value={form.data.country}
                                options={countries.map((c) => ({
                                    value: c.code,
                                    label: `${c.name} (${c.code})`,
                                }))}
                                onChange={(next) => {
                                    const chosen = countries.find(
                                        (c) => c.code === next,
                                    );
                                    form.setData((current) => ({
                                        ...current,
                                        country: next,
                                        currency:
                                            chosen?.currency ??
                                            current.currency,
                                    }));
                                }}
                            />
                            {form.errors.country && (
                                <span className="le-error" role="alert">
                                    {form.errors.country}
                                </span>
                            )}
                        </div>
                        <div className="le-field">
                            <span>{t('Legal form')}</span>
                            <Combobox
                                label={t('Legal form')}
                                required
                                name="legal_form"
                                value={form.data.legal_form}
                                options={legalForms.map((f) => ({
                                    value: f,
                                    label: legalFormName(t, f),
                                }))}
                                onChange={(next) =>
                                    form.setData('legal_form', next)
                                }
                            />
                            {form.errors.legal_form && (
                                <span className="le-error" role="alert">
                                    {form.errors.legal_form}
                                </span>
                            )}
                        </div>
                    </div>
                    <div className="le-form-row">
                        <label className="le-field">
                            {t('Currency')}
                            <input
                                className="le-input"
                                required
                                maxLength={3}
                                value={form.data.currency}
                                onChange={(e) =>
                                    form.setData(
                                        'currency',
                                        e.target.value.toUpperCase(),
                                    )
                                }
                            />
                            {form.errors.currency && (
                                <span className="le-error" role="alert">
                                    {form.errors.currency}
                                </span>
                            )}
                        </label>
                        <div className="le-field">
                            <span>{t('Fiscal year starts')}</span>
                            <Combobox
                                label={t('Fiscal year start month')}
                                required
                                name="fiscal_year_start_month"
                                value={String(
                                    form.data.fiscal_year_start_month,
                                )}
                                options={MONTHS.map((month, index) => ({
                                    value: String(index + 1),
                                    label: t(month),
                                }))}
                                onChange={(next) =>
                                    form.setData(
                                        'fiscal_year_start_month',
                                        Number(next),
                                    )
                                }
                            />
                            {form.errors.fiscal_year_start_month && (
                                <span className="le-error" role="alert">
                                    {form.errors.fiscal_year_start_month}
                                </span>
                            )}
                        </div>
                    </div>
                    <label className="le-field">
                        {t('Tax ID (NIF)')}
                        <input
                            className="le-input"
                            maxLength={40}
                            value={form.data.tax_id}
                            onChange={(e) =>
                                form.setData('tax_id', e.target.value)
                            }
                        />
                        {form.errors.tax_id && (
                            <span className="le-error" role="alert">
                                {form.errors.tax_id}
                            </span>
                        )}
                    </label>
                    <label className="le-field">
                        {t('Trade register (RCCM)')}
                        <input
                            className="le-input"
                            maxLength={60}
                            value={form.data.registration_number}
                            onChange={(e) =>
                                form.setData(
                                    'registration_number',
                                    e.target.value,
                                )
                            }
                        />
                        {form.errors.registration_number && (
                            <span className="le-error" role="alert">
                                {form.errors.registration_number}
                            </span>
                        )}
                    </label>
                    <label className="le-field">
                        {t('Address')}
                        <textarea
                            className="le-textarea"
                            rows={2}
                            maxLength={300}
                            value={form.data.address}
                            onChange={(e) =>
                                form.setData('address', e.target.value)
                            }
                        />
                        {form.errors.address && (
                            <span className="le-error" role="alert">
                                {form.errors.address}
                            </span>
                        )}
                    </label>
                    <footer className="le-dialog-foot">
                        <Button onClick={onClose}>{t('Cancel')}</Button>
                        <Button
                            type="submit"
                            variant="primary"
                            loading={form.processing}
                        >
                            {t('Add entity')}
                        </Button>
                    </footer>
                </form>
            </div>
        </div>
    );
}
