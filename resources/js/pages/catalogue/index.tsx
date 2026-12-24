import { Head, Link, router, usePage } from '@inertiajs/react';
import { Search, X } from 'lucide-react';
import { useState, type CSSProperties } from 'react';
import { Segmented } from '@/components/charts/frame';
import { AvailabilityText } from '@/components/library/availability';
import { BookCover } from '@/components/library/book-cover';
import { NativeSelect } from '@/components/library/field';
import {
    EmptyState,
    Page,
    PageHeader,
    Pagination,
} from '@/components/library/page';
import { Shelf } from '@/components/library/shelf';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { authorsLine, plural } from '@/lib/format';
import catalogue from '@/routes/catalogue';
import titles from '@/routes/titles';
import type { Paginated, TitleSummary } from '@/types';

type Filters = {
    q: string;
    subject: number | null;
    available: boolean;
    view: 'covers' | 'shelf';
};

/** The cover pressed here becomes the cover on the next page. */
function carryCover(link: Element) {
    const cover = link.firstElementChild;
    if (cover instanceof HTMLElement) {
        cover.style.viewTransitionName = 'book';
    }
}

/** Runs of call numbers as they are signed in the building. */
const BAYS: { name: string; holds: (call: string) => boolean }[] = [
    { name: 'Computing, 000 to 006', holds: (c) => c.startsWith('00') },
    { name: 'Main stacks, 100 to 999', holds: (c) => /^[1-9]/.test(c) },
    { name: 'Fiction, by author', holds: (c) => /^F\b/.test(c) },
];

/** The collection standing in order. A dashed gap is a book whose copies are all out. */
function Shelves({ titles: all }: { titles: TitleSummary[] }) {
    const placed = BAYS.map((bay) => ({
        name: bay.name,
        books: all.filter((t) => t.call_number && bay.holds(t.call_number)),
    }));
    const rest = all.filter((t) => !placed.some((b) => b.books.includes(t)));
    const bays = [...placed, { name: 'Not yet shelved', books: rest }].filter(
        (b) => b.books.length > 0,
    );

    return (
        <div className="space-y-10">
            <p className="text-sm text-muted-foreground">
                Books stand in call number order. A dashed outline is a book
                whose copies are all out.
            </p>
            {bays.map((bay) => (
                <section key={bay.name} aria-label={bay.name}>
                    <h2 className="font-display text-[1.15rem] font-semibold tracking-[-0.01em]">
                        {bay.name}
                    </h2>
                    <Shelf
                        label={bay.name}
                        scale={1.15}
                        books={bay.books.map((t) => ({
                            id: t.id,
                            title: t.title,
                            call_number: t.call_number,
                            in: t.availability.state === 'available',
                        }))}
                    />
                </section>
            ))}
        </div>
    );
}

