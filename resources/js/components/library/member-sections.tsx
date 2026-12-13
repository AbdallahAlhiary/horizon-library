import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { ActionDialog } from '@/components/library/action-dialog';
import { BookCover } from '@/components/library/book-cover';
import { DueDate } from '@/components/library/due-date';
import { Field, Textarea } from '@/components/library/field';
import { EmptyState, Section } from '@/components/library/page';
import { RuleNotice } from '@/components/library/rule-notice';
import { StateText } from '@/components/library/state-text';
import { Table, Td, Th } from '@/components/library/table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    authorsLine,
    decimal,
    formatMoment,
    money,
    plural,
    ruleError,
} from '@/lib/format';
import { cn } from '@/lib/utils';
import adminRoutes from '@/routes/admin';
import catalogue from '@/routes/catalogue';
import desk from '@/routes/desk';
import fines from '@/routes/fines';
import holds from '@/routes/holds';
import loans from '@/routes/loans';
import type { Fine, Hold, Loan, Standing } from '@/types';

/** Items out, overdue, holds and money owed, with any block spelled out. */
export function StandingSummary({
    standing,
    className,
}: {
    standing: Standing;
    className?: string;
}) {
    const items: { label: string; value: string; tone?: 'overdue' | 'soon' }[] =
        [
            {
                label: 'Items out',
                value: standing.max_loans
                    ? `${standing.loans} of ${standing.max_loans}`
                    : String(standing.loans),
                tone:
                    standing.max_loans !== null &&
                    standing.loans >= standing.max_loans
                        ? 'soon'
                        : undefined,
            },
            {
                label: 'Overdue',
                value: String(standing.overdue),
                tone: standing.overdue > 0 ? 'overdue' : undefined,
            },
            {
                label: 'Holds',
                value:
                    standing.max_holds !== null
                        ? `${standing.holds} of ${standing.max_holds}`
                        : String(standing.holds),
            },
            {
                label: 'Fines owed',
                value: money(standing.owed_minor),
                tone:
                    standing.owed_minor > 0
                        ? standing.block_threshold_minor !== null &&
                          standing.owed_minor >= standing.block_threshold_minor
                            ? 'overdue'
                            : 'soon'
                        : undefined,
            },
        ];

    return (
        <dl
            className={cn(
                'grid grid-cols-2 gap-px overflow-hidden rounded-lg border bg-border sm:grid-cols-4',
                className,
            )}
        >
            {items.map((item) => (
                <div key={item.label} className="bg-card px-4 py-3">
                    <dt className="text-xs text-muted-foreground">
                        {item.label}
                    </dt>
                    <dd
                        className={cn(
                            'mt-0.5 text-lg font-semibold figures',
                            item.tone === 'overdue' && 'text-overdue',
                            item.tone === 'soon' && 'text-soon',
                        )}
                    >
                        {item.value}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

function BookCell({
    title,
    barcode,
    href,
}: {
    title: { id: number; title: string; authors: string[] };
    barcode?: string | null;
    href?: boolean;
}) {
    return (
        <div className="flex items-start gap-3">
            <BookCover title={title.title} size="xs" className="mt-0.5" />
            <div className="min-w-0">
                {href === false ? (
                    <span className="font-book text-[1.02rem] leading-snug font-medium">
                        {title.title}
                    </span>
                ) : (
                    <Link
                        href={catalogue.show(title.id)}
                        className="font-book text-[1.02rem] leading-snug font-medium hover:underline"
                    >
                        {title.title}
                    </Link>
                )}
                <p className="text-xs text-muted-foreground">
                    {authorsLine(title.authors)}
                    {barcode && (
                        <span className="block code-id whitespace-nowrap">
                            {barcode}
                        </span>
                    )}
                </p>
            </div>
        </div>
    );
}

export function LoansTable({
    loans: rows,
    mode,
    highlight = [],
}: {
    loans: Loan[];
    mode: 'staff' | 'member';
    highlight?: number[];
}) {
    const [busy, setBusy] = useState<number | null>(null);
    // Only refusals from this table's own renew and return buttons belong
    // here; a refused lend is already shown next to the scan field.
    const [refusal, setRefusal] = useState<string | undefined>();
    const options = {
        preserveScroll: true,
        onStart: () => setRefusal(undefined),
        onError: (errors: Record<string, string>) => setRefusal(errors.rule),
        onFinish: () => setBusy(null),
    };

    if (rows.length === 0) {
        return (
            <EmptyState title="Nothing on loan">
                {mode === 'member'
                    ? 'Find something in the catalogue and borrow it at the desk.'
                    : 'Scan an item above to lend it.'}
            </EmptyState>
        );
    }

    const renew = (loan: Loan) => {
        setBusy(loan.id);
        router.post(loans.renew.url(loan.id), {}, options);
    };

    const giveBack = (loan: Loan) => {
        setBusy(loan.id);
        router.post(desk.checkin.url(), { barcode: loan.barcode }, options);
    };

    return (
        <>
            <RuleNotice
                message={busy === null ? refusal : undefined}
                className="mb-3"
            />
            <Table caption="Items on loan">
                <thead>
                    <tr>
                        <Th>Item</Th>
                        <Th className="w-40">Due back</Th>
                        <Th className="hidden w-28 md:table-cell">Borrowed</Th>
                        <Th className="w-44 text-right">
                            <span className="sr-only">Actions</span>
                        </Th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((loan) => (
                        <tr
                            key={loan.id}
                            className={cn(
                                highlight.includes(loan.id) && 'just-changed',
                            )}
                        >
                            <Td>
                                <BookCell
                                    title={loan.title}
                                    barcode={loan.barcode}
                                />
                                {loan.renew_refusal && (
                                    <p className="mt-1.5 ml-11 max-w-[52ch] text-xs text-muted-foreground">
                                        <span className="font-medium text-foreground">
                                            Can't renew:{' '}
                                        </span>
                                        {loan.renew_refusal}
                                    </p>
                                )}
                                {loan.override_reason && mode === 'staff' && (
                                    <p className="mt-1 ml-11 text-xs text-soon">
                                        Lent despite a block:{' '}
                                        {loan.override_reason}
                                    </p>
                                )}
                            </Td>
                            <Td>
                                <DueDate due={loan.due_on} />
                                {loan.accruing_minor ? (
                                    <p className="mt-0.5 text-xs text-overdue figures">
                                        {money(loan.accruing_minor)} so far
                                    </p>
                                ) : null}
                            </Td>
                            <Td className="hidden whitespace-nowrap text-muted-foreground figures md:table-cell">
                                {formatMoment(loan.loaned_at, 'date')}
                            </Td>
                            <Td className="text-right">
                                <div className="flex flex-wrap items-center justify-end gap-2">
                                    {!loan.renew_refusal && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={busy === loan.id}
                                            onClick={() => renew(loan)}
                                        >
                                            Renew
                                            <span className="sr-only">
                                                {' '}
                                                {loan.title.title}
                                            </span>
                                        </Button>
                                    )}
                                    {mode === 'staff' && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={busy === loan.id}
                                            onClick={() => giveBack(loan)}
                                        >
                                            Return
                                            <span className="sr-only">
                                                {' '}
                                                {loan.title.title}
                                            </span>
                                        </Button>
                                    )}
                                </div>
                                {loan.renewals > 0 && (
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Renewed {plural(loan.renewals, 'time')}
                                    </p>
                                )}
                            </Td>
                        </tr>
                    ))}
                </tbody>
            </Table>
        </>
    );
}

export function HoldsList({
    holds: rows,
    mode,
}: {
    holds: Hold[];
    mode: 'staff' | 'member';
}) {
    const [cancelling, setCancelling] = useState<Hold | null>(null);
    const [processing, setProcessing] = useState(false);

    if (rows.length === 0) {
        return (
            <EmptyState title="No holds">
                {mode === 'member'
                    ? 'When every copy of a book is out, place a hold from its catalogue page and you will be told when it is ready.'
                    : 'This member is not waiting for anything.'}
            </EmptyState>
        );
    }

    return (
        <>
            <ul className="divide-y rounded-lg border bg-card">
                {rows.map((hold) => (
                    <li
                        key={hold.id}
                        className="flex flex-wrap items-center gap-x-6 gap-y-2 px-4 py-3"
                    >
                        <div className="min-w-0 flex-1">
                            <BookCell title={hold.title} />
                        </div>
                        <div className="text-sm">
                            {hold.status === 'ready' ? (
                                <>
                                    <StateText tone="ready">
                                        Ready to collect
                                    </StateText>
                                    <p className="text-xs text-muted-foreground">
                                        On the hold shelf
                                        {hold.barcode && (
                                            <span className="code-id">
                                                {' '}
                                                ({hold.barcode})
                                            </span>
                                        )}{' '}
                                        until{' '}
                                        {hold.expires_at &&
                                            formatMoment(
                                                hold.expires_at,
                                                'date',
                                            )}
                                    </p>
                                </>
                            ) : (
                                <>
                                    <StateText tone="info">
                                        Number {hold.position} in the queue
                                    </StateText>
                                    <p className="text-xs text-muted-foreground">
                                        Placed{' '}
                                        {formatMoment(hold.placed_at, 'date')}
                                    </p>
                                </>
                            )}
                        </div>
                        <Button
                            size="sm"
                            variant="ghost"
                            className="text-muted-foreground hover:text-overdue"
                            onClick={() => setCancelling(hold)}
                        >
                            Cancel hold
                            <span className="sr-only">
                                {' '}
                                on {hold.title.title}
                            </span>
                        </Button>
                    </li>
                ))}
            </ul>
            <ActionDialog
                open={cancelling !== null}
                onOpenChange={(open) => !open && setCancelling(null)}
                title={`Cancel the hold on “${cancelling?.title.title ?? ''}”?`}
                description={
                    cancelling?.status === 'ready'
                        ? 'The copy on the hold shelf will go to the next person waiting, or back on the shelf.'
                        : 'The place in the queue is given up and cannot be got back.'
                }
                confirm="Cancel hold"
                destructive
                processing={processing}
                onConfirm={() => {
                    if (!cancelling) return;
                    setProcessing(true);
                    router.delete(holds.destroy.url(cancelling.id), {
                        preserveScroll: true,
                        onSuccess: () => setCancelling(null),
                        onFinish: () => setProcessing(false),
                    });
                }}
            />
        </>
    );
}

function SettleDialog({
    fine,
    kind,
    onClose,
}: {
    fine: Fine;
    kind: 'payment' | 'waiver';
    onClose: () => void;
}) {
    const form = useForm({ amount: decimal(fine.outstanding_minor), note: '' });
    const url =
        kind === 'payment'
            ? fines.payments.store.url(fine.id)
            : adminRoutes.fines.waivers.store.url(fine.id);

    return (
        <ActionDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title={kind === 'payment' ? 'Take a payment' : 'Waive a fine'}
            description={`${fine.title}: ${money(fine.outstanding_minor)} outstanding of ${money(fine.amount_minor)}.`}
            confirm={kind === 'payment' ? 'Record payment' : 'Waive amount'}
            processing={form.processing}
            onConfirm={() =>
                form.post(url, { preserveScroll: true, onSuccess: onClose })
            }
        >
            <RuleNotice message={ruleError(form.errors)} />
            <Field
                label="Amount in dinars"
                error={form.errors.amount}
                hint="Part payments are fine. Three decimal places, like 0.500."
            >
                {(props) => (
                    <Input
                        {...props}
                        inputMode="decimal"
                        value={form.data.amount}
                        onChange={(e) => form.setData('amount', e.target.value)}
                        className="figures"
                    />
                )}
            </Field>
            {kind === 'waiver' && (
                <Field
                    label="Reason for the waiver"
                    error={form.errors.note}
                    hint="Kept with the fine and in the audit log."
                >
                    {(props) => (
                        <Textarea
                            {...props}
                            value={form.data.note}
                            onChange={(e) =>
                                form.setData('note', e.target.value)
                            }
                        />
                    )}
                </Field>
            )}
        </ActionDialog>
    );
}

/** Late fees building up on items still out: charged as a fine on return. */
export function accruingOn(loans: Loan[]): number {
    return loans.reduce((sum, loan) => sum + (loan.accruing_minor ?? 0), 0);
}

function AccruingNote({
    amountMinor,
    mode,
}: {
    amountMinor: number;
    mode: 'staff' | 'member';
}) {
    return mode === 'member'
        ? `Late fees so far on your overdue items: ${money(amountMinor)}. They are charged when the items come back, up to the cap per item.`
        : `Late fees so far on overdue items: ${money(amountMinor)}. They are charged when the items are returned.`;
}

export function FinesList({
    fines: rows,
    mode,
    isAdmin = false,
    accruingMinor = 0,
}: {
    fines: Fine[];
    mode: 'staff' | 'member';
    isAdmin?: boolean;
    accruingMinor?: number;
}) {
    const [settling, setSettling] = useState<{
        fine: Fine;
        kind: 'payment' | 'waiver';
    } | null>(null);

    if (rows.length === 0) {
        if (accruingMinor > 0) {
            return (
                <EmptyState title="No fines charged yet">
                    <AccruingNote amountMinor={accruingMinor} mode={mode} />
                </EmptyState>
            );
        }

        return (
            <EmptyState title="No fines">
                {mode === 'member'
                    ? 'Items returned on time never cost anything.'
                    : 'Nothing is owed.'}
            </EmptyState>
        );
    }

    return (
        <>
            <ul className="divide-y rounded-lg border bg-card">
                {rows.map((fine) => (
                    <li key={fine.id} className="px-4 py-3">
                        <div className="flex flex-wrap items-start gap-x-6 gap-y-2">
                            <div className="min-w-0 flex-1 basis-full sm:basis-0">
                                <p className="font-book text-[1.02rem] font-medium">
                                    {fine.title}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Returned {plural(fine.days_overdue, 'day')}{' '}
                                    late, charged{' '}
                                    {formatMoment(fine.assessed_at, 'date')}
                                </p>
                            </div>
                            <div className="text-right">
                                <p
                                    className={cn(
                                        'font-semibold figures',
                                        fine.outstanding_minor > 0
                                            ? 'text-overdue'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {fine.outstanding_minor > 0
                                        ? `${money(fine.outstanding_minor)} to pay`
                                        : 'Settled'}
                                </p>
                                <p className="text-xs text-muted-foreground figures">
                                    of {money(fine.amount_minor)}
                                </p>
                            </div>
                            {mode === 'staff' && fine.outstanding_minor > 0 && (
                                <div className="flex gap-2">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setSettling({
                                                fine,
                                                kind: 'payment',
                                            })
                                        }
                                    >
                                        Take payment
                                    </Button>
                                    {isAdmin && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                setSettling({
                                                    fine,
                                                    kind: 'waiver',
                                                })
                                            }
                                        >
                                            Waive
                                        </Button>
                                    )}
                                </div>
                            )}
                        </div>
                        {fine.settlements.length > 0 && (
                            <ul className="mt-2 space-y-1 border-l-2 pl-3 text-xs text-muted-foreground">
                                {fine.settlements.map((s) => (
                                    <li key={s.id}>
                                        <span className="font-medium text-foreground figures">
                                            {money(s.amount_minor)}
                                        </span>{' '}
                                        {s.kind === 'payment'
                                            ? 'paid'
                                            : 'waived'}{' '}
                                        {formatMoment(s.recorded_at, 'date')}
                                        {s.recorded_by && mode === 'staff' && (
                                            <> by {s.recorded_by}</>
                                        )}
                                        {s.note && <>: “{s.note}”</>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </li>
                ))}
            </ul>
            {accruingMinor > 0 && (
                <p className="mt-2 text-sm text-muted-foreground">
                    <AccruingNote amountMinor={accruingMinor} mode={mode} />
                </p>
            )}
            {settling && (
                <SettleDialog
                    fine={settling.fine}
                    kind={settling.kind}
                    onClose={() => setSettling(null)}
                />
            )}
        </>
    );
}

export { Section };
