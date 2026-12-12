import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';

type ShelfBook = { id: number; title: string; call_number: string };
type Demo = {
    password: string;
    accounts: { role: string; email: string; name: string }[];
} | null;

const CLOTHS = [
    '#6b2b2b',
    '#1f4a39',
    '#203158',
    '#7d5a17',
    '#3f4a57',
    '#4c2c4d',
    '#1d5059',
    '#6f5236',
];

/** Spines on a shelf, standing on the horizon line. Heights vary like real books. */
function Shelf({ books }: { books: ShelfBook[] }) {
    return (
        <div aria-hidden="true" className="relative">
            <div className="flex items-end gap-[3px] px-1">
                {books.map((book, i) => {
                    const height = 220 + ((book.id * 37) % 90);
                    const width = 30 + ((book.id * 13) % 16);

                    return (
                        <div
                            key={book.id}
                            className="shelf-spine relative flex shrink-0 flex-col items-center justify-between rounded-t-[2px] pt-4 pb-3 text-[#f6efe4]"
                            style={{
                                height,
                                width,
                                backgroundColor:
                                    CLOTHS[(book.id * 7) % CLOTHS.length],
                                animationDelay: `${120 + i * 45}ms`,
                            }}
                        >
                            <span className="absolute inset-x-0 top-2 h-px bg-current opacity-35" />
                            <span className="font-book text-[0.78rem] leading-none whitespace-nowrap [writing-mode:vertical-rl]">
                                {book.title.length > 30
                                    ? `${book.title.slice(0, 28)}…`
                                    : book.title}
                            </span>
                            <span className="rounded-[1px] bg-[#f7f5ef] px-0.5 py-1 text-[0.5rem] font-semibold text-[#1a1f2b] [writing-mode:vertical-rl]">
                                {book.call_number.split(' ')[0]}
                            </span>
                        </div>
                    );
                })}
            </div>
            <div className="h-[3px] rounded-full bg-[#f4f5f7]/85" />
        </div>
    );
}

export default function Login({
    status,
    shelf = [],
    demo = null,
}: {
    status?: string;
    shelf?: ShelfBook[];
    demo?: Demo;
}) {
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');

    return (
        <>
            <Head title="Sign in" />
            <div className="grid min-h-svh lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]">
                <aside className="relative hidden overflow-hidden bg-[#1a1f2b] text-[#f4f5f7] lg:flex lg:flex-col lg:justify-between lg:p-12">
                    <div className="flex items-center gap-3">
                        <AppLogoIcon className="size-9 [&_rect]:fill-[#262c3b]" />
                        <span className="text-lg font-semibold tracking-[-0.01em]">
                            Horizon Library
                        </span>
                    </div>
                    <div className="relative overflow-hidden pt-24">
                        {/* The sun half-risen behind the shelf; the shelf edge is the horizon. */}
                        <div
                            className="absolute bottom-0 left-1/2 size-[26rem] translate-x-[-30%] translate-y-1/2 rounded-full"
                            style={{
                                background:
                                    'radial-gradient(circle, #f0b44c 0%, #e3a33b 52%, rgb(227 163 59 / 0.3) 63%, transparent 71%)',
                            }}
                        />
                        <div className="relative flex justify-center">
                            <Shelf books={shelf} />
                        </div>
                    </div>
                    <p className="max-w-[40ch] font-book text-[1.35rem] leading-snug text-[#f4f5f7]/90">
                        Lending, holds and fines for a neighbourhood library,
                        kept honest by the rules on the desk.
                    </p>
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
                        <h1 className="text-[1.75rem] font-semibold tracking-[-0.015em]">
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
