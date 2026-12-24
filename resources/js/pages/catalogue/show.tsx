import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import { ActionDialog } from '@/components/library/action-dialog';
import { AvailabilityText } from '@/components/library/availability';
import { Book3D } from '@/components/library/book-3d';
import { Field, NativeSelect, Textarea } from '@/components/library/field';
import { Facts, Page, Section } from '@/components/library/page';
import { RuleNotice } from '@/components/library/rule-notice';
import { Shelf, type SpineBook } from '@/components/library/shelf';
import { StateText, copyTone } from '@/components/library/state-text';
import { Table, Td, Th } from '@/components/library/table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { authorsLine, formatDay, formatMoment, ruleError } from '@/lib/format';
import { portal, desk } from '@/routes';
import catalogue from '@/routes/catalogue';
import copies from '@/routes/copies';
import holds from '@/routes/holds';
import titles from '@/routes/titles';
import type { Copy, Hold, TitleDetail } from '@/types';

type Mine = {
    loan: { id: number; due_on: string } | null;
    hold: Hold | null;
} | null;

const LANGUAGES: Record<string, string> = {
    en: 'English',
    ar: 'Arabic',
    fr: 'French',
    de: 'German',
    es: 'Spanish',
};

function MemberActions({
    title,
    mine,
}: {
    title: TitleDetail;
    mine: NonNullable<Mine>;
}) {
    const form = useForm({});

    if (mine.loan) {
        return (
            <p className="text-sm">
                You have this on loan, due back{' '}
                <span className="font-medium figures">
                    {formatDay(mine.loan.due_on)}
                </span>
                .{' '}
                <Link
                    href={portal()}
                    className="font-medium text-primary hover:underline"
                >
                    Renew it from My library
                </Link>
            </p>
        );
    }
    if (mine.hold) {
        return (
            <p className="text-sm">
                {mine.hold.status === 'ready' ? (
                    <StateText tone="ready">
                        A copy is waiting for you at the desk until{' '}
                        {mine.hold.expires_at &&
                            formatMoment(mine.hold.expires_at, 'date')}
                        .
                    </StateText>
                ) : (
                    <>
                        You are number{' '}
                        <span className="font-semibold figures">
                            {mine.hold.position}
                        </span>{' '}
                        in the queue. We will let you know when a copy is ready.
                    </>
                )}
            </p>
        );
    }
    if (title.availability.state === 'available') {
        return (
            <p className="text-sm text-muted-foreground">
                Take the book to the desk to borrow it, or ask a librarian to
                find it for you.
            </p>
        );
    }
    if (title.availability.state === 'unavailable') {
        return (
            <p className="text-sm text-muted-foreground">
                No copy is in circulation right now, so this title cannot be
                reserved.
            </p>
        );
    }

    return (
        <div className="space-y-3">
            <RuleNotice message={ruleError(form.errors)} />
            <Button
                size="lg"
                disabled={form.processing}
                onClick={() =>
                    form.post(holds.store.url(title.id), {
                        preserveScroll: true,
                    })
                }
            >
                {form.processing && <Spinner />}
                Place a hold
            </Button>
            <p className="text-sm text-muted-foreground">
                You will be told when a copy is set aside for you. Holds are
                filled in the order they were placed.
            </p>
        </div>
    );
}

function StaffHold({ title }: { title: TitleDetail }) {
    const form = useForm({ card_number: '' });

    if (title.availability.state !== 'holdable') {
        return null;
    }

    return (
        <form
            className="grid max-w-md gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(holds.store.url(title.id), {
                    preserveScroll: true,
                    onSuccess: () => form.reset(),
                });
            }}
        >
            <RuleNotice message={ruleError(form.errors)} />
            <Field
                label="Place a hold for a member"
                error={form.errors.card_number}
                hint="Scan or type their card number."
            >
                {(props) => (
                    <div className="flex gap-2">
                        <Input
                            {...props}
                            inputMode="numeric"
                            className="code-id"
                            value={form.data.card_number}
                            onChange={(e) =>
                                form.setData('card_number', e.target.value)
                            }
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={form.processing}
                        >
                            Place hold
                        </Button>
                    </div>
                )}
            </Field>
        </form>
    );
}

