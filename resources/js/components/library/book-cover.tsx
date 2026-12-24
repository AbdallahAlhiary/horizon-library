import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * A jacket drawn from the record itself: bookcloth and a printed motif picked
 * from the title, the title set in the book face, and the call number on a
 * spine label the way it sits on the shelf. No cover images are fetched, so
 * nothing leaves the library's own server and no artwork is borrowed.
 */
export type Cloth = { cloth: string; ink: string; foil: string };

const CLOTHS: readonly Cloth[] = [
    { cloth: '#7a2233', ink: '#fbeee6', foil: '#f2a27c' }, // oxblood
    { cloth: '#12503e', ink: '#edf6ec', foil: '#8fd0a0' }, // bottle green
    { cloth: '#23327a', ink: '#eef1fb', foil: '#f0a53a' }, // navy buckram
    { cloth: '#85560a', ink: '#fdf5e2', foil: '#ffd27a' }, // ochre
    { cloth: '#38445f', ink: '#eef1f6', foil: '#9fc3e8' }, // slate
    { cloth: '#582760', ink: '#f8edf8', foil: '#e79ac0' }, // plum
    { cloth: '#0e5663', ink: '#e8f6f7', foil: '#78d0cf' }, // teal cloth
    { cloth: '#9c3a22', ink: '#fdf0e8', foil: '#ffc08a' }, // brick
    { cloth: '#191e42', ink: '#edeffa', foil: '#8e98f0' }, // night
];

export function hash(text: string): number {
    let h = 2166136261;

    for (let i = 0; i < text.length; i++) {
        h ^= text.charCodeAt(i);
        h = Math.imul(h, 16777619);
    }

    // Spread the bits: short titles that differ by a letter should not look alike.
    h ^= h >>> 15;
    h = Math.imul(h, 2246822507);
    h ^= h >>> 13;

    return h >>> 0;
}

export function clothOf(title: string): Cloth {
    return CLOTHS[hash(title) % CLOTHS.length];
}

/** Eight printed motifs on a 100 by 150 jacket, placed in its lower half. */
const MOTIFS: ((n: number) => ReactNode)[] = [
    // Sun over a horizon.
    (n) => (
        <>
            <path d={`M${22 + (n % 20)} 112a26 26 0 0 1 52 0Z`} />
            {[118, 124, 131, 139].map((y, i) => (
                <path
                    key={y}
                    d={`M${12 + i * 5} ${y}H${94 - i * 4}`}
                    strokeWidth={2.4 - i * 0.4}
                />
            ))}
        </>
    ),
    // Rings.
    (n) => (
        <g fill="none" strokeWidth="1.6">
            {[8, 16, 24, 32, 40, 48].map((r) => (
                <circle key={r} cx={62 + (n % 24)} cy="120" r={r} />
            ))}
        </g>
    ),
    // A field of dots that swells towards one corner.
    (n) => (
        <g stroke="none">
            {Array.from({ length: 48 }, (_, i) => {
                const x = i % 8;
                const y = Math.floor(i / 8);

                return (
                    <circle
                        key={i}
                        cx={18 + x * 11}
                        cy={84 + y * 11}
                        r={0.8 + ((n % 2 ? x : 7 - x) + y) * 0.32}
                    />
                );
            })}
        </g>
    ),
    // Stairs.
    (n) => (
        <g stroke="none">
            {[0, 1, 2, 3, 4, 5].map((i) => (
                <rect
                    key={i}
                    x={14 + i * 14}
                    y={(n % 2 ? 128 : 92) + (n % 2 ? -i : i) * 8}
                    width="9"
                    height="80"
                    opacity={0.45 + i * 0.1}
                />
            ))}
        </g>
    ),
    // Waves.
    (n) => (
        <g fill="none" strokeWidth="2">
            {[0, 1, 2, 3, 4, 5].map((i) => (
                <path
                    key={i}
                    d={`M7 ${92 + i * 10}q12 ${-8 - (n % 5)} 24 0t24 0t24 0t24 0`}
                    opacity={1 - i * 0.12}
                />
            ))}
        </g>
    ),
    // Two overlapping leaves.
    (n) => (
        <g stroke="none">
            <path
                d={`M54 ${80 + (n % 8)}q34 30 0 66q-34 -36 0 -66`}
                opacity=".95"
            />
            <path
                d={`M54 ${80 + (n % 8)}q34 30 0 66q-34 -36 0 -66`}
                opacity=".5"
                transform="rotate(48 54 116)"
            />
            <path
                d={`M54 ${80 + (n % 8)}q34 30 0 66q-34 -36 0 -66`}
                opacity=".5"
                transform="rotate(-48 54 116)"
            />
        </g>
    ),
    // Woven bars.
    (n) => (
        <g stroke="none">
            {Array.from({ length: 20 }, (_, i) => {
                const x = i % 5;
                const y = Math.floor(i / 5);
                const upright = (x + y + n) % 2 === 0;

                return (
                    <rect
                        key={i}
                        x={16 + x * 16 + (upright ? 4 : 0)}
                        y={84 + y * 15 + (upright ? 0 : 4)}
                        width={upright ? 5 : 13}
                        height={upright ? 13 : 5}
                    />
                );
            })}
        </g>
    ),
    // A folded path.
    (n) => (
        <g fill="none" strokeWidth="5" strokeLinejoin="round">
            <path
                d={
                    n % 2
                        ? 'M14 140 34 96 54 128 72 84 94 122'
                        : 'M14 92 40 118 58 90 94 136'
                }
            />
            <path
                d={
                    n % 2
                        ? 'M14 152 34 108 54 140 72 96 94 134'
                        : 'M14 104 40 130 58 102 94 148'
                }
                opacity=".45"
            />
        </g>
    ),
];

