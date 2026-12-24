import { useEffect, useState } from 'react';

/** A figure that counts to its value once. Assistive technology reads only the value. */
export function CountUp({ value }: { value: number }) {
    const [shown, setShown] = useState(() =>
        typeof window !== 'undefined' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
            ? value
            : 0,
    );

    useEffect(() => {
        const from = shown;
        const started = performance.now();
        let frame = 0;
        const step = (now: number) => {
            const t = Math.min(1, (now - started) / 700);
            setShown(Math.round(from + (value - from) * (1 - (1 - t) ** 3)));
            if (t < 1) frame = requestAnimationFrame(step);
        };
        if (from !== value) frame = requestAnimationFrame(step);

        return () => cancelAnimationFrame(frame);
        // Only a new value starts a new count.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [value]);

    return (
        <>
            <span aria-hidden="true">{shown}</span>
            <span className="sr-only">{value}</span>
        </>
    );
}
