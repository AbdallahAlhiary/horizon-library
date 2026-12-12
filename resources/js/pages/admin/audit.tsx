import { Head, router } from '@inertiajs/react';
import { NativeSelect } from '@/components/library/field';
import {
    EmptyState,
    Page,
    PageHeader,
    Pagination,
} from '@/components/library/page';
import { Table, Td, Th } from '@/components/library/table';
import { Label } from '@/components/ui/label';
import { areaLabel, auditLabel } from '@/lib/audit';
import { formatMoment, money } from '@/lib/format';
import admin from '@/routes/admin';
import type { AuditEvent, Paginated } from '@/types';

const nouns: Record<string, string> = {
    users: 'Account',
    titles: 'Title',
    copies: 'Copy',
    loans: 'Loan',
    holds: 'Hold',
    fines: 'Fine',
    member_types: 'Membership type',
    library_closures: 'Closed day',
};

function subjectNoun(type: string): string {
    return nouns[type] ?? type.replace(/_/g, ' ');
}

/** Turn the stored details into a short readable line. Unknown keys are shown as they are. */
function describe(details: Record<string, unknown>): string {
    const parts: string[] = [];

    for (const [key, value] of Object.entries(details)) {
        if (value === null || value === undefined || value === '') continue;
        if (key.endsWith('_minor') && typeof value === 'number') {
            parts.push(
                `${key.replace('_minor', '').replace(/_/g, ' ')} ${money(value)}`,
            );
        } else if (key === 'changes' && typeof value === 'object') {
            parts.push(
                Object.entries(
                    value as Record<string, { from: number; to: number }>,
                )
                    .map(
                        ([field, c]) =>
                            `${field.replace(/_minor$/, '').replace(/_/g, ' ')} ${field.endsWith('_minor') ? `${money(c.from)} to ${money(c.to)}` : `${c.from} to ${c.to}`}`,
                    )
                    .join(', '),
            );
        } else if (Array.isArray(value)) {
            parts.push(`${key.replace(/_/g, ' ')}: ${value.join(', ')}`);
        } else if (typeof value === 'object') {
            parts.push(`${key.replace(/_/g, ' ')}: ${JSON.stringify(value)}`);
        } else {
            parts.push(
                `${key.replace(/_/g, ' ')}: ${String(value as string | number | boolean)}`,
            );
        }
    }

    return parts.join('; ');
}

export default function AuditLog({
    events,
    areas,
    filters,
}: {
    events: Paginated<AuditEvent>;
    areas: string[];
    filters: { area: string | null };
}) {
    return (
        <>
            <Head title="Audit log" />
            <Page>
                <PageHeader
                    title="Audit log"
                    description="Every change to loans, fines, accounts, rules and the catalogue, and every sign-in. Entries can be read but never edited or removed."
                />
                <div className="mt-6 grid max-w-xs gap-1.5">
                    <Label htmlFor="audit-area">Show</Label>
                    <NativeSelect
                        id="audit-area"
                        value={filters.area ?? ''}
                        onChange={(e) =>
                            router.get(
                                admin.audit.url(),
                                { area: e.target.value || undefined },
                                { preserveState: true, replace: true },
                            )
                        }
                    >
                        <option value="">Everything</option>
                        {areas.map((a) => (
                            <option key={a} value={a}>
                                {areaLabel(a)}
                            </option>
                        ))}
                    </NativeSelect>
                </div>
                <div className="mt-8">
                    {events.data.length === 0 ? (
                        <EmptyState title="Nothing recorded yet" />
                    ) : (
                        <Table caption="Audit entries, newest first">
                            <thead>
                                <tr>
                                    <Th className="w-44">When</Th>
                                    <Th>What happened</Th>
                                    <Th>Who</Th>
                                    <Th>Details</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {events.data.map((e) => (
                                    <tr key={e.id}>
                                        <Td className="whitespace-nowrap text-muted-foreground figures max-sm:text-xs">
                                            {formatMoment(e.occurred_at)}
                                        </Td>
                                        <Td>
                                            <p className="font-medium">
                                                {auditLabel(e.action)}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {e.subject ??
                                                    `${subjectNoun(e.subject_type)}${e.subject_id !== null ? ` ${e.subject_id}` : ''}`}
                                            </p>
                                        </Td>
                                        <Td phone="end">
                                            {e.actor ?? (
                                                <span className="text-muted-foreground">
                                                    System
                                                </span>
                                            )}
                                        </Td>
                                        <Td
                                            phone="full"
                                            className="max-w-[38ch] text-xs break-words text-muted-foreground"
                                        >
                                            {describe(e.details)}
                                        </Td>
                                    </tr>
                                ))}
                            </tbody>
                        </Table>
                    )}
                    <Pagination page={events} label="Audit log" />
                </div>
            </Page>
        </>
    );
}
