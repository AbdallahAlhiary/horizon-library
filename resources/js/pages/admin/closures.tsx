import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ActionDialog } from '@/components/library/action-dialog';
import { Field } from '@/components/library/field';
import {
    EmptyState,
    Page,
    PageHeader,
    Section,
} from '@/components/library/page';
import { RuleNotice } from '@/components/library/rule-notice';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { daysFromToday, formatDay, plural } from '@/lib/format';
import admin from '@/routes/admin';

type Closure = { closed_on: string; reason: string };

export default function ClosedDays({
    today,
    upcoming,
    past,
}: {
    today: string;
    upcoming: Closure[];
    past: Closure[];
}) {
    const form = useForm({ date: '', reason: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const [removing, setRemoving] = useState<Closure | null>(null);
    const [processing, setProcessing] = useState(false);
    const page = usePage().props as { errors: Record<string, string> };

    return (
        <>
            <Head title="Closed days" />
            <Page>
                <PageHeader
                    title="Closed days"
                    description="Due dates and hold pickup deadlines never land on a closed day: they move to the next open day. Add public holidays and planned closures here."
                />
                <div className="mt-8 grid gap-12 lg:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="space-y-10">
                        <Section title="Coming up" id="upcoming">
                            {upcoming.length === 0 ? (
                                <EmptyState title="No closures planned">
                                    The library is open every day until you add
                                    one.
                                </EmptyState>
                            ) : (
                                <ul className="divide-y rounded-lg border bg-card">
                                    {upcoming.map((c) => {
                                        const days = daysFromToday(c.closed_on);

                                        return (
                                            <li
                                                key={c.closed_on}
                                                className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                                            >
                                                <div>
                                                    <p className="font-medium figures">
                                                        {formatDay(
                                                            c.closed_on,
                                                            true,
                                                        )}
                                                    </p>
                                                    <p className="text-sm text-muted-foreground">
                                                        {c.reason},{' '}
                                                        {days === 0
                                                            ? 'today'
                                                            : days === 1
                                                              ? 'tomorrow'
                                                              : `in ${plural(days, 'day')}`}
                                                    </p>
                                                </div>
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        setRemoving(c)
                                                    }
                                                >
                                                    Remove
                                                    <span className="sr-only">
                                                        {' '}
                                                        closure on{' '}
                                                        {formatDay(
                                                            c.closed_on,
                                                            true,
                                                        )}
                                                    </span>
                                                </Button>
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </Section>
                        {past.length > 0 && (
                            <Section
                                title="Recent closures"
                                id="past"
                                description="Kept on record. They cannot be removed because due dates were set around them."
                            >
                                <ul className="space-y-1 text-sm text-muted-foreground">
                                    {past.map((c) => (
                                        <li key={c.closed_on}>
                                            <span className="figures">
                                                {formatDay(c.closed_on, true)}
                                            </span>
                                            : {c.reason}
                                        </li>
                                    ))}
                                </ul>
                            </Section>
                        )}
                    </div>
                    <Section title="Close the library on a day" id="add">
                        <form
                            className="grid gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post(admin.closures.store.url(), {
                                    preserveScroll: true,
                                    onSuccess: () => form.reset(),
                                });
                            }}
                        >
                            <RuleNotice message={errors.rule} />
                            <Field label="Date" error={errors.date}>
                                {(p) => (
                                    <Input
                                        {...p}
                                        type="date"
                                        min={today}
                                        value={form.data.date}
                                        onChange={(e) =>
                                            form.setData('date', e.target.value)
                                        }
                                    />
                                )}
                            </Field>
                            <Field
                                label="Reason"
                                error={errors.reason}
                                hint="Shown to staff, for example Eid al-Adha or Stocktake."
                            >
                                {(p) => (
                                    <Input
                                        {...p}
                                        value={form.data.reason}
                                        onChange={(e) =>
                                            form.setData(
                                                'reason',
                                                e.target.value,
                                            )
                                        }
                                    />
                                )}
                            </Field>
                            <Button
                                type="submit"
                                disabled={form.processing}
                                className="justify-self-start"
                            >
                                Add closed day
                            </Button>
                        </form>
                    </Section>
                </div>
            </Page>
            <ActionDialog
                open={removing !== null}
                onOpenChange={(o) => !o && setRemoving(null)}
                title={`Open on ${removing ? formatDay(removing.closed_on, true) : ''}?`}
                description="Loans already due the next open day keep their dates. New due dates may fall on this day again."
                confirm="Remove closure"
                processing={processing}
                onConfirm={() => {
                    if (!removing) return;
                    setProcessing(true);
                    router.delete(
                        admin.closures.destroy.url(removing.closed_on),
                        {
                            preserveScroll: true,
                            onSuccess: () => setRemoving(null),
                            onFinish: () => setProcessing(false),
                        },
                    );
                }}
            >
                <RuleNotice message={page.errors.rule} />
            </ActionDialog>
        </>
    );
}
