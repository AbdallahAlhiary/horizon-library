import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { CommandButton } from '@/components/command-palette';
import { ThemeToggle } from '@/components/theme-toggle';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { desk } from '@/routes';

/**
 * The staff top bar: a member lookup that works from any page. Press "/"
 * to jump into it; a card number opens the member at the desk.
 */
export function AppSidebarHeader() {
    const input = useRef<HTMLInputElement>(null);

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            const target = event.target as HTMLElement | null;
            const typing =
                target &&
                (target.isContentEditable ||
                    ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName));

            if (
                event.key === '/' &&
                !typing &&
                !event.metaKey &&
                !event.ctrlKey
            ) {
                event.preventDefault();
                input.current?.focus();
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, []);

    return (
        <header className="sticky top-0 z-20 flex h-14 shrink-0 items-center gap-3 border-b bg-background/90 px-4 backdrop-blur supports-[backdrop-filter]:bg-background/75 md:rounded-t-xl lg:px-6">
            <SidebarTrigger
                className="-ml-1"
                aria-label="Show or hide the menu"
            />
            <form
                role="search"
                className="relative w-full max-w-md"
                onSubmit={(event) => {
                    event.preventDefault();
                    const find = input.current?.value.trim() ?? '';

                    if (find !== '') {
                        router.get(desk.url({ query: { find } }));
                    }
                }}
            >
                <label htmlFor="member-lookup" className="sr-only">
                    Find a member by name, email or card number
                </label>
                <Search
                    aria-hidden="true"
                    className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <input
                    ref={input}
                    id="member-lookup"
                    name="find"
                    autoComplete="off"
                    placeholder="Find a member: name, email or card"
                    className="h-9 w-full rounded-md border border-input bg-card pr-10 pl-9 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 pointer-coarse:h-11"
                />
                <kbd className="pointer-events-none absolute top-1/2 right-2.5 hidden -translate-y-1/2 rounded border bg-muted px-1.5 text-[0.7rem] text-muted-foreground sm:block">
                    /
                </kbd>
            </form>
            <div className="ml-auto flex items-center gap-2">
                <CommandButton />
                <ThemeToggle />
            </div>
        </header>
    );
}
