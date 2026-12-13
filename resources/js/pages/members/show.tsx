import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { AccountActions } from '@/components/library/account-actions';
import {
    accruingOn,
    FinesList,
    HoldsList,
    LoansTable,
    StandingSummary,
} from '@/components/library/member-sections';
import { Facts, Page, PageHeader, Section } from '@/components/library/page';
import { RuleNotice } from '@/components/library/rule-notice';
import { StateText } from '@/components/library/state-text';
import { Table, Td, Th } from '@/components/library/table';
import { Button } from '@/components/ui/button';
import { auditLabel } from '@/lib/audit';
import { formatMoment } from '@/lib/format';
import { desk } from '@/routes';
import members from '@/routes/members';
import type { AuditEvent, MemberRecord } from '@/types';

type History = {
    id: number;
    title: string;
    barcode: string;
    loaned_at: string;
    returned_at: string;
};

export default function MemberShow({
    member,
    history,
    events,
}: {
    member: MemberRecord & { joined_at: string };
    history: History[];
    events: AuditEvent[];
}) {
    const { auth } = usePage().props;

    return (
        <>
            <Head title={member.name} />
            <Page>
                <Link
                    href={members.index()}
                    className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ChevronLeft aria-hidden="true" className="size-4" />{' '}
                    Members
                </Link>
                <PageHeader
                    className="mt-4"
                    title={member.name}
                    actions={
                        <Button asChild>
                            <Link
                                href={desk.url({
                                    query: { member: member.id },
                                })}
                            >
                                Serve at the desk
                            </Link>
                        </Button>
                    }
                >
                    <p className="text-sm text-muted-foreground">
                        {member.status === 'suspended' ? (
                            <StateText tone="overdue">Suspended</StateText>
                        ) : (
                            <StateText tone="ready">Active</StateText>
                        )}
                    </p>
                </PageHeader>

                <div className="mt-8 grid gap-10 xl:grid-cols-[minmax(0,1fr)_20rem]">
                    <div className="min-w-0 space-y-8">
                        <StandingSummary standing={member.standing} />
                        {member.standing.blocks.length > 0 && (
                            <RuleNotice
                                tone="warning"
                                message="Lending is blocked for now."
                            >
                                <ul className="list-disc pl-4">
                                    {member.standing.blocks.map((b) => (
                                        <li key={b.reason}>{b.message}</li>
                                    ))}
                                </ul>
                            </RuleNotice>
                        )}
                        <Section
                            title={`On loan (${member.loans.length})`}
                            id="loans"
                        >
                            <LoansTable loans={member.loans} mode="staff" />
                        </Section>
                        <Section
                            title={`Holds (${member.holds.length})`}
                            id="holds"
                        >
                            <HoldsList holds={member.holds} mode="staff" />
                        </Section>
                        <Section title="Fines" id="fines">
                            <FinesList
                                fines={member.fines}
                                mode="staff"
                                isAdmin={auth.user.role === 'admin'}
                                accruingMinor={accruingOn(member.loans)}
                            />
                        </Section>
                        <Section title="Recently returned" id="history">
                            {history.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Nothing returned yet.
                                </p>
                            ) : (
                                <Table caption="Recently returned items">
                                    <thead>
                                        <tr>
                                            <Th>Item</Th>
                                            <Th>Borrowed</Th>
                                            <Th>Returned</Th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {history.map((h) => (
                                            <tr key={h.id}>
                                                <Td>
                                                    <span className="font-book font-medium">
                                                        {h.title}
                                                    </span>{' '}
                                                    <span className="text-xs code-id text-muted-foreground">
                                                        {h.barcode}
                                                    </span>
                                                </Td>
                                                <Td
                                                    className="figures"
                                                    label="Borrowed"
                                                >
                                                    {formatMoment(
                                                        h.loaned_at,
                                                        'date',
                                                    )}
                                                </Td>
                                                <Td
                                                    className="figures"
                                                    label="Returned"
                                                >
                                                    {formatMoment(
                                                        h.returned_at,
                                                        'date',
                                                    )}
                                                </Td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </Table>
                            )}
                        </Section>
                    </div>
                    <aside className="space-y-8 xl:border-l xl:pl-8">
                        <Section title="Account" id="account">
                            <Facts
                                items={[
                                    [
                                        'Card',
                                        <span className="code-id">
                                            {member.card_number}
                                        </span>,
                                    ],
                                    ['Email', member.email],
                                    ['Membership', member.member_type],
                                    [
                                        'Joined',
                                        formatMoment(member.joined_at, 'date'),
                                    ],
                                ]}
                            />
                            <AccountActions user={member} />
                        </Section>
                        <Section title="Account history" id="events">
                            {events.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No changes recorded.
                                </p>
                            ) : (
                                <ol className="space-y-3 text-sm">
                                    {events.map((e) => (
                                        <li key={e.id}>
                                            <p className="font-medium">
                                                {auditLabel(e.action)}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {formatMoment(e.occurred_at)}
                                                {e.actor && <> by {e.actor}</>}
                                                {typeof e.details.reason ===
                                                    'string' && (
                                                    <>: “{e.details.reason}”</>
                                                )}
                                            </p>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </Section>
                    </aside>
                </div>
            </Page>
        </>
    );
}
