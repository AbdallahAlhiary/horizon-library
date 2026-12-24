import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { skyHour, Stars } from '@/components/charts/due-horizon';
import InputError from '@/components/input-error';
import { SpineFace, type SpineBook } from '@/components/library/shelf';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { home } from '@/routes';
import { store } from '@/routes/login';

type Demo = {
    password: string;
    accounts: { role: string; email: string; name: string }[];
} | null;

export default function Login({
    status,
    shelf = [],
    demo = null,
}: {
    status?: string;
    shelf?: SpineBook[];
    demo?: Demo;
}) {
    const { library } = usePage().props;
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');

    return (
        <>
            <Head title="Sign in" />
            <div className="grid min-h-svh lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]">
                <aside
                    className="sky relative isolate hidden overflow-hidden lg:flex lg:flex-col lg:justify-between"
                    data-hour={skyHour(library.timezone)}
                >
                    <Stars />
                    <Link
                        href={home()}
                        className="relative m-10 flex items-center gap-3 self-start rounded-md focus-visible:outline-white"
                    >
                        <AppLogoIcon className="size-9" />
                        <span className="font-display text-lg font-semibold tracking-[-0.02em]">
                            Horizon Library
                        </span>
                    </Link>
                    <div aria-hidden="true" className="relative pt-24">
                        {/* The sun half-risen behind the shelf; the shelf edge is the horizon. */}
                        <div className="absolute inset-x-0 top-0 bottom-20 overflow-hidden">
                            <div
                                className="sun-rise absolute bottom-0 left-1/2 size-[28rem] -translate-x-1/3 translate-y-1/2 rounded-full"
                                style={{
                                    background:
                                        'radial-gradient(circle, #ffe0a0 0%, #f7b653 42%, rgb(240 165 58 / .35) 54%, transparent 70%)',
                                }}
                            />
                        </div>
                        <div className="relative flex items-end justify-center gap-[3px] overflow-hidden">
                            {shelf.map((book, i) => (
                                <SpineFace
                                    key={book.id}
                                    book={{ ...book, in: true }}
                                    className="shelf-spine"
                                    style={{
                                        animationDelay: `${120 + i * 45}ms`,
                                    }}
                                />
                            ))}
                        </div>
                        <div className="h-20 bg-[#0a0e26]" />
                    </div>
                </aside>

                <main
                    id="main"
                    className="flex flex-col justify-center px-6 py-10 sm:px-12"
                >
                    <div className="mx-auto w-full max-w-sm">
                        <div className="mb-8 flex items-center gap-3 lg:hidden">
                            <AppLogoIcon className="size-9" />
                            <span className="text-lg font-semibold">
                                Horizon Library
                            </span>
                        </div>
                        <h1 className="font-display text-[2.2rem] font-semibold tracking-[-0.03em]">
                            Sign in
                        </h1>
                        <p className="mt-1 text-[0.95rem] text-muted-foreground">
                            Use the email and password the library gave you.
                        </p>

                        {status && (
                            <p
                                role="status"
                                className="mt-6 rounded-md bg-ready-soft px-3 py-2 text-sm font-medium text-ready"
                            >
                                {status}
                            </p>
                        )}

                        <Form
                            {...store.form()}
                            resetOnSuccess={['password']}
                            className="mt-8 grid gap-5"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="email">
                                            Email address
                                        </Label>
                                        <Input
                                            id="email"
                                            type="email"
                                            name="email"
                                            required
                                            autoFocus
                                            autoComplete="username"
                                            value={email}
                                            onChange={(e) =>
                                                setEmail(e.target.value)
                                            }
                                            aria-invalid={
                                                errors.email ? true : undefined
                                            }
                                            aria-describedby={
                                                errors.email
                                                    ? 'email-error'
                                                    : undefined
                                            }
                                        />
                                        <InputError
                                            id="email-error"
                                            message={errors.email}
                                        />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="password">
                                            Password
                                        </Label>
                                        <PasswordInput
                                            id="password"
                                            name="password"
                                            required
                                            autoComplete="current-password"
                                            value={password}
                                            onChange={(e) =>
                                                setPassword(e.target.value)
                                            }
                                            aria-invalid={
                                                errors.password
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={
                                                errors.password
                                                    ? 'password-error'
                                                    : undefined
                                            }
                                        />
                                        <InputError
                                            id="password-error"
                                            message={errors.password}
                                        />
                                    </div>

                                    <div className="flex items-center gap-3">
                                        <Checkbox
                                            id="remember"
                                            name="remember"
                                        />
                                        <Label
                                            htmlFor="remember"
                                            className="font-normal"
                                        >
                                            Keep me signed in on this device
                                        </Label>
                                    </div>

                                    <Button
                                        type="submit"
                                        size="lg"
                                        className="mt-2 w-full"
                                        disabled={processing}
                                        data-test="login-button"
                                    >
                                        {processing && <Spinner />}
                                        Sign in
                                    </Button>
                                    <p className="text-sm text-muted-foreground">
                                        Forgotten your password? Ask at the desk
                                        and a librarian will set a new one with
                                        you.
                                    </p>
                                </>
                            )}
                        </Form>

                        {demo && (
                            <section
                                aria-labelledby="demo-heading"
                                className="mt-10 border-t pt-6"
                            >
                                <h2
                                    id="demo-heading"
                                    className="text-sm font-semibold"
                                >
                                    Try a demo account
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Every account below uses the password{' '}
                                    <span className="font-medium code-id text-foreground">
                                        {demo.password}
                                    </span>
                                    . The library is fictional and resets
                                    regularly.
                                </p>
                                <ul className="mt-3 divide-y rounded-lg border bg-card">
                                    {demo.accounts.map((account) => (
                                        <li key={account.email}>
                                            <button
                                                type="button"
                                                className="flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left text-sm hover:bg-accent focus-visible:bg-accent"
                                                onClick={() => {
                                                    setEmail(account.email);
                                                    setPassword(demo.password);
                                                }}
                                            >
                                                <span>
                                                    <span className="block font-medium">
                                                        {account.role}
                                                    </span>
                                                    <span className="block text-muted-foreground">
                                                        {account.name}
                                                    </span>
                                                </span>
                                                <span className="text-xs text-primary">
                                                    Fill in
                                                </span>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                    </div>
                </main>
            </div>
        </>
    );
}
