import { Link } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import { clothOf, hash } from '@/components/library/book-cover';
import { cn } from '@/lib/utils';
import catalogue from '@/routes/catalogue';

export type SpineBook = {
    id: number;
    title: string;
    call_number: string | null;
    in: boolean;
};

/** Heights and widths vary like real books, but the same book never changes size. */
export function spineSize(title: string, scale = 1) {
    const n = hash(title);

    return {
        height: Math.round((176 + ((n >>> 4) % 48)) * scale),
        width: Math.round(
            Math.max(40, 36 + ((n >>> 11) % 16) + (title.length > 32 ? 6 : 0)) *
                scale,
        ),
    };
}

/** The spine as drawn: bands, title and call number label. Decorative only. */
export function SpineFace({
    book,
    scale = 1,
    className,
    style,
}: {
    book: SpineBook;
    scale?: number;
    className?: string;
    style?: CSSProperties;
}) {
    const { cloth, ink, foil } = clothOf(book.title);
    const { height, width } = spineSize(book.title, scale);
    const banded = hash(book.title) % 3;

    if (!book.in) {
        // On loan: the gap it left, with the title pencilled on the shelf.
        return (
            <span
                aria-hidden="true"
                className={cn(
                    'relative flex shrink-0 items-center justify-center overflow-hidden rounded-t-[3px] border border-b-0 border-dashed border-current/45 pb-9',
                    className,
                )}
                style={{ height: height * 0.94, width, ...style }}
            >
                <span className="max-h-full overflow-hidden font-book text-[0.78rem] leading-none text-ellipsis whitespace-nowrap italic [writing-mode:vertical-rl]">
                    {book.title}
                </span>
            </span>
        );
    }

    return (
        <span
            aria-hidden="true"
            className={cn(
                'relative flex shrink-0 flex-col items-center overflow-hidden rounded-t-[3px] pt-5 pb-9',
                'shadow-[inset_2px_0_0_rgb(255_255_255/0.14),inset_-3px_0_4px_rgb(0_0_0/0.28)]',
                className,
            )}
            style={{
                height,
                width,
                backgroundColor: cloth,
                color: ink,
                ...style,
            }}
        >
            <span
                className="absolute inset-x-0 top-2 h-[3px]"
                style={{
                    backgroundColor: foil,
                    boxShadow:
                        banded === 0 ? `0 5px 0 -1px ${foil}` : undefined,
                }}
            />
            {banded === 1 && (
                <span
                    className="absolute inset-x-0 bottom-9 h-px"
                    style={{ backgroundColor: foil }}
                />
            )}
            <span className="min-h-0 overflow-hidden font-book text-[0.84rem] leading-none font-medium text-ellipsis whitespace-nowrap [writing-mode:vertical-rl]">
                {book.title}
            </span>
            {book.call_number && (
                <span className="absolute bottom-2 grid w-[calc(100%-6px)] place-items-center rounded-[1px] bg-[#f7f5ef] py-0.5 text-[0.56rem] leading-[1.15] font-semibold text-[#161a2b] tabular-nums">
                    {book.call_number.split(' ').map((part) => (
                        <span key={part}> {part} </span>
                    ))}
                </span>
            )}
        </span>
    );
}

/** One link per book, standing on a shelf board. Hover or focus pulls it out. */
export function Shelf({
    books,
    current,
    scale = 1,
    className,
    label,
}: {
    books: SpineBook[];
    /** The book this page is about, already pulled forward. */
    current?: number;
    scale?: number;
    className?: string;
    label: string;
}) {
    return (
        <ul
            aria-label={label}
            className={cn(
                'flex flex-wrap items-end shelf-boards px-3',
                className,
            )}
            style={
                { '--shelf': `${Math.round(252 * scale)}px` } as CSSProperties
            }
        >
            {books.map((book, i) => {
                const here = book.id === current;

                return (
                    <li
                        key={book.id}
                        className="flex arrive items-end px-px"
                        style={
                            {
                                height: Math.round(252 * scale),
                                paddingBottom: 14,
                                '--i': Math.min(i, 24) * 0.5,
                            } as CSSProperties
                        }
                    >
                        <Link
                            href={catalogue.show(book.id)}
                            aria-current={here ? 'page' : undefined}
                            aria-label={`${book.title} ${book.call_number ?? '(no call number)'}${book.in ? '' : ', all copies out'}`}
                            title={
                                book.in
                                    ? book.title
                                    : `${book.title} (all copies out)`
                            }
                            prefetch
                            viewTransition
                            className={cn(
                                'block rounded-t-[3px] transition-transform duration-300 ease-[cubic-bezier(0.2,0.7,0.2,1)] hover:-translate-y-3 focus-visible:-translate-y-3',
                                !book.in && 'text-muted-foreground',
                                here &&
                                    !book.in &&
                                    'text-primary [&>span]:border-2 [&>span]:border-current [&>span]:bg-primary/10',
                                here &&
                                    '-translate-y-4 drop-shadow-[0_10px_10px_rgb(10_13_32/0.35)]',
                            )}
                        >
                            <SpineFace book={book} scale={scale} />
                        </Link>
                    </li>
                );
            })}
        </ul>
    );
}
