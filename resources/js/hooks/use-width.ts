import { useLayoutEffect, useRef, useState } from 'react';

/** The rendered width of an element, kept up to date as the page is resized. */
export function useWidth<T extends HTMLElement>(initial = 0) {
    const ref = useRef<T>(null);
    const [width, setWidth] = useState(initial);

    useLayoutEffect(() => {
        const element = ref.current;
        if (!element) return;
        setWidth(element.clientWidth);
        const observer = new ResizeObserver(() =>
            setWidth(element.clientWidth),
        );
        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    return [ref, width] as const;
}
