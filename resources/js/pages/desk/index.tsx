import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowDownToLine, ArrowUpFromLine, CornerDownLeft } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Field, Textarea } from '@/components/library/field';
import {
    accruingOn,
    FinesList,
    HoldsList,
    LoansTable,
    StandingSummary,
} from '@/components/library/member-sections';
import { Page, PageHeader, Section } from '@/components/library/page';
import { RuleNotice } from '@/components/library/rule-notice';
import { StateText } from '@/components/library/state-text';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    formatDay,
    formatMoment,
    plural,
    todayInLibrary,
    ruleError,
} from '@/lib/format';
import { useDeskFocus } from '@/hooks/use-desk-focus';
import { cn } from '@/lib/utils';
import { desk as deskRoute, holdShelf, overdue } from '@/routes';
import desk from '@/routes/desk';
import members from '@/routes/members';
import type { CheckinFlash, MemberRecord, MemberSummary } from '@/types';

type Activity = {
    id: number;
    kind: 'issued' | 'returned';
    title: string;
    barcode: string;
    member: { id: number; name: string };
    at: string;
};

type Props = {
    find: string;
    member: MemberRecord | null;
    matches: MemberSummary[];
    activity: Activity[];
    queues: { hold_shelf: number; overdue: number };
};

/** One scan field: big, always labelled, and focus comes back to it after every action. */
function ScanField({
    id,
    label,
    value,
    onChange,
    inputRef,
    error,
    autoFocus,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    inputRef: React.RefObject<HTMLInputElement | null>;
    error?: string;
    autoFocus?: boolean;
}) {
    useDeskFocus(inputRef, autoFocus === true);

    return (
        <div className="grid gap-1.5">
            <label htmlFor={id} className="text-sm font-medium">
                {label}
            </label>
            <div className="relative">
                <input
                    ref={inputRef}
                    id={id}
                    value={value}
                    onChange={(e) => onChange(e.target.value.toUpperCase())}
                    autoComplete="off"
                    autoCapitalize="characters"
                    spellCheck={false}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? `${id}-error` : undefined}
                    className="h-12 w-full rounded-md border border-input bg-card pr-12 pl-4 text-lg font-medium code-id shadow-xs outline-none placeholder:font-normal placeholder:text-muted-foreground/60 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                />
                <CornerDownLeft
                    aria-hidden="true"
                    className="pointer-events-none absolute top-1/2 right-4 size-4 -translate-y-1/2 text-muted-foreground"
                />
            </div>
            {error && (
                <p
                    id={`${id}-error`}
                    className="text-sm font-medium text-destructive"
                >
                    {error}
                </p>
            )}
        </div>
    );
}

