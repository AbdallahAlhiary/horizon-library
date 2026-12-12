import { Head, useForm } from '@inertiajs/react';
import { Field } from '@/components/library/field';
import { Page, PageHeader, Section } from '@/components/library/page';
import { RuleNotice } from '@/components/library/rule-notice';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { decimal, plural } from '@/lib/format';
import admin from '@/routes/admin';

type MemberType = {
    id: number;
    code: string;
    name: string;
    members: number;
    loan_days: number;
    max_loans: number;
    max_renewals: number;
    max_holds: number;
    hold_pickup_days: number;
    fine_per_day_minor: number;
    fine_cap_minor: number;
    block_threshold_minor: number;
};

function RulesForm({ type }: { type: MemberType }) {
    const form = useForm({
        loan_days: String(type.loan_days),
        max_loans: String(type.max_loans),
        max_renewals: String(type.max_renewals),
        max_holds: String(type.max_holds),
        hold_pickup_days: String(type.hold_pickup_days),
        fine_per_day: decimal(type.fine_per_day_minor),
        fine_cap: decimal(type.fine_cap_minor),
        block_threshold: decimal(type.block_threshold_minor),
    });
    const errors = form.errors as Record<string, string | undefined>;
    const number = (
        key:
            | 'loan_days'
            | 'max_loans'
            | 'max_renewals'
            | 'max_holds'
            | 'hold_pickup_days',
        label: string,
        hint?: string,
    ) => (
        <Field label={label} error={errors[key]} hint={hint}>
            {(p) => (
                <Input
                    {...p}
                    type="number"
                    inputMode="numeric"
                    className="figures"
                    value={form.data[key]}
                    onChange={(e) => form.setData(key, e.target.value)}
                />
            )}
        </Field>
    );
    const amount = (
        key: 'fine_per_day' | 'fine_cap' | 'block_threshold',
        label: string,
        hint?: string,
    ) => (
        <Field label={label} error={errors[key]} hint={hint}>
            {(p) => (
                <Input
                    {...p}
                    inputMode="decimal"
                    className="figures"
                    value={form.data[key]}
                    onChange={(e) => form.setData(key, e.target.value)}
                />
            )}
        </Field>
    );

    return (
        <Section
            title={type.name}
            id={`type-${type.id}`}
            description={`${plural(type.members, 'member')} on this membership.`}
            className="rounded-lg border bg-card p-5"
        >
            <form
                className="grid gap-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(admin.rules.update.url(type.id), {
                        preserveScroll: true,
                    });
                }}
            >
                <RuleNotice message={errors.rule} />
                <fieldset className="grid gap-4 sm:grid-cols-3">
                    <legend className="mb-2 text-sm font-semibold">
                        Borrowing
                    </legend>
                    {number('loan_days', 'Loan period in days')}
                    {number('max_loans', 'Items at once')}
                    {number('max_renewals', 'Renewals per item')}
                </fieldset>
                <fieldset className="grid gap-4 sm:grid-cols-3">
                    <legend className="mb-2 text-sm font-semibold">
                        Holds
                    </legend>
                    {number('max_holds', 'Holds at once')}
                    {number(
                        'hold_pickup_days',
                        'Days to collect',
                        'After this the copy goes to the next person.',
                    )}
                </fieldset>
                <fieldset className="grid gap-4 sm:grid-cols-3">
                    <legend className="mb-2 text-sm font-semibold">
                        Late fees, in dinars
                    </legend>
                    {amount(
                        'fine_per_day',
                        'Per day late',
                        'Days the library is closed are not counted.',
                    )}
                    {amount(
                        'fine_cap',
                        'Most per item',
                        'One late item never costs more.',
                    )}
                    {amount(
                        'block_threshold',
                        'Block borrowing at',
                        'Owing this much stops new loans.',
                    )}
                </fieldset>
                <div className="flex items-center gap-4">
                    <Button
                        type="submit"
                        disabled={form.processing || !form.isDirty}
                    >
                        {form.processing && <Spinner />}
                        Save {type.name} rules
                    </Button>
                    {form.isDirty && (
                        <p className="text-sm text-muted-foreground">
                            Unsaved changes
                        </p>
                    )}
                </div>
            </form>
        </Section>
    );
}

export default function LendingRules({ types }: { types: MemberType[] }) {
    return (
        <>
            <Head title="Lending rules" />
            <Page>
                <PageHeader
                    title="Lending rules"
                    description="New loans and holds follow these rules. Items already on loan keep the due date, daily fee and cap they were lent with, so a change is never applied backwards."
                />
                <div className="mt-8 grid gap-8 2xl:grid-cols-2">
                    {types.map((type) => (
                        <RulesForm key={type.id} type={type} />
                    ))}
                </div>
            </Page>
        </>
    );
}
