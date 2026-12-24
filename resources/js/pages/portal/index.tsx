import { Head, Link, router } from '@inertiajs/react';
import { BookCover } from '@/components/library/book-cover';
import {
    accruingOn,
    FinesList,
    HoldsList,
} from '@/components/library/member-sections';
import { LoanCards } from '@/components/library/loan-cards';
import { Facts, Page, Section } from '@/components/library/page';
import { RuleNotice } from '@/components/library/rule-notice';
import { Button } from '@/components/ui/button';
import { formatMoment, money, plural } from '@/lib/format';
import { cn } from '@/lib/utils';
import catalogue from '@/routes/catalogue';
import notices from '@/routes/notices';
import type {
    Fine,
    Hold,
    Loan,
    MemberSummary,
    Notice,
    Standing,
} from '@/types';

type Rules = {
    loan_days: number;
    max_renewals: number;
    hold_pickup_days: number;
    fine_per_day_minor: number;
    fine_cap_minor: number;
};

type Props = {
    member: MemberSummary;
    standing: Standing;
    rules: Rules;
    loans: Loan[];
    holds: Hold[];
    fines: Fine[];
    history: Loan[];
    notices: Notice[];
    closedHolds: Hold[];
};

/** The one or two things that need doing, in order of urgency. Nothing shows when all is well. */
function NeedsAttention({
    loans,
    holds,
    standing,
    capMinor,
}: {
    loans: Loan[];
    holds: Hold[];
    standing: Standing;
    capMinor: number;
}) {
    const ready = holds.filter((h) => h.status === 'ready');
    const overdue = loans.filter((l) => (l.days_overdue ?? 0) > 0);
    const items: {
        key: string;
        text: string;
        tone: 'ready' | 'overdue' | 'soon';
    }[] = [];

    for (const h of ready) {
        items.push({
            key: `h${h.id}`,
            tone: 'ready',
            text: `“${h.title.title}” is waiting for you at the desk until ${h.expires_at ? formatMoment(h.expires_at, 'date') : 'soon'}.`,
        });
    }
    if (overdue.length > 0) {
        items.push({
            key: 'overdue',
            tone: 'overdue',
            text: `${overdue.length === 1 ? '1 item is' : `${overdue.length} items are`} overdue. Please bring ${overdue.length === 1 ? 'it' : 'them'} back soon. Late fees stop at ${money(capMinor)} per item.`,
        });
    }
    if (standing.owed_minor > 0) {
        items.push({
            key: 'fines',
            tone: 'soon',
            text: `You owe ${money(standing.owed_minor)} in fines. You can pay at the desk.`,
        });
    }

    if (items.length === 0) {
        return null;
    }

    return (
        <ul className="space-y-2" aria-label="Needs your attention">
            {items.map((item) => (
                <li
                    key={item.key}
                    className={cn(
                        'rounded-lg px-4 py-3 text-[0.95rem] font-medium',
                        item.tone === 'ready' && 'bg-ready-soft text-ready',
                        item.tone === 'overdue' &&
                            'bg-overdue-soft text-overdue',
                        item.tone === 'soon' && 'bg-soon-soft text-soon',
                    )}
                >
                    {item.text}
                </li>
            ))}
        </ul>
    );
}

