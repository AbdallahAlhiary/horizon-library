import { useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ActionDialog } from '@/components/library/action-dialog';
import { Field, Textarea } from '@/components/library/field';
import { RuleNotice } from '@/components/library/rule-notice';
import PasswordInput from '@/components/password-input';
import { ChevronDown } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { ruleError } from '@/lib/format';
import accounts from '@/routes/accounts';

/** Suspend or reactivate an account, and set a new password at the desk. */
export function AccountActions({
    user,
    menu = false,
    onChangeRole,
}: {
    user: { id: number; name: string; status: 'active' | 'suspended' };
    /** Show the actions in a "Manage" menu, for rows in a table. */
    menu?: boolean;
    onChangeRole?: () => void;
}) {
    const { library } = usePage().props;
    const [open, setOpen] = useState<'status' | 'password' | null>(null);
    const status = useForm({
        status: user.status === 'active' ? 'suspended' : 'active',
        reason: '',
    });
    const password = useForm({ password: '', password_confirmation: '' });
    const suspending = user.status === 'active';

    return (
        <div className="flex flex-wrap gap-2">
            {menu ? (
                <DropdownMenu modal={false}>
                    <DropdownMenuTrigger asChild>
                        <Button variant="outline" size="sm">
                            Manage
                            <span className="sr-only"> {user.name}</span>
                            <ChevronDown aria-hidden="true" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        {onChangeRole && (
                            <DropdownMenuItem onSelect={onChangeRole}>
                                Change role
                            </DropdownMenuItem>
                        )}
                        <DropdownMenuItem onSelect={() => setOpen('password')}>
                            Set a new password
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            onSelect={() => setOpen('status')}
                            className={
                                suspending
                                    ? 'text-overdue focus:text-overdue'
                                    : undefined
                            }
                        >
                            {suspending
                                ? 'Suspend account'
                                : 'Reactivate account'}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            ) : (
                <>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setOpen('password')}
                    >
                        Set a new password
                    </Button>
                    <Button
                        variant={suspending ? 'ghost' : 'outline'}
                        size="sm"
                        className={
                            suspending
                                ? 'text-overdue hover:text-overdue'
                                : undefined
                        }
                        onClick={() => setOpen('status')}
                    >
                        {suspending ? 'Suspend account' : 'Reactivate account'}
                    </Button>
                </>
            )}
            <ActionDialog
                open={open === 'status'}
                onOpenChange={(o) => setOpen(o ? 'status' : null)}
                title={
                    suspending
                        ? `Suspend ${user.name}?`
                        : `Reactivate ${user.name}?`
                }
                description={
                    suspending
                        ? 'They are signed out everywhere and cannot borrow, renew or place holds. Items they have stay on loan and can still be returned.'
                        : 'They can sign in and borrow again, subject to the usual limits.'
                }
                confirm={suspending ? 'Suspend account' : 'Reactivate account'}
                destructive={suspending}
                processing={status.processing}
                onConfirm={() =>
                    status.patch(accounts.status.url(user.id), {
                        preserveScroll: true,
                        onSuccess: () => {
                            setOpen(null);
                            status.reset('reason');
                        },
                    })
                }
            >
                <RuleNotice message={ruleError(status.errors)} />
                {suspending && (
                    <Field
                        label="Reason"
                        error={status.errors.reason}
                        hint="Kept in the audit log."
                    >
                        {(p) => (
                            <Textarea
                                {...p}
                                rows={2}
                                value={status.data.reason}
                                onChange={(e) =>
                                    status.setData('reason', e.target.value)
                                }
                            />
                        )}
                    </Field>
                )}
            </ActionDialog>

            <ActionDialog
                open={open === 'password'}
                onOpenChange={(o) => setOpen(o ? 'password' : null)}
                title={`New password for ${user.name}`}
                description="Use this when someone has forgotten their password and is at the desk in person. They will be signed out of every device."
                confirm="Set password"
                processing={password.processing}
                onConfirm={() =>
                    password.post(accounts.password.url(user.id), {
                        preserveScroll: true,
                        onSuccess: () => {
                            setOpen(null);
                            password.reset();
                        },
                    })
                }
            >
                <RuleNotice message={ruleError(password.errors)} />
                <Field
                    label="New password"
                    error={password.errors.password}
                    hint={library.password_hint}
                >
                    {(p) => (
                        <PasswordInput
                            {...p}
                            autoComplete="new-password"
                            value={password.data.password}
                            onChange={(e) =>
                                password.setData('password', e.target.value)
                            }
                        />
                    )}
                </Field>
                <Field
                    label="Type it again"
                    error={password.errors.password_confirmation}
                >
                    {(p) => (
                        <PasswordInput
                            {...p}
                            autoComplete="new-password"
                            value={password.data.password_confirmation}
                            onChange={(e) =>
                                password.setData(
                                    'password_confirmation',
                                    e.target.value,
                                )
                            }
                        />
                    )}
                </Field>
            </ActionDialog>
        </div>
    );
}