function LendForm({
    member,
    onLent,
}: {
    member: MemberRecord;
    onLent: (added: number[]) => void;
}) {
    const { rule } = usePage().props;
    const scan = useRef<HTMLInputElement>(null);
    const form = useForm({
        member_id: member.id,
        barcode: '',
        override_reason: '',
    });
    const [overriding, setOverriding] = useState(false);
    const canOverride = rule?.overridable && ruleError(form.errors);
    const suspended = member.status === 'suspended';

    useEffect(() => {
        form.setData('member_id', member.id);
        setOverriding(false);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [member.id]);

    const submit = () => {
        const previous = member.loans.map((l) => l.id);
        form.post(desk.checkout.url(), {
            preserveScroll: true,
            onSuccess: (page) => {
                form.reset('barcode', 'override_reason');
                setOverriding(false);
                const now =
                    (page.props.member as MemberRecord | null)?.loans ?? [];
                onLent(
                    now.map((l) => l.id).filter((id) => !previous.includes(id)),
                );
            },
            onFinish: () => scan.current?.focus(),
        });
    };

    return (
        <form
            className="grid gap-3"
            onSubmit={(e) => {
                e.preventDefault();
                submit();
            }}
        >
            <ScanField
                id="lend-barcode"
                label={`Lend to ${member.name.split(' ')[0]}: scan or type the item barcode`}
                value={form.data.barcode}
                onChange={(v) => form.setData('barcode', v)}
                inputRef={scan}
                error={form.errors.barcode}
                autoFocus
            />
            <RuleNotice
                message={ruleError(form.errors)}
                tone={canOverride ? 'warning' : 'error'}
            >
                {canOverride && !overriding && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setOverriding(true)}
                    >
                        Lend anyway with a reason
                    </Button>
                )}
                {canOverride && overriding && (
                    <Field
                        label="Why is this loan allowed?"
                        error={form.errors.override_reason}
                        hint="Recorded on the loan and in the audit log."
                    >
                        {(props) => (
                            <Textarea
                                {...props}
                                autoFocus
                                rows={2}
                                value={form.data.override_reason}
                                onChange={(e) =>
                                    form.setData(
                                        'override_reason',
                                        e.target.value,
                                    )
                                }
                                placeholder="For example: paid at the desk today, receipt 2291"
                            />
                        )}
                    </Field>
                )}
            </RuleNotice>
            <div className="flex items-center gap-3">
                <Button
                    type="submit"
                    size="lg"
                    disabled={form.processing || suspended}
                >
                    {form.processing ? (
                        <Spinner />
                    ) : (
                        <ArrowUpFromLine aria-hidden="true" />
                    )}
                    {overriding ? 'Lend with override' : 'Lend item'}
                </Button>
                {suspended && (
                    <p className="text-sm text-overdue">
                        This account is suspended. Reactivate it from the member
                        record to lend.
                    </p>
                )}
            </div>
        </form>
    );
}

function ReturnForm({
    onResult,
}: {
    onResult: (result: CheckinFlash | null) => void;
}) {
    const scan = useRef<HTMLInputElement>(null);
    const form = useForm({ barcode: '' });

    return (
        <form
            className="grid gap-3"
            onSubmit={(e) => {
                e.preventDefault();
                onResult(null);
                form.post(desk.checkin.url(), {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: (page) => {
                        form.reset();
                        onResult(
                            (page.flash as { checkin?: CheckinFlash })
                                .checkin ?? null,
                        );
                    },
                    onFinish: () => scan.current?.focus(),
                });
            }}
        >
            <ScanField
                id="return-barcode"
                label="Scan or type the barcode of a returned item"
                value={form.data.barcode}
                onChange={(v) => form.setData('barcode', v)}
                inputRef={scan}
                error={form.errors.barcode}
            />
            <RuleNotice message={ruleError(form.errors)} />
            <Button
                type="submit"
                size="lg"
                variant="outline"
                disabled={form.processing}
                className="justify-self-start"
            >
                {form.processing ? (
                    <Spinner />
                ) : (
                    <ArrowDownToLine aria-hidden="true" />
                )}
                Take back item
            </Button>
        </form>
    );
}

/** What just came back and where it goes next. Holds take priority: say so loudly. */
function ReturnReceipt({ result }: { result: CheckinFlash }) {
    return (
        <div
            role="status"
            className={cn(
                'just-changed rounded-lg border px-4 py-3',
                result.hold_for ? 'border-primary/40 bg-info-soft' : 'bg-card',
            )}
        >
            <p className="text-sm">
                <span className="font-book text-[1.05rem] font-medium">
                    {result.title}
                </span>{' '}
                <span className="code-id text-muted-foreground">
                    {result.barcode}
                </span>
            </p>
            <p className="text-sm text-muted-foreground">
                Returned by{' '}
                <Link
                    href={deskRoute.url({
                        query: { member: result.member.id },
                    })}
                    className="font-medium text-foreground hover:underline"
                >
                    {result.member.name}
                </Link>
                {result.days_overdue > 0
                    ? `, ${plural(result.days_overdue, 'day')} late.`
                    : ', on time.'}
                {result.fine && (
                    <span className="font-medium text-overdue">
                        {' '}
                        Fine added: {result.fine}.
                    </span>
                )}
            </p>
            <p className="mt-2 text-sm font-semibold">
                {result.hold_for ? (
                    <>
                        Put it on the hold shelf for {result.hold_for.name}
                        {result.hold_for.card_number && (
                            <span className="font-normal code-id text-muted-foreground">
                                {' '}
                                card {result.hold_for.card_number}
                            </span>
                        )}
                        .
                    </>
                ) : (
                    'It can go back on the shelf.'
                )}
            </p>
        </div>
    );
}