export default function Portal({
    member,
    standing,
    rules,
    loans,
    holds,
    fines,
    history,
    notices: noticeList,
    closedHolds,
}: Props) {
    const unread = noticeList.filter((n) => !n.read).length;
    const firstName = member.name.split(' ')[0];

    return (
        <>
            <Head title="My library" />
            <Page>
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="font-display text-[2.25rem] leading-[1.1] font-semibold tracking-[-0.03em] sm:text-[2.75rem]">
                            My library
                        </h1>
                        <p className="text-muted-foreground">
                            {firstName}, card{' '}
                            <span className="code-id">
                                {member.card_number}
                            </span>
                            .{' '}
                            {loans.length === 0
                                ? 'Nothing on loan right now.'
                                : `${plural(loans.length, 'item')} on loan, out of ${standing.max_loans} allowed.`}
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={catalogue.index()}>
                            Browse the catalogue
                        </Link>
                    </Button>
                </header>

                {member.status === 'suspended' && (
                    <RuleNotice
                        className="mt-6"
                        message="Your account is suspended. Please speak to a librarian; you can still return items."
                    />
                )}

                <div className="mt-6">
                    <NeedsAttention
                        loans={loans}
                        holds={holds}
                        standing={standing}
                        capMinor={rules.fine_cap_minor}
                    />
                </div>

                <div className="mt-8 grid gap-10 lg:grid-cols-[minmax(0,1fr)_20rem] lg:gap-12">
                    <div className="min-w-0 space-y-10">
                        <Section
                            title="On loan"
                            id="loans"
                            description={
                                loans.length
                                    ? 'Renew from here when nobody is waiting for the book.'
                                    : undefined
                            }
                        >
                            <LoanCards loans={loans} />
                        </Section>
                        <Section title="Holds" id="holds">
                            <HoldsList holds={holds} mode="member" />
                            {closedHolds.length > 0 && (
                                <ul className="mt-3 space-y-1 text-sm text-muted-foreground">
                                    {closedHolds.map((h) => (
                                        <li key={h.id}>
                                            “{h.title.title}”:{' '}
                                            {h.status === 'expired'
                                                ? 'not collected in time, the hold ended'
                                                : 'cancelled'}{' '}
                                            {h.closed_at &&
                                                formatMoment(
                                                    h.closed_at,
                                                    'date',
                                                )}
                                            .
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Section>
                        <Section title="Fines" id="fines">
                            <FinesList
                                fines={fines}
                                mode="member"
                                accruingMinor={accruingOn(loans)}
                            />
                        </Section>
                        {history.length > 0 && (
                            <Section title="Recently returned" id="history">
                                <ul className="grid grid-cols-3 gap-x-4 gap-y-6 sm:grid-cols-5">
                                    {history.map((l) => (
                                        <li key={l.id}>
                                            <Link
                                                href={catalogue.show(
                                                    l.title.id,
                                                )}
                                                className="group block"
                                            >
                                                <BookCover
                                                    title={l.title.title}
                                                    authors={l.title.authors}
                                                />
                                                <span className="mt-2 block font-book text-sm leading-snug group-hover:underline">
                                                    {l.title.title}
                                                </span>
                                            </Link>
                                            {l.returned_at && (
                                                <span className="text-xs text-muted-foreground">
                                                    Returned{' '}
                                                    {formatMoment(
                                                        l.returned_at,
                                                        'date',
                                                    )}
                                                </span>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </Section>
                        )}
                    </div>

                    <aside className="space-y-10">
                        <Section
                            title={
                                unread ? `Notices (${unread} new)` : 'Notices'
                            }
                            id="notices"
                            actions={
                                unread > 0 && (
                                    <button
                                        type="button"
                                        className="text-sm font-medium text-primary hover:underline"
                                        onClick={() =>
                                            router.post(
                                                notices.read.url(),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Mark all read
                                    </button>
                                )
                            }
                        >
                            {noticeList.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Reminders about due dates, holds and fines
                                    will appear here.
                                </p>
                            ) : (
                                <ol className="space-y-4">
                                    {noticeList.map((n) => (
                                        <li
                                            key={n.id}
                                            className={cn(
                                                'border-l-2 pl-3 text-sm',
                                                n.read
                                                    ? 'border-border text-muted-foreground'
                                                    : 'border-primary',
                                            )}
                                        >
                                            <p
                                                className={cn(
                                                    !n.read &&
                                                        'font-medium text-foreground',
                                                )}
                                            >
                                                {n.body}
                                            </p>
                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                {formatMoment(n.created_at)}
                                                {!n.read && (
                                                    <span className="sr-only">
                                                        , unread
                                                    </span>
                                                )}
                                            </p>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </Section>
                        <Section title="Your membership" id="membership">
                            <Facts
                                className="grid-cols-[8.5rem_minmax(0,1fr)] gap-x-4"
                                items={[
                                    ['Type', member.member_type],
                                    [
                                        'Loan period',
                                        plural(rules.loan_days, 'day'),
                                    ],
                                    [
                                        'Renewals',
                                        `Up to ${plural(rules.max_renewals, 'time')} per item`,
                                    ],
                                    [
                                        'Items at once',
                                        String(standing.max_loans),
                                    ],
                                    [
                                        'Holds at once',
                                        String(standing.max_holds),
                                    ],
                                    [
                                        'Collect holds within',
                                        plural(rules.hold_pickup_days, 'day'),
                                    ],
                                    [
                                        'Late fee',
                                        `${money(rules.fine_per_day_minor)} a day, never more than ${money(rules.fine_cap_minor)} per item`,
                                    ],
                                ]}
                            />
                        </Section>
                    </aside>
                </div>
            </Page>
        </>
    );
}
