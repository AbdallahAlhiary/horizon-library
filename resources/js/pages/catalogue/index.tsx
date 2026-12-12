import { Head, Link, router, usePage } from '@inertiajs/react';
import { Search, X } from 'lucide-react';
import { useState } from 'react';
import { AvailabilityText } from '@/components/library/availability';
import { BookCover } from '@/components/library/book-cover';
import { NativeSelect } from '@/components/library/field';
import {
    EmptyState,
    Page,
    PageHeader,
    Pagination,
} from '@/components/library/page';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { authorsLine, plural } from '@/lib/format';
import catalogue from '@/routes/catalogue';
import titles from '@/routes/titles';
import type { Paginated, TitleSummary } from '@/types';

type Filters = { q: string; subject: number | null; available: boolean };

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
                        staff && (
                            <Button asChild variant="outline">
                                <Link href={titles.create()}>Add a title</Link>
                            </Button>
                        )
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
                                        {},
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
                    ) : (
                        <ul className="grid grid-cols-2 gap-x-5 gap-y-9 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 2xl:grid-cols-7">
                            {page.data.map((t) => (
                                <li key={t.id} className="group">
                                    <Link
                                        href={catalogue.show(t.id)}
                                        className="block rounded-[3px] outline-offset-4"
                                    >
                                        <BookCover
                                            title={t.title}
                                            authors={t.authors}
                                            callNumber={t.call_number}
                                            className="transition-transform duration-200 ease-out group-hover:-translate-y-1"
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
