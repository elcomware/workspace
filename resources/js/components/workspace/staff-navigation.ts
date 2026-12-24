import { type Translate } from '@/lib/i18n';
import {
    BookOpen,
    BookOpenCheck,
    BriefcaseBusiness,
    Building2,
    CalendarDays,
    Captions,
    ChartNoAxesCombined,
    CircleHelp,
    ClipboardCheck,
    Contact,
    ContactRound,
    Compass,
    FileText,
    FolderKanban,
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
    NotebookTabs,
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
    Wrench,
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
    t: Translate,
    org: string | null,
    unread: number,
    supportUnread: number,
    canManagePeople: boolean,
    canAssignTasks: boolean,
    canManageControls: boolean,
    canManageEntities: boolean,
    canManageClientSpaces: boolean,
    canReadFinance: boolean,
    canViewProcessHealth: boolean,
    url: string,
): NavSection[] {
    const work = (module: string, view?: string) =>
        org ? `/work/${org}/${module}${view ? `?view=${view}` : ''}` : '/work';

    const financeBase = work('finance');
    const [path, query = ''] = url.split('#')[0].split('?');
    const entity =
        path === financeBase ? new URLSearchParams(query).get('entity') : null;
    const finance = (section?: string) => {
        if (!org) return '/work';
        const params = new URLSearchParams();
        if (section) params.set('section', section);
        if (entity && /^[1-9][0-9]*$/.test(entity))
            params.set('entity', entity);
        return params.size > 0 ? `${financeBase}?${params}` : financeBase;
    };

    return [
        {
            name: '',
            links: [
                {
                    key: 'overview',
                    ownHeading: true,
                    label: t('Dashboard'),
                    href: dashboard.url(),
                    icon: LayoutDashboard,
                },
                {
                    key: 'ecosystem',
                    heading: t('Elcomware'),
                    label: t('Ecosystem'),
                    href: work('integrations', 'ecosystem'),
                    icon: Network,
                },
                {
                    key: 'mine',
                    label: t('My work'),
                    href: `${dashboard.url()}?view=mine`,
                    icon: ListChecks,
                },
                {
                    key: 'inbox',
                    badge: unread,
                    label: t('Inbox'),
                    href: work('communications'),
                    icon: Inbox,
                },
            ],
        },
        {
            name: t('Direction'),
            icon: Compass,
            tone: 'direction' as const,
            links: [
                {
                    key: 'strategy',
                    label: t('Strategy'),
                    href: work('strategy'),
                    icon: Target,
                },
                {
                    key: 'units',
                    label: t('Business units'),
                    href: work('strategy', 'units'),
                    icon: Building2,
                },
                ...(org && canManageEntities
                    ? [
                          {
                              key: 'legal-entities',
                              label: t('Legal entities'),
                              href: work('access/entities'),
                              icon: Landmark,
                          },
                      ]
                    : []),
                {
                    key: 'reports',
                    label: t('Reporting'),
                    href: work('reporting'),
                    icon: ChartNoAxesCombined,
                },
            ],
        },
        {
            name: t('Marketing'),
            icon: Megaphone,
            tone: 'marketing' as const,
            links: [
                {
                    key: 'marketing',
                    label: t('Marketing'),
                    href: work('marketing'),
                    icon: Megaphone,
                },
                {
                    key: 'cms',
                    label: t('Website CMS'),
                    href: work('publishing'),
                    icon: Newspaper,
                },
                {
                    key: 'pages',
                    label: t('Page builder'),
                    href: work('publishing', 'pages'),
                    icon: BookOpen,
                },
                {
                    key: 'offers',
                    label: t('Offers & pricing'),
                    href: work('catalogue'),
                    icon: Tags,
                },
            ],
        },
        {
            name: t('Sales'),
            icon: Handshake,
            tone: 'sales' as const,
            links: [
                {
                    key: 'crm',
                    label: t('Sales pipeline'),
                    href: work('sales'),
                    icon: Kanban,
                },
                {
                    key: 'contacts',
                    label: t('Contacts'),
                    href: work('sales', 'contacts'),
                    icon: ContactRound,
                },
                {
                    key: 'proposals',
                    label: t('Proposals'),
                    href: work('sales', 'proposals'),
                    icon: FileText,
                },
            ],
        },
        {
            name: t('Delivery'),
            icon: FolderKanban,
            tone: 'delivery' as const,
            links: [
                {
                    key: 'projects',
                    label: t('Portfolio'),
                    href: work('delivery'),
                    icon: Layers3,
                },
                ...(org && canManageClientSpaces
                    ? [
                          {
                              key: 'portal',
                              label: t('Client spaces'),
                              href: work('portal'),
                              icon: Handshake,
                          },
                      ]
                    : []),
                {
                    key: 'support',
                    badge: supportUnread,
                    label: t('Support'),
                    href: work('support'),
                    icon: LifeBuoy,
                },
            ],
        },
        {
            name: t('Operations'),
            icon: Wrench,
            tone: 'operations' as const,
            links:
                org && canViewProcessHealth
                    ? [
                          {
                              key: 'procurement',
                              exactOnly: true,
                              label: t('Procurement'),
                              href: work('operations'),
                              icon: ShoppingCart,
                          },
                          {
                              key: 'process-health',
                              label: t('Process health'),
                              href: work('operations/process-health'),
                              icon: ClipboardCheck,
                              ownHeading: true,
                          },
                      ]
                    : [],
        },
        ...(org && canReadFinance
            ? [
                  {
                      name: t('Finance'),
                      icon: Wallet,
                      tone: 'finance' as const,
                      links: [
                          {
                              key: 'finance-overview',
                              ownHeading: true,
                              label: t('Finance overview'),
                              href: finance(),
                              icon: LayoutDashboard,
                          },
                          {
                              key: 'finance-invoices',
                              ownHeading: true,
                              label: t('Invoices'),
                              href: finance('invoices'),
                              icon: ReceiptText,
                          },
                          {
                              key: 'finance-banking',
                              ownHeading: true,
                              label: t('Bank and cash'),
                              href: finance('banking'),
                              icon: Landmark,
                          },
                          {
                              key: 'finance-journals',
                              ownHeading: true,
                              label: t('Journals'),
                              href: finance('journals'),
                              icon: BookOpenCheck,
                          },
                          {
                              key: 'finance-ledger',
                              ownHeading: true,
                              label: t('General ledger'),
                              href: finance('ledger'),
                              icon: NotebookTabs,
                          },
                          {
                              key: 'finance-trial-balance',
                              ownHeading: true,
                              label: t('Trial balance'),
                              href: finance('trial-balance'),
                              icon: Scale,
                          },
                          {
                              key: 'finance-chart',
                              ownHeading: true,
                              label: t('Chart of accounts'),
                              href: finance('chart'),
                              icon: ListTree,
                          },
                          {
                              key: 'finance-assets',
                              ownHeading: true,
                              label: t('Fixed assets'),
                              href: finance('assets'),
                              icon: Wrench,
                          },
                          {
                              key: 'finance-periods',
                              ownHeading: true,
                              label: t('Periods'),
                              href: finance('periods'),
                              icon: CalendarDays,
                          },
                          {
                              key: 'finance-reports',
                              ownHeading: true,
                              label: t('Reports'),
                              href: finance('reports'),
                              icon: ChartNoAxesCombined,
                          },
                      ],
                  },
              ]
            : []),
        {
            name: t('People'),
            icon: UsersRound,
            tone: 'people' as const,
            links: [
                {
                    key: 'people',
                    label: t('People directory'),
                    href: work('people'),
                    icon: Contact,
                },

                {
                    key: 'people-organisation',
                    label: t('Organisation'),
                    href: work('people', 'organisation'),
                    icon: Network,
                },
                ...(canManagePeople
                    ? [
                          {
                              key: 'people-hiring',
                              label: t('Hiring'),
                              href: work('people', 'hiring'),
                              icon: FolderKanban,
                          },
                      ]
                    : []),
                {
                    key: 'people-roles',
                    label: t('Open roles'),
                    href: work('people', 'roles'),
                    icon: BriefcaseBusiness,
                },
                {
                    key: 'people-onboarding',
                    label: t('Onboarding'),
                    href: work('people', 'onboarding'),
                    icon: ClipboardCheck,
                },
                {
                    key: 'people-leave',
                    label: t('Annual leave'),
                    href: work('people', 'leave'),
                    icon: CalendarDays,
                },
                ...(canAssignTasks
                    ? [
                          {
                              key: 'team',
                              label: t('Team'),
                              href: work('people', 'team'),
                              icon: UsersRound,
                          },
                      ]
                    : []),
                {
                    key: 'payroll',
                    label: t('Payroll & slips'),
                    href: work('payroll'),
                    icon: Wallet,
                },
                {
                    key: 'reviews',
                    label: t('Performance'),
                    href: work('performance'),
                    icon: NotebookPen,
                },
                {
                    key: 'careers',
                    label: t('Careers'),
                    href: work('people', 'careers'),
                    icon: BriefcaseBusiness,
                },
            ],
        },
        {
            name: t('Publishing'),
            icon: Newspaper,
            tone: 'publishing' as const,
            links: [
                {
                    key: 'studio',
                    label: t('Document studio'),
                    href: work('documents'),
                    icon: Captions,
                },
                {
                    key: 'media',
                    label: t('Media library'),
                    href: media.url(),
                    icon: Images,
                },
                {
                    key: 'menus',
                    label: t('Menu builder'),
                    href: work('publishing', 'menus'),
                    icon: ListTree,
                },
                {
                    key: 'locales',
                    label: t('Locale builder'),
                    href: work('publishing', 'locales'),
                    icon: Languages,
                },
            ],
        },
        ...(org && canManageControls
            ? [
                  {
                      name: t('Governance'),
                      icon: ShieldCheck,
                      tone: 'governance' as const,
                      links: [
                          {
                              key: 'settings-controls',
                              ownHeading: true,
                              label: t('Controls & evidence'),
                              href: work('access/controls'),
                              icon: ClipboardCheck,
                          },
                          {
                              key: 'governance-review-calendar',
                              ownHeading: true,
                              label: t('Review calendar'),
                              href: work('access/review-calendar'),
                              icon: CalendarDays,
                          },
                      ],
                  },
              ]
            : []),
        {
            name: t('Settings & tools'),
            icon: Settings,
            tone: 'clients' as const,
            links: [
                {
                    key: 'settings',
                    label: t('Organisation settings'),
                    href: work('access'),
                    icon: Settings,
                    preserveWithinPage: true,
                },
                {
                    key: 'settings-team-access',
                    label: t('Team access'),
                    href: org ? `/work/${org}/access?tab=access` : '/work',
                    icon: UsersRound,
                    preserveWithinPage: true,
                },
                {
                    key: 'settings-permissions',
                    label: t('Permissions'),
                    href: org ? `/work/${org}/access?tab=permissions` : '/work',
                    icon: ShieldCheck,
                    preserveWithinPage: true,
                },
                {
                    key: 'integrations',
                    label: t('Integrations'),
                    href: work('integrations'),
                    icon: Plug,
                },
                {
                    key: 'numbering',
                    label: t('Numbering'),
                    href: org ? `/work/${org}/access/numbering` : '/work',
                    icon: Hash,
                },
                ...(org && canReadFinance
                    ? [
                          {
                              key: 'country-rules',
                              label: t('Country rules'),
                              href: work('jurisdictions'),
                              icon: Scale,
                          },
                      ]
                    : []),
            ],
        },
    ];
}

