import { Table2, ChartColumn } from 'lucide-react';
import { useId, useState, type CSSProperties, type ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** A card around one chart. Every chart can be read as a table instead. */
export function ChartFrame({
    title,
    description,
    actions,
    table,
    children,
    className,
    order = 0,
}: {
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
    table?: { head: string[]; rows: (string | number)[][] };
    children: ReactNode;
    className?: string;
    order?: number;
}) {
    const id = useId();
    const [asTable, setAsTable] = useState(false);

    return (
        <section
            aria-labelledby={id}
            className={cn(
                'flex min-w-0 arrive flex-col rounded-xl border bg-card p-5 lift',
                className,
            )}
            style={{ '--i': order } as CSSProperties}
        >
            <header className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                <div className="min-w-0">
                    <h2
                        id={id}
                        className="font-display text-[1.05rem] font-semibold tracking-[-0.01em]"
                    >
                        {title}
                    </h2>
                    {description && (
                        <p className="mt-0.5 text-sm text-pretty text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                <div className="flex items-center gap-1.5">
                    {actions}
                    {table && (
                        <button
                            type="button"
                            aria-pressed={asTable}
                            onClick={() => setAsTable((v) => !v)}
                            className="inline-flex size-8 items-center justify-center rounded-md border text-muted-foreground transition-colors hover:bg-accent hover:text-foreground pointer-coarse:size-11"
                        >
                            {asTable ? (
                                <ChartColumn
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            ) : (
                                <Table2 aria-hidden="true" className="size-4" />
                            )}
                            <span className="sr-only">
                                Show {title} as a table
                            </span>
                        </button>
                    )}
                </div>
            </header>
            <div className="mt-5 flex min-h-0 flex-1 flex-col">
                {asTable && table ? (
                    <div
                        className="max-h-72 overflow-auto rounded-md border"
                        tabIndex={0}
                        role="region"
                        aria-label={`${title}, table`}
                    >
                        <table className="w-full text-sm">
                            <thead className="sticky top-0 bg-muted text-left text-xs text-muted-foreground">
                                <tr>
                                    {table.head.map((h, i) => (
                                        <th
                                            key={h}
                                            scope="col"
                                            className={cn(
                                                'px-3 py-2 font-medium',
                                                i > 0 && 'text-right',
                                            )}
                                        >
                                            {h}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {table.rows.map((row, r) => (
                                    <tr key={r}>
                                        {row.map((cell, i) => (
                                            <td
                                                key={i}
                                                className={cn(
                                                    'px-3 py-1.5',
                                                    i > 0 &&
                                                        'text-right figures',
                                                )}
                                            >
                                                {cell}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    children
                )}
            </div>
        </section>
    );
}

export function Segmented<T extends string>({
    label,
    value,
    options,
    onChange,
}: {
    label: string;
    value: T;
    options: { value: T; label: string }[];
    onChange: (value: T) => void;
}) {
    return (
        <div
            role="group"
            aria-label={label}
            className="inline-flex rounded-md border bg-muted p-0.5 text-sm"
        >
            {options.map((o) => (
                <button
                    key={o.value}
                    type="button"
                    aria-pressed={o.value === value}
                    onClick={() => onChange(o.value)}
                    className={cn(
                        'rounded-[7px] px-2.5 py-1 font-medium text-muted-foreground transition-colors hover:text-foreground pointer-coarse:py-2.5',
                        o.value === value &&
                            'bg-card text-foreground shadow-xs',
                    )}
                >
                    {o.label}
                </button>
            ))}
        </div>
    );
}

/** The card that follows the pointer over a chart. */
export function ChartTip({
    x,
    y,
    width,
    children,
}: {
    x: number;
    y: number;
    /** Width of the plot, so the card stays inside it. */
    width: number;
    children: ReactNode;
}) {
    const half = 92;
    const left = Math.min(Math.max(x, half), Math.max(half, width - half));

    return (
        <div
            role="presentation"
            className="pointer-events-none absolute z-10 w-max max-w-[11.5rem] -translate-x-1/2 -translate-y-full rounded-lg border bg-popover px-3 py-2 text-sm text-popover-foreground shadow-lg transition-[left,top] duration-150"
            style={{ left, top: y }}
        >
            {children}
        </div>
    );
}
