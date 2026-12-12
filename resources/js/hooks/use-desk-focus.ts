import { useEffect } from 'react';

/**
 * Put the cursor in a scan field when the page opens, but only at a desk
 * computer. On a phone or tablet this would pop up the keyboard and jump the
 * page past the member's details, so touch screens are left alone.
 */
export function useDeskFocus(
    ref: React.RefObject<HTMLInputElement | null>,
    enabled = true,
) {
    useEffect(() => {
        if (enabled && window.matchMedia('(pointer: fine)').matches) {
            ref.current?.focus({ preventScroll: true });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [enabled]);
}
