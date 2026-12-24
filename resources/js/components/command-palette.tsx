import { router, usePage } from '@inertiajs/react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import {
    BookOpen,
    BookPlus,
    CalendarOff,
    ClipboardList,
    Clock3,
    Library,
    ListChecks,
    LogOut,
    ScanLine,
    ScrollText,
    Search,
    Settings,
    ShieldCheck,
    Sunrise,
    UserPlus,
    Users,
    type LucideIcon,
} from 'lucide-react';
import {
    useEffect,
    useId,
    useMemo,
    useRef,
    useState,
    type ReactNode,
} from 'react';
import { BookCover } from '@/components/library/book-cover';
import { useInitials } from '@/hooks/use-initials';
import { authorsLine } from '@/lib/format';
import { cn } from '@/lib/utils';
import {
    desk,
    holdShelf,
    logout,
    overdue,
    overview,
    portal,
    search,
} from '@/routes';
import admin from '@/routes/admin';
import catalogue from '@/routes/catalogue';
import members from '@/routes/members';
import profile from '@/routes/profile';
import titles from '@/routes/titles';
import type { MemberSummary, Role } from '@/types';

const OPEN = 'horizon:search';

type Found = {
    titles: {
        id: number;
        title: string;
        authors: string[];
        available: number;
    }[];
    members: MemberSummary[];
};

type Entry = {
    key: string;
    group: string;
    label: string;
    detail?: string;
    lead: ReactNode;
    run: () => void;
};

type Place = {
    label: string;
    icon: LucideIcon;
    url: string;
    post?: boolean;
    words?: string;
};

function placesFor(role: Role): Place[] {
    const everyone: Place[] = [
        { label: 'Catalogue', icon: Library, url: catalogue.index.url() },
        {
            label: 'Browse the shelves',
            icon: BookOpen,
            url: catalogue.index.url({ query: { view: 'shelf' } }),
            words: 'bookshelf spines',
        },
        {
            label: 'Settings',
            icon: Settings,
            url: profile.edit.url(),
            words: 'account password appearance',
        },
        {
            label: 'Sign out',
            icon: LogOut,
            url: logout.url(),
            post: true,
            words: 'log out',
        },
    ];

    if (role === 'member') {
        return [
            {
                label: 'My library',
                icon: BookOpen,
                url: portal.url(),
                words: 'loans holds fines renew',
            },
            ...everyone,
        ];
    }

    const staff: Place[] = [
        {
            label: 'Overview',
            icon: Sunrise,
            url: overview.url(),
            words: 'dashboard charts',
        },
        {
            label: 'Desk',
            icon: ScanLine,
            url: desk.url(),
            words: 'lend return checkout',
        },
        {
            label: 'Hold shelf',
            icon: ListChecks,
            url: holdShelf.url(),
            words: 'reservations',
        },
        { label: 'Overdue', icon: Clock3, url: overdue.url(), words: 'late' },
        { label: 'Members', icon: Users, url: members.index.url() },
        {
            label: 'Register a member',
            icon: UserPlus,
            url: members.create.url(),
            words: 'new add',
        },
        {
            label: 'Add a title',
            icon: BookPlus,
            url: titles.create.url(),
            words: 'new book',
        },
    ];
    const administration: Place[] =
        role === 'admin'
            ? [
                  {
                      label: 'Staff accounts',
                      icon: ShieldCheck,
                      url: admin.staff.index.url(),
                  },
                  {
                      label: 'Lending rules',
                      icon: ClipboardList,
                      url: admin.rules.index.url(),
                      words: 'fines limits',
                  },
                  {
                      label: 'Closed days',
                      icon: CalendarOff,
                      url: admin.closures.index.url(),
                      words: 'holidays',
                  },
                  {
                      label: 'Audit log',
                      icon: ScrollText,
                      url: admin.audit.url(),
                      words: 'history',
                  },
              ]
            : [];

    return [...staff, ...administration, ...everyone];
}