export default function CatalogueIndex({
    titles: page,
    filters,
    subjects,
}: {
    titles: Paginated<TitleSummary>;
    filters: Filters;
    subjects: { id: number; name: string }[];
}) {
    const { auth } = usePage().props;
    const [q, setQ] = useState(filters.q);
    const staff = auth.user.role !== 'member';

    const visit = (next: Partial<Filters>) => {
        const merged = { ...filters, q, ...next };
        router.get(
            catalogue.index.url(),
            {
                q: merged.q || undefined,
                subject: merged.subject ?? undefined,
                available: merged.available ? 1 : undefined,
                view: merged.view === 'shelf' ? 'shelf' : undefined,
            },
            { preserveState: true, preserveScroll: false, replace: true },
        );
    };

    const filtered =
        filters.q !== '' || filters.subject !== null || filters.available;

    return (
        <>
            <Head title="Catalogue" />
            <Page>
                <PageHeader
                    title="Catalogue"
                    description={
                        filtered
                            ? `${plural(page.total, 'title')} found.`
                            : `${plural(page.total, 'title')} in the collection.`
                    }
                    actions={
                        <>
                            <Segmented
                                label="View"
                                value={filters.view}
                                onChange={(view) => visit({ view })}
                                options={[
                                    { value: 'covers', label: 'Covers' },
                                    { value: 'shelf', label: 'Shelves' },
                                ]}
                            />
                            {staff && (
                                <Button asChild variant="outline">
                                    <Link href={titles.create()}>
                                        Add a title
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />

                <form
                    role="search"
                    className="mt-6 grid gap-3 sm:grid-cols-[minmax(0,1fr)_14rem_auto] sm:items-end"
                    onSubmit={(e) => {
                        e.preventDefault();
                        visit({});
                    }}
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="catalogue-q">
                            Search by title, author, subject or ISBN
                        </Label>
                        <div className="relative">
                            <Search
                                aria-hidden="true"
                                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <input
                                id="catalogue-q"
                                type="search"
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                className="h-11 w-full rounded-md border border-input bg-card pr-3 pl-9 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            />
                        </div>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="catalogue-subject">Subject</Label>
                        <NativeSelect
                            id="catalogue-subject"
                            className="h-11"
                            value={filters.subject ?? ''}
                            onChange={(e) =>
                                visit({
                                    subject: e.target.value
                                        ? Number(e.target.value)
                                        : null,
                                })
                            }
                        >
                            <option value="">All subjects</option>
                            {subjects.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <Button type="submit" size="lg" className="h-11">
                        Search
                    </Button>
                    <div className="flex flex-wrap items-center gap-x-6 gap-y-2 sm:col-span-3">
                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="catalogue-available"
                                checked={filters.available}
                                onCheckedChange={(v) =>
                                    visit({ available: v === true })
                                }
                            />
                            <Label
                                htmlFor="catalogue-available"
                                className="font-normal"
                            >
                                Only titles with a copy on the shelf
                            </Label>
                        </div>
                        {filtered && (
                            <button
                                type="button"
                                className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                                onClick={() => {
                                    setQ('');
                                    router.get(
                                        catalogue.index.url(),
                                        filters.view === 'shelf'
                                            ? { view: 'shelf' }
                                            : {},
                                        { replace: true },
                                    );
                                }}
                            >
                                <X aria-hidden="true" className="size-3.5" />{' '}
                                Clear search
                            </button>
                        )}
                    </div>
                </form>

                <div className="mt-10">
                    {page.data.length === 0 ? (
                        <EmptyState title="No titles match">
                            Try fewer words, another spelling, or clear the
                            filters.
                        </EmptyState>
                    ) : filters.view === 'shelf' ? (
                        <Shelves titles={page.data} />
                    ) : (
                        <ul className="grid grid-cols-2 gap-x-5 gap-y-9 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 2xl:grid-cols-7">
                            {page.data.map((t, i) => (
                                <li
                                    key={t.id}
                                    className="group arrive"
                                    style={
                                        {
                                            '--i': Math.min(i, 14),
                                        } as CSSProperties
                                    }
                                >
                                    <Link
                                        href={catalogue.show(t.id)}
                                        prefetch
                                        viewTransition
                                        onClick={(e) =>
                                            carryCover(e.currentTarget)
                                        }
                                        className="block rounded-[4px] outline-offset-4"
                                    >
                                        <BookCover
                                            title={t.title}
                                            authors={t.authors}
                                            callNumber={t.call_number}
                                            className="origin-left transition-transform duration-300 ease-[cubic-bezier(0.2,0.7,0.2,1)] group-hover:-translate-y-1.5 group-hover:-rotate-[1.2deg]"
                                        />
                                        <span className="mt-3 block font-book text-[1.05rem] leading-snug font-medium text-pretty group-hover:underline">
                                            {t.title}
                                        </span>
                                    </Link>
                                    <p className="mt-0.5 text-sm text-muted-foreground">
                                        {authorsLine(t.authors)}
                                        {t.published_year && (
                                            <span className="figures">
                                                , {t.published_year}
                                            </span>
                                        )}
                                    </p>
                                    <AvailabilityText
                                        availability={t.availability}
                                        className="mt-1.5 text-[0.8rem]"
                                    />
                                </li>
                            ))}
                        </ul>
                    )}
                    <div className="mt-10">
                        <Pagination page={page} label="Catalogue" />
                    </div>
                </div>
            </Page>
        </>
    );
}
