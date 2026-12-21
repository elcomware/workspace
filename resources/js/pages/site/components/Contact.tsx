import { Glyph } from './Glyph';
import { menuHref, type PublicContact } from '../lib/menus';
import type { Lang } from '../lib/model';

const profiles = {
    linkedin: 'LinkedIn',
    instagram: 'Instagram',
    facebook: 'Facebook',
    whatsapp: 'WhatsApp',
    youtube: 'YouTube',
    x: 'X',
    github: 'GitHub',
};
const symbols: Record<string, string> = {
    linkedin:
        'M3 9h4v12H3z M3 4.8a2 2 0 1 0 4 0a2 2 0 1 0-4 0 M11 21V9h3.5v1.7C17 7 21 9 21 13v8h-3.6v-7c0-2.6-3-2.5-3 .1V21Z',
    instagram:
        'M8 3H16Q21 3 21 8V16Q21 21 16 21H8Q3 21 3 16V8Q3 3 8 3Z M12 8a4 4 0 1 0 0 8a4 4 0 1 0 0-8 M17.4 6.65h.1',
    facebook:
        'M14 22v-9h3l.6-3.6H14V7q0-1.7 1.7-1.7H18V2h-3q-5 0-5 5v2.4H7V13h3v9Z',
    youtube:
        'M3 7Q4 5 12 5T21 7Q23 12 21 17Q20 19 12 19T3 17Q1 12 3 7Z M10 9v6l5-3Z',
    whatsapp:
        'M6.3 19.6 2 21l1.3-4.4A9.6 9.6 0 1 1 6.3 19.6Z M8 7q-1.5 1.4 0 4.5q2 4 6.5 5c2 .3 3-2.5 2.5-2.8l-2.5-1.2-1.3 1.1q-2.1-1-3-3L11 9 9.6 6.5q-1-.2-1.6.5Z',
    github: 'M9 22v-3c-3 .6-4-.6-4.8-2.5L3 15.4 M15 22v-3.6q0-1.55-.95-2.4c4-.4 6.45-2.3 6.45-6A5.4 5.4 0 0 0 19 6c.45-1.55.2-3-.2-4-1.55.1-3 .8-4 1.6a12 12 0 0 0-5.6 0C8 2.75 6.4 2.1 5 2c-.4 1.4-.45 2.5 0 4a5.4 5.4 0 0 0-1.5 4c0 3.7 2.45 5.6 6.45 6Q9 16.9 9 18.4',
    x: 'M3 3h5l13 18h-5Z M3 21l7.4-8.2 M14 9l6-6',
};
type Props = { info: PublicContact; lang: Lang };
export function Socials({ info, lang }: Props) {
    const links =
        info.socials ??
        Object.entries(profiles).map(([key, label]) => ({
            label,
            url: info[key as keyof typeof profiles],
        }));
    return (
        <div className="ew-socials">
            {links.map(({ label, url }) => {
                const href = menuHref(url, lang);
                if (!href.startsWith('https://')) return null;
                const key = label.toLowerCase();
                const symbol = Object.hasOwn(symbols, key)
                    ? symbols[key]
                    : undefined;
                return (
                    <a
                        key={url}
                        href={href}
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label={label}
                        title={label}
                    >
                        {symbol ? (
                            <svg
                                viewBox="0 0 24 24"
                                width="18"
                                height="18"
                                strokeWidth="1.8"
                                stroke="currentColor"
                                fill="none"
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                aria-hidden="true"
                            >
                                <path d={symbol} />
                            </svg>
                        ) : (
                            <span className="social-label">{label}</span>
                        )}
                    </a>
                );
            })}
        </div>
    );
}
export function Contacts({ info, lang }: Props) {
    const fr = lang === 'fr';
    const placeholder = fr ? 'Exemple de coordonnées' : 'Contact placeholder';
    const address = info.address?.split('\n') ?? [];
    const phone = info.phone;
    const email = info.email;
    return (
        <address className="ew-contacts ew-address">
            {info.organisation && <strong>{info.organisation}</strong>}
            {info.address && (
                <div>
                    <Glyph name="map" size={17} />
                    <div>
                        {address.map((part, i) => (
                            <div key={i}>
                                {fr
                                    ? part
                                          .replace(
                                              '[Street address]',
                                              '[Adresse]',
                                          )
                                          .replace(
                                              '[PO Box]',
                                              '[Boîte postale]',
                                          )
                                    : part}
                            </div>
                        ))}
                    </div>
                </div>
            )}
            {phone &&
                (phone.includes('X') ? (
                    <span className="ew-pending" title={placeholder}>
                        <Glyph name="phone" size={15} />
                        <bdi dir="ltr">{phone}</bdi>
                    </span>
                ) : (
                    <a href={'tel:' + phone.replace(/[^+0-9]/g, '')}>
                        <Glyph name="phone" size={15} />
                        <bdi dir="ltr">{phone}</bdi>
                    </a>
                ))}
            {email &&
                (email.endsWith('.example') ? (
                    <span className="ew-pending" title={placeholder}>
                        <Glyph name="mail" size={16} />
                        <bdi>{email}</bdi>
                    </span>
                ) : (
                    <a href={'mailto:' + email}>
                        <Glyph name="mail" size={16} />
                        <bdi>{email}</bdi>
                    </a>
                ))}
        </address>
    );
}
