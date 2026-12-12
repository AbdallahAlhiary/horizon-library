export type Role = 'member' | 'librarian' | 'admin';

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
    links: { url: string | null; label: string; active: boolean }[];
};

export type Availability = {
    state: 'available' | 'holdable' | 'unavailable';
    available: number;
    total: number;
    waiting: number;
};

export type TitleSummary = {
    id: number;
    title: string;
    subtitle: string | null;
    authors: string[];
    published_year: number | null;
    publisher: string | null;
    call_number: string | null;
    subjects: string[];
    availability: Availability;
};

export type CopyStatus =
    | 'available'
    | 'on_loan'
    | 'on_hold_shelf'
    | 'in_repair'
    | 'lost'
    | 'withdrawn';

export type Copy = {
    id: number;
    barcode: string;
    location: string;
    status: CopyStatus;
    status_label: string;
    note?: string | null;
    due_on?: string | null;
    borrower?: { id: number; name: string } | null;
};

export type TitleDetail = TitleSummary & {
    isbn13: string | null;
    edition: string | null;
    language: string;
    summary: string | null;
    copies: Copy[];
};

export type BookRef = { id: number; title: string; authors: string[] };

export type Loan = {
    id: number;
    title: BookRef;
    barcode: string;
    loaned_at: string;
    due_on: string;
    returned_at: string | null;
    renewals: number;
    days_overdue: number | null;
    accruing_minor: number | null;
    override_reason: string | null;
    renew_refusal?: string | null;
};

export type HoldStatus =
    | 'waiting'
    | 'ready'
    | 'fulfilled'
    | 'cancelled'
    | 'expired';

export type Hold = {
    id: number;
    status: HoldStatus;
    title: BookRef;
    member: { id: number; name: string; card_number: string | null };
    placed_at: string;
    position: number | null;
    ready_at: string | null;
    expires_at: string | null;
    barcode: string | null;
    closed_at: string | null;
};

export type Settlement = {
    id: number;
    kind: 'payment' | 'waiver';
    amount_minor: number;
    note: string | null;
    recorded_at: string;
    recorded_by: string | null;
};

export type Fine = {
    id: number;
    amount_minor: number;
    outstanding_minor: number;
    days_overdue: number;
    assessed_at: string;
    title: string;
    settlements: Settlement[];
};

export type Notice = {
    id: number;
    kind:
        | 'due_soon'
        | 'overdue'
        | 'hold_ready'
        | 'hold_expired'
        | 'hold_cancelled'
        | 'fine_assessed';
    body: string;
    read: boolean;
    created_at: string;
};

export type Block = { reason: string; message: string };

export type Standing = {
    loans: number;
    max_loans: number | null;
    overdue: number;
    holds: number;
    max_holds: number | null;
    owed_minor: number;
    block_threshold_minor: number | null;
    blocks: Block[];
};

export type MemberSummary = {
    id: number;
    name: string;
    email: string;
    card_number: string | null;
    status: 'active' | 'suspended';
    member_type: string | null;
};

export type MemberRecord = MemberSummary & {
    standing: Standing;
    loans: Loan[];
    holds: Hold[];
    fines: Fine[];
};

export type AuditEvent = {
    id: number;
    action: string;
    actor: string | null;
    subject_type: string;
    subject_id: number | null;
    details: Record<string, unknown>;
    occurred_at: string;
    subject?: string | null;
};

export type RuleFlash = { reason: string; overridable: boolean } | null;

export type CheckinFlash = {
    loan_id: number;
    title: string;
    barcode: string;
    member: { id: number; name: string };
    days_overdue: number;
    fine: string | null;
    hold_for: { id: number; name: string; card_number: string | null } | null;
};
