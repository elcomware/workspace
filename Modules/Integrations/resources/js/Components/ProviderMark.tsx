import type { ReactNode } from 'react';
import {
    Boxes,
    Bot,
    HardDrive,
    GitBranch,
    MessageCircle,
    MessagesSquare,
    Network,
    Waypoints,
} from 'lucide-react';

const marks = {
    slack: {
        icon: MessagesSquare,
        tone: 'marketing',
        image: '/brand/providers/slack.png',
    },
    google: { icon: HardDrive, tone: 'publishing' },
    hubspot: { icon: Waypoints, tone: 'sales' },
    whatsapp: { icon: MessageCircle, tone: 'finance' },
    github: { icon: GitBranch, tone: 'governance' },
    ai: { icon: Bot, tone: 'direction' },
    asana: { icon: Boxes, tone: 'people' },
} as const;

/** Rich functional pictograms: provider names stay explicit; these are not brand logos. */
function ProviderIllustration({ provider }: { provider: string }) {
    const illustrations: Record<string, ReactNode> = {
        google: (
            <>
                <path fill="currentColor" opacity=".22" d="M4 7h24v20H4z" />
                <rect x="4" y="7" width="24" height="20" rx="3" />
                <path d="M4 13h24M10 19h12m-10 4h8" />
                <path fill="currentColor" d="M8 4h16v4H8z" />
            </>
        ),
        hubspot: (
            <>
                <rect
                    x="3"
                    y="5"
                    width="26"
                    height="23"
                    rx="3"
                    fill="currentColor"
                    fillOpacity=".18"
                />
                <circle cx="11" cy="13" r="3" fill="currentColor" />
                <path d="M5 24c0-8 12-8 12 0M20 12h5m-5 6h5m-5 5h4" />
            </>
        ),
        asana: (
            <>
                <rect
                    x="8"
                    y="3"
                    width="20"
                    height="24"
                    rx="2"
                    fill="currentColor"
                    fillOpacity=".13"
                />
                <path d="M4 8v21h20M12 10l2 2 4-4m-6 10 2 2 4-4m2-4h4m-4 8h4" />
            </>
        ),
        whatsapp: (
            <>
                <path
                    d="M7 4h17a4 4 0 0 1 4 4v10a4 4 0 0 1-4 4h-8l-6 5v-5H7a4 4 0 0 1-4-4V8a4 4 0 0 1 4-4Z"
                    fill="currentColor"
                    fillOpacity=".2"
                />
                <path d="M10 11h11m-11 5h8" />
                <path d="M29 13v11a4 4 0 0 1-4 4h-8" />
            </>
        ),
        ai: (
            <>
                <rect
                    x="5"
                    y="9"
                    width="22"
                    height="19"
                    rx="5"
                    fill="currentColor"
                    fillOpacity=".19"
                />
                <path d="M16 3v6m-4-4h8M3 15v7m26-7v7m-17 1h8" />
                <circle cx="11" cy="16" r="2" fill="currentColor" />
                <circle cx="21" cy="16" r="2" fill="currentColor" />
            </>
        ),
    };
    const artwork = illustrations[provider];
    return artwork ? (
        <svg
            viewBox="0 0 32 32"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.7"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
        >
            {artwork}
        </svg>
    ) : null;
}

/** Actual provider imagery where permitted; otherwise a distinct functional glyph, never a fake logo. */
export function ProviderMark({ provider }: { provider: string }) {
    const mark = Object.hasOwn(marks, provider)
        ? marks[provider as keyof typeof marks]
        : ({ icon: Network, tone: 'direction' } as const);
    const Icon = mark.icon;
    return 'image' in mark ? (
        <span className="provider-mark" aria-hidden="true">
            <img src={mark.image} alt="" width={24} height={24} />
        </span>
    ) : (
        <span
            aria-hidden="true"
            className="v-icon-tile is-sm"
            data-workspace={mark.tone}
        >
            <ProviderIllustration provider={provider} />
            {!['google', 'hubspot', 'asana', 'whatsapp', 'ai'].includes(
                provider,
            ) && <Icon size={18} />}
        </span>
    );
}
