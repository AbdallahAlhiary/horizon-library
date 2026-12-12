import { Head, Link } from '@inertiajs/react';
import { BookCover } from '@/components/library/book-cover';
import { EmptyState, Page, PageHeader } from '@/components/library/page';
import { Table, Td, Th } from '@/components/library/table';
import { formatDay, money, plural } from '@/lib/format';
import { desk } from '@/routes';
import catalogue from '@/routes/catalogue';
import type { Loan } from '@/types';

type OverdueLoan = Loan & {
    member: {
        id: number;
        name: string;
        card_number: string | null;
        email: string;
    };
};

export default function Overdue({ loans }: { loans: OverdueLoan[] }) {
    const members = new Set(loans.map((l) => l.member.id)).size;

    return (
        <>
            <Head title="Overdue" />
            <Page>
                <PageHeader
                    title="Overdue"
                    description={
                        loans.length === 0
                            ? 'Everything on loan is within its due date.'
                            : `${plural(loans.length, 'item')} past due with ${plural(members, 'member')}, longest first. Members already get a reminder notice; fines are charged when the item comes back.`
                    }
                />
                <div className="mt-8">
                    {loans.length === 0 ? (
                        <EmptyState title="Nothing is overdue" />
                    ) : (
                        <Table caption="Overdue loans">
                            <thead>
                                <tr>
                                    <Th>Item</Th>
                                    <Th>Borrower</Th>
                                    <Th>Was due</Th>
                                    <Th className="text-right">
                                        Fine if returned today
                                    </Th>
                                </tr>
                            </thead>
                            <tbody>
                                {loans.map((loan) => (
                                    <tr key={loan.id}>
                                        <Td>
                                            <div className="flex items-center gap-3">
                                                <BookCover
                                                    title={loan.title.title}
                                                    size="xs"
                                                />
                                                <div>
                                                    <Link
                                                        href={catalogue.show(
                                                            loan.title.id,
                                                        )}
                                                        className="font-book text-[1.02rem] font-medium hover:underline"
                                                    >
                                                        {loan.title.title}
                                                    </Link>
                                                    <p className="text-xs code-id text-muted-foreground">
                                                        {loan.barcode}
                                                    </p>
                                                </div>
                                            </div>
                                        </Td>
                                        <Td>
                                            <Link
                                                href={desk.url({
                                                    query: {
                                                        member: loan.member.id,
                                                    },
                                                })}
                                                className="font-medium hover:underline"
                                            >
                                                {loan.member.name}
                                            </Link>
                                            <p className="text-xs text-muted-foreground">
                                                {loan.member.email}
                                            </p>
                                        </Td>
                                        <Td>
                                            <span className="figures">
                                                {formatDay(loan.due_on)}
                                            </span>
                                            <p className="text-xs font-medium text-overdue">
                                                {plural(
                                                    loan.days_overdue ?? 0,
                                                    'day',
                                                )}{' '}
                                                overdue
                                            </p>
                                        </Td>
                                        <Td
                                            label="Fine so far"
                                            className="text-right font-medium figures max-sm:col-start-2"
                                        >
                                            {money(loan.accruing_minor ?? 0)}
                                        </Td>
                                    </tr>
                                ))}
                            </tbody>
                        </Table>
                    )}
                </div>
            </Page>
        </>
    );
}
