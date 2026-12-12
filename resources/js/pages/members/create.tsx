import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Field, NativeSelect } from '@/components/library/field';
import { DemoNotice } from '@/components/library/demo-notice';
import { Page, PageHeader } from '@/components/library/page';
import { RuleNotice } from '@/components/library/rule-notice';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { plural } from '@/lib/format';
import members from '@/routes/members';

type MemberType = {
    id: number;
    name: string;
    loan_days: number;
    max_loans: number;
};

export default function RegisterMember({
    memberTypes,
    suggestedCard,
}: {
    memberTypes: MemberType[];
    suggestedCard: string;
}) {
    const form = useForm({
        name: '',
        email: '',
        card_number: suggestedCard,
        member_type_id: String(memberTypes[0]?.id ?? ''),
        password: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const { library } = usePage().props;
    const chosen = memberTypes.find(
        (t) => String(t.id) === form.data.member_type_id,
    );

    return (
        <>
            <Head title="Register a member" />
            <Page width="narrow">
                <PageHeader
                    title="Register a member"
                    description="The new member can sign in straight away with the email and password set here. Give them the password in person."
                />
                <DemoNotice />
                <form
                    className="mt-8 grid gap-6"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(members.store.url());
                    }}
                >
                    <RuleNotice message={errors.rule} />
                    <Field label="Full name" error={errors.name}>
                        {(p) => (
                            <Input
                                {...p}
                                autoComplete="off"
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                required
                            />
                        )}
                    </Field>
                    <Field label="Email address" error={errors.email}>
                        {(p) => (
                            <Input
                                {...p}
                                type="email"
                                autoComplete="off"
                                value={form.data.email}
                                onChange={(e) =>
                                    form.setData('email', e.target.value)
                                }
                                required
                            />
                        )}
                    </Field>
                    <div className="grid gap-6 sm:grid-cols-2">
                        <Field
                            label="Library card number"
                            error={errors.card_number}
                            hint="The next free number is filled in. Scan a printed card to use its number instead."
                        >
                            {(p) => (
                                <Input
                                    {...p}
                                    inputMode="numeric"
                                    className="code-id"
                                    value={form.data.card_number}
                                    onChange={(e) =>
                                        form.setData(
                                            'card_number',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                            )}
                        </Field>
                        <Field
                            label="Membership"
                            error={errors.member_type_id}
                            hint={
                                chosen
                                    ? `Up to ${plural(chosen.max_loans, 'item')} for ${chosen.loan_days} days.`
                                    : undefined
                            }
                        >
                            {(p) => (
                                <NativeSelect
                                    {...p}
                                    value={form.data.member_type_id}
                                    onChange={(e) =>
                                        form.setData(
                                            'member_type_id',
                                            e.target.value,
                                        )
                                    }
                                >
                                    {memberTypes.map((t) => (
                                        <option key={t.id} value={t.id}>
                                            {t.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            )}
                        </Field>
                    </div>
                    <Field
                        label="First password"
                        error={errors.password}
                        hint={`${library.password_hint} The member can change it under Account settings.`}
                    >
                        {(p) => (
                            <PasswordInput
                                {...p}
                                autoComplete="new-password"
                                value={form.data.password}
                                onChange={(e) =>
                                    form.setData('password', e.target.value)
                                }
                                required
                            />
                        )}
                    </Field>
                    <div className="flex gap-3">
                        <Button
                            type="submit"
                            size="lg"
                            disabled={form.processing}
                        >
                            {form.processing && <Spinner />}
                            Register member
                        </Button>
                        <Button asChild variant="ghost" size="lg">
                            <Link href={members.index()}>Cancel</Link>
                        </Button>
                    </div>
                </form>
            </Page>
        </>
    );
}
