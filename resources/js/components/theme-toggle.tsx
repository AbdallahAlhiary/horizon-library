import { Moon, Sun } from 'lucide-react';
import { flushSync } from 'react-dom';
import { useAppearance } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';

/** Day and night. The new theme opens out from the button that was pressed. */
export function ThemeToggle({ className }: { className?: string }) {
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const dark = resolvedAppearance === 'dark';

    const change = (event: React.MouseEvent<HTMLButtonElement>) => {
        const next = dark ? 'light' : 'dark';
        const calm = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        ).matches;

        if (calm || !('startViewTransition' in document)) {
            updateAppearance(next);

            return;
        }

        const box = event.currentTarget.getBoundingClientRect();
        const x = box.left + box.width / 2;
        const y = box.top + box.height / 2;
        const radius = Math.hypot(
            Math.max(x, window.innerWidth - x),
            Math.max(y, window.innerHeight - y),
        );
        const root = document.documentElement;
        root.classList.add('theme-reveal');
        const transition = document.startViewTransition(() =>
            flushSync(() => updateAppearance(next)),
        );
        transition.ready
            .then(() =>
                root.animate(
                    {
                        clipPath: [
                            `circle(0px at ${x}px ${y}px)`,
                            `circle(${radius}px at ${x}px ${y}px)`,
                        ],
                    },
                    {
                        duration: 480,
                        easing: 'cubic-bezier(0.2, 0.7, 0.2, 1)',
                        pseudoElement: '::view-transition-new(root)',
                    },
                ),
            )
            .catch(() => undefined);
        void transition.finished.finally(() =>
            root.classList.remove('theme-reveal'),
        );
    };

    return (
        <button
            type="button"
            onClick={change}
            className={cn(
                'inline-flex size-9 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground pointer-coarse:size-11',
                className,
            )}
        >
            {dark ? (
                <Sun aria-hidden="true" className="size-[1.1rem]" />
            ) : (
                <Moon aria-hidden="true" className="size-[1.1rem]" />
            )}
            <span className="sr-only">
                Switch to {dark ? 'light' : 'dark'} mode
            </span>
        </button>
    );
}
