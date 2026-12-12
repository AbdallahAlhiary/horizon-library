import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { NativeSelect } from '@/components/library/field';
import {
    EmptyState,
    Page,
    PageHeader,
    Pagination,
} from '@/components/library/page';
import { StateText } from '@/components/library/state-text';
import { Table, Td, Th } from '@/components/library/table';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { plural } from '@/lib/format';
import { desk } from '@/routes';
import members from '@/routes/members';
import type { MemberSummary, Paginated } from '@/types';

type Row = MemberSummary & { open_loans: number };

export default function MembersIndex({
    members: page,
    filters,
}: {
    members: Paginated<Row>;
    filters: { q: string; status: string | null };
}) {
    const [q, setQ] = useState(filters.q);
    const visit = (next: Partial<{ q: string; status: string | null }>) => {
        const merged = { ...filters, q, ...next };
        router.get(
            members.index.url(),
            { q: merged.q || undefined, status: merged.status || undefined },
            { preserveState: true, replace: true },
        );
    };

    return (
        <>
            <Head title="Members" />
            <Page>
                <PageHeader
                    title="Members"
                    description={`${plural(page.total, 'member')}${filters.q || filters.status ? ' match' : ' registered'}.`}
                    actions={
                        <Button asChild>
                            <Link href={members.create()}>
                                Register a member
                            </Link>
                        </Button>
                    }
                />
                <form
                    role="search"
                    className="mt-6 grid gap-3 sm:grid-cols-[minmax(0,1fr)_12rem_auto] sm:items-end"
                    onSubmit={(e) => {
                        e.preventDefault();
                        visit({});
                    }}
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="members-q">
                            Name, email or card number
                        </Label>
                        <input
                            id="members-q"
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            className="h-10 w-full rounded-md border border-input bg-card px-3 shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="members-status">Account</Label>
                        <NativeSelect
                            id="members-status"
                            className="h-10"
                            value={filters.status ?? ''}
                            onChange={(e) =>
                                visit({ status: e.target.value || null })
                            }
                        >
                            <option value="">Any status</option>
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                        </NativeSelect>
                    </div>
                    <Button type="submit" variant="outline" className="h-10">
                        Search
                    </Button>
                </form>
                <div className="mt-8">
                    {page.data.length === 0 ? (
                        <EmptyState title="No members match" />
                    ) : (
                        <Table caption="Members">
                            <thead>
                                <tr>
                                    <Th>Name</Th>
                                    <Th>Card</Th>
                                    <Th>Type</Th>
                                    <Th>On loan</Th>
                                    <Th>Account</Th>
                                    <Th className="text-right">
                                        <span className="sr-only">Actions</span>
                                    </Th>
                                </tr>
                            </thead>
                            <tbody>
                                {page.data.map((m) => (
                                    <tr
                                        key={m.id}
                                        className="hover:bg-accent/40"
                                    >
                                        <Td>
                                            <Link
                                                href={members.show(m.id)}
                                                className="font-medium hover:underline"
                                            >
                                                {m.name}
                                            </Link>
                                            <p className="text-xs text-muted-foreground">
                                                {m.email}
                                            </p>
                                        </Td>
                                        <Td className="code-id" label="Card">
                                            {m.card_number}
                                        </Td>
                                        <Td phone="end">{m.member_type}</Td>
                                        <Td className="figures" label="On loan">
                                            {m.open_loans}
                                        </Td>
                                        <Td phone="end">
                                            {m.status === 'active' ? (
                                                <StateText tone="ready">
                                                    Active
                                                </StateText>
                                            ) : (
                                                <StateText tone="overdue">
                                                    Suspended
                                                </StateText>
                                            )}
                                        </Td>
                                        <Td className="text-right" phone="hide">
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="ghost"
                                            >
                                                <Link
                                                    href={desk.url({
                                                        query: { member: m.id },
                                                    })}
                                                >
                                                    At the desk
                                                    <span className="sr-only">
                                                        : {m.name}
                                                    </span>
                                                </Link>
                                            </Button>
                                        </Td>
                                    </tr>
                                ))}
                            </tbody>
                        </Table>
                    )}
                    <Pagination page={page} label="Members" />
                </div>
            </Page>
        </>
    );
}
