import { Link, usePage } from '@inertiajs/react';
import {
    BookPlus,
    CalendarOff,
    ClipboardList,
    Clock3,
    Library,
    ListChecks,
    ScanLine,
    ScrollText,
    ShieldCheck,
    UserPlus,
    Users,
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
import { desk, holdShelf, overdue } from '@/routes';
import admin from '@/routes/admin';
import catalogue from '@/routes/catalogue';
import members from '@/routes/members';
import titles from '@/routes/titles';
import type { NavItem } from '@/types';

const circulation: NavItem[] = [
    { title: 'Desk', href: desk(), icon: ScanLine },
    { title: 'Hold shelf', href: holdShelf(), icon: ListChecks },
    { title: 'Overdue', href: overdue(), icon: Clock3 },
];

const collection: NavItem[] = [
    { title: 'Catalogue', href: catalogue.index(), icon: Library },
    { title: 'Add a title', href: titles.create(), icon: BookPlus },
];

const people: NavItem[] = [
    { title: 'Members', href: members.index(), icon: Users },
    { title: 'Register a member', href: members.create(), icon: UserPlus },
];

const administration: NavItem[] = [
    { title: 'Staff accounts', href: admin.staff.index(), icon: ShieldCheck },
    { title: 'Lending rules', href: admin.rules.index(), icon: ClipboardList },
    { title: 'Closed days', href: admin.closures.index(), icon: CalendarOff },
    { title: 'Audit log', href: admin.audit(), icon: ScrollText },
];

export function AppSidebar() {
    const { auth } = usePage().props;

    return (
        <Sidebar collapsible="icon" variant="inset" aria-label="Main">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link
                                href={desk()}
                                prefetch
                                aria-label="Horizon Library, go to the desk"
                            >
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="gap-1">
                <NavMain label="Circulation" items={circulation} />
                <NavMain label="Collection" items={collection} />
                <NavMain label="Members" items={people} />
                {auth.user.role === 'admin' && (
                    <NavMain label="Administration" items={administration} />
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
