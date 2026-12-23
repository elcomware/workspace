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
            <Icon size={18} />
        </span>
    );
}
