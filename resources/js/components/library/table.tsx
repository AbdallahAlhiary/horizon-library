import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

/**
 * On a phone each row becomes a small block: the first cell (the item or
 * person) takes the full width and the rest sit underneath, so nobody has
 * to scroll a table sideways.
 */
const stacked = [
    'max-sm:block max-sm:min-w-0',
    'max-sm:[&_thead]:sr-only max-sm:[&_tbody]:block',
    'max-sm:[&_tbody_tr]:grid max-sm:[&_tbody_tr]:grid-cols-[1fr_auto] max-sm:[&_tbody_tr]:items-start max-sm:[&_tbody_tr]:gap-x-4 max-sm:[&_tbody_tr]:gap-y-1.5 max-sm:[&_tbody_tr]:border-b max-sm:[&_tbody_tr]:px-4 max-sm:[&_tbody_tr]:py-3',
    'max-sm:[&_tbody_td:not(.hidden)]:block max-sm:[&_tbody_td]:border-0 max-sm:[&_tbody_td]:!p-0 max-sm:[&_tbody_td]:text-left',
    'max-sm:[&_tbody_td:first-child]:col-span-2',
    'max-sm:[&_tbody_td:last-child:not(:nth-child(2))]:justify-self-end max-sm:[&_tbody_td:last-child:not(:nth-child(2))]:text-right',
    'max-sm:[&_tbody_td[data-phone=hide]]:!hidden',
    'max-sm:[&_tbody_td[data-phone=full]]:col-span-2 max-sm:[&_tbody_td[data-phone=full]]:!justify-self-stretch max-sm:[&_tbody_td[data-phone=full]]:!text-left',
    'max-sm:[&_tbody_td[data-phone=end]]:justify-self-end max-sm:[&_tbody_td[data-phone=end]]:text-right',
].join(' ');

/** Plain data tables: hairline rows, left-aligned text, figures aligned right. */
export function Table({
    className,
    caption,
    children,
    stack = true,
    ...props
}: ComponentProps<'table'> & { caption?: string; stack?: boolean }) {
    return (
        <div className="-mx-4 max-w-[100vw] overflow-x-auto sm:mx-0 sm:max-w-none">
            <table
                className={cn(
                    'w-full min-w-[36rem] border-collapse text-sm',
                    stack && stacked,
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

/**
 * `label` is shown before the value on phones, where the column headings are
 * hidden. `phone` places the cell in the stacked phone layout.
 */
export function Td({
    className,
    label,
    phone,
    children,
    ...props
}: ComponentProps<'td'> & {
    label?: string;
    phone?: 'hide' | 'full' | 'end';
}) {
    return (
        <td
            data-phone={phone}
            className={cn(
                'border-b px-4 py-3 align-top first:pl-4 last:pr-4 sm:first:pl-0 sm:last:pr-0',
                className,
            )}
            {...props}
        >
            {label && (
                <span className="mr-1.5 font-sans text-xs text-muted-foreground sm:hidden">
                    {label}
                </span>
            )}
            {children}
        </td>
    );
}
