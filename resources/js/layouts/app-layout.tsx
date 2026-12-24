import { usePage } from '@inertiajs/react';
import { CommandPalette } from '@/components/command-palette';
import { MemberHeader } from '@/components/member-header';
import { SkipLink } from '@/components/skip-link';
import AppSidebarLayout from '@/layouts/app/app-sidebar-layout';
import { configureFormatting } from '@/lib/format';
import type { AppLayoutProps } from '@/types';

/** Staff work in a sidebar layout; members get a simpler top bar. */
export default function AppLayout({ children }: AppLayoutProps) {
    const { auth, library } = usePage().props;
    configureFormatting(
        library.timezone,
        library.currency,
        library.minor_units,
    );

    if (auth.user.role === 'member') {
        return (
            <div className="flex min-h-svh flex-col">
                <SkipLink />
                <MemberHeader />
                <CommandPalette />
                <main id="main" tabIndex={-1} className="flex-1 outline-none">
                    {children}
                </main>
            </div>
        );
    }

    return (
        <AppSidebarLayout>
            <CommandPalette />
            {children}
        </AppSidebarLayout>
    );
}
