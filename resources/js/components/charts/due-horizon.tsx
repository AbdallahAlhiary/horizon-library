import { Link } from '@inertiajs/react';
import { useMemo, useState, type CSSProperties, type ReactNode } from 'react';
import { clothOf, hash } from '@/components/library/book-cover';
import { useWidth } from '@/hooks/use-width';
import { daysFromToday, dueLabel, formatDay, plural } from '@/lib/format';
import { cn } from '@/lib/utils';
import { desk } from '@/routes';

export type DueItem = {
    id: number;
    title: string;
    barcode: string;
    member: { id: number; name: string };
    due_on: string;
    waiting: number;
};

/** How thick a lying book is drawn: 24px, the smallest target that is easy to press. */
const BOOK = 24;

/** Which sky to draw, by the clock in the library rather than the reader's. */
export function skyHour(zone: string, now = new Date()): string {
    const hour = Number(
        new Intl.DateTimeFormat('en-GB', {
            timeZone: zone,
            hour: '2-digit',
            hourCycle: 'h23',
        }).format(now),
    );

    if (hour < 5 || hour >= 20) return 'night';
    if (hour < 8) return 'dawn';
    if (hour < 16) return 'day';

    return 'dusk';
}

/**
 * Every item out, stacked on the day it is due back. Today is where the sun
 * stands. Books still to come rest on the horizon; late ones have slipped
 * below it. Each book opens its borrower at the desk.
 */
