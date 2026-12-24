import { useState } from 'react';
import { ChartFrame } from '@/components/charts/frame';
import { plural } from '@/lib/format';
import { cn } from '@/lib/utils';

export type RhythmCell = { weekday: number; hour: number; count: number };

/** The working week here starts on Sunday; ISO weekday numbers. */
const DAYS: [number, string][] = [
    [6, 'Saturday'],
    [7, 'Sunday'],
    [1, 'Monday'],
    [2, 'Tuesday'],
    [3, 'Wednesday'],
    [4, 'Thursday'],
    [5, 'Friday'],
];

const clock = (h: number) => `${String(h).padStart(2, '0')}:00`;

/** Weekday by hour. One hue, light to dark, and each cell says its number. */
export function RhythmChart({ cells }: { cells: RhythmCell[] }) {
    const [over, setOver] = useState<{ d: number; h: number } | null>(null);
    const count = (d: number, h: number) =>
        cells.find((c) => c.weekday === d && c.hour === h)?.count ?? 0;
    const max = Math.max(1, ...cells.map((c) => c.count));
    const from = Math.min(9, ...cells.map((c) => c.hour));
    const to = Math.max(18, ...cells.map((c) => c.hour));
    const hours = Array.from({ length: to - from + 1 }, (_, i) => from + i);
    const peak = cells.reduce<RhythmCell | null>(
        (best, c) => (best === null || c.count > best.count ? c : best),
        null,
    );
    const dayName = (d: number) => DAYS.find(([n]) => n === d)?.[1] ?? '';

    return (
        <ChartFrame
            title="When the desk is busy"
            description={
                over
                    ? `${dayName(over.d)}, ${clock(over.h)} to ${clock(over.h + 1)}: ${plural(count(over.d, over.h), 'item')} handled.`
                    : peak
                      ? `Busiest: ${dayName(peak.weekday)}, ${clock(peak.hour)} to ${clock(peak.hour + 1)}.`
                      : 'Nothing lent or returned yet.'
            }
            order={2}
        >
            <table
                className="w-full table-fixed border-separate border-spacing-[3px]"
                onPointerLeave={() => setOver(null)}
            >
                <caption className="sr-only">
                    Items lent and returned by weekday and hour, last 90 days
                </caption>
                <thead>
                    <tr className="text-[0.68rem] text-muted-foreground figures">
                        <td className="w-9" />
                        {hours.map((h) => (
                            <th
                                key={h}
                                scope="col"
                                className={cn(
                                    'pb-1 font-normal transition-colors',
                                    over?.h === h &&
                                        'font-semibold text-foreground',
                                )}
                            >
                                <span className="sr-only">{clock(h)}</span>
                                <span aria-hidden="true">{h}</span>
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {DAYS.map(([d, name]) => (
                        <tr key={d}>
                            <th
                                scope="row"
                                className={cn(
                                    'text-left text-xs font-normal text-muted-foreground',
                                    over?.d === d &&
                                        'font-semibold text-foreground',
                                )}
                            >
                                <span className="sr-only">{name}</span>
                                <span aria-hidden="true">
                                    {name.slice(0, 3)}
                                </span>
                            </th>
                            {hours.map((h) => {
                                const n = count(d, h);

                                return (
                                    <td
                                        key={h}
                                        onPointerEnter={() => setOver({ d, h })}
                                        className={cn(
                                            'h-7 rounded-[5px] p-0 transition-transform duration-150',
                                            n === 0 && 'bg-muted',
                                            over?.d === d &&
                                                over.h === h &&
                                                'scale-110 ring-2 ring-ring',
                                        )}
                                        style={
                                            n > 0
                                                ? {
                                                      backgroundColor: `color-mix(in oklab, var(--lent) ${Math.round(16 + (n / max) * 84)}%, var(--card))`,
                                                  }
                                                : undefined
                                        }
                                    >
                                        <span className="sr-only">{n}</span>
                                    </td>
                                );
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
            <div
                aria-hidden="true"
                className="mt-3 flex items-center gap-2 text-xs text-muted-foreground"
            >
                Quiet
                {[16, 37, 58, 79, 100].map((p) => (
                    <span
                        key={p}
                        className="h-2.5 w-5 rounded-[3px]"
                        style={{
                            backgroundColor: `color-mix(in oklab, var(--lent) ${p}%, var(--card))`,
                        }}
                    />
                ))}
                Busy ({max})
            </div>
        </ChartFrame>
    );
}
