import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, ScanLine } from 'lucide-react';
import type { CSSProperties } from 'react';
import { PartsBar, RankedBars, type Part } from '@/components/charts/bars';
import { CountUp } from '@/components/charts/count-up';
import { DueHorizon, type DueItem } from '@/components/charts/due-horizon';
import { FlowChart, type FlowDay } from '@/components/charts/flow-chart';
import { ChartFrame } from '@/components/charts/frame';
import { RhythmChart, type RhythmCell } from '@/components/charts/rhythm';
import { BookCover } from '@/components/library/book-cover';
import { Page } from '@/components/library/page';
import {
    daysFromToday,
    formatDay,
    money,
    plural,
    todayInLibrary,
} from '@/lib/format';
import { cn } from '@/lib/utils';
import { desk, holdShelf, overdue } from '@/routes';
import catalogue from '@/routes/catalogue';

type Props = {
    today: {
        open_loans: number;
        due_today: number;
        overdue: number;
        hold_shelf: number;
        waiting: number;
    };
    dueBack: DueItem[];
    flow: FlowDay[];
    rhythm: RhythmCell[];
    punctuality: { on_time: number; late: number };
    copies: Partial<
        Record<
            'available' | 'on_loan' | 'on_hold_shelf' | 'in_repair' | 'lost',
            number
        >
    >;
    popular: {
        id: number;
        title: string;
        loans: number;
        copies: number;
        waiting: number;
    }[];
    subjects: { id: number; name: string; loans: number }[];
    fines: {
        charged: number;
        paid: number;
        waived: number;
        outstanding: number;
    };
};