function MemberPanel({
    member,
    highlight,
    onLent,
}: {
    member: MemberRecord;
    highlight: number[];
    onLent: (added: number[]) => void;
}) {
    const { auth } = usePage().props;

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 className="text-xl font-semibold tracking-[-0.01em]">
                        {member.name}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        <span className="code-id">
                            Card {member.card_number}
                        </span>
                        , {member.member_type} member
                        {member.status === 'suspended' && (
                            <StateText tone="overdue" className="ml-2">
                                Suspended
                            </StateText>
                        )}
                    </p>
                </div>
                <div className="flex gap-2">
                    <Button asChild variant="ghost" size="sm">
                        <Link href={members.show(member.id)}>Full record</Link>
                    </Button>
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => router.get(deskRoute.url())}
                    >
                        Next member
                    </Button>
                </div>
            </div>

            <StandingSummary standing={member.standing} />
            {member.standing.blocks.length > 0 && (
                <RuleNotice
                    tone="warning"
                    message="Lending is blocked for now."
                >
                    <ul className="list-disc pl-4 text-sm">
                        {member.standing.blocks.map((b) => (
                            <li key={b.reason}>{b.message}</li>
                        ))}
                    </ul>
                    <p className="text-sm text-muted-foreground">
                        You can still lend with a written reason. Returns and
                        payments are always allowed.
                    </p>
                </RuleNotice>
            )}

            <LendForm member={member} onLent={onLent} />

            <Section title={`On loan (${member.loans.length})`} id="loans">
                <LoansTable
                    loans={member.loans}
                    mode="staff"
                    highlight={highlight}
                />
            </Section>
            {member.holds.length > 0 && (
                <Section title={`Holds (${member.holds.length})`} id="holds">
                    <HoldsList holds={member.holds} mode="staff" />
                </Section>
            )}
            {member.fines.some((f) => f.outstanding_minor > 0) && (
                <Section title="Fines to settle" id="fines">
                    <FinesList
                        fines={member.fines.filter(
                            (f) => f.outstanding_minor > 0,
                        )}
                        mode="staff"
                        isAdmin={auth.user.role === 'admin'}
                        accruingMinor={accruingOn(member.loans)}
                    />
                </Section>
            )}
        </div>
    );
}

