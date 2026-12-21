import {
    BookOpen,
    BriefcaseBusiness,
    Building2,
    Captions,
    ChartNoAxesCombined,
    CircleHelp,
    Contact,
    ContactRound,
    FileText,
    Images,
    Handshake,
    Hash,
    Inbox,
    Kanban,
    Landmark,
    Languages,
    Laptop,
    Layers3,
    LayoutDashboard,
    LifeBuoy,
    ListChecks,
    ListTree,
    Megaphone,
    Network,
    Newspaper,
    NotebookPen,
    Plug,
    ReceiptText,
    Scale,
    Settings,
    ShieldCheck,
    ShoppingCart,
    Tags,
    Target,
    UserRound,
    UsersRound,
    Wallet,
} from 'lucide-react';
import { dashboard } from '@/routes';
import { index as media } from '@/routes/media';
import type { WorkspaceContext } from '@/types/global';
import type {
    NavSection,
    NavigationLink,
    WorkspaceNavigation,
} from './navigation';
function buildSections(
    org: string | null,
    unread: number,
    supportUnread: number,
): NavSection[] {
    const work = (module: string, view?: string) =>
        org ? `/work/${org}/${module}${view ? `?view=${view}` : ''}` : '/work';

    return [
        {
            name: '',
            links: [
                {
                    key: 'overview',
                    ownHeading: true,
                    label: 'Dashboard',
                    href: dashboard.url(),
                    icon: LayoutDashboard,
                },
                {
                    key: 'ecosystem',
                    heading: 'Elcomware Workspace',
                    label: 'Ecosystem',
                    href: work('integrations', 'ecosystem'),
                    icon: Network,
                },
                {
                    key: 'mine',
                    label: 'My work',
                    href: `${dashboard.url()}?view=mine`,
                    icon: ListChecks,
                },
                {
                    key: 'inbox',
                    badge: unread,
                    label: 'Inbox',
                    href: work('communications'),
                    icon: Inbox,
                },
            ],
        },
        {
            name: 'Direction',
            links: [
                {
                    key: 'strategy',
                    label: 'Strategy',
                    href: work('strategy'),
                    icon: Target,
                },
                {
                    key: 'units',
                    label: 'Business units',
                    href: work('strategy', 'units'),
                    icon: Building2,
                },
                {
                    key: 'legal-entities',
                    label: 'Legal entities',
                    href: org ? `/work/${org}/access/entities` : '/work',
                    icon: Landmark,
                },
                {
                    key: 'reports',
                    label: 'Reporting',
                    href: work('reporting'),
                    icon: ChartNoAxesCombined,
                },
            ],
        },
        {
            name: 'Marketing',
            links: [
                {
                    key: 'marketing',
                    label: 'Marketing',
                    href: work('marketing'),
                    icon: Megaphone,
                },
                {
                    key: 'cms',
                    label: 'Website CMS',
                    href: work('publishing'),
                    icon: Newspaper,
                },
                {
                    key: 'pages',
                    label: 'Page builder',
                    href: work('publishing', 'pages'),
                    icon: BookOpen,
                },
                {
                    key: 'offers',
                    label: 'Offers & pricing',
                    href: work('catalogue'),
                    icon: Tags,
                },
            ],
        },
        {
            name: 'Sales',
            links: [
                {
                    key: 'crm',
                    label: 'Sales pipeline',
                    href: work('sales'),
                    icon: Kanban,
                },
                {
                    key: 'contacts',
                    label: 'Contacts',
                    href: work('sales', 'contacts'),
                    icon: ContactRound,
                },
                {
                    key: 'proposals',
                    label: 'Proposals',
                    href: work('sales', 'proposals'),
                    icon: FileText,
                },
            ],
        },
        {
            name: 'Delivery',
            links: [
                {
                    key: 'projects',
                    label: 'Portfolio',
                    href: work('delivery'),
                    icon: Layers3,
                },
                {
                    key: 'portal',
                    label: 'Client spaces',
                    href: work('portal'),
                    icon: Handshake,
                },
                {
                    key: 'support',
                    badge: supportUnread,
                    label: 'Support',
                    href: work('support'),
                    icon: LifeBuoy,
                },
            ],
        },
        {
            name: 'Operations',
            links: [
                {
                    key: 'procurement',
                    label: 'Procurement',
                    href: work('operations'),
                    icon: ShoppingCart,
                },
            ],
        },
        {
            name: 'Finance',
            links: [
                {
                    key: 'finance',
                    label: 'Finance',
                    href: work('finance'),
                    icon: ReceiptText,
                },
            ],
        },
        {
            name: 'People',
            links: [
                {
                    key: 'people',
                    label: 'People & hiring',
                    href: work('people'),
                    icon: Contact,
                },
                {
                    key: 'team',
                    label: 'Team',
                    href: work('people', 'team'),
                    icon: UsersRound,
                },
                {
                    key: 'payroll',
                    label: 'Payroll & slips',
                    href: work('payroll'),
                    icon: Wallet,
                },
                {
                    key: 'reviews',
                    label: 'Performance',
                    href: work('performance'),
                    icon: NotebookPen,
                },
                {
                    key: 'careers',
                    label: 'Careers',
                    href: work('people', 'careers'),
                    icon: BriefcaseBusiness,
                },
            ],
        },
        {
            name: 'Publishing',
            links: [
                {
                    key: 'studio',
                    label: 'Document studio',
                    href: work('documents'),
                    icon: Captions,
                },
                {
                    key: 'media',
                    label: 'Media library',
                    href: media.url(),
                    icon: Images,
                },
                {
                    key: 'menus',
                    label: 'Menu builder',
                    href: work('publishing', 'menus'),
                    icon: ListTree,
                },
                {
                    key: 'locales',
                    label: 'Locale builder',
                    href: work('publishing', 'locales'),
                    icon: Languages,
                },
            ],
        },
        {
            name: 'Settings & tools',
            links: [
                {
                    key: 'settings',
                    label: 'Settings',
                    href: work('access'),
                    icon: Settings,
                },
                {
                    key: 'integrations',
                    label: 'Integrations',
                    href: work('integrations'),
                    icon: Plug,
                },
                {
                    key: 'numbering',
                    label: 'Numbering',
                    href: org ? `/work/${org}/access/numbering` : '/work',
                    icon: Hash,
                },
                {
                    key: 'country-rules',
                    label: 'Country rules',
                    href: work('jurisdictions'),
                    icon: Scale,
                },
            ],
        },
    ];
}

