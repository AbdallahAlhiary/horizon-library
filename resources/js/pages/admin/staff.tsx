import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { AccountActions } from '@/components/library/account-actions';
import { ActionDialog } from '@/components/library/action-dialog';
import { DemoNotice } from '@/components/library/demo-notice';
import { Field, NativeSelect } from '@/components/library/field';
import { Page, PageHeader, Section } from '@/components/library/page';
import { RuleNotice } from '@/components/library/rule-notice';
import { StateText } from '@/components/library/state-text';
import { Table, Td, Th } from '@/components/library/table';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatMoment } from '@/lib/format';
import admin from '@/routes/admin';

type StaffRow = {
    id: number;
    name: string;
    email: string;
    role: 'librarian' | 'admin';
    role_label: string;
    status: 'active' | 'suspended';
    two_factor: boolean;
    is_me: boolean;
    joined_at: string;
};

function RoleDialog({
    person,
    onClose,
}: {
    person: StaffRow;
    onClose: () => void;
}) {
    const [role, setRole] = useState(
        person.role === 'admin' ? 'librarian' : 'admin',
    );
    const [processing, setProcessing] = useState(false);
    const { errors } = usePage().props as { errors: Record<string, string> };

    return (
        <ActionDialog
            open
            onOpenChange={(o) => !o && onClose()}
            title={`Change ${person.name}'s role`}
            description="Administrators can change lending rules, closed days and staff accounts, waive fines and read the audit log. The library always keeps at least one active administrator."
            confirm="Change role"
            processing={processing}
            onConfirm={() => {
                setProcessing(true);
                router.patch(
                    admin.staff.role.url(person.id),
                    { role },
                    {
                        preserveScroll: true,
                        onSuccess: onClose,
                        onFinish: () => setProcessing(false),
                    },
                );
            }}
        >
            <RuleNotice message={errors.rule} />
            <Field label="Role">
                {(p) => (
                    <NativeSelect
                        {...p}
                        value={role}
                        onChange={(e) =>
                            setRole(e.target.value as StaffRow['role'])
                        }
                    >
                        <option value="librarian">Librarian</option>
                        <option value="admin">Administrator</option>
                    </NativeSelect>
                )}
            </Field>
        </ActionDialog>
    );
}

export default function StaffAccounts({ staff }: { staff: StaffRow[] }) {
    const { library } = usePage().props;
    const [changing, setChanging] = useState<StaffRow | null>(null);
    const form = useForm({
        name: '',
        email: '',
        role: 'librarian',
        password: '',
    });
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <>
            <Head title="Staff accounts" />
            <Page>
                <PageHeader
                    title="Staff accounts"
                    description="Who can work the desk, and who can change how the library runs."
                />
                <div className="mt-8 grid gap-12 xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <Section title={`Staff (${staff.length})`} id="staff">
                        <Table caption="Staff accounts">
                            <thead>
                                <tr>
                                    <Th>Name</Th>
                                    <Th>Role</Th>
                                    <Th>Two-step sign-in</Th>
                                    <Th>Account</Th>
                                    <Th className="text-right">
                                        <span className="sr-only">Actions</span>
                                    </Th>
                                </tr>
                            </thead>
                            <tbody>
                                {staff.map((person) => (
                                    <tr key={person.id}>
                                        <Td>
                                            <p className="font-medium">
                                                {person.name}
                                                {person.is_me && (
                                                    <span className="font-normal text-muted-foreground">
                                                        {' '}
                                                        (you)
                                                    </span>
                                                )}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {person.email}, since{' '}
                                                {formatMoment(
                                                    person.joined_at,
                                                    'date',
                                                )}
                                            </p>
                                        </Td>
                                        <Td>{person.role_label}</Td>
                                        <Td
                                            phone="end"
                                            label="Two-step sign-in"
                                        >
                                            {person.two_factor ? (
                                                <StateText tone="ready">
                                                    On
                                                </StateText>
                                            ) : (
                                                <StateText tone="muted">
                                                    Off
                                                </StateText>
                                            )}
                                        </Td>
                                        <Td>
                                            {person.status === 'active' ? (
                                                <StateText tone="ready">
                                                    Active
                                                </StateText>
                                            ) : (
                                                <StateText tone="overdue">
                                                    Suspended
                                                </StateText>
                                            )}
                                        </Td>
                                        <Td className="text-right">
                                            {person.is_me ? (
                                                <span className="text-xs text-muted-foreground">
                                                    Change your own details
                                                    under Account settings
                                                </span>
                                            ) : (
                                                <AccountActions
                                                    user={person}
                                                    menu
                                                    onChangeRole={() =>
                                                        setChanging(person)
                                                    }
                                                />
                                            )}
                                        </Td>
                                    </tr>
                                ))}
                            </tbody>
                        </Table>
                        <p className="text-sm text-muted-foreground">
                            Two-step sign-in is optional in this demonstration.
                            A real library should require it for every
                            administrator.
                        </p>
                    </Section>

                    <Section title="Add a staff member" id="add-staff">
                        <DemoNotice />
                        <form
                            className="grid gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post(admin.staff.store.url(), {
                                    preserveScroll: true,
                                    onSuccess: () => form.reset(),
                                });
                            }}
                        >
                            <RuleNotice message={errors.rule} />
                            <Field label="Full name" error={errors.name}>
                                {(p) => (
                                    <Input
                                        {...p}
                                        value={form.data.name}
                                        onChange={(e) =>
                                            form.setData('name', e.target.value)
                                        }
                                    />
                                )}
                            </Field>
                            <Field label="Work email" error={errors.email}>
                                {(p) => (
                                    <Input
                                        {...p}
                                        type="email"
                                        autoComplete="off"
                                        value={form.data.email}
                                        onChange={(e) =>
                                            form.setData(
                                                'email',
                                                e.target.value,
                                            )
                                        }
                                    />
                                )}
                            </Field>
                            <Field label="Role" error={errors.role}>
                                {(p) => (
                                    <NativeSelect
                                        {...p}
                                        value={form.data.role}
                                        onChange={(e) =>
                                            form.setData('role', e.target.value)
                                        }
                                    >
                                        <option value="librarian">
                                            Librarian
                                        </option>
                                        <option value="admin">
                                            Administrator
                                        </option>
                                    </NativeSelect>
                                )}
                            </Field>
                            <Field
                                label="First password"
                                error={errors.password}
                                hint={library.password_hint}
                            >
                                {(p) => (
                                    <PasswordInput
                                        {...p}
                                        autoComplete="new-password"
                                        value={form.data.password}
                                        onChange={(e) =>
                                            form.setData(
                                                'password',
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
                                Create account
                            </Button>
                        </form>
                    </Section>
                </div>
            </Page>
            {changing && (
                <RoleDialog
                    person={changing}
                    onClose={() => setChanging(null)}
                />
            )}
        </>
    );
}
