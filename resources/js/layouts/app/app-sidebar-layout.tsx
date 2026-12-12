import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { SkipLink } from '@/components/skip-link';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({ children }: AppLayoutProps) {
    return (
        <AppShell variant="sidebar">
            <SkipLink />
            <AppSidebar />
            <AppContent
                variant="sidebar"
                id="main"
                tabIndex={-1}
                className="min-w-0 overflow-x-clip outline-none"
            >
                <AppSidebarHeader />
                {children}
            </AppContent>
        </AppShell>
    );
}
