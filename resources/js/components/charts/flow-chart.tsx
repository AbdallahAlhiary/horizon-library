import { useMemo, useState, type CSSProperties } from 'react';
import { ChartFrame, ChartTip, Segmented } from '@/components/charts/frame';
import { useWidth } from '@/hooks/use-width';
import { formatDay } from '@/lib/format';

export type FlowDay = { day: string; lent: number; returned: number };
type Bucket = { from: string; to: string; lent: number; returned: number };

const HEIGHT = 250;
const TOP = 10;
const BOTTOM = 24;
const LEFT = 30;

function niceMax(value: number): number {
    const steps = [
        4, 6, 8, 10, 15, 20, 30, 40, 50, 75, 100, 150, 200, 300, 500,
    ];

    return steps.find((s) => s >= value) ?? Math.ceil(value / 100) * 100;
}

/** Lent rises from the line, returned hangs below it: the gap is what is still out. */
export function FlowChart({ flow }: { flow: FlowDay[] }) {
    const [span, setSpan] = useState<'month' | 'quarter'>('month');
    const [ref, width] = useWidth<HTMLDivElement>(640);
    const [at, setAt] = useState<number | null>(null);

    const buckets = useMemo<Bucket[]>(() => {
        const size = span === 'month' ? 1 : 7;
        const days = span === 'month' ? flow.slice(-30) : flow.slice(-84);
        const out: Bucket[] = [];
        for (let i = 0; i < days.length; i += size) {
            const part = days.slice(i, i + size);
            out.push({
                from: part[0].day,
                to: part[part.length - 1].day,
                lent: part.reduce((n, d) => n + d.lent, 0),
                returned: part.reduce((n, d) => n + d.returned, 0),
            });
        }

        return out;
    }, [flow, span]);

    const max = niceMax(
        Math.max(1, ...buckets.map((b) => Math.max(b.lent, b.returned))),
    );
    const mid = TOP + (HEIGHT - TOP - BOTTOM) / 2;
    const reach = (HEIGHT - TOP - BOTTOM) / 2 - 4;
    const step = (width - LEFT) / buckets.length;
    const bar = Math.min(26, Math.max(4, step - (span === 'month' ? 4 : 12)));
    const h = (n: number) => (n / max) * reach;
    const name = (b: Bucket) =>
        b.from === b.to
            ? formatDay(b.from)
            : `${formatDay(b.from)} to ${formatDay(b.to)}`;
    const totals = buckets.reduce(
        (t, b) => [t[0] + b.lent, t[1] + b.returned],
        [0, 0],
    );
    const active = at === null ? null : buckets[at];
    const every = Math.ceil(64 / step);

    return (
        <ChartFrame
            title="Lent and returned"
            description={`${totals[0]} lent and ${totals[1]} returned in the last ${span === 'month' ? '30 days' : '12 weeks'}.`}
            className="lg:col-span-2"
            order={1}
            actions={
                <Segmented
                    label="Period"
                    value={span}
                    onChange={(v) => {
                        setAt(null);
                        setSpan(v);
                    }}
                    options={[
                        { value: 'month', label: '30 days' },
                        { value: 'quarter', label: '12 weeks' },
                    ]}
                />
            }
            table={{
                head: [span === 'month' ? 'Day' : 'Week', 'Lent', 'Returned'],
                rows: buckets.map((b) => [name(b), b.lent, b.returned]),
            }}
        >
            <div ref={ref} className="relative">
                <svg
                    width={width}
                    height={HEIGHT}
                    role="img"
                    aria-label={`Bar chart. ${totals[0]} items lent and ${totals[1]} returned. Use the arrow keys to read each ${span === 'month' ? 'day' : 'week'}.`}
                    tabIndex={0}
                    className="block rounded-md"
                    onPointerMove={(e) => {
                        const x =
                            e.clientX -
                            e.currentTarget.getBoundingClientRect().left -
                            LEFT;
                        setAt(
                            x < 0
                                ? null
                                : Math.min(
                                      buckets.length - 1,
                                      Math.floor(x / step),
                                  ),
                        );
                    }}
                    onPointerLeave={() => setAt(null)}
                    onBlur={() => setAt(null)}
                    onKeyDown={(e) => {
                        const move =
                            e.key === 'ArrowRight'
                                ? 1
                                : e.key === 'ArrowLeft'
                                  ? -1
                                  : 0;
                        if (!move) return;
                        e.preventDefault();
                        setAt((v) =>
                            Math.min(
                                buckets.length - 1,
                                Math.max(0, (v ?? buckets.length) + move),
                            ),
                        );
                    }}
                >
                    {[max, max / 2, -max / 2, -max].map((v) => (
                        <g key={v}>
                            <line
                                x1={LEFT}
                                x2={width}
                                y1={mid - h(v)}
                                y2={mid - h(v)}
                                className="stroke-grid"
                            />
                            <text
                                x={LEFT - 8}
                                y={mid - h(v) + 4}
                                textAnchor="end"
                                className="fill-muted-foreground text-[11px] figures"
                            >
                                {Math.abs(v)}
                            </text>
                        </g>
                    ))}
                    {at !== null && (
                        <rect
                            x={LEFT + at * step}
                            y={TOP}
                            width={step}
                            height={HEIGHT - TOP - BOTTOM}
                            rx="4"
                            className="fill-accent"
                        />
                    )}
                    <g key={span}>
                        {buckets.map((b, i) => {
                            const x = LEFT + i * step + (step - bar) / 2;
                            const r = Math.min(4, bar / 2);
                            const up = h(b.lent);
                            const down = h(b.returned);

                            return (
                                <g
                                    key={b.from}
                                    style={{ '--i': i } as CSSProperties}
                                >
                                    {b.lent > 0 && (
                                        <path
                                            className="grow-y fill-lent"
                                            style={{
                                                transformOrigin: `0 ${mid}px`,
                                            }}
                                            d={`M${x} ${mid - 1}v${-up + r}q0 ${-r} ${r} ${-r}h${bar - 2 * r}q${r} 0 ${r} ${r}v${up - r}Z`}
                                        />
                                    )}
                                    {b.returned > 0 && (
                                        <path
                                            className="grow-y fill-back"
                                            style={{
                                                transformOrigin: `0 ${mid}px`,
                                            }}
                                            d={`M${x} ${mid + 1}v${down - r}q0 ${r} ${r} ${r}h${bar - 2 * r}q${r} 0 ${r} ${-r}v${-down + r}Z`}
                                        />
                                    )}
                                </g>
                            );
                        })}
                    </g>
                    <line
                        x1={LEFT}
                        x2={width}
                        y1={mid}
                        y2={mid}
                        className="stroke-muted-foreground"
                    />
                    {buckets.map(
                        (b, i) =>
                            (buckets.length - 1 - i) % every === 0 && (
                                <text
                                    key={b.from}
                                    x={LEFT + (i + 0.5) * step}
                                    y={HEIGHT - 6}
                                    textAnchor={
                                        i === buckets.length - 1 && step < 40
                                            ? 'end'
                                            : 'middle'
                                    }
                                    className="fill-muted-foreground text-[11px] figures"
                                >
                                    {formatDay(b.from).replace(/^\w+,? /, '')}
                                </text>
                            ),
                    )}
                </svg>
                {active && at !== null && (
                    <ChartTip
                        x={LEFT + (at + 0.5) * step}
                        y={
                            mid - h(active.lent) - 8 < 70
                                ? 74
                                : mid - h(active.lent) - 8
                        }
                        width={width}
                    >
                        <p className="font-medium">{name(active)}</p>
                        <Key tone="lent" label="Lent" value={active.lent} />
                        <Key
                            tone="back"
                            label="Returned"
                            value={active.returned}
                        />
                    </ChartTip>
                )}
                <p aria-live="polite" className="sr-only">
                    {active &&
                        `${name(active)}: ${active.lent} lent, ${active.returned} returned`}
                </p>
            </div>
            <div className="mt-3 flex gap-5 text-sm">
                <Key tone="lent" label="Lent, above the line" />
                <Key tone="back" label="Returned, below" />
            </div>
        </ChartFrame>
    );
}

function Key({
    tone,
    label,
    value,
}: {
    tone: 'lent' | 'back';
    label: string;
    value?: number;
}) {
    return (
        <p className="flex items-center gap-2 text-muted-foreground">
            <span
                aria-hidden="true"
                className={`size-2.5 rounded-[3px] ${tone === 'lent' ? 'bg-lent' : 'bg-back'}`}
            />
            {label}
            {value !== undefined && (
                <span className="ml-auto pl-4 font-semibold text-foreground figures">
                    {value}
                </span>
            )}
        </p>
    );
}
