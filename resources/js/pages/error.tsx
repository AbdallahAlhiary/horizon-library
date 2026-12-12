import { Head, Link } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { dashboard } from '@/routes';

const copy: Record<number, { title: string; body: string }> = {
    403: {
        title: 'This page is not for your account',
        body: 'Your role does not include this part of the library system. If you need it, ask an administrator.',
    },
    404: {
        title: 'Nothing is filed here',
        body: 'The page may have moved, or the record was never created. Check the address, or start again from your home page.',
    },
    429: {
        title: 'Too many requests',
        body: 'Please wait a minute before trying again.',
    },
    500: {
        title: 'Something went wrong on our side',
        body: 'Nothing you did caused this. Try again in a moment; if it keeps happening, tell the library team.',
    },
    503: {
        title: 'The library system is briefly unavailable',
        body: 'It is being updated or is starting up again. Please try again in a minute; you are still signed in.',
    },
};

export default function ErrorPage({ status }: { status: number }) {
    // A wrong method on a real address (a bookmarked form URL) reads as "not here".
    const message = copy[status === 405 ? 404 : status] ?? copy[500];

    return (
        <>
            <Head title={message.title} />
            <main id="main" className="grid min-h-svh place-items-center px-6">
                <div className="max-w-md">
                    <AppLogoIcon className="size-10" />
                    <p className="mt-8 text-sm font-medium text-muted-foreground figures">
                        Error {status}
                    </p>
                    <h1 className="mt-1 text-2xl font-semibold tracking-[-0.015em]">
                        {message.title}
                    </h1>
                    <p className="mt-2 text-muted-foreground">{message.body}</p>
                    <Link
                        href={dashboard()}
                        className="mt-6 inline-flex rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary-hover"
                    >
                        Go to my home page
                    </Link>
                </div>
            </main>
        </>
    );
}
