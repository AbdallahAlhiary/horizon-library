import { Link, router } from '@inertiajs/react';
import { useState, type CSSProperties } from 'react';
import { BookCover } from '@/components/library/book-cover';
import { EmptyState } from '@/components/library/page';
import { RuleNotice } from '@/components/library/rule-notice';
import { Button } from '@/components/ui/button';
import {
    authorsLine,
    dayOf,
    daysFromToday,
    dueLabel,
    dueState,
    formatDay,
    money,
    plural,
} from '@/lib/format';
import { cn } from '@/lib/utils';
import catalogue from '@/routes/catalogue';
import loanRoutes from '@/routes/loans';
import type { Loan } from '@/types';

const RADIUS = 26;
const AROUND = 2 * Math.PI * RADIUS;

/** Time left on a loan: full on the day it is borrowed, empty on the day it is due. */
function DueRing({ loan }: { loan: Loan }) {
    const left = daysFromToday(loan.due_on);
    const total = Math.max(1, left - daysFromToday(dayOf(loan.loaned_at)));
    const state = dueState(loan.due_on);
    const share = left < 0 ? 1 : Math.min(1, left / total);

    return (
        <div
            aria-hidden="true"
            className={cn(
                'relative grid size-16 shrink-0 place-items-center',
                state === 'overdue'
                    ? 'text-overdue'
                    : state === 'later'
                      ? 'text-lent'
                      : 'text-soon',
            )}
        >
            <svg viewBox="0 0 64 64" className="absolute inset-0 -rotate-90">
                <circle
                    cx="32"
                    cy="32"
                    r={RADIUS}
                    fill="none"
                    strokeWidth="5"
                    className="stroke-muted"
                />
                <circle
                    cx="32"
                    cy="32"
                    r={RADIUS}
                    fill="none"
                    strokeWidth="5"
                    strokeLinecap="round"
                    stroke="currentColor"
                    strokeDasharray={AROUND}
                    className="ring-draw"
                    style={
                        {
                            strokeDashoffset: AROUND * (1 - share),
                            '--around': AROUND,
                        } as CSSProperties
                    }
                />
            </svg>
            <span className="text-center leading-none text-foreground">
                <span className="block font-display text-lg font-semibold figures">
                    {Math.abs(left)}
                </span>
                <span className="text-[0.62rem] text-muted-foreground">
                    {left < 0 ? 'late' : left === 1 ? 'day' : 'days'}
                </span>
            </span>
        </div>
    );
}

/** A member's own loans, soonest first. */
export function LoanCards({ loans }: { loans: Loan[] }) {
    const [busy, setBusy] = useState<number | null>(null);
    const [refusal, setRefusal] = useState<string | undefined>();

    if (loans.length === 0) {
        return (
            <EmptyState
                title="Nothing on loan"
                action={
                    <Button asChild variant="outline">
                        <Link href={catalogue.index()}>Find a book</Link>
                    </Button>
                }
            >
                Find something in the catalogue and borrow it at the desk.
            </EmptyState>
        );
    }

    return (
        <>
            <RuleNotice
                message={busy === null ? refusal : undefined}
                className="mb-3"
            />
            <ul className="grid gap-3" aria-label="Items on loan">
                {loans.map((loan, i) => {
                    const state = dueState(loan.due_on);

                    return (
                        <li
                            key={loan.id}
                            className="flex arrive items-center gap-x-4 gap-y-3 rounded-xl border bg-card p-4 lift max-sm:items-start sm:gap-x-5"
                            style={{ '--i': i } as CSSProperties}
                        >
                            <BookCover title={loan.title.title} size="sm" />
                            <div className="min-w-0 flex-1">
                                <Link
                                    href={catalogue.show(loan.title.id)}
                                    className="font-book text-[1.15rem] leading-snug font-medium text-pretty hover:underline"
                                >
                                    {loan.title.title}
                                </Link>
                                <p className="text-sm text-muted-foreground">
                                    {authorsLine(loan.title.authors)}
                                </p>
                                <p className="mt-1.5 text-sm">
                                    <span
                                        className={cn(
                                            'font-semibold',
                                            state === 'overdue'
                                                ? 'text-overdue'
                                                : state === 'later'
                                                  ? 'text-foreground'
                                                  : 'text-soon',
                                        )}
                                    >
                                        {dueLabel(loan.due_on)}
                                    </span>
                                    <span className="text-muted-foreground figures">
                                        , {formatDay(loan.due_on)}
                                        {loan.renewals > 0 &&
                                            `, renewed ${plural(loan.renewals, 'time')}`}
                                    </span>
                                    {loan.accruing_minor ? (
                                        <span className="block text-overdue figures">
                                            {money(loan.accruing_minor)} so far
                                        </span>
                                    ) : null}
                                </p>
                                {loan.renew_refusal && (
                                    <p className="mt-1.5 max-w-[56ch] text-sm text-muted-foreground">
                                        {loan.renew_refusal}
                                    </p>
                                )}
                            </div>
                            <div className="flex items-center gap-4 max-sm:flex-col">
                                <DueRing loan={loan} />
                                {!loan.renew_refusal && (
                                    <Button
                                        variant="outline"
                                        disabled={busy === loan.id}
                                        onClick={() => {
                                            setBusy(loan.id);
                                            router.post(
                                                loanRoutes.renew.url(loan.id),
                                                {},
                                                {
                                                    preserveScroll: true,
                                                    onStart: () =>
                                                        setRefusal(undefined),
                                                    onError: (e) =>
                                                        setRefusal(e.rule),
                                                    onFinish: () =>
                                                        setBusy(null),
                                                },
                                            );
                                        }}
                                    >
                                        Renew
                                        <span className="sr-only">
                                            {' '}
                                            {loan.title.title}
                                        </span>
                                    </Button>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ul>
        </>
    );
}