function CopyStatusDialog({
    copy,
    statuses,
    waiting,
    lastLendable,
    onClose,
}: {
    copy: Copy;
    statuses: { value: string; label: string }[];
    /** Members waiting in the holds queue for this title. */
    waiting: number;
    /** No other copy of the title could ever reach the hold shelf. */
    lastLendable: boolean;
    onClose: () => void;
}) {
    const form = useForm<{ status: string; note: string }>({
        status:
            copy.status === 'on_loan' || copy.status === 'on_hold_shelf'
                ? 'available'
                : copy.status,
        note: copy.note ?? '',
    });

    return (
        <ActionDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title={`Change copy ${copy.barcode}`}
            description="Loans and holds set their own statuses. Here you can send a copy for repair, mark it lost or withdrawn, or put it back on the shelf."
            confirm="Save status"
            processing={form.processing}
            onConfirm={() =>
                form.patch(copies.update.url(copy.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <RuleNotice message={ruleError(form.errors)} />
            <RuleNotice
                tone="warning"
                message={
                    lastLendable &&
                    waiting > 0 &&
                    (form.data.status === 'lost' ||
                        form.data.status === 'withdrawn')
                        ? `This is the last copy that could serve the holds queue. Saving cancels ${waiting === 1 ? 'the waiting hold, and the member is told why.' : `all ${waiting} waiting holds, and each member is told why.`}`
                        : undefined
                }
            />
            <Field label="Status" error={form.errors.status}>
                {(props) => (
                    <NativeSelect
                        {...props}
                        value={form.data.status}
                        onChange={(e) => form.setData('status', e.target.value)}
                    >
                        {statuses.map((s) => (
                            <option key={s.value} value={s.value}>
                                {s.label}
                            </option>
                        ))}
                    </NativeSelect>
                )}
            </Field>
            <Field
                label="Note"
                optional
                error={form.errors.note}
                hint="For example the damage, or where it was last seen."
            >
                {(props) => (
                    <Textarea
                        {...props}
                        rows={2}
                        value={form.data.note}
                        onChange={(e) => form.setData('note', e.target.value)}
                    />
                )}
            </Field>
        </ActionDialog>
    );
}

function AddCopy({ title }: { title: TitleDetail }) {
    const form = useForm({
        barcode: '',
        location: title.copies[0]?.location ?? 'Main floor',
        note: '',
    });

    return (
        <form
            className="grid gap-3 rounded-lg border border-dashed p-4 sm:grid-cols-[10rem_minmax(0,1fr)_auto] sm:items-end"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(copies.store.url(title.id), {
                    preserveScroll: true,
                    onSuccess: () => form.reset('barcode', 'note'),
                });
            }}
        >
            <Field label="New copy barcode" error={form.errors.barcode}>
                {(props) => (
                    <Input
                        {...props}
                        className="code-id"
                        value={form.data.barcode}
                        onChange={(e) =>
                            form.setData(
                                'barcode',
                                e.target.value.toUpperCase(),
                            )
                        }
                    />
                )}
            </Field>
            <Field label="Shelf location" error={form.errors.location}>
                {(props) => (
                    <Input
                        {...props}
                        value={form.data.location}
                        onChange={(e) =>
                            form.setData('location', e.target.value)
                        }
                    />
                )}
            </Field>
            <Button type="submit" variant="outline" disabled={form.processing}>
                Add copy
            </Button>
            {ruleError(form.errors) && (
                <RuleNotice
                    message={ruleError(form.errors)}
                    className="sm:col-span-3"
                />
            )}
        </form>
    );
}

export default function TitleShow({
    title,
    mine,
    queue,
    neighbours,
    manualStatuses,
}: {
    title: TitleDetail;
    mine: Mine;
    queue: Hold[] | null;
    neighbours: SpineBook[];
    manualStatuses: { value: string; label: string }[] | null;
}) {
    const { auth } = usePage().props;
    const staff = auth.user.role !== 'member';
    const [editing, setEditing] = useState<Copy | null>(null);
    const strip = useRef<HTMLDivElement>(null);

    // Start with this book in the middle of its shelf.
    useLayoutEffect(() => {
        const here =
            strip.current?.querySelector<HTMLElement>('[aria-current]');
        if (strip.current && here) {
            strip.current.scrollLeft =
                (here.parentElement ?? here).offsetLeft -
                strip.current.clientWidth / 2;
        }
    }, [title.id]);

    return (
        <>
            <Head title={title.title} />
            <Page>
                <Link
                    href={catalogue.index()}
                    className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ChevronLeft aria-hidden="true" className="size-4" />{' '}
                    Catalogue
                </Link>

                <article className="mt-6 grid gap-10 md:grid-cols-[15rem_minmax(0,1fr)] lg:gap-14">
                    <div className="flex justify-center md:block">
                        <Book3D
                            title={title.title}
                            authors={title.authors}
                            callNumber={title.call_number}
                        />
                    </div>
                    <div className="min-w-0 space-y-8">
                        <header className="space-y-2">
                            <h1 className="font-book text-[2.4rem] leading-[1.02] font-medium tracking-[-0.025em] text-balance sm:text-[3.4rem]">
                                {title.title}
                            </h1>
                            {title.subtitle && (
                                <p className="font-book text-xl text-muted-foreground italic">
                                    {title.subtitle}
                                </p>
                            )}
                            <p className="text-lg">
                                {authorsLine(title.authors)}
                            </p>
                            <div className="flex flex-wrap items-center gap-x-5 gap-y-2 pt-1">
                                <AvailabilityText
                                    availability={title.availability}
                                />
                                {staff && (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={titles.edit(title.id)}>
                                            Edit record
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </header>

                        {mine && <MemberActions title={title} mine={mine} />}

                        {title.summary && (
                            <p className="max-w-[68ch] font-book text-[1.1rem] leading-relaxed text-pretty">
                                {title.summary}
                            </p>
                        )}

                        <Facts
                            items={[
                                [
                                    'Call number',
                                    <span className="code-id">
                                        {title.call_number ?? 'Not set'}
                                    </span>,
                                ],
                                [
                                    'Published',
                                    [title.publisher, title.published_year]
                                        .filter(Boolean)
                                        .join(', ') || 'Unknown',
                                ],
                                ...(title.edition
                                    ? ([['Edition', title.edition]] as [
                                          string,
                                          string,
                                      ][])
                                    : []),
                                [
                                    'ISBN',
                                    <span className="code-id">
                                        {title.isbn13 ?? 'None'}
                                    </span>,
                                ],
                                [
                                    'Language',
                                    LANGUAGES[title.language] ?? title.language,
                                ],
                                [
                                    'Subjects',
                                    title.subjects.length
                                        ? title.subjects.map((s, i) => (
                                              <span key={s}>
                                                  {i > 0 && ', '}
                                                  <Link
                                                      href={catalogue.index.url(
                                                          { query: { q: s } },
                                                      )}
                                                      className="hover:underline"
                                                  >
                                                      {s}
                                                  </Link>
                                              </span>
                                          ))
                                        : 'None',
                                ],
                            ]}
                        />

                        <Section
                            title={`Copies (${title.copies.length})`}
                            id="copies"
                        >
                            <Table caption="Copies of this title">
                                <thead>
                                    <tr>
                                        <Th>Barcode</Th>
                                        <Th>Where</Th>
                                        <Th>Status</Th>
                                        {staff && (
                                            <Th className="text-right">
                                                <span className="sr-only">
                                                    Actions
                                                </span>
                                            </Th>
                                        )}
                                    </tr>
                                </thead>
                                <tbody>
                                    {title.copies.map((copy) => (
                                        <tr key={copy.id}>
                                            <Td className="code-id">
                                                {copy.barcode}
                                            </Td>
                                            <Td label="Shelf">
                                                {copy.location}
                                            </Td>
                                            <Td phone="end">
                                                <StateText
                                                    tone={copyTone[copy.status]}
                                                >
                                                    {copy.status_label}
                                                </StateText>
                                                {copy.due_on && (
                                                    <p className="text-xs text-muted-foreground figures">
                                                        Due back{' '}
                                                        {formatDay(copy.due_on)}
                                                    </p>
                                                )}
                                                {staff && copy.borrower && (
                                                    <p className="text-xs">
                                                        <Link
                                                            href={desk.url({
                                                                query: {
                                                                    member: copy
                                                                        .borrower
                                                                        .id,
                                                                },
                                                            })}
                                                            className="hover:underline"
                                                        >
                                                            {copy.borrower.name}
                                                        </Link>
                                                    </p>
                                                )}
                                                {staff && copy.note && (
                                                    <p className="text-xs text-muted-foreground">
                                                        {copy.note}
                                                    </p>
                                                )}
                                            </Td>
                                            {staff && (
                                                <Td
                                                    phone="end"
                                                    className="text-right max-sm:col-start-2"
                                                >
                                                    {copy.status !==
                                                        'on_loan' &&
                                                    copy.status !==
                                                        'on_hold_shelf' ? (
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() =>
                                                                setEditing(copy)
                                                            }
                                                        >
                                                            Change status
                                                            <span className="sr-only">
                                                                {' '}
                                                                of{' '}
                                                                {copy.barcode}
                                                            </span>
                                                        </Button>
                                                    ) : (
                                                        <span className="text-xs text-muted-foreground">
                                                            {copy.status ===
                                                            'on_loan'
                                                                ? 'Check in first'
                                                                : 'Lend or cancel the hold'}
                                                        </span>
                                                    )}
                                                </Td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </Table>
                            {staff && <AddCopy title={title} />}
                        </Section>

                        {staff && queue && (
                            <Section
                                title={
                                    queue.length
                                        ? `Holds queue (${queue.length})`
                                        : 'Holds queue'
                                }
                                id="queue"
                                description={
                                    queue.length
                                        ? 'First come, first served. A returned copy goes to the top of this list.'
                                        : undefined
                                }
                            >
                                {queue.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        Nobody is waiting for this title.
                                    </p>
                                ) : (
                                    <ol className="divide-y rounded-lg border bg-card">
                                        {queue.map((h) => (
                                            <li
                                                key={h.id}
                                                className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-sm"
                                            >
                                                <span>
                                                    <span className="mr-3 inline-block w-5 text-right font-semibold text-muted-foreground figures">
                                                        {h.position ?? ''}
                                                    </span>
                                                    <Link
                                                        href={desk.url({
                                                            query: {
                                                                member: h.member
                                                                    .id,
                                                            },
                                                        })}
                                                        className="font-medium hover:underline"
                                                    >
                                                        {h.member.name}
                                                    </Link>
                                                </span>
                                                {h.status === 'ready' ? (
                                                    <StateText tone="ready">
                                                        On the hold shelf until{' '}
                                                        {h.expires_at &&
                                                            formatMoment(
                                                                h.expires_at,
                                                                'date',
                                                            )}
                                                    </StateText>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        Since{' '}
                                                        {formatMoment(
                                                            h.placed_at,
                                                            'date',
                                                        )}
                                                    </span>
                                                )}
                                            </li>
                                        ))}
                                    </ol>
                                )}
                                <StaffHold title={title} />
                            </Section>
                        )}
                    </div>
                </article>
                {neighbours.length > 1 && (
                    <Section
                        title="On the same shelf"
                        id="neighbours"
                        className="mt-14"
                        description="Its neighbours in call number order. A dashed outline is a book that is out."
                    >
                        <div
                            ref={strip}
                            className="[scrollbar-width:thin] overflow-x-auto pt-2"
                        >
                            <Shelf
                                label="Books on the same shelf"
                                books={neighbours}
                                current={title.id}
                                className="w-max min-w-full flex-nowrap"
                            />
                        </div>
                    </Section>
                )}
            </Page>
            {editing && manualStatuses && (
                <CopyStatusDialog
                    copy={editing}
                    statuses={manualStatuses}
                    waiting={
                        (queue ?? []).filter((h) => h.status === 'waiting')
                            .length
                    }
                    lastLendable={
                        !title.copies.some(
                            (c) =>
                                c.id !== editing.id &&
                                [
                                    'available',
                                    'on_loan',
                                    'on_hold_shelf',
                                    'in_repair',
                                ].includes(c.status),
                        )
                    }
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}