function FindMember({
    find,
    matches,
}: {
    find: string;
    matches: MemberSummary[];
}) {
    const [value, setValue] = useState(find);
    const findInput = useRef<HTMLInputElement>(null);
    useDeskFocus(findInput);

    return (
        <div className="space-y-4">
            <form
                role="search"
                className="grid gap-1.5"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (value.trim())
                        router.get(
                            deskRoute.url({ query: { find: value.trim() } }),
                        );
                }}
            >
                <label htmlFor="desk-find" className="text-sm font-medium">
                    Scan a library card, or type a name or email
                </label>
                <div className="flex gap-2">
                    <input
                        id="desk-find"
                        value={value}
                        ref={findInput}
                        onChange={(e) => setValue(e.target.value)}
                        autoComplete="off"
                        className="h-12 w-full rounded-md border border-input bg-card px-4 text-lg code-id shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                    <Button type="submit" size="lg" className="h-12">
                        Find
                    </Button>
                </div>
            </form>
            {find !== '' && (
                <div aria-live="polite">
                    {matches.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No member matches “{find}”. Check the card number,
                            or{' '}
                            <Link
                                href={members.create()}
                                className="font-medium text-primary hover:underline"
                            >
                                register a new member
                            </Link>
                            .
                        </p>
                    ) : (
                        <ul
                            className="divide-y rounded-lg border bg-card"
                            aria-label="Matching members"
                        >
                            {matches.map((m) => (
                                <li key={m.id}>
                                    <Link
                                        href={deskRoute.url({
                                            query: { member: m.id },
                                        })}
                                        className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-accent"
                                    >
                                        <span>
                                            <span className="font-medium">
                                                {m.name}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {m.email}
                                            </span>
                                        </span>
                                        <span className="text-sm code-id text-muted-foreground">
                                            {m.card_number}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </div>
    );
}

export default function Desk({
    find,
    member,
    matches,
    activity,
    queues,
}: Props) {
    const [highlight, setHighlight] = useState<number[]>([]);
    const [receipt, setReceipt] = useState<CheckinFlash | null>(null);
    const today = todayInLibrary();

    return (
        <>
            <Head title={member ? `${member.name} at the desk` : 'Desk'} />
            <Page>
                <PageHeader
                    title="Desk"
                    description={formatDay(today, true)}
                    actions={
                        <nav
                            aria-label="Waiting at the desk"
                            className="flex gap-2 text-sm"
                        >
                            <Link
                                href={holdShelf()}
                                className="rounded-md border bg-card px-3 py-1.5 hover:bg-accent"
                            >
                                <span className="font-semibold figures">
                                    {queues.hold_shelf}
                                </span>{' '}
                                on the hold shelf
                            </Link>
                            <Link
                                href={overdue()}
                                className={cn(
                                    'rounded-md border bg-card px-3 py-1.5 hover:bg-accent',
                                    queues.overdue > 0 && 'border-overdue/40',
                                )}
                            >
                                <span
                                    className={cn(
                                        'font-semibold figures',
                                        queues.overdue > 0 && 'text-overdue',
                                    )}
                                >
                                    {queues.overdue}
                                </span>{' '}
                                overdue
                            </Link>
                        </nav>
                    }
                />

                <div className="mt-8 grid gap-10 min-[1400px]:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="min-w-0">
                        {member ? (
                            <MemberPanel
                                key={member.id}
                                member={member}
                                highlight={highlight}
                                onLent={setHighlight}
                            />
                        ) : (
                            <Section
                                title="Lend"
                                description="Start with the member's card."
                                id="lend"
                            >
                                <FindMember find={find} matches={matches} />
                            </Section>
                        )}
                    </div>

                    <aside
                        className="order-first grid gap-8 border-b pb-8 min-[1400px]:order-none min-[1400px]:block min-[1400px]:space-y-8 min-[1400px]:border-b-0 min-[1400px]:border-l min-[1400px]:pb-0 min-[1400px]:pl-8 md:grid-cols-2"
                        aria-label="Returns and today's activity"
                    >
                        <Section
                            title="Return"
                            description="No card needed. Holds are filled automatically."
                            id="return"
                        >
                            <ReturnForm onResult={setReceipt} />
                            {receipt && <ReturnReceipt result={receipt} />}
                        </Section>

                        <Section title="Today at this library" id="activity">
                            {activity.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Nothing lent or returned yet today.
                                </p>
                            ) : (
                                <ol className="space-y-3">
                                    {activity.map((a) => (
                                        <li
                                            key={`${a.kind}-${a.id}`}
                                            className="grid grid-cols-[3.25rem_1fr] gap-2 text-sm"
                                        >
                                            <span className="text-muted-foreground figures">
                                                {formatMoment(a.at, 'time')}
                                            </span>
                                            <span className="min-w-0">
                                                <span className="font-medium">
                                                    {a.kind === 'issued'
                                                        ? 'Lent'
                                                        : 'Returned'}
                                                </span>{' '}
                                                <span className="font-book">
                                                    {a.title}
                                                </span>
                                                <span className="block truncate text-xs text-muted-foreground">
                                                    {a.kind === 'issued'
                                                        ? 'to'
                                                        : 'from'}{' '}
                                                    <Link
                                                        href={deskRoute.url({
                                                            query: {
                                                                member: a.member
                                                                    .id,
                                                            },
                                                        })}
                                                        className="hover:underline"
                                                    >
                                                        {a.member.name}
                                                    </Link>
                                                </span>
                                            </span>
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
