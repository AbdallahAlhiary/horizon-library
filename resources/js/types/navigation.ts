import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    /** A count shown at the end of the row; nothing shows for zero. */
    badge?: number;
    urgent?: boolean;
    icon?: LucideIcon | null;
    isActive?: boolean;
};
