import { usePage } from '@inertiajs/react';

/** Shown above forms that take personal details, only in the public demo. */
export function DemoNotice() {
    const { library } = usePage().props;

    if (!library.demo) {
        return null;
    }

    return (
        <p className="mb-6 max-w-[65ch] border-l-2 border-sun pl-3 text-sm text-muted-foreground">
            This is a public demonstration that anyone can see. Use made-up
            names and addresses; everything entered here is erased when the demo
            resets each day.
        </p>
    );
}
