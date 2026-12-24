import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, LoaderCircle } from 'lucide-react';
import { useState, type CSSProperties } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { skyHour, Stars } from '@/components/charts/due-horizon';
import { SpineFace, type SpineBook } from '@/components/library/shelf';
import { ThemeToggle } from '@/components/theme-toggle';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { login } from '@/routes';
import { store } from '@/routes/login';
import type { SharedPageProps } from '@/types/shared';

type Account = { role: string; email: string; name: string };
type Demo = { password: string; accounts: Account[] } | null;

const DOES: Record<string, string> = {
    Member: 'See what is due and what it costs, renew a loan, and queue for a book that is out.',
    Librarian:
        'Lend and take back by barcode, fill the hold shelf and settle late fees, from one screen.',
    Administrator:
        'Everything at the desk, plus the overview, lending rules, staff accounts and the audit log.',
};

const SOURCE = 'https://github.com/AbdallahAlhiary/horizon-library';

const PROMISES = [
    {
        title: 'Nobody jumps the queue',
        body: 'A returned book goes to the person who has waited longest. The desk cannot lend it to anyone else, even by scanning it.',
    },
    {
        title: 'Two desks, one copy, one loan',
        body: 'When two librarians lend the same copy at the same moment, one succeeds and the other is told why. The tests race real processes to prove it.',
    },
    {
        title: 'Late fees that stop',
        body: 'The rate and the cap are fixed on the day a book is borrowed. Closed days are never charged, and changing the rules never rewrites an old loan.',
    },
    {
        title: 'Every change has a name on it',
        body: 'Loans, payments, waivers and overrides are written to a log that the database itself refuses to edit or delete.',
    },
];

/** One press signs in with the public demo account; no typing, nothing to remember. */
function DemoDoors({ demo }: { demo: NonNullable<Demo> }) {
    const [entering, setEntering] = useState<string | null>(null);
    const [refused, setRefused] = useState<string | null>(null);

    const enter = (account: Account) =>
        router.post(
            store.url(),
            { email: account.email, password: demo.password },
            {
                onStart: () => {
                    setRefused(null);
                    setEntering(account.email);
                },
                onError: (errors) =>
                    setRefused(
                        errors.email ??
                            'That did not work. Try the sign-in page.',
                    ),
                onFinish: () => setEntering(null),
            },
        );

    return (
        <>
            <ul className="grid gap-3 md:grid-cols-3">
                {demo.accounts.map((account, i) => (
                    <li
                        key={account.email}
                        className="arrive"
                        style={{ '--i': 4 + i * 2 } as CSSProperties}
                    >
                        <button
                            type="button"
                            disabled={entering !== null}
                            onClick={() => enter(account)}
                            className="group flex h-full w-full flex-col rounded-xl border bg-card p-5 text-left text-card-foreground shadow-[0_24px_50px_-24px_rgb(5_8_28/0.75)] transition-transform duration-200 hover:-translate-y-1 disabled:cursor-wait"
                        >
                            <span className="font-display text-xl font-semibold tracking-[-0.02em]">
                                {account.role}
                            </span>
                            <span className="mt-1.5 text-[0.95rem] text-pretty text-muted-foreground">
                                {DOES[account.role]}
                            </span>
                            <span className="mt-auto flex items-center gap-2 pt-5 text-sm font-semibold text-primary">
                                Enter as {account.name.split(' ')[0]}
                                {entering === account.email ? (
                                    <LoaderCircle
                                        aria-hidden="true"
                                        className="size-4 animate-spin"
                                    />
                                ) : (
                                    <ArrowRight
                                        aria-hidden="true"
                                        className="size-4 transition-transform group-hover:translate-x-1"
                                    />
                                )}
                            </span>
                        </button>
                    </li>
                ))}
            </ul>
            <p
                role="alert"
                className={cn(
                    'text-sm font-medium text-white',
                    refused && 'mt-3',
                )}
            >
                {refused}
            </p>
        </>
    );
}

