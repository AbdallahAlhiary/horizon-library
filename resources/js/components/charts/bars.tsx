import { Link } from '@inertiajs/react';
import type { CSSProperties, ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type RankRow = {
    key: number;
    label: string;
    value: number;
    href: string;
    note?: string;
    lead?: ReactNode;
};

/** Ranked bars: one hue, the number at the end, each row a link to what it counts. */
export function RankedBars({
    rows,
    book = false,
}: {
    rows: RankRow[];
    book?: boolean;
}) {
    const max = Math.max(1, ...rows.map((r) => r.value));

    return (
        <ol className="flex flex-1 flex-col justify-between gap-1">
            {rows.map((r, i) => (
                <li key={r.key}>
                    <Link
                        href={r.href}
                        className="group -mx-2 flex items-center gap-3 rounded-lg px-2 py-1.5 transition-colors hover:bg-accent"
                    >
                        {r.lead}
                        <span className="min-w-0 flex-1">
                            <span className="flex items-baseline justify-between gap-3">
                                <span
                                    className={cn(
                                        'truncate text-sm font-medium',
                                        book && 'font-book text-[1rem]',
                                    )}
                                >
                                    {r.label}
                                </span>
                                <span className="shrink-0 text-sm font-semibold figures">
                                    {r.value}
                                </span>
                            </span>
                            <span className="mt-1 block h-1.5 overflow-hidden rounded-full bg-muted">
                                <span
                                    className="block h-full grow-x rounded-full bg-lent"
                                    style={
                                        {
                                            width: `${(r.value / max) * 100}%`,
                                            '--i': i,
                                        } as CSSProperties
                                    }
                                />
                            </span>
                            {r.note && (
                                <span className="mt-1 block text-xs text-muted-foreground">
                                    {r.note}
                                </span>
                            )}
                        </span>
                    </Link>
                </li>
            ))}
        </ol>
    );
}

export type Part = {
    key: string;
    label: string;
    value: number;
    /** A background class. */
    fill: string;
    shown?: string;
};

/** Parts of one whole: a single bar, with every part named and counted beneath. */
export function PartsBar({ parts, label }: { parts: Part[]; label: string }) {
    const total = parts.reduce((n, p) => n + p.value, 0);

    return (
        <div>
            <div
                role="img"
                aria-label={`${label}: ${parts.map((p) => `${p.label} ${p.shown ?? p.value}`).join(', ')}`}
                className="flex h-7 gap-0.5 overflow-hidden rounded-md bg-card"
            >
                {parts
                    .filter((p) => p.value > 0)
                    .map((p, i) => (
                        <span
                            key={p.key}
                            className={cn(
                                'min-w-1 grow-x rounded-[3px]',
                                p.fill,
                            )}
                            style={
                                {
                                    flexGrow: p.value / Math.max(1, total),
                                    flexBasis: 0,
                                    '--i': i * 3,
                                } as CSSProperties
                            }
                        />
                    ))}
            </div>
            <dl className="mt-3 grid gap-1.5 text-sm">
                {parts.map((p) => (
                    <div key={p.key} className="flex items-center gap-2">
                        <span
                            aria-hidden="true"
                            className={cn('size-2.5 rounded-[3px]', p.fill)}
                        />
                        <dt className="text-muted-foreground">{p.label}</dt>
                        <dd className="ml-auto font-semibold figures">
                            {p.shown ?? p.value}
                        </dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}
