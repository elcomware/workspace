import { type Translate } from '@/lib/i18n';
import {
    BookOpen,
    BookOpenCheck,
    GraduationCap,
    BriefcaseBusiness,
    Building2,
    CalendarDays,
    Captions,
    ChartNoAxesCombined,
    CircleHelp,
    ClipboardCheck,
    ShieldAlert,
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
    Mail,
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
import { calendar } from '@/routes/delivery/my-work';
import { index as contributions } from '@/routes/strategy/contributions';
import { scopedReturnHref, type WorkspaceCrumb } from './navigation-context';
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
    canManageFinance: boolean,
    canViewProcessHealth: boolean,
    canOverseeContributions: boolean,
    canViewSalesOrders: boolean,
    canManageLearning: boolean,
    canFacilitateLearning: boolean,
    canViewIndividualGrants: boolean,
    canViewRoles: boolean,
    canViewRoleAssignments: boolean,
    canViewStaffAccounts: boolean,
    canViewClientAccounts: boolean,
    canViewStaffInvitations: boolean,
    canManageTeamAccess: boolean,
    url: string,
    canViewClientInvitations = false,
    canViewSalesPipeline = false,
    canViewSalesContacts = false,
    canViewSalesProposals = false,
    canViewDocuments = false,
    canViewCommunications = false,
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
            ],
        },
        ...(org
            ? [
                  {
                      name: t('My work'),
                      icon: ListChecks,
                      landing: {
                          key: 'mine',
                          label: t('My work'),
                          href: dashboard.url({
                              query: { view: 'mine', organization: org },
                          }),
                          icon: ListChecks,
                      },
                      links: [
                          {
                              key: 'my-tasks',
                              label: t('Tasks'),
                              icon: ClipboardCheck,
                              href: dashboard.url({
                                  query: {
                                      view: 'mine',
                                      organization: org,
                                      work_tab: 'personal',
                                  },
                              }),
                          },
                          {
                              key: 'my-calendar',
                              label: t('Calendar'),
                              icon: CalendarDays,
                              href: calendar.url(org),
                          },
                          {
                              key: 'my-objectives',
                              label: t('My objectives'),
                              icon: Target,
                              href: contributions.url(org, {
                                  query: { view: 'mine', source: 'my-work' },
                              }),
                              ownHeading: true,
                          },
                      ],
                  },
              ]
            : [
                  {
                      name: '',
                      links: [
                          {
                              key: 'mine',
                              label: t('My work'),
                              href: dashboard.url({ query: { view: 'mine' } }),
                              icon: ListChecks,
                          },
                      ],
                  },
              ]),
        ...(canViewCommunications
            ? [
                  {
                      name: '',
                      links: [
                          {
                              key: 'inbox',
                              badge: unread,
                              label: t('Inbox'),
                              href: work('communications'),
                              icon: Inbox,
                          },
                      ],
                  },
              ]
            : []),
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
                ...(org && canOverseeContributions
                    ? [
                          {
                              key: 'contributions',
                              label: t('Contributions'),
                              href: contributions.url(org, {
                                  query: { view: 'all' },
                              }),
                              icon: ClipboardCheck,
                              ownHeading: true,
                          },
                      ]
                    : []),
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
        ...(canViewSalesPipeline ||
        canViewSalesContacts ||
        canViewSalesProposals ||
        canViewSalesOrders
            ? [
                  {
                      name: t('Sales'),
                      icon: Handshake,
                      tone: 'sales' as const,
                      links: [
                          ...(canViewSalesPipeline
                              ? [
                                    {
                                        key: 'crm',
                                        label: t('Sales pipeline'),
                                        href: work('sales'),
                                        icon: Kanban,
                                    },
                                ]
                              : []),
                          ...(canViewSalesContacts
                              ? [
                                    {
                                        key: 'contacts',
                                        label: t('Contacts'),
                                        href: work('sales', 'contacts'),
                                        icon: ContactRound,
                                    },
                                ]
                              : []),
                          ...(canViewSalesProposals
                              ? [
                                    {
                                        key: 'proposals',
                                        label: t('Proposals'),
                                        href: work('sales', 'proposals'),
                                        icon: FileText,
                                    },
                                ]
                              : []),
                          ...(canViewSalesOrders
                              ? [
                                    {
                                        key: 'orders',
                                        label: t('Orders'),
                                        href: work('sales/orders'),
                                        icon: ShoppingCart,
                                    },
                                ]
                              : []),
                      ],
                  },
              ]
            : []),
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
        ...(org && (canManageLearning || canFacilitateLearning)
            ? [
                  {
                      name: t('Learning'),
                      icon: GraduationCap,
                      tone: 'delivery' as const,
                      links: [
                          ...(canManageLearning
                              ? [
                                    {
                                        key: 'learning-overview',
                                        heading: t('Learning'),
                                        ownHeading: true,
                                        label: t('Overview'),
                                        href: work('learning'),
                                        icon: GraduationCap,
                                        exactOnly: true,
                                    },
                                    {
                                        key: 'learning-curriculum',
                                        label: t('Programmes & courses'),
                                        href: work('learning/curriculum'),
                                        icon: BookOpen,
                                        ownHeading: true,
                                    },
                                    {
                                        key: 'learning-offerings',
                                        label: t('Offerings & cohorts'),
                                        href: work('learning/offerings'),
                                        icon: UsersRound,
                                        ownHeading: true,
                                    },
                                    {
                                        key: 'learning-records',
                                        label: t('Learner records'),
                                        href: work('learning/records'),
                                        icon: UsersRound,
                                        ownHeading: true,
                                    },
                                    {
                                        key: 'learning-certificates',
                                        label: t('Certificates'),
                                        href: work('learning/certificates'),
                                        icon: GraduationCap,
                                        ownHeading: true,
                                    },
                                    {
                                        key: 'learning-reports',
                                        label: t('Learning reports'),
                                        href: work('learning/reports'),
                                        icon: ChartNoAxesCombined,
                                        ownHeading: true,
                                    },
                                    {
                                        key: 'learning-assessments',
                                        label: t('Assessments'),
                                        href: work('learning/assessments'),
                                        icon: ClipboardCheck,
                                        ownHeading: true,
                                    },
                                ]
                              : []),
                          {
                              key: 'learning-sessions',
                              label: t('Sessions'),
                              href: work('learning/sessions'),
                              icon: CalendarDays,
                              ownHeading: true,
                          },
                          {
                              key: 'learning-marking',
                              label: t('Marking'),
                              href: work('learning/marking'),
                              icon: ListChecks,
                              ownHeading: true,
                          },
                      ],
                  },
              ]
            : []),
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
                          ...(canManageFinance
                              ? [
                                    {
                                        key: 'finance-order-receipts',
                                        ownHeading: true,
                                        label: t('Order receipt reviews'),
                                        href: work('finance/order-receipts'),
                                        icon: ClipboardCheck,
                                    },
                                    {
                                        key: 'finance-order-disputes',
                                        ownHeading: true,
                                        label: t('Order disputes'),
                                        href: work('finance/order-disputes'),
                                        icon: ShieldAlert,
                                    },
                                ]
                              : []),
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
                ...(canViewDocuments
                    ? [
                          {
                              key: 'studio',
                              label: t('Document studio'),
                              href: work('documents'),
                              icon: Captions,
                          },
                      ]
                    : []),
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
        ...(canViewIndividualGrants ||
        canViewRoles ||
        canViewRoleAssignments ||
        canViewStaffAccounts ||
        canViewClientAccounts ||
        canViewStaffInvitations ||
        canViewClientInvitations
            ? [
                  {
                      name: t('Access'),
                      icon: ShieldCheck,
                      tone: 'clients' as const,
                      links: [
                          ...(canViewStaffAccounts
                              ? [
                                    {
                                        key: 'access-staff-accounts',
                                        label: t('Team accounts'),
                                        href: work('access/staff-accounts'),
                                        icon: UsersRound,
                                    },
                                ]
                              : []),
                          ...(canViewClientAccounts
                              ? [
                                    {
                                        key: 'access-client-accounts',
                                        label: t('Client accounts'),
                                        href: work('access/client-accounts'),
                                        icon: UsersRound,
                                    },
                                ]
                              : []),
                          ...(canViewClientInvitations
                              ? [
                                    {
                                        key: 'access-client-invitations',
                                        label: t('Client invitations'),
                                        href: work('access/client-invitations'),
                                        icon: Mail,
                                    },
                                ]
                              : []),
                          ...(canViewStaffInvitations
                              ? [
                                    {
                                        key: 'access-staff-invitations',
                                        label: t('Staff invitations'),
                                        href: work('access/staff-invitations'),
                                        icon: Mail,
                                    },
                                ]
                              : []),
                          ...(canViewRoles
                              ? [
                                    {
                                        key: 'access-roles',
                                        label: t('Roles & permissions'),
                                        href: work('access/roles'),
                                        icon: ShieldCheck,
                                    },
                                ]
                              : []),
                          ...(canViewRoleAssignments
                              ? [
                                    {
                                        key: 'access-role-assignments',
                                        label: t('Role assignments'),
                                        href: work('access/role-assignments'),
                                        icon: UsersRound,
                                    },
                                ]
                              : []),
                          ...(canViewIndividualGrants
                              ? [
                                    {
                                        key: 'access-individual-grants',
                                        label: t('Individual grants'),
                                        href: work('access/grants'),
                                        icon: ShieldCheck,
                                    },
                                ]
                              : []),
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
                ...(canManageTeamAccess
                    ? [
                          {
                              key: 'settings-team-access',
                              label: t('Team access'),
                              href: org
                                  ? `/work/${org}/access?tab=access`
                                  : '/work',
                              icon: UsersRound,
                              preserveWithinPage: true,
                          },
                      ]
                    : []),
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
        workspace.permissions.includes('finance.manage') ||
            workspace.permissions.includes('access.manage'),
        workspace.navigation?.canViewProcessHealth ?? false,
        workspace.navigation?.canOverseeContributions ?? false,
        workspace.navigation?.canViewSalesOrders ?? false,
        workspace.navigation?.canManageLearning ?? false,
        workspace.navigation?.canFacilitateLearning ?? false,
        workspace.navigation?.canViewIndividualGrants ?? false,
        workspace.navigation?.canViewRoles ?? false,
        workspace.navigation?.canViewRoleAssignments ?? false,
        workspace.navigation?.canViewStaffAccounts ?? false,
        workspace.navigation?.canViewClientAccounts ?? false,
        workspace.navigation?.canViewStaffInvitations ?? false,
        workspace.navigation?.canManageTeamAccess ?? false,
        url,
        workspace.navigation?.canViewClientInvitations ?? false,
        workspace.navigation?.canViewSalesPipeline ?? false,
        workspace.navigation?.canViewSalesContacts ?? false,
        workspace.navigation?.canViewSalesProposals ?? false,
        workspace.navigation?.canViewDocuments ?? false,
        workspace.navigation?.canViewCommunications ?? false,
    ).filter((section) => section.links.length > 0);
    if (!org)
        for (const section of sections)
            for (const link of section.links)
                if (link.href === '/work') link.exactOnly = true;
    let contextTrail: WorkspaceCrumb[] | undefined;
    if (org) {
        const [path, query = ''] = url.split('#')[0].split('?');
        const strategy = `/work/${org.slug}/strategy`;
        const prefix = strategy + '/b4w/company/';
        const match = path.startsWith(prefix)
            ? /^([1-9][0-9]{0,17})(\/rules)?$/.exec(path.slice(prefix.length))
            : null;
        if (match) {
            const allowed = {
                year: (value: string) =>
                    /^(?:19[0-9]{2}|20[0-9]{2}|2100)$/.test(value),
            };
            const scorecard = prefix + match[1];
            contextTrail = [
                {
                    title: t('Strategy'),
                    href: scopedReturnHref(
                        `${strategy}?plan=${match[1]}`,
                        `${strategy}?${query}`,
                        allowed,
                    ),
                },
                {
                    title: t('B4W company scorecard'),
                    href: scopedReturnHref(
                        scorecard,
                        `${scorecard}?${query}`,
                        allowed,
                    ),
                },
                ...(match[2] ? [{ title: t('Edit measurement rules') }] : []),
            ];
        }
    }
    return {
        home: dashboard.url(),
        organizationSlug: org?.slug,
        contextTrail,
        label: t('Workspace'),
        brand: org?.name ?? t('Workspace'),
        role: workspace.role ?? org?.name ?? t('Workspace member'),
        search: t('Search workspace'),
        preferenceKey: 'ew-sidebar',
        sections,
        alert:
            org && workspace.navigation?.canViewConversations
                ? {
                      href: `/work/${org.slug}/communications`,
                      label: t('Inbox, :count unread', {
                          count: workspace.unread,
                      }),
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
