import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

/** The page's one h1, an optional line of context and the page's actions. */
export function PageHeader({
    title,
    description,
    actions,
    children,
    className,
}: {
    title: ReactNode;
    description?: ReactNode;
    actions?: ReactNode;
    children?: ReactNode;
    className?: string;
}) {
    return (
        <header
            className={cn(
                'flex flex-wrap items-end justify-between gap-x-6 gap-y-3',
                className,
            )}
        >
            <div className="min-w-0 space-y-1">
                <h1 className="font-display text-[1.9rem] leading-[1.1] font-semibold tracking-[-0.025em] text-balance sm:text-[2.25rem]">
                    {title}
                </h1>
                {description && (
                    <p className="max-w-[62ch] text-[0.95rem] text-pretty text-muted-foreground">
                        {description}
                    </p>
                )}
                {children}
            </div>
            {actions && (
                <div className="flex flex-wrap items-center gap-2">
                    {actions}
                </div>
            )}
        </header>
    );
}

export function Page({
    children,
    className,
    width = 'wide',
}: {
    children: ReactNode;
    className?: string;
    width?: 'wide' | 'narrow';
}) {
    // Members' pages line up with their top bar, which is narrower than the staff workspace.
    const member = usePage().props.auth.user.role === 'member';

    return (
        <div
            className={cn(
                'mx-auto w-full px-4 py-6 sm:px-6 lg:px-8 lg:py-8',
                width === 'narrow'
                    ? 'max-w-3xl'
                    : member
                      ? 'max-w-6xl'
                      : 'max-w-[88rem]',
                className,
            )}
        >
            {children}
        </div>
    );
}

/** A titled region of a page. Panels sit on the paper, not in floating cards. */
export function Section({
    title,
    description,
    actions,
    children,
    className,
    id,
}: {
    title: ReactNode;
    description?: ReactNode;
    actions?: ReactNode;
    children: ReactNode;
    className?: string;
    id?: string;
}) {
    const headingId = id ? `${id}-heading` : undefined;

    return (
        <section
            aria-labelledby={headingId}
            className={cn('space-y-3', className)}
        >
            <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <div>
                    <h2
                        id={headingId}
                        className="font-display text-[1.15rem] font-semibold tracking-[-0.01em]"
                    >
                        {title}
                    </h2>
                    {description && (
                        <p className="text-sm text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {actions}
            </div>
            {children}
        </section>
    );
}

export function Panel({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('rounded-xl border bg-card lift', className)}>
            {children}
        </div>
    );
}

export function EmptyState({
    title,
    children,
    action,
}: {
    title: string;
    children?: ReactNode;
    action?: ReactNode;
}) {
    return (
        <div className="rounded-xl border border-dashed border-input px-6 py-8 text-center">
            <p className="font-medium">{title}</p>
            {children && (
                <p className="mx-auto mt-1 max-w-[48ch] text-sm text-muted-foreground">
                    {children}
                </p>
            )}
            {action && <div className="mt-4 flex justify-center">{action}</div>}
        </div>
    );
}

/** Label and value pairs, used for facts about a record. */
export function Facts({
    items,
    className,
}: {
    items: [ReactNode, ReactNode][];
    className?: string;
}) {
    return (
        <dl
            className={cn(
                'grid grid-cols-[max-content_1fr] gap-x-6 gap-y-2 text-sm',
                className,
            )}
        >
            {items.map(([label, value], i) => (
                <div key={i} className="contents">
                    <dt className="text-muted-foreground">{label}</dt>
                    <dd className="min-w-0 break-words">{value}</dd>
                </div>
            ))}
        </dl>
    );
}

export function Pagination<T>({
    page,
    label,
}: {
    page: Paginated<T>;
    label: string;
}) {
    if (page.last_page <= 1) {
        return null;
    }

    return (
        <nav
            aria-label={`${label} pages`}
            className="flex items-center justify-between gap-4 pt-2 text-sm"
        >
            <p className="text-muted-foreground figures">
                {page.from}–{page.to} of {page.total}
            </p>
            <div className="flex gap-2">
                {page.prev_page_url ? (
                    <Link
                        href={page.prev_page_url}
                        preserveScroll
                        className="rounded-md border bg-card px-3 py-1.5 hover:bg-accent"
                        rel="prev"
                    >
                        Previous
                    </Link>
                ) : (
                    <span
                        className="rounded-md border px-3 py-1.5 text-muted-foreground opacity-60"
                        aria-disabled="true"
                    >
                        Previous
                    </span>
                )}
                {page.next_page_url ? (
                    <Link
                        href={page.next_page_url}
                        preserveScroll
                        className="rounded-md border bg-card px-3 py-1.5 hover:bg-accent"
                        rel="next"
                    >
                        Next
                    </Link>
                ) : (
                    <span
                        className="rounded-md border px-3 py-1.5 text-muted-foreground opacity-60"
                        aria-disabled="true"
                    >
                        Next
                    </span>
                )}
            </div>
        </nav>
    );
}