/** Opens quick search. The shortcut works from anywhere, this is the visible way in. */
export function CommandButton({ compact = false }: { compact?: boolean }) {
    const mac =
        typeof navigator !== 'undefined' &&
        /Mac|iPhone/.test(navigator.platform);

    return (
        <button
            type="button"
            onClick={() => window.dispatchEvent(new Event(OPEN))}
            className="inline-flex h-9 items-center gap-2 rounded-md px-2.5 text-sm text-muted-foreground transition-colors hover:bg-accent hover:text-foreground pointer-coarse:h-11 pointer-coarse:min-w-11 pointer-coarse:justify-center"
        >
            <Search aria-hidden="true" className="size-4" />
            <span className={cn('max-lg:sr-only', compact && 'max-md:sr-only')}>
                Go to anything
            </span>
            <kbd
                aria-hidden="true"
                className="hidden rounded border bg-card px-1.5 py-px text-[0.7rem] lg:block"
            >
                {mac ? '⌘K' : 'Ctrl K'}
            </kbd>
        </button>
    );
}

/** Quick search: titles, members (for staff) and every page, from the keyboard. */
export function CommandPalette() {
    const { auth } = usePage().props;
    const initials = useInitials();
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [found, setFound] = useState<Found | null>(null);
    const [failed, setFailed] = useState(false);
    const [index, setIndex] = useState(0);
    const list = useRef<HTMLDivElement>(null);
    const id = useId();
    const term = query.trim();

    useEffect(() => {
        const show = () => setOpen(true);
        const key = (e: KeyboardEvent) => {
            if (e.key.toLowerCase() === 'k' && (e.metaKey || e.ctrlKey)) {
                e.preventDefault();
                setOpen((v) => !v);
            }
        };
        window.addEventListener(OPEN, show);
        window.addEventListener('keydown', key);

        return () => {
            window.removeEventListener(OPEN, show);
            window.removeEventListener('keydown', key);
        };
    }, []);

    useEffect(() => {
        setIndex(0);
        setFailed(false);
        if (!open || term === '') {
            setFound(null);

            return;
        }
        const stop = new AbortController();
        const timer = setTimeout(() => {
            fetch(search.url({ query: { q: term } }), {
                headers: { Accept: 'application/json' },
                signal: stop.signal,
            })
                .then((r) =>
                    r.ok ? (r.json() as Promise<Found>) : Promise.reject(r),
                )
                .then(setFound)
                .catch(() => {
                    if (!stop.signal.aborted) setFailed(true);
                });
        }, 140);

        return () => {
            clearTimeout(timer);
            stop.abort();
        };
    }, [term, open]);

    const entries = useMemo<Entry[]>(() => {
        const go =
            (url: string, post = false) =>
            () => {
                setOpen(false);
                setQuery('');
                if (post) router.post(url);
                else router.visit(url);
            };
        const words = term.toLowerCase();
        const pages = placesFor(auth.user.role)
            .filter(
                (p) =>
                    words === '' ||
                    `${p.label} ${p.words ?? ''}`.toLowerCase().includes(words),
            )
            .map((p) => ({
                key: p.url + p.label,
                group: 'Go to',
                label: p.label,
                lead: (
                    <span className="grid size-8 place-items-center rounded-md bg-muted text-muted-foreground">
                        <p.icon aria-hidden="true" className="size-4" />
                    </span>
                ),
                run: go(p.url, p.post),
            }));
        const people = (found?.members ?? []).map((m) => ({
            key: `m${m.id}`,
            group: 'Members',
            label: m.name,
            detail: `Card ${m.card_number}, open at the desk`,
            lead: (
                <span
                    aria-hidden="true"
                    className="grid size-8 place-items-center rounded-full bg-secondary text-xs font-semibold"
                >
                    {initials(m.name)}
                </span>
            ),
            run: go(desk.url({ query: { member: m.id } })),
        }));
        const books = (found?.titles ?? []).map((t) => ({
            key: `t${t.id}`,
            group: 'Titles',
            label: t.title,
            detail: `${authorsLine(t.authors)}, ${t.available > 0 ? 'on the shelf' : 'all copies out'}`,
            lead: (
                <span className="grid w-8 place-items-center">
                    <BookCover title={t.title} size="xs" className="!w-6" />
                </span>
            ),
            run: go(catalogue.show.url(t.id)),
        }));

        return words === '' ? pages : [...books, ...people, ...pages];
    }, [auth.user.role, found, initials, term]);

    const current = Math.min(index, Math.max(0, entries.length - 1));

    useEffect(() => {
        list.current
            ?.querySelector('[aria-selected="true"]')
            ?.scrollIntoView({ block: 'nearest' });
    }, [current]);

    return (
        <DialogPrimitive.Root
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (!next) setQuery('');
            }}
        >
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-[#0a0d20]/55 backdrop-blur-[2px] data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0" />
                <DialogPrimitive.Content
                    aria-describedby={undefined}
                    className="fixed top-[12vh] left-1/2 z-50 w-[calc(100%-2rem)] max-w-xl -translate-x-1/2 overflow-hidden rounded-2xl border bg-popover text-popover-foreground shadow-2xl data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:slide-in-from-top-3"
                >
                    <DialogPrimitive.Title className="sr-only">
                        Go to anything
                    </DialogPrimitive.Title>
                    <div className="flex items-center gap-3 border-b px-4">
                        <Search
                            aria-hidden="true"
                            className="size-5 shrink-0 text-muted-foreground"
                        />
                        <input
                            role="combobox"
                            aria-expanded="true"
                            aria-controls={`${id}-list`}
                            aria-activedescendant={
                                entries[current]
                                    ? `${id}-${current}`
                                    : undefined
                            }
                            aria-label={
                                auth.user.role === 'member'
                                    ? 'Find a title or page'
                                    : 'Find a title, member or page'
                            }
                            placeholder={
                                auth.user.role === 'member'
                                    ? 'A title, author or page'
                                    : 'A title, member, card number or page'
                            }
                            autoComplete="off"
                            spellCheck={false}
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            onKeyDown={(e) => {
                                if (
                                    e.key === 'ArrowDown' ||
                                    e.key === 'ArrowUp'
                                ) {
                                    e.preventDefault();
                                    const step = e.key === 'ArrowDown' ? 1 : -1;
                                    setIndex(
                                        (current + step + entries.length) %
                                            Math.max(1, entries.length),
                                    );
                                }
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    entries[current]?.run();
                                }
                            }}
                            className="h-14 w-full bg-transparent text-[1.05rem] outline-none placeholder:text-muted-foreground"
                        />
                    </div>
                    <div
                        ref={list}
                        id={`${id}-list`}
                        role="listbox"
                        aria-label="Results"
                        tabIndex={-1}
                        className="max-h-[min(26rem,60vh)] overflow-y-auto p-2"
                    >
                        {entries.map((entry, i) => (
                            <div key={entry.key} role="presentation">
                                {entry.group !== entries[i - 1]?.group && (
                                    <p
                                        role="presentation"
                                        className="px-2.5 pt-2.5 pb-1 text-xs font-medium text-muted-foreground"
                                    >
                                        {entry.group}
                                    </p>
                                )}
                                <div
                                    id={`${id}-${i}`}
                                    role="option"
                                    aria-selected={i === current}
                                    onPointerMove={() => setIndex(i)}
                                    onClick={entry.run}
                                    className={cn(
                                        'flex cursor-pointer items-center gap-3 rounded-lg px-2.5 py-1.5',
                                        i === current && 'bg-accent',
                                    )}
                                >
                                    {entry.lead}
                                    <span className="min-w-0">
                                        <span
                                            className={cn(
                                                'block truncate font-medium',
                                                entry.group === 'Titles'
                                                    ? 'font-book text-[1.02rem]'
                                                    : 'text-sm',
                                            )}
                                        >
                                            {entry.label}
                                        </span>
                                        {entry.detail && (
                                            <span className="block truncate text-xs text-muted-foreground">
                                                {entry.detail}
                                            </span>
                                        )}
                                    </span>
                                </div>
                            </div>
                        ))}
                    </div>
                    {entries.length === 0 && (
                        <p
                            role="status"
                            className="px-5 pb-6 text-center text-sm text-muted-foreground"
                        >
                            {failed
                                ? 'Search did not answer. Try again in a moment.'
                                : found
                                  ? `Nothing matches “${term}”.`
                                  : 'Searching…'}
                        </p>
                    )}
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}
