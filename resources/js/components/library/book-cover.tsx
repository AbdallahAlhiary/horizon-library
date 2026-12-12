import { cn } from '@/lib/utils';

/**
 * A typographic jacket drawn from the record itself: bookcloth colour picked
 * from the title, the title set in the book face, and the call number on a
 * spine label the way it sits on the shelf. No cover images are fetched, so
 * nothing leaves the library's own server.
 */
const CLOTHS = [
    { cloth: '#6b2b2b', ink: '#f6efe4' }, // oxblood
    { cloth: '#1f4a39', ink: '#eef3ea' }, // bottle green
    { cloth: '#203158', ink: '#eef1f8' }, // navy buckram
    { cloth: '#7d5a17', ink: '#fbf4e4' }, // ochre
    { cloth: '#3f4a57', ink: '#eef1f4' }, // slate
    { cloth: '#4c2c4d', ink: '#f5edf5' }, // plum
    { cloth: '#1d5059', ink: '#eaf4f5' }, // teal cloth
    { cloth: '#6f5236', ink: '#f8f1e7' }, // tan
] as const;

function hash(text: string): number {
    let h = 2166136261;

    for (let i = 0; i < text.length; i++) {
        h ^= text.charCodeAt(i);
        h = Math.imul(h, 16777619);
    }

    return h >>> 0;
}

type Size = 'xs' | 'sm' | 'md' | 'lg';

const sizes: Record<Size, string> = {
    xs: 'w-8 rounded-[2px]',
    sm: 'w-12 rounded-[2px]',
    md: 'w-full rounded-[3px]',
    lg: 'w-44 sm:w-52 rounded-[3px]',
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
    const { cloth, ink } = CLOTHS[hash(title) % CLOTHS.length];
    const detailed = size === 'md' || size === 'lg';
    const long = title.length > 38;

    return (
        <div
            aria-hidden="true"
            className={cn(
                'relative isolate aspect-[2/3] shrink-0 overflow-hidden select-none',
                'shadow-[0_1px_0_rgb(0_0_0/0.08),0_6px_14px_-8px_rgb(0_0_0/0.45)]',
                sizes[size],
                className,
            )}
            style={{ backgroundColor: cloth, color: ink }}
        >
            {/* The hinge: a darker band and a crease where the cover folds. */}
            <span
                className="absolute inset-y-0 left-0 w-[7%] bg-black/25"
                style={{ boxShadow: 'inset -1px 0 0 rgb(255 255 255 / 0.12)' }}
            />
            {/* Light falling across cloth, very faint. */}
            <span className="absolute inset-0 bg-[linear-gradient(105deg,rgb(255_255_255/0.10),transparent_38%,rgb(0_0_0/0.12))]" />

            {detailed ? (
                <div className="absolute inset-[9%] left-[16%] flex flex-col">
                    <span
                        className="block h-px w-8 opacity-60"
                        style={{ backgroundColor: ink }}
                    />
                    <span
                        className={cn(
                            'mt-3 font-book leading-[1.08] font-medium text-balance',
                            size === 'lg'
                                ? long
                                    ? 'text-[1.35rem]'
                                    : 'text-[1.6rem]'
                                : long
                                  ? 'text-[clamp(0.8rem,1.1vw,0.95rem)]'
                                  : 'text-[clamp(0.9rem,1.35vw,1.15rem)]',
                        )}
                    >
                        {title}
                    </span>
                    {authors.length > 0 && (
                        <span
                            className={cn(
                                'mt-2 font-book italic opacity-85',
                                size === 'lg'
                                    ? 'text-sm'
                                    : 'text-[0.7rem] leading-tight',
                            )}
                        >
                            {authors[0]}
                        </span>
                    )}
                    {callNumber && (
                        <span className="mt-auto self-end rounded-[2px] bg-[#f7f5ef] px-1.5 py-0.5 text-[0.6rem] leading-tight font-semibold tracking-wide text-[#1a1f2b] tabular-nums shadow-sm">
                            {callNumber}
                        </span>
                    )}
                </div>
            ) : (
                <span className="absolute inset-0 left-[7%] grid place-items-center font-book text-[0.95em] font-semibold">
                    {title.replace(/^(the|a|an)\s+/i, '').charAt(0)}
                </span>
            )}
        </div>
    );
}