export default function Overview({
    today,
    dueBack,
    flow,
    rhythm,
    punctuality,
    copies,
    popular,
    subjects,
    fines,
}: Props) {
    const { auth, library } = usePage().props;
    const week = dueBack.filter((i) => {
        const d = daysFromToday(i.due_on);

        return d >= 0 && d < 7;
    }).length;
    const figures = [
        { label: 'Items out', value: today.open_loans, href: null },
        { label: 'Due today', value: today.due_today, href: null },
        {
            label: 'Overdue',
            value: today.overdue,
            href: overdue.url(),
            warn: today.overdue > 0,
        },
        {
            label: 'On the hold shelf',
            value: today.hold_shelf,
            href: holdShelf.url(),
        },
        { label: 'Waiting for a copy', value: today.waiting, href: null },
    ];
    const returned = punctuality.on_time + punctuality.late;
    const rate = returned
        ? Math.round((punctuality.on_time / returned) * 100)
        : 0;
    const copyParts: Part[] = [
        {
            key: 'available',
            label: 'On the shelf',
            value: copies.available ?? 0,
            fill: 'bg-back',
        },
        {
            key: 'on_loan',
            label: 'On loan',
            value: copies.on_loan ?? 0,
            fill: 'bg-lent',
        },
        {
            key: 'hold',
            label: 'On the hold shelf',
            value: copies.on_hold_shelf ?? 0,
            fill: 'bg-ready',
        },
        {
            key: 'away',
            label: 'In repair or lost',
            value: (copies.in_repair ?? 0) + (copies.lost ?? 0),
            fill: 'bg-muted-foreground/50',
        },
    ];

    return (
        <>
            <Head title="Overview" />
            <Page>
                <DueHorizon items={dueBack} zone={library.timezone}>
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p className="text-sm text-white/80">
                                {formatDay(todayInLibrary(), true)}
                            </p>
                            <h1 className="mt-1 max-w-[24ch] font-display text-[1.9rem] leading-[1.08] font-semibold tracking-[-0.025em] text-balance sm:text-[2.6rem]">
                                {week === 0
                                    ? 'Nothing is due back this week'
                                    : `${plural(week, 'book')} due back this week`}
                                {today.overdue > 0 && `, ${today.overdue} late`}
                            </h1>
                            <p className="mt-2 max-w-[52ch] text-white/85">
                                {auth.user.name.split(' ')[0]}, each book below
                                lies on the day it is due. Choose one to open
                                its borrower at the desk.
                            </p>
                        </div>
                        <Link
                            href={desk()}
                            className="inline-flex h-11 items-center gap-2 rounded-lg bg-white px-4 text-sm font-semibold text-[#161a2b] transition-transform hover:-translate-y-0.5 focus-visible:outline-white"
                        >
                            <ScanLine aria-hidden="true" className="size-4" />
                            Open the desk
                        </Link>
                    </div>
                </DueHorizon>

                <dl className="mt-5 grid grid-cols-2 gap-px overflow-hidden rounded-xl border bg-border lift sm:grid-cols-3 lg:grid-cols-5">
                    {figures.map((f, i) => (
                        <div
                            key={f.label}
                            className="relative arrive bg-card px-5 py-4 has-[a:hover]:bg-accent max-lg:last:col-span-2 sm:max-lg:last:col-span-2"
                            style={{ '--i': i } as CSSProperties}
                        >
                            <dt className="text-sm text-muted-foreground">
                                {f.href ? (
                                    <Link
                                        href={f.href}
                                        className="after:absolute after:inset-0"
                                    >
                                        {f.label}
                                        <ArrowUpRight
                                            aria-hidden="true"
                                            className="ml-1 inline size-3.5"
                                        />
                                    </Link>
                                ) : (
                                    f.label
                                )}
                            </dt>
                            <dd
                                className={cn(
                                    'mt-1 font-display text-[2rem] leading-none font-semibold tracking-[-0.03em] figures',
                                    f.warn && 'text-overdue',
                                )}
                            >
                                <CountUp value={f.value} />
                            </dd>
                        </div>
                    ))}
                </dl>

                <div className="mt-5 grid gap-5 lg:grid-cols-3">
                    <FlowChart flow={flow} />
                    <RhythmChart cells={rhythm} />

                    <ChartFrame
                        title="Most borrowed"
                        description="Loans in the last 90 days."
                        className="lg:row-span-2"
                        order={3}
                    >
                        <RankedBars
                            book
                            rows={popular.map((p) => ({
                                key: p.id,
                                label: p.title,
                                value: p.loans,
                                href: catalogue.show.url(p.id),
                                note:
                                    p.waiting > 0
                                        ? `${plural(p.waiting, 'person', 'people')} waiting for ${plural(p.copies, 'copy', 'copies')}`
                                        : undefined,
                                lead: <BookCover title={p.title} size="xs" />,
                            }))}
                        />
                    </ChartFrame>
                    <ChartFrame
                        title="Loans by subject"
                        description="A book with two subjects counts in both."
                        className="lg:row-span-2"
                        order={4}
                    >
                        <RankedBars
                            rows={subjects.map((s) => ({
                                key: s.id,
                                label: s.name,
                                value: s.loans,
                                href: catalogue.index.url({
                                    query: { subject: s.id },
                                }),
                            }))}
                        />
                    </ChartFrame>
                    <ChartFrame title="Where the copies are" order={5}>
                        <PartsBar parts={copyParts} label="Copies" />
                    </ChartFrame>
                    <ChartFrame
                        title="Back on time"
                        description={`${punctuality.on_time} of ${returned} returns in the last 90 days.`}
                        order={6}
                    >
                        <p className="font-display text-[2.6rem] leading-none font-semibold tracking-[-0.03em] figures">
                            <CountUp value={rate} />%
                        </p>
                        <div className="mt-5 border-t pt-4">
                            <p className="mb-3 text-sm text-muted-foreground">
                                Late fees charged:{' '}
                                <span className="font-semibold text-foreground figures">
                                    {money(fines.charged)}
                                </span>
                            </p>
                            <PartsBar
                                label="Late fees"
                                parts={[
                                    {
                                        key: 'paid',
                                        label: 'Paid',
                                        value: fines.paid,
                                        shown: money(fines.paid),
                                        fill: 'bg-lent',
                                    },
                                    {
                                        key: 'waived',
                                        label: 'Waived',
                                        value: fines.waived,
                                        shown: money(fines.waived),
                                        fill: 'bg-muted-foreground/50',
                                    },
                                    {
                                        key: 'owed',
                                        label: 'Still owed',
                                        value: fines.outstanding,
                                        shown: money(fines.outstanding),
                                        fill: 'bg-back',
                                    },
                                ]}
                            />
                        </div>
                    </ChartFrame>
                </div>
            </Page>
        </>
    );
}