export function staffNavigation(
    t: Translate,
    workspace: WorkspaceContext,
    url: string,
): WorkspaceNavigation {
    const org =
        workspace.currentOrganization ?? workspace.organizations[0] ?? null;
    const tools: NavigationLink[] = [
        { label: t('All organisations'), href: '/work', icon: Building2 },
    ];
    if (org)
        tools.push({
            label: t('Help & workspace guide'),
            href: `/work/${org.slug}/integrations?view=ecosystem`,
            icon: CircleHelp,
        });
    const sections = buildSections(
        t,
        org?.slug ?? null,
        workspace.unread,
        workspace.supportUnread ?? 0,
        workspace.navigation?.canManagePeople ?? false,
        workspace.navigation?.canAssignTasks ?? false,
        workspace.navigation?.canManageControls ?? false,
        workspace.navigation?.canManageEntities ?? false,
        workspace.navigation?.canManageClientSpaces ?? false,
        workspace.navigation?.canReadFinance ?? false,
        workspace.navigation?.canViewProcessHealth ?? false,
        url,
    ).filter((section) => section.links.length > 0);
    if (!org)
        for (const section of sections)
            for (const link of section.links)
                if (link.href === '/work') link.exactOnly = true;
    return {
        home: dashboard.url(),
        label: t('Workspace'),
        brand: org?.name ?? t('Workspace'),
        role: workspace.role ?? org?.name ?? t('Workspace member'),
        search: t('Search workspace'),
        preferenceKey: 'ew-sidebar',
        sections,
        alert: org
            ? {
                  href: `/work/${org.slug}/communications`,
                  label: t('Inbox, :count unread', { count: workspace.unread }),
                  title: t('View inbox'),
                  active: workspace.unread > 0,
              }
            : undefined,
        profile: [
            { label: t('Profile'), href: '/settings/profile', icon: UserRound },
            {
                label: t('Preferences'),
                href: '/settings/appearance',
                icon: Settings,
            },
            {
                label: t('Security'),
                href: '/settings/security',
                icon: ShieldCheck,
            },
            { label: t('Sessions'), href: '/settings/sessions', icon: Laptop },
        ],
        switcher:
            org && workspace.organizations.length > 1
                ? {
                      label: t('Organisation'),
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