export function DueHorizon({
    items,
    zone,
    children,
}: {
    items: DueItem[];
    zone: string;
    children: ReactNode;
}) {
    const [ref, width] = useWidth<HTMLDivElement>(1100);
    const [active, setActive] = useState<DueItem | null>(null);
    const [past, ahead] =
        width < 560 ? [6, 9] : width < 900 ? [10, 15] : [14, 21];
    const cols = past + ahead + 1;

    const { stacks, later } = useMemo(() => {
        const map = new Map<number, DueItem[]>();
        let beyond = 0;
        for (const item of items) {
            const days = daysFromToday(item.due_on);
            if (days > ahead) {
                beyond++;
                continue;
            }
            const col = Math.max(-past, days);
            map.set(col, [...(map.get(col) ?? []), item]);
        }

        return { stacks: map, later: beyond };
    }, [items, past, ahead]);

    const tall = (below: boolean) =>
        Math.max(
            0,
            ...[...stacks]
                .filter(([d]) => d < 0 === below)
                .map(([, s]) => s.length),
        );
    const above = Math.max(118, tall(false) * BOOK + 26);
    const under = Math.max(58, tall(true) * BOOK + 22);
    const col = width / cols;
    const activeDays = active ? daysFromToday(active.due_on) : 0;
    const tipX = (Math.max(-past, activeDays) + past + 0.5) * col;

    return (
        <section
            aria-label="Due back"
            className="sky relative isolate arrive overflow-hidden rounded-2xl"
            data-hour={skyHour(zone)}
        >
            <Stars />
            <div className="relative px-5 pt-6 sm:px-7 sm:pt-7">{children}</div>
            <div
                ref={ref}
                className="relative"
                onPointerLeave={() => setActive(null)}
            >
                {/* The sun, half risen where today is. */}
                <div
                    aria-hidden="true"
                    className="absolute overflow-hidden"
                    style={{ left: 0, right: 0, top: 0, height: above }}
                >
                    <div
                        className="sun-rise absolute rounded-full"
                        style={{
                            width: 190,
                            height: 190,
                            left: (past + 0.5) * col - 95,
                            top: above - 95,
                            background:
                                'radial-gradient(circle, #ffd98c 0%, #f5b04a 40%, rgb(240 165 58 / .35) 52%, transparent 70%)',
                        }}
                    />
                </div>
                <div
                    className="absolute inset-x-0 bottom-0 bg-[#0a0e26]/72 backdrop-blur-[1px]"
                    style={{ top: above }}
                    aria-hidden="true"
                >
                    {/* The sun's path on the water. */}
                    {[0, 1, 2, 3].map((i) => (
                        <span
                            key={i}
                            className="absolute h-[2px] -translate-x-1/2 rounded-full bg-[#f5b04a]"
                            style={{
                                left: (past + 0.5) * col,
                                top: 8 + i * 9,
                                width: 74 - i * 17,
                                opacity: 0.6 - i * 0.13,
                            }}
                        />
                    ))}
                </div>
                <div
                    aria-hidden="true"
                    className="absolute inset-x-0 h-[2px] bg-white/85"
                    style={{ top: above - 1 }}
                />
                <ul
                    aria-label="Items out, by the day they are due"
                    className="relative grid"
                    style={{
                        gridTemplateColumns: `repeat(${cols}, minmax(0, 1fr))`,
                        height: above + under,
                    }}
                >
                    {[...stacks]
                        .sort(([a], [b]) => a - b)
                        .flatMap(([days, stack]) =>
                            stack.map((item, i) => {
                                const { cloth, foil } = clothOf(item.title);
                                const nudge = (hash(item.title) % 5) - 2;
                                const late = days < 0;

                                return (
                                    <li
                                        key={item.id}
                                        className="absolute flex justify-center"
                                        style={{
                                            left: (days + past) * col,
                                            width: col,
                                            top: late
                                                ? above + 4 + i * BOOK
                                                : above - 1 - (i + 1) * BOOK,
                                        }}
                                    >
                                        <Link
                                            href={desk.url({
                                                query: {
                                                    member: item.member.id,
                                                },
                                            })}
                                            aria-label={`${item.title}, lent to ${item.member.name}. ${dueLabel(item.due_on)}.`}
                                            onPointerEnter={() =>
                                                setActive(item)
                                            }
                                            onFocus={() => setActive(item)}
                                            onBlur={() => setActive(null)}
                                            className={cn(
                                                'relative block h-6 w-[92%] max-w-9 min-w-4 book-land py-px outline-offset-1 outline-white transition-[filter] focus-visible:outline-white',
                                                active &&
                                                    active.id !== item.id &&
                                                    'brightness-75',
                                                active?.id === item.id &&
                                                    'z-10 brightness-125',
                                            )}
                                            style={
                                                {
                                                    marginLeft: nudge,
                                                    '--i':
                                                        (days + past) * 1.2 +
                                                        i * 3,
                                                } as CSSProperties
                                            }
                                        >
                                            <span
                                                className="block h-full rounded-[3px] shadow-[inset_0_0_0_1px_rgb(255_255_255/0.22)]"
                                                style={{
                                                    backgroundColor: cloth,
                                                    backgroundImage: `linear-gradient(90deg, transparent 3px, ${foil} 3px 5px, transparent 5px calc(100% - 5px), ${foil} calc(100% - 5px) calc(100% - 3px), transparent calc(100% - 3px)), linear-gradient(180deg, rgb(255 255 255 / .22), transparent 45%, rgb(0 0 0 / .28))`,
                                                    opacity: late ? 0.92 : 1,
                                                }}
                                            />
                                        </Link>
                                    </li>
                                );
                            }),
                        )}
                </ul>
                {active && (
                    <div
                        role="presentation"
                        className="pointer-events-none absolute z-20 w-56 -translate-x-1/2 -translate-y-full rounded-lg border border-white/15 bg-[#0a0e26] px-3.5 py-2.5 text-sm text-white shadow-xl transition-[left,top] duration-200"
                        style={{
                            left: Math.min(
                                Math.max(tipX, 120),
                                Math.max(120, width - 120),
                            ),
                            top:
                                activeDays < 0
                                    ? above - 6
                                    : above -
                                      (stacks.get(activeDays)?.length ?? 0) *
                                          BOOK -
                                      10,
                        }}
                    >
                        <p className="font-book text-[1.02rem] leading-snug font-medium">
                            {active.title}
                        </p>
                        <p className="mt-0.5 text-white/75">
                            {active.member.name}
                        </p>
                        <p
                            className={cn(
                                'mt-1 font-medium',
                                activeDays < 0
                                    ? 'text-[#ffb3a6]'
                                    : 'text-[#ffd98c]',
                            )}
                        >
                            {formatDay(active.due_on)},{' '}
                            {dueLabel(active.due_on).toLowerCase()}
                            {active.waiting > 0 &&
                                `, ${plural(active.waiting, 'person', 'people')} waiting`}
                        </p>
                    </div>
                )}
                <div
                    aria-hidden="true"
                    className="relative grid bg-[#0a0e26] py-2 text-center text-[0.72rem] text-white/75 figures"
                    style={{
                        gridTemplateColumns: `repeat(${cols}, minmax(0, 1fr))`,
                    }}
                >
                    {Array.from({ length: cols }, (_, i) => {
                        const d = i - past;
                        const label =
                            d === 0
                                ? 'Today'
                                : d % 7 === 0
                                  ? d < 0
                                      ? `${-d} days late`
                                      : `In ${d} days`
                                  : '';

                        return (
                            <span
                                key={d}
                                className={cn(
                                    'flex justify-center whitespace-nowrap',
                                    i === 0 && 'justify-start pl-3',
                                    i === cols - 1 && 'justify-end pr-3',
                                    d === 0 && 'font-semibold text-[#ffd98c]',
                                )}
                            >
                                <span>{label}</span>
                            </span>
                        );
                    })}
                </div>
                {later > 0 && (
                    <p className="absolute right-3 bottom-9 text-[0.72rem] text-white/75">
                        {later} more later
                    </p>
                )}
            </div>
        </section>
    );
}

/** A few fixed stars. They show at night and fade into the lighter skies. */
export function Stars() {
    return (
        <svg
            aria-hidden="true"
            className="absolute inset-x-0 top-0 h-44 w-full opacity-70"
            preserveAspectRatio="xMidYMin slice"
            viewBox="0 0 1200 180"
            fill="#fff"
        >
            {Array.from({ length: 46 }, (_, i) => {
                const n = hash(`star ${i}`);

                return (
                    <circle
                        key={i}
                        cx={n % 1200}
                        cy={(n >>> 11) % 170}
                        r={0.5 + ((n >>> 20) % 10) / 11}
                        opacity={0.25 + ((n >>> 24) % 60) / 100}
                    />
                );
            })}
        </svg>
    );
}
