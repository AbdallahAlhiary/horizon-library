import { Head, Link } from '@inertiajs/react';
import { BookCover } from '@/components/library/book-cover';
import { EmptyState, Page, PageHeader } from '@/components/library/page';
import { Table, Td, Th } from '@/components/library/table';
import { daysFromToday, dayOf, formatMoment, plural } from '@/lib/format';
import { cn } from '@/lib/utils';
import { desk } from '@/routes';
import catalogue from '@/routes/catalogue';
import type { Hold } from '@/types';

/** Copies set aside for members, in the order they will expire. */
export default function HoldShelf({
    holds,
    waiting,
}: {
    holds: Hold[];
    waiting: number;
}) {
    return (
        <>
            <Head title="Hold shelf" />
            <Page>
                <PageHeader
                    title="Hold shelf"
                    description={`${plural(holds.length, 'copy', 'copies')} waiting to be collected, soonest to expire first. ${plural(waiting, 'member is', 'members are')} still in a queue for a copy to come back.`}
                />
                <div className="mt-8">
                    {holds.length === 0 ? (
                        <EmptyState title="The hold shelf is empty">
                            When a returned copy is wanted by a member, the desk
                            will tell you to put it here.
                        </EmptyState>
                    ) : (
                        <Table caption="Copies on the hold shelf">
                            <thead>
                                <tr>
                                    <Th>Item</Th>
                                    <Th>For</Th>
                                    <Th>Collect by</Th>
                                    <Th className="text-right">Barcode</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {holds.map((hold) => {
                                    const left = hold.expires_at
                                        ? daysFromToday(dayOf(hold.expires_at))
                                        : null;

                                    return (
                                        <tr key={hold.id}>
                                            <Td>
                                                <div className="flex items-center gap-3">
                                                    <BookCover
                                                        title={hold.title.title}
                                                        size="xs"
                                                    />
                                                    <Link
                                                        href={catalogue.show(
                                                            hold.title.id,
                                                        )}
                                                        className="font-book text-[1.02rem] font-medium hover:underline"
                                                    >
                                                        {hold.title.title}
                                                    </Link>
                                                </div>
                                            </Td>
                                            <Td>
                                                <Link
                                                    href={desk.url({
                                                        query: {
                                                            member: hold.member
                                                                .id,
                                                        },
                                                    })}
                                                    className="font-medium hover:underline"
                                                >
                                                    {hold.member.name}
                                                </Link>
                                                <p className="text-xs code-id text-muted-foreground">
                                                    {hold.member.card_number}
                                                </p>
                                            </Td>
                                            <Td>
                                                {hold.expires_at && (
                                                    <span className="figures">
                                                        {formatMoment(
                                                            hold.expires_at,
                                                            'date',
                                                        )}
                                                    </span>
                                                )}
                                                {left !== null && (
                                                    <p
                                                        className={cn(
                                                            'text-xs',
                                                            left <= 0
                                                                ? 'font-medium text-overdue'
                                                                : left <= 1
                                                                  ? 'font-medium text-soon'
                                                                  : 'text-muted-foreground',
                                                        )}
                                                    >
                                                        {left < 0
                                                            ? 'Expired, clears at the next run'
                                                            : left === 0
                                                              ? 'Last day'
                                                              : `${plural(left, 'day')} left`}
                                                    </p>
                                                )}
                                            </Td>
                                            <Td
                                                phone="full"
                                                label="Copy"
                                                className="text-right code-id"
                                            >
                                                {hold.barcode}
                                            </Td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </Table>
                    )}
                </div>
            </Page>
        </>
    );
}
