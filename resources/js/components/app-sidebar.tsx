import { Link } from '@inertiajs/react';
import {
    FileCode2,
    FileText,
    KeyRound,
    LayoutDashboard,
    ListChecks,
    Mail,
    Megaphone,
    ScanSearch,
    Search,
    Settings2,
    ShieldCheck,
    SquareKanban,
    Tags,
    Users,
    Workflow,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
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
import type { NavItem } from '@/types';

const groups: { label: string; items: NavItem[] }[] = [
    {
        label: 'Cari klien',
        items: [
            { title: 'Overview', href: '/overview', icon: LayoutDashboard },
            { title: 'Discover', href: '/discovery', icon: Search },
            { title: 'Leads', href: '/leads', icon: Users },
            { title: 'Intelligence', href: '/intelligence', icon: ScanSearch },
        ],
    },
    {
        label: 'Closing',
        items: [
            { title: 'Pipeline', href: '/sales/pipeline', icon: SquareKanban },
            { title: 'Proposals', href: '/proposals', icon: FileText },
            { title: 'Outreach', href: '/outreach', icon: Mail },
            { title: 'Campaigns', href: '/campaigns', icon: Megaphone },
            { title: 'Services', href: '/sales/services', icon: Tags },
        ],
    },
    {
        label: 'Otomasi & AI',
        items: [
            { title: 'Workflows', href: '/app/workflows', icon: Workflow },
            { title: 'Approvals', href: '/app/approvals', icon: ListChecks },
            { title: 'Governance', href: '/app/governance', icon: ShieldCheck },
            { title: 'Prompts', href: '/app/prompts', icon: FileCode2 },
        ],
    },
];

const footerNavItems: NavItem[] = [
    { title: 'Integrasi', href: '/settings/prospectai', icon: KeyRound },
    { title: 'Akun', href: '/settings/profile', icon: Settings2 },
];

export function AppSidebar() {
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/overview" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                {groups.map((g) => (
                    <NavMain key={g.label} label={g.label} items={g.items} />
                ))}
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
