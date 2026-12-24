import { Link } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import type { NavItem } from '@/types';

export function NavMain({ items, label }: { items: NavItem[]; label: string }) {
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const exact = items.some((item) => isCurrentUrl(item.href));

    return (
        <SidebarGroup className="px-2 py-1">
            <SidebarGroupLabel className="text-[0.75rem] font-medium text-sidebar-foreground/75">
                {label}
            </SidebarGroupLabel>
            <SidebarMenu>
                {items.map((item) => {
                    const active = exact
                        ? isCurrentUrl(item.href)
                        : isCurrentOrParentUrl(item.href);

                    return (
                        <SidebarMenuItem key={item.title}>
                            <SidebarMenuButton
                                asChild
                                isActive={active}
                                tooltip={{ children: item.title }}
                                className="relative data-[active=true]:font-semibold data-[active=true]:before:absolute data-[active=true]:before:inset-y-1.5 data-[active=true]:before:-left-2 data-[active=true]:before:w-[3px] data-[active=true]:before:rounded-full data-[active=true]:before:bg-sun data-[active=true]:before:[view-transition-name:nav-marker]"
                            >
                                <Link
                                    href={item.href}
                                    prefetch
                                    aria-current={active ? 'page' : undefined}
                                >
                                    {item.icon && (
                                        <item.icon aria-hidden="true" />
                                    )}
                                    <span>{item.title}</span>
                                    {item.badge ? (
                                        <span
                                            className={cn(
                                                'ml-auto rounded-full px-1.5 text-[0.7rem] leading-5 font-semibold figures',
                                                item.urgent
                                                    ? 'bg-[#ffb3a6] text-[#4a120b]'
                                                    : 'bg-white/14 text-white',
                                            )}
                                        >
                                            {item.badge}
                                        </span>
                                    ) : null}
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
