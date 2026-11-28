import { Link } from "@inertiajs/react";
import {
    Activity,
    FileText,
    KeyRound,
    LayoutDashboard,
    Mail,
    Megaphone,
    Search,
    Settings2,
    SquareKanban,
    Tags,
    Users,
} from "lucide-react";
import AppLogo from "@/components/app-logo";
import { NavFooter } from "@/components/nav-footer";
import { NavMain } from "@/components/nav-main";
import { LanguageSwitcher } from "@/components/language-switcher";
import { NavUser } from "@/components/nav-user";
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from "@/components/ui/sidebar";
import type { NavItem } from "@/types";

// Ordered like the work itself: find businesses, see what they lack, offer a proposal, follow up.
const groups: { label: string; items: NavItem[] }[] = [
    {
        label: "Cari klien",
        items: [
            { title: "Overview", href: "/overview", icon: LayoutDashboard },
            { title: "Discover", href: "/discovery", icon: Search },
            { title: "Leads", href: "/leads", icon: Users },
        ],
    },
    {
        label: "Penawaran",
        items: [
            { title: "Proposals", href: "/proposals", icon: FileText },
            { title: "Services & harga", href: "/sales/services", icon: Tags },
        ],
    },
    {
        label: "Follow-up",
        items: [
            { title: "Outreach", href: "/outreach", icon: Mail },
            { title: "Campaigns", href: "/campaigns", icon: Megaphone },
            { title: "Pipeline", href: "/sales/pipeline", icon: SquareKanban },
        ],
    },
];

const footerNavItems: NavItem[] = [
    { title: "Queue", href: "/queue", icon: Activity },
    { title: "Integrasi", href: "/settings/prospectai", icon: KeyRound },
    { title: "Akun", href: "/settings/profile", icon: Settings2 },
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
                <div className="px-2 group-data-[collapsible=icon]:hidden">
                    <LanguageSwitcher />
                </div>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
