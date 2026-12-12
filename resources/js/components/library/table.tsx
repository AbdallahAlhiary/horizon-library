import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

/** Plain data tables: hairline rows, left-aligned text, figures aligned right. */
export function Table({
    className,
    caption,
    children,
    ...props
}: ComponentProps<'table'> & { caption?: string }) {
    return (
        <div className="-mx-4 overflow-x-auto sm:mx-0">
            <table
                className={cn(
                    'w-full min-w-[36rem] border-collapse text-sm',
                    className,
                )}
                {...props}
            >
                {caption && <caption className="sr-only">{caption}</caption>}
                {children}
            </table>
        </div>
    );
}

export function Th({ className, ...props }: ComponentProps<'th'>) {
    return (
        <th
            scope="col"
            className={cn(
                'border-b px-4 py-2 text-left text-xs font-medium text-muted-foreground first:pl-4 last:pr-4 sm:first:pl-0 sm:last:pr-0',
                className,
            )}
            {...props}
        />
    );
}

export function Td({ className, ...props }: ComponentProps<'td'>) {
    return (
        <td
            className={cn(
                'border-b px-4 py-3 align-top first:pl-4 last:pr-4 sm:first:pl-0 sm:last:pr-0',
                className,
            )}
            {...props}
        />
    );
}
