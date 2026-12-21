import type { ReactNode } from 'react';
import { icons } from '../lib/icons';
import { brandMark } from '@/lib/media-slots';

// Port of the prototype's components/ShortHero.astro.
export function ShortHero({
    eyebrow,
    label,
    title,
    description,
    titleId,
    icon = 'compass',
    children,
}: {
    eyebrow?: string;
    label?: ReactNode;
    title: string;
    description?: string;
    titleId?: string;
    icon?: string;
    children?: ReactNode;
}) {
    return (
        <header className="overview short-hero">
            <div className="sh-copy">
                <div className="sh-topic">
                    <svg
                        width="21"
                        height="21"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="1.6"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        aria-hidden="true"
                    >
                        <path d={icons[icon] ?? icons.compass}></path>
                    </svg>
                    <p className="eyebrow">{label ?? eyebrow}</p>
                </div>
                <h1 id={titleId}>{title}</h1>
                {description && <p className="summary">{description}</p>}
                {children}
            </div>
            <div className="sh-seal" aria-hidden="true">
                <img src={brandMark()} alt="" width="184" height="96" />
            </div>
        </header>
    );
}
