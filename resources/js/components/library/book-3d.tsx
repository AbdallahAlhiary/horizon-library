import { useRef } from 'react';
import { BookCover, clothOf } from '@/components/library/book-cover';

/** The jacket as a solid book. It turns a little towards the pointer and settles back. */
export function Book3D({
    title,
    authors,
    callNumber,
}: {
    title: string;
    authors: string[];
    callNumber: string | null;
}) {
    const book = useRef<HTMLDivElement>(null);
    const { cloth } = clothOf(title);

    const turn = (x: number, y: number) => {
        book.current?.style.setProperty('--turn', `${x}deg`);
        book.current?.style.setProperty('--tip', `${y}deg`);
    };

    return (
        <div
            aria-hidden="true"
            className="w-48 [perspective:1100px] sm:w-56"
            style={{ viewTransitionName: 'book' }}
            onPointerMove={(e) => {
                if (e.pointerType !== 'mouse') return;
                const box = e.currentTarget.getBoundingClientRect();
                turn(
                    ((e.clientX - box.left) / box.width - 0.5) * 44,
                    (0.5 - (e.clientY - box.top) / box.height) * 16,
                );
            }}
            onPointerLeave={() => turn(-20, 0)}
        >
            <div
                ref={book}
                className="relative transition-transform duration-500 ease-[cubic-bezier(0.2,0.7,0.2,1)] [transform-style:preserve-3d]"
                style={{
                    transform:
                        'rotateX(var(--tip, 0deg)) rotateY(var(--turn, -20deg))',
                }}
            >
                {/* Back board, page block and top edge, 34px deep. */}
                <span
                    className="absolute inset-0 rounded-[4px] shadow-[0_30px_50px_-18px_rgb(10_13_32/0.55)]"
                    style={{
                        backgroundColor: cloth,
                        transform: 'translateZ(-17px)',
                    }}
                />
                <span
                    className="absolute inset-y-[3px] right-0 w-[34px] bg-[repeating-linear-gradient(90deg,#f7f3e8_0_2px,#ddd6c4_2px_3px)]"
                    style={{
                        transform: 'translateX(14px) rotateY(90deg)',
                    }}
                />
                <span
                    className="absolute inset-y-0 left-0 w-[34px]"
                    style={{
                        backgroundColor: cloth,
                        backgroundImage:
                            'linear-gradient(90deg, rgb(0 0 0 / .35), rgb(255 255 255 / .12) 60%, rgb(0 0 0 / .2))',
                        transform: 'translateX(-17px) rotateY(-90deg)',
                    }}
                />
                <BookCover
                    title={title}
                    authors={authors}
                    callNumber={callNumber}
                    size="lg"
                    className="[transform:translateZ(17px)] shadow-none"
                />
            </div>
        </div>
    );
}
