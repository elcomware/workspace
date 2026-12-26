import { Link, router, usePage } from '@inertiajs/react';
import {
    Award,
    BarChart3,
    Building2,
    Compass,
    FileText,
    FolderKanban,
    FolderOpen,
    Globe,
    Handshake,
    Landmark,
    LayoutGrid,
    LifeBuoy,
    Mail,
    Megaphone,
    Newspaper,
    Plug,
    ShieldCheck,
    ShoppingCart,
    Tags,
    Users,
    Wallet,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as media } from '@/routes/media';
import type { NavGroup } from '@/types';

export function AppSidebar() {
    const { workspace } = usePage().props;
    const activeOrg =
        workspace.currentOrganization ?? workspace.organizations[0] ?? null;

    const groups: NavGroup[] = [
        {
            label: 'Workspace',
            defaultOpen: true,
            items: [
                {
                    title: 'Dashboard',
                    href: dashboard(),
                    icon: LayoutGrid,
                },
                {
                    title: 'Organisations',
                    href: '/work',
                    icon: Building2,
                },
            ],
        },
        {
            label: 'Direction & Access',
            defaultOpen: true,
            items: activeOrg
                ? [
                      {
                          title: 'Access & governance',
                          href: `/work/${activeOrg.slug}/access`,
                          icon: ShieldCheck,
                      },
                  ]
                : [],
        },
        {
            label: 'Sales & Marketing',
            defaultOpen: true,
            items: activeOrg
                ? [
                      {
                          title: 'Sales pipeline',
                          href: `/work/${activeOrg.slug}/sales`,
                          icon: Handshake,
                      },
                      {
                          title: 'Marketing',
                          href: `/work/${activeOrg.slug}/marketing`,
                          icon: Megaphone,
                      },
                  ]
                : [],
        },
        {
            label: 'Delivery & Portal',
            defaultOpen: true,
            items: activeOrg
                ? [
                      {
                          title: 'Delivery & control',
                          href: `/work/${activeOrg.slug}/delivery`,
                          icon: FolderKanban,
                      },
                      ...(workspace.navigation?.canManageClientSpaces
                          ? [
                                {
                                    title: 'Client portal',
                                    href: `/work/${activeOrg.slug}/portal`,
                                    icon: Globe,
                                },
                            ]
                          : []),
                      {
                          title: 'Support desk',
                          href: `/work/${activeOrg.slug}/support`,
                          icon: LifeBuoy,
                      },
                  ]
                : [],
        },
        {
            label: 'Documents & Comms',
            defaultOpen: true,
            items: activeOrg
                ? [
                      ...(workspace.navigation?.canViewDocuments
                          ? [
                                {
                                    title: 'Document studio',
                                    href: `/work/${activeOrg.slug}/documents`,
                                    icon: FileText,
                                },
                            ]
                          : []),
                      ...(workspace.navigation?.canViewCommunications
                          ? [
                                {
                                    title: 'Communications',
                                    href: `/work/${activeOrg.slug}/communications`,
                                    icon: Mail,
                                },
                            ]
                          : []),
                  ]
                : [],
        },
        {
            label: 'People & Payroll',
            defaultOpen: true,
            items: activeOrg
                ? [
                      {
                          title: 'People & hiring',
                          href: `/work/${activeOrg.slug}/people`,
                          icon: Users,
                      },
                      {
                          title: 'Payroll',
                          href: `/work/${activeOrg.slug}/payroll`,
                          icon: Wallet,
                      },
                  ]
                : [],
        },
        {
            label: 'Strategy & Performance',
            defaultOpen: true,
            items: activeOrg
                ? [
                      {
                          title: 'Strategy & KPIs',
                          href: `/work/${activeOrg.slug}/strategy`,
                          icon: Compass,
                      },
                      {
                          title: 'Performance reviews',
                          href: `/work/${activeOrg.slug}/performance`,
                          icon: Award,
                      },
                  ]
                : [],
        },
        {
            label: 'Finance & Operations',
            defaultOpen: true,
            items: activeOrg
                ? [
                      ...(workspace.navigation?.canReadFinance
                          ? [
                                {
                                    title: 'Finance & ledger',
                                    href: `/work/${activeOrg.slug}/finance`,
                                    icon: Landmark,
                                },
                            ]
                          : []),
                      ...(workspace.navigation?.canViewProcessHealth
                          ? [
                                {
                                    title: 'Procurement',
                                    href: `/work/${activeOrg.slug}/operations`,
                                    icon: ShoppingCart,
                                },
                            ]
                          : []),
                  ]
                : [],
        },
        {
            label: 'Technology & Reporting',
            defaultOpen: true,
            items: activeOrg
                ? [
                      {
                          title: 'Integrations',
                          href: `/work/${activeOrg.slug}/integrations`,
                          icon: Plug,
                      },
                      {
                          title: 'Reporting',
                          href: `/work/${activeOrg.slug}/reporting`,
                          icon: BarChart3,
                      },
                  ]
                : [],
        },
        {
            label: 'Publishing & Media',
            defaultOpen: true,
            items: [
                ...(activeOrg
                    ? [
                          {
                              title: 'Website CMS',
                              href: `/work/${activeOrg.slug}/publishing`,
                              icon: Newspaper,
                          },
                          {
                              title: 'Offers & catalogue',
                              href: `/work/${activeOrg.slug}/catalogue`,
                              icon: Tags,
                          },
                      ]
                    : []),
                {
                    title: 'Media',
                    href: media(),
                    icon: FolderOpen,
                },
            ],
        },
    ].filter((group) => group.items.length > 0);

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                {workspace.organizations.length > 0 && (
                    <div className="px-2 pt-1 group-data-[collapsible=icon]:hidden">
                        <label htmlFor="ew-org-switcher" className="sr-only">
                            Active organisation
                        </label>
                        <select
                            id="ew-org-switcher"
                            value={activeOrg?.slug ?? ''}
                            onChange={(e) => {
                                if (e.target.value) {
                                    router.visit(
                                        `/work/${e.target.value}/access`,
                                    );
                                }
                            }}
                            className="h-8 w-full rounded-md border border-[var(--ew-rule)] bg-[var(--ew-field)] px-2 text-xs font-medium text-foreground focus-visible:outline-2 focus-visible:outline-ring"
                        >
                            {workspace.organizations.map((org) => (
                                <option key={org.id} value={org.slug}>
                                    {org.name}
                                </option>
                            ))}
                        </select>
                    </div>
                )}
            </SidebarHeader>

            <SidebarContent>
                <NavMain groups={groups} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
