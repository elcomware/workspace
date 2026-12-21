import { BookOpen, Globe2, Landmark } from 'lucide-react';
import { StatusChip } from '@/components/v11/Controls';

export function packChip(pack: { verified: boolean; status: string }) {
    if (pack.verified) {
        return (
            <StatusChip
                label="Rules status"
                value="Checked by an accountant"
                className="jpk-chip is-good"
            />
        );
    }
    if (pack.status === 'needs_setup') {
        return (
            <StatusChip
                label="Rules status"
                value="Needs setup"
                className="jpk-chip is-neutral"
            />
        );
    }
    return (
        <StatusChip
            label="Rules status"
            value="Not yet checked"
            className="jpk-chip is-warn"
        />
    );
}

export function packIcon(kind: string) {
    if (kind === 'framework') return <BookOpen size={15} />;
    if (kind === 'zone') return <Globe2 size={15} />;
    return <Landmark size={15} />;
}

export function kindName(kind: string) {
    if (kind === 'framework') return 'Framework';
    if (kind === 'zone') return 'Zone';
    if (kind === 'country') return 'Country';
    return kind;
}

const TAX_KINDS: Record<string, string> = {
    vat: 'Value-added tax (TVA)',
    withholding: 'Withholding tax',
    income_tax: 'Income tax',
    other: 'Other tax',
};

const FREQUENCIES: Record<string, string> = {
    monthly: 'Every month',
    quarterly: 'Every quarter',
    yearly: 'Every year',
    event: 'When an event happens',
};

/** Plain words for a stored value; unknown values are spelled out, never shown raw. */
export function sentence(value: string) {
    const text = value.replace(/[_-]+/g, ' ').trim();
    return text ? text.charAt(0).toUpperCase() + text.slice(1) : text;
}

export function taxKindName(kind: string) {
    return TAX_KINDS[kind] ?? sentence(kind);
}

export function frequencyName(frequency: string) {
    return FREQUENCIES[frequency] ?? sentence(frequency);
}
