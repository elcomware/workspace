import { useT, type Translate } from '@/lib/i18n';

export type PublicContact = {
    organisation: string;
    address: string;
    phone: string;
    email: string;
    linkedin: string;
    github: string;
    whatsapp: string;
    facebook: string;
    instagram: string;
    youtube: string;
    x: string;
};

export const emptyContact: PublicContact = {
    organisation: '',
    address: '',
    phone: '',
    email: '',
    linkedin: '',
    github: '',
    whatsapp: '',
    facebook: '',
    instagram: '',
    youtube: '',
    x: '',
};

const domains: Record<string, string[]> = {
    linkedin: ['linkedin.com'],
    github: ['github.com'],
    facebook: ['facebook.com'],
    instagram: ['instagram.com'],
    youtube: ['youtube.com'],
    whatsapp: ['wa.me', 'api.whatsapp.com', 'whatsapp.com'],
    x: ['x.com', 'twitter.com'],
};

const labels: Record<keyof PublicContact, string> = {
    organisation: 'Company name',
    address: 'Office or postal address',
    phone: 'Public phone',
    email: 'Public email',
    linkedin: 'LinkedIn',
    github: 'GitHub',
    whatsapp: 'WhatsApp',
    facebook: 'Facebook',
    instagram: 'Instagram',
    youtube: 'YouTube',
    x: 'X',
};

const keys = Object.keys(labels) as (keyof PublicContact)[];

export function contactIssue(data: PublicContact, t: Translate): string {
    for (const key of keys) {
        const raw = data[key];
        if (typeof raw !== 'string' || raw.length > 350)
            return t('Use up to 350 characters per contact field.');
        if (!raw) continue;
        if (key === 'organisation' && raw.trim() && raw.length <= 90) continue;
        if (key === 'phone' && raw === '+228 XX XX XX XX') continue;
        if (
            Object.hasOwn(domains, key) &&
            raw.toLowerCase() === '[' + key + ']'
        )
            continue;
        if (key === 'address' && raw.trim()) continue;
        if (
            key === 'phone' &&
            /^\+?[\d ()-]{6,35}$/.test(raw) &&
            raw.replace(/\D/g, '').length >= 6
        )
            continue;
        if (
            key === 'email' &&
            /^[a-zA-Z0-9._+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/.test(raw)
        )
            continue;
        if (Object.hasOwn(domains, key)) {
            try {
                const url = new URL(raw);
                if (
                    url.protocol === 'https:' &&
                    !url.username &&
                    !url.password &&
                    !url.port &&
                    !/[\s\\]/.test(raw) &&
                    url.pathname.length > 1 &&
                    domains[key].some(
                        (d) =>
                            url.hostname === d ||
                            url.hostname.endsWith('.' + d),
                    )
                )
                    continue;
            } catch {
                // fall through to error
            }
            return t(
                'Enter the full HTTPS address of your :provider profile or clear this field.',
                {
                    provider: labels[key],
                },
            );
        }
        return t('Check :field in Contact details.', { field: t(labels[key]) });
    }
    return '';
}

export function ContactFields({
    value,
    onChange,
}: {
    value: PublicContact;
    onChange: (next: PublicContact) => void;
}) {
    const { t } = useT();
    const problem = contactIssue(value, t);
    const examples =
        value.email.endsWith('.example') ||
        value.phone.includes('XX') ||
        Object.values(value).some((v) => v.includes('['));

    return (
        <>
            <p>
                {t(
                    'Leave a field empty to hide it. Use the full HTTPS link for each social profile.',
                )}
            </p>
            {examples && (
                <p className="ew-contact-examples">
                    {t(
                        'Bracketed entries, the example email and the phone number with Xs are placeholders. Replace them with public details or clear them to hide them.',
                    )}
                </p>
            )}
            <div className="ew-contact-grid">
                {keys.map((key) => {
                    const change = (text: string) =>
                        onChange({ ...value, [key]: text });
                    const type =
                        key === 'phone'
                            ? 'tel'
                            : key === 'email'
                              ? 'email'
                              : 'text';
                    const social = ![
                        'organisation',
                        'address',
                        'phone',
                        'email',
                    ].includes(key);
                    const hint =
                        key === 'organisation'
                            ? t('Organisation name')
                            : key === 'phone'
                              ? '+228 …'
                              : key === 'email'
                                ? 'contact@example.org'
                                : 'https://…';
                    return (
                        <label key={key} data-field={key}>
                            {social ? labels[key] : t(labels[key])}
                            {key === 'address' ? (
                                <textarea
                                    rows={3}
                                    value={value[key]}
                                    maxLength={350}
                                    autoComplete="off"
                                    onChange={(e) => change(e.target.value)}
                                />
                            ) : (
                                <input
                                    type={type}
                                    inputMode={social ? 'url' : undefined}
                                    value={value[key]}
                                    placeholder={hint}
                                    autoComplete="off"
                                    spellCheck={false}
                                    maxLength={
                                        key === 'organisation' ? 90 : 350
                                    }
                                    onChange={(e) => change(e.target.value)}
                                />
                            )}
                        </label>
                    );
                })}
            </div>
            {problem && <p role="alert">{problem}</p>}
        </>
    );
}