export default function Welcome({
    shelf,
    demo,
    library,
}: SharedPageProps & { shelf: SpineBook[]; demo: Demo }) {
    return (
        <>
            <Head title="Welcome" />
            <div
                className="sky relative isolate overflow-hidden"
                data-hour={skyHour(library.timezone)}
            >
                <Stars />
                <header className="relative mx-auto flex max-w-6xl items-center gap-3 px-5 py-5 sm:px-8">
                    <AppLogoIcon className="size-9" />
                    <span className="font-display text-lg font-semibold tracking-[-0.02em] whitespace-nowrap">
                        Horizon Library
                    </span>
                    <nav
                        aria-label="Main"
                        className="ml-auto flex items-center gap-1 sm:gap-3"
                    >
                        <a
                            href={SOURCE}
                            className="rounded-md px-2.5 py-2 text-sm font-medium hover:bg-white/12 focus-visible:outline-white max-sm:hidden"
                        >
                            Source
                        </a>
                        <Link
                            href={login()}
                            className="rounded-md px-2.5 py-2 text-sm font-medium whitespace-nowrap hover:bg-white/12 focus-visible:outline-white"
                        >
                            Sign in
                        </Link>
                        <ThemeToggle className="text-white hover:bg-white/12 hover:text-white focus-visible:outline-white" />
                    </nav>
                </header>

                <main id="main" className="relative">
                    <div className="relative z-10 mx-auto max-w-6xl px-5 pt-10 pb-8 sm:px-8 sm:pt-14">
                        <h1
                            className="max-w-[15ch] arrive font-display text-[clamp(2.6rem,7.4vw,5.4rem)] leading-[0.96] font-semibold tracking-[-0.045em] text-balance"
                            style={{ '--i': 0 } as CSSProperties}
                        >
                            Every book knows its way back
                        </h1>
                        <p
                            className="mt-6 max-w-[56ch] arrive text-lg text-pretty text-white/90"
                            style={{ '--i': 2 } as CSSProperties}
                        >
                            Horizon Library runs the desk of a small library:
                            lending, renewals, a fair queue for books that are
                            out, and late fees that stay reasonable.
                            {demo &&
                                ' Pick a person and walk in. The library is fictional, everything in it works, and it resets every day.'}
                        </p>
                        <div className="mt-9">
                            {demo ? (
                                <DemoDoors demo={demo} />
                            ) : (
                                <Button
                                    asChild
                                    size="lg"
                                    className="h-12 bg-white text-base text-[#161a2b] hover:bg-white/90"
                                >
                                    <Link href={login()}>Sign in</Link>
                                </Button>
                            )}
                        </div>
                    </div>
                    <HeroShelf books={shelf} />
                </main>
            </div>

            <section
                aria-labelledby="promises"
                className="mx-auto max-w-6xl px-5 py-20 sm:px-8"
            >
                <h2
                    id="promises"
                    className="max-w-[20ch] font-display text-[clamp(1.9rem,4vw,2.9rem)] leading-[1.04] font-semibold tracking-[-0.035em] text-balance"
                >
                    The rules hold, even when the desk is in a hurry
                </h2>
                <dl className="mt-10 grid gap-x-12 gap-y-9 md:grid-cols-2">
                    {PROMISES.map((p) => (
                        <div key={p.title} className="border-t pt-5">
                            <dt className="font-display text-xl font-semibold tracking-[-0.02em]">
                                {p.title}
                            </dt>
                            <dd className="mt-2 max-w-[52ch] text-pretty text-muted-foreground">
                                {p.body}
                            </dd>
                        </div>
                    ))}
                </dl>
            </section>
            <footer className="border-t">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-5 py-7 text-sm text-muted-foreground sm:px-8">
                    <p>
                        Built by Abdallah Al-Hiary with Laravel, PostgreSQL and
                        React.
                    </p>
                    <a
                        href={SOURCE}
                        className="font-medium text-primary underline-offset-4 hover:underline"
                    >
                        Read the source on GitHub
                    </a>
                </div>
            </footer>
        </>
    );
}

/** The real collection in call number order, standing on the horizon with the sun behind it. */
function HeroShelf({ books }: { books: SpineBook[] }) {
    return (
        <div aria-hidden="true" className="relative mt-4">
            <div className="absolute inset-x-0 -top-56 bottom-0 overflow-hidden">
                <div
                    className="sun-rise absolute left-1/2 size-[34rem] -translate-x-1/2 rounded-full"
                    style={{
                        bottom: '-13rem',
                        background:
                            'radial-gradient(circle, #ffe0a0 0%, #f7b653 42%, rgb(240 165 58 / .35) 54%, transparent 70%)',
                    }}
                />
            </div>
            <div className="shelf-drift relative flex w-max items-end">
                {[0, 1].map((copy) => (
                    <div key={copy} className="flex items-end pr-[3px]">
                        {books.map((book) => (
                            <span
                                key={book.id}
                                className="mr-[3px] transition-transform duration-300 hover:-translate-y-3"
                            >
                                <SpineFace
                                    book={{ ...book, in: true }}
                                    scale={1.05}
                                />
                            </span>
                        ))}
                    </div>
                ))}
            </div>
            <div className="relative h-3 bg-[#0a0e26]" />
        </div>
    );
}