type Size = 'xs' | 'sm' | 'md' | 'lg';

const sizes: Record<Size, string> = {
    xs: 'w-8 rounded-[2px]',
    sm: 'w-14 rounded-[3px]',
    md: 'w-full rounded-[4px]',
    lg: 'w-48 sm:w-56 rounded-[4px]',
};

export function BookCover({
    title,
    authors = [],
    callNumber,
    size = 'md',
    className,
}: {
    title: string;
    authors?: string[];
    callNumber?: string | null;
    size?: Size;
    className?: string;
}) {
    const n = hash(title);
    const { cloth, ink, foil } = clothOf(title);
    const detailed = size === 'md' || size === 'lg';
    const long = title.length > 30;

    return (
        <div
            aria-hidden="true"
            className={cn(
                '@container relative isolate aspect-[2/3] shrink-0 overflow-hidden select-none',
                'shadow-[0_1px_0_rgb(0_0_0/0.08),0_10px_20px_-10px_rgb(10_13_32/0.55)]',
                sizes[size],
                className,
            )}
            style={{ backgroundColor: cloth, color: ink }}
        >
            <svg
                viewBox="0 0 100 150"
                className="absolute inset-0 size-full"
                fill={foil}
                stroke={foil}
                opacity={detailed ? 0.8 : 0.9}
            >
                {/* Long titles run to more lines, so the drawing sits lower. */}
                <g
                    transform={`translate(0 ${title.length > 34 ? 24 : title.length > 20 ? 12 : 0})`}
                >
                    {MOTIFS[(n >>> 5) % MOTIFS.length](n >>> 9)}
                </g>
            </svg>
            {/* The hinge: a darker band and a crease where the cover folds. */}
            <span
                className="absolute inset-y-0 left-0 w-[7%] bg-black/30"
                style={{ boxShadow: 'inset -1px 0 0 rgb(255 255 255 / 0.14)' }}
            />
            {/* Light falling across cloth, very faint. */}
            <span className="absolute inset-0 bg-[linear-gradient(105deg,rgb(255_255_255/0.13),transparent_36%,rgb(0_0_0/0.16))]" />

            {detailed && (
                <div className="absolute inset-[8%] left-[15%] flex flex-col">
                    <span
                        className={cn(
                            'font-book leading-[1.04] font-semibold tracking-[-0.01em] text-balance',
                            long ? 'text-[10.5cqw]' : 'text-[13cqw]',
                        )}
                    >
                        {title}
                    </span>
                    {authors.length > 0 && (
                        <span className="mt-[4%] font-book text-[max(7cqw,0.65rem)] leading-tight italic">
                            {authors[0]}
                        </span>
                    )}
                    {callNumber && (
                        <span className="mt-auto self-end rounded-[2px] bg-[#f7f5ef] px-1.5 py-0.5 text-[0.62rem] leading-tight font-semibold tracking-wide text-[#161a2b] tabular-nums shadow-sm">
                            {callNumber}
                        </span>
                    )}
                </div>
            )}
        </div>
    );
}
