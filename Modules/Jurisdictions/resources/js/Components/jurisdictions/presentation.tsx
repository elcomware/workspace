import { type Translate, msg } from '@/lib/i18n';
import { BookOpen, Globe2, Landmark } from 'lucide-react';
import { StatusChip } from '@/components/v11/Controls';

export function packChip(
    t: Translate,
    pack: { verified: boolean; status: string },
) {
    if (pack.verified) {
        return (
            <StatusChip
                label={t('Rules status')}
                value={t('Checked by an accountant')}
                className="jpk-chip is-good"
            />
        );
    }
    if (pack.status === 'needs_setup') {
        return (
            <StatusChip
                label={t('Rules status')}
                value={t('Needs setup')}
                className="jpk-chip is-neutral"
            />
        );
    }
    return (
        <StatusChip
            label={t('Rules status')}
            value={t('Not yet checked')}
            className="jpk-chip is-warn"
        />
    );
}

export function packIcon(kind: string) {
    if (kind === 'framework') return <BookOpen size={15} />;
    if (kind === 'zone') return <Globe2 size={15} />;
    return <Landmark size={15} />;
}

export function kindName(t: Translate, kind: string) {
    if (kind === 'framework') return t('Framework');
    if (kind === 'zone') return t('Zone');
    if (kind === 'country') return t('Country');
    return kind;
}

const TAX_KINDS: Record<string, string> = {
    vat: msg('Value-added tax (TVA)'),
    withholding: msg('Withholding tax'),
    income_tax: msg('Income tax'),
    other: msg('Other tax'),
};

const FREQUENCIES: Record<string, string> = {
    monthly: msg('Every month'),
    quarterly: msg('Every quarter'),
    yearly: msg('Every year'),
    event: msg('When an event happens'),
};

/** Plain words for a stored value; unknown values are spelled out, never shown raw. */
export function sentence(value: string) {
    const text = value.replace(/[_-]+/g, ' ').trim();
    return text ? text.charAt(0).toUpperCase() + text.slice(1) : text;
}

export function taxKindName(t: Translate, kind: string) {
    return TAX_KINDS[kind] ? t(TAX_KINDS[kind]) : sentence(kind);
}

export function frequencyName(t: Translate, frequency: string) {
    return FREQUENCIES[frequency]
        ? t(FREQUENCIES[frequency])
        : sentence(frequency);
}
