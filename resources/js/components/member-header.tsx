import { Link, usePage } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { CommandButton } from '@/components/command-palette';
import { ThemeToggle } from '@/components/theme-toggle';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import { portal } from '@/routes';
import catalogue from '@/routes/catalogue';

/** Members have two places to go, so they get a plain top bar instead of a sidebar. */
export function MemberHeader() {
    const { auth } = usePage().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const initials = useInitials();
    const links = [
        { title: 'My library', href: portal(), badge: auth.unread_notices },
        { title: 'Catalogue', href: catalogue.index(), badge: 0 },
    ];

    return (
        <header className="sticky top-0 z-20 border-b bg-background/90 backdrop-blur supports-[backdrop-filter]:bg-background/75">
            <div className="mx-auto flex h-14 max-w-6xl items-center gap-2 px-4 sm:gap-6 sm:px-6 lg:px-8">
                <Link
                    href={portal()}
                    className="flex items-center gap-1 rounded-md"
                    aria-label="Horizon Library, go to my library"
                >
                    <AppLogo compact />
                </Link>
                <nav
                    aria-label="Main"
                    className="ml-auto flex items-center gap-1 sm:ml-2"
                >
                    {links.map((link) => {
                        const active = isCurrentOrParentUrl(link.href);

                        return (
                            <Link
                                key={link.title}
                                href={link.href}
                                prefetch
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'relative rounded-md px-2.5 py-2 text-sm font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground sm:px-3 pointer-coarse:py-3',
                                    active &&
                                        'text-foreground after:absolute after:inset-x-2.5 after:-bottom-[9px] after:h-[3px] after:rounded-full after:bg-sun sm:after:inset-x-3',
                                )}
                            >
                                {link.title}
                                {link.badge > 0 && (
                                    <span className="ml-1.5 rounded-full bg-primary px-1.5 py-px text-[0.7rem] font-semibold text-primary-foreground figures">
                                        {link.badge}
                                        <span className="sr-only">
                                            {' '}
                                            unread{' '}
                                            {link.badge === 1
                                                ? 'notice'
                                                : 'notices'}
                                        </span>
                                    </span>
                                )}
                            </Link>
                        );
                    })}
                </nav>
                <div className="flex items-center gap-1 sm:ml-auto sm:gap-2">
                    <CommandButton compact />
                    <ThemeToggle />
                </div>
                <DropdownMenu>
                    <DropdownMenuTrigger className="rounded-full">
                        <span className="sr-only">
                            Account menu for {auth.user.name}
                        </span>
                        <Avatar className="size-8" aria-hidden="true">
                            <AvatarFallback className="bg-secondary text-xs font-semibold">
                                {initials(auth.user.name)}
                            </AvatarFallback>
                        </Avatar>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" className="min-w-56">
                        <UserMenuContent user={auth.user} />
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>
    );
}
