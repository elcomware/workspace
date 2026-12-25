import { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Settings } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { CmsLocalePicker } from '@/components/design-system/CmsLocalePicker';
import {
    CMS_LANGUAGES,
    CMS_LANGUAGE_NAMES,
} from '@/components/design-system/cms-locales';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Catalogue/resources/css/offers-premium.css';

type Policy = {
    id: number;
    status?: string;
    mode?: string;
    current: boolean;
    terms: Record<string, string | number | null>;
};

type Props = {
    organization: { slug: string; name: string };
    offer: { id: number; name: string; published: boolean };
    latest: Policy | null;
    approved: Policy | null;
    entities: {
        id: number;
        name: string;
        currency: string;
        minorUnits: number | null;
    }[];
};

const defaults = {
    mode: 'enquiry',
    fulfilment: 'service',
    seller_id: '',
    currency: '',
    minor_units: '',
    net: '',
    tax_rate: '',
    tax_policy: '',
    terms_version: '',
    terms_en: '',
    terms_fr: '',
    scope_en: '',
    scope_fr: '',
    effective_from: '',
    effective_to: '',
    asset_id: '',
    asset_version_id: '',
    feature_key: '',
    duration_days: '',
    output_format: '',
};

type Terms = typeof defaults;

export default function PurchasePolicy({
    organization,
    offer,
    latest,
    approved,
    entities,
}: Props) {
    const { t, locale } = useT();
    const f = useFormat();
    const [editingLanguage, setEditingLanguage] = useState<'en' | 'fr'>(
        locale.startsWith('fr') ? 'fr' : 'en',
    );
    const base = `/work/${organization.slug}/catalogue`;
    const target = `${base}/offers/${offer.id}/purchase-policy`;
    const values = Object.fromEntries(
        Object.entries(defaults).map(([key, fallback]) => [
            key,
            String(latest?.terms[key] ?? fallback),
        ]),
    ) as Terms;
    const form = useForm({ revision: latest?.id ?? null, terms: values });
    const approval = useForm({ revision: latest?.id ?? null });
    const terms = form.data.terms;
    const set = (key: keyof Terms, value: string) =>
        form.setData('terms', { ...terms, [key]: value });
    const error = (key: keyof Terms) =>
        (form.errors as Record<string, string>)[key] ??
        (approval.errors as Record<string, string>)[key];
    const field = (
        key: keyof Terms,
        label: string,
        type = 'text',
        multiline = false,
    ) => (
        <div className="offer-policy-field">
            <span className="offer-panel-title">
                {t(label)}
                {key === 'tax_policy' && (
                    <HelpTip
                        label={t(label)}
                        ariaLabel={t('Tax policy reference')}
                    >
                        {t(
                            'Use the effective, accountant-approved tax policy. Do not estimate a rate.',
                        )}
                    </HelpTip>
                )}
                {key === 'minor_units' && (
                    <HelpTip
                        label={t(label)}
                        ariaLabel={t('Currency decimals')}
                    >
                        {t(
                            'Precision follows the chosen legal entity currency.',
                        )}
                    </HelpTip>
                )}
            </span>
            {type === 'date' ? (
                <DateField
                    label={t(label)}
                    value={terms[key]}
                    onChange={(value) => set(key, value)}
                />
            ) : multiline ? (
                <textarea
                    aria-label={t(label)}
                    rows={3}
                    value={terms[key]}
                    onChange={(e) => set(key, e.target.value)}
                />
            ) : (
                <input
                    aria-label={t(label)}
                    type={type}
                    readOnly={key === 'currency' || key === 'minor_units'}
                    value={terms[key]}
                    inputMode={
                        key === 'net' || key === 'tax_rate'
                            ? 'decimal'
                            : undefined
                    }
                    onChange={(e) => set(key, e.target.value)}
                />
            )}
            {error(key) && <small role="alert">{error(key)}</small>}
        </div>
    );
    const modeLabel = (mode: string) =>
        t(
            mode === 'fixed_request'
                ? 'Request a package'
                : mode === 'digital'
                  ? 'Buy online'
                  : 'Ask about a project',
        );

    return (
        <div className="offer-workspace offer-editor">
            <Head title={t('Purchase options')} />
            <div>
                <Button
                    variant="ghost"
                    size="sm"
                    disabled={form.isDirty}
                    onClick={() => router.get(`${base}?open=${offer.id}`)}
                >
                    <ArrowLeft size={15} /> {t('Edit offer')}
                </Button>
                <span className="offer-editor-crumb"> / {offer.name}</span>
            </div>
            <div className="offer-policy-layout">
                <Panel
                    className="offer-panel"
                    title={
                        <span className="offer-panel-title">
                            <Settings size={18} /> {t('Purchase options')}
                        </span>
                    }
                    description={t(
                        'Set commercial terms separately from the indicative website price.',
                    )}
                >
                    <form
                        className="offer-edit-start"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(target, {
                                preserveScroll: true,
                                preserveState: false,
                            });
                        }}
                    >
                        <div className="offer-policy-field">
                            <span>{t('Purchase mode')}</span>
                            <Combobox
                                label={t('Purchase mode')}
                                value={terms.mode}
                                options={[
                                    {
                                        value: 'enquiry',
                                        label: modeLabel('enquiry'),
                                    },
                                    {
                                        value: 'fixed_request',
                                        label: modeLabel('fixed_request'),
                                    },
                                    {
                                        value: 'digital',
                                        label: modeLabel('digital'),
                                    },
                                ]}
                                onChange={(value) =>
                                    form.setData('terms', {
                                        ...terms,
                                        mode: value,
                                        fulfilment:
                                            value === 'digital'
                                                ? 'template'
                                                : 'service',
                                    })
                                }
                            />
                            {error('mode') && (
                                <small role="alert">{error('mode')}</small>
                            )}
                        </div>
                        {terms.mode !== 'enquiry' && (
                            <>
                                {terms.mode === 'digital' && (
                                    <>
                                        <div className="offer-policy-field">
                                            <Combobox
                                                label={t('Digital delivery')}
                                                value={terms.fulfilment}
                                                options={[
                                                    {
                                                        value: 'software',
                                                        label: t(
                                                            'Software download',
                                                        ),
                                                    },
                                                    {
                                                        value: 'premium',
                                                        label: t(
                                                            'Premium access',
                                                        ),
                                                    },
                                                    {
                                                        value: 'template',
                                                        label: t(
                                                            'Template download',
                                                        ),
                                                    },
                                                    {
                                                        value: 'generation',
                                                        label: t(
                                                            'Generated document',
                                                        ),
                                                    },
                                                ]}
                                                onChange={(value) =>
                                                    set('fulfilment', value)
                                                }
                                            />
                                            <small>
                                                {t(
                                                    'Digital purchases need verified fulfilment and payment setup.',
                                                )}
                                            </small>
                                        </div>
                                        {terms.fulfilment === 'premium' &&
                                            field(
                                                'duration_days',
                                                'Access days',
                                                'number',
                                            )}
                                        {terms.fulfilment === 'generation' &&
                                            field(
                                                'output_format',
                                                'Output format',
                                            )}
                                    </>
                                )}
                                <div className="offer-policy-field">
                                    <span>{t('Legal entity')}</span>
                                    <Combobox
                                        label={t('Legal entity')}
                                        value={terms.seller_id}
                                        options={entities.map((entity) => ({
                                            value: String(entity.id),
                                            label: `${entity.name} · ${entity.currency}`,
                                        }))}
                                        onChange={(value) => {
                                            const entity = entities.find(
                                                (item) =>
                                                    String(item.id) === value,
                                            );
                                            form.setData('terms', {
                                                ...terms,
                                                seller_id: value,
                                                currency:
                                                    entity?.currency ?? '',
                                                minor_units:
                                                    entity?.minorUnits == null
                                                        ? ''
                                                        : String(
                                                              entity.minorUnits,
                                                          ),
                                            });
                                        }}
                                    />
                                    {error('seller_id') && (
                                        <small role="alert">
                                            {error('seller_id')}
                                        </small>
                                    )}
                                </div>
                                <div className="offer-policy-fields">
                                    {field('currency', 'Currency')}
                                    {field(
                                        'minor_units',
                                        'Currency decimals',
                                        'number',
                                    )}
                                    {field('net', 'Price before tax')}
                                    {field('tax_rate', 'Tax rate (%)')}
                                    {field(
                                        'tax_policy',
                                        'Tax policy reference',
                                    )}
                                    {field('terms_version', 'Terms version')}
                                    {field(
                                        'effective_from',
                                        'Effective from',
                                        'date',
                                    )}
                                    {field(
                                        'effective_to',
                                        'Effective to',
                                        'date',
                                    )}
                                </div>
                                <div className="offer-policy-field">
                                    <CmsLocalePicker
                                        value={editingLanguage}
                                        onChange={setEditingLanguage}
                                        locales={CMS_LANGUAGES.map((code) => ({
                                            code,
                                            label: t(CMS_LANGUAGE_NAMES[code]),
                                            status:
                                                terms[`scope_${code}`].trim() &&
                                                terms[`terms_${code}`].trim()
                                                    ? 'draft'
                                                    : 'missing',
                                        }))}
                                        showSummary
                                        progress={{
                                            completed: CMS_LANGUAGES.filter(
                                                (code) =>
                                                    terms[
                                                        `scope_${code}`
                                                    ].trim() &&
                                                    terms[
                                                        `terms_${code}`
                                                    ].trim(),
                                            ).length,
                                            total: CMS_LANGUAGES.length,
                                        }}
                                    />
                                </div>
                                <div className="offer-policy-fields">
                                    {field(
                                        `scope_${editingLanguage}`,
                                        'Scope',
                                        'text',
                                        true,
                                    )}
                                    {field(
                                        `terms_${editingLanguage}`,
                                        'Terms',
                                        'text',
                                        true,
                                    )}
                                </div>
                            </>
                        )}
                        {Object.entries(form.errors).map(([key, message]) => (
                            <p key={key} role="alert">
                                {message}
                            </p>
                        ))}
                        <div className="offer-actions">
                            <Button
                                variant="primary"
                                type="submit"
                                loading={form.processing}
                            >
                                {t('Save draft')}
                            </Button>
                            <Button
                                onClick={() => form.reset()}
                                disabled={!form.isDirty}
                            >
                                {t('Discard changes')}
                            </Button>
                        </div>
                    </form>
                </Panel>
                <Panel className="offer-panel" title={t('Review and approve')}>
                    <p>
                        {approved
                            ? `${modeLabel(approved.mode ?? 'enquiry')} · ${approved.current ? t('Approved') : t('Review required')}`
                            : modeLabel('enquiry')}
                    </p>
                    {approved?.mode === 'fixed_request' && (
                        <p>
                            {t('Approved total')}:{' '}
                            {f.money(
                                String(approved.terms.total),
                                String(approved.terms.currency),
                                Number(approved.terms.minor_units),
                            )}
                        </p>
                    )}
                    {!offer.published && (
                        <p>
                            {t(
                                'Publish the offer and review its current version before approval.',
                            )}
                        </p>
                    )}
                    {latest?.status === 'draft' && <p>{t('Draft saved')}</p>}
                    {Object.entries(approval.errors).map(([key, message]) => (
                        <p key={key} role="alert">
                            {message}
                        </p>
                    ))}
                    <div className="offer-actions">
                        <Button
                            variant="primary"
                            disabled={
                                form.isDirty ||
                                latest?.status !== 'draft' ||
                                terms.mode === 'digital' ||
                                (terms.mode !== 'enquiry' &&
                                    (!latest.current || !offer.published))
                            }
                            loading={approval.processing}
                            onClick={() =>
                                approval.post(`${target}/approve`, {
                                    preserveState: false,
                                    preserveScroll: true,
                                })
                            }
                        >
                            <Check size={15} /> {t('Approve purchase policy')}
                        </Button>
                    </div>
                </Panel>
            </div>
        </div>
    );
}

PurchasePolicy.layout = {
    breadcrumbs: [{ title: 'Offers & pricing', href: '#' }],
};
