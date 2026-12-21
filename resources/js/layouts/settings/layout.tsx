import './account-settings.css';
import { Link, usePage } from '@inertiajs/react';
import {
    Laptop,
    ShieldCheck,
    SlidersHorizontal,
    UserRound,
} from 'lucide-react';
import type { PropsWithChildren } from 'react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { Auth } from '@/types';

type AccountCard = {
    name: string;
    email: string;
    avatar: string | null;
    role: string;
    organization: string;
    organization_slug?: string | null;
    two_factor_enabled?: boolean;
};

type SharedProps = {
    auth: Auth;
    account?: AccountCard;
    workspace?: {
        role?: string | null;
        currentOrganization?: { name: string } | null;
        organizations?: { name: string }[];
    };
};

const tabs = [
    { label: 'Profile', href: '/settings/profile', Icon: UserRound },
    {
        label: 'Preferences',
        href: '/settings/appearance',
        Icon: SlidersHorizontal,
    },
    { label: 'Security', href: '/settings/security', Icon: ShieldCheck },
    { label: 'Sessions', href: '/settings/sessions', Icon: Laptop },
];

const initials = (name: string) =>
    name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((w) => w[0] ?? '')
        .join('')
        .toUpperCase() || '?';

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { auth, account, workspace } = usePage<SharedProps>().props;

    const name = account?.name || auth.user?.name || 'User';
    const email = account?.email || auth.user?.email || '';
    const avatar =
        account?.avatar ??
        (auth.user?.avatar ? String(auth.user.avatar) : null);
    const role = account?.role || workspace?.role || 'Member';
    const org =
        account?.organization ||
        workspace?.currentOrganization?.name ||
        workspace?.organizations?.[0]?.name ||
        'Workspace';
    const has2fa = Boolean(
        account?.two_factor_enabled ?? auth.user?.two_factor_confirmed_at,
    );

    return (
        <div className="ac-page">
            <h1>My account</h1>
            <nav
                className="suite-tabs ws-view-strip"
                aria-label="Account settings"
            >
                {tabs.map(({ label, href, Icon }) => {
                    const active = isCurrentOrParentUrl(href);
                    return (
                        <Link
                            key={href}
                            href={href}
                            aria-current={active ? 'page' : undefined}
                        >
                            <Icon size={16} />
                            {label}
                        </Link>
                    );
                })}
            </nav>

            <div className="ac-grid">
                <aside aria-label="Account summary">
                    <span className="ac-avatar">
                        {avatar ? (
                            <img src={avatar} alt={name} />
                        ) : (
                            initials(name)
                        )}
                    </span>
                    <div>
                        <h2>{name}</h2>
                        <p>
                            {role} · {org}
                        </p>
                        <small>{email}</small>
                    </div>
                    <Link data-secured={has2fa} href="/settings/security">
                        <ShieldCheck size={16} />
                        {has2fa ? '2FA enabled' : '2FA recommended'}
                    </Link>
                </aside>

                <section>{children}</section>
            </div>
        </div>
    );
}