export function staffNavigation(
    workspace: WorkspaceContext,
): WorkspaceNavigation {
    const org =
        workspace.currentOrganization ?? workspace.organizations[0] ?? null;
    const tools: NavigationLink[] = [
        { label: 'All organisations', href: '/work', icon: Building2 },
    ];
    if (org)
        tools.push({
            label: 'Help & workspace guide',
            href: `/work/${org.slug}/integrations?view=ecosystem`,
            icon: CircleHelp,
        });
    const sections = buildSections(
        org?.slug ?? null,
        workspace.unread,
        workspace.supportUnread ?? 0,
    );
    if (!org)
        for (const section of sections)
            for (const link of section.links)
                if (link.href === '/work') link.exactOnly = true;
    return {
        home: dashboard.url(),
        label: 'Workspace',
        brand: org?.name ?? 'Workspace',
        role: workspace.role ?? org?.name ?? 'Workspace member',
        search: 'Search workspace',
        preferenceKey: 'ew-sidebar',
        sections,
        alert: org
            ? {
                  href: `/work/${org.slug}/communications`,
                  label: `Inbox, ${workspace.unread} unread`,
                  title: 'View inbox',
                  active: workspace.unread > 0,
              }
            : undefined,
        profile: [
            { label: 'Profile', href: '/settings/profile', icon: UserRound },
            {
                label: 'Preferences',
                href: '/settings/appearance',
                icon: Settings,
            },
            {
                label: 'Security',
                href: '/settings/security',
                icon: ShieldCheck,
            },
            { label: 'Sessions', href: '/settings/sessions', icon: Laptop },
        ],
        switcher:
            org && workspace.organizations.length > 1
                ? {
                      label: 'Organisation',
                      value: org.slug,
                      options: workspace.organizations.map((o) => ({
                          label: o.name,
                          value: o.slug,
                          href: `/work/${o.slug}/access`,
                      })),
                  }
                : undefined,
        tools,
    };
}
