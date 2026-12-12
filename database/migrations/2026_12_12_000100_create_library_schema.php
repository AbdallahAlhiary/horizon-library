<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The library domain schema.
 *
 * Written in plain PostgreSQL rather than the schema builder because most of
 * the value is in constraints the builder cannot express: CHECKs, partial
 * unique indexes, generated search vectors and deferred constraint triggers.
 * Every invariant the circulation service relies on is also enforced here,
 * so a bug in application code fails loudly instead of corrupting data.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
-- Accounts -----------------------------------------------------------------

CREATE TABLE member_types (
    id                    bigserial PRIMARY KEY,
    code                  varchar(32)  NOT NULL UNIQUE CHECK (code ~ '^[a-z][a-z0-9_]*$'),
    name                  varchar(80)  NOT NULL,
    loan_days             smallint     NOT NULL CHECK (loan_days BETWEEN 1 AND 180),
    max_loans             smallint     NOT NULL CHECK (max_loans BETWEEN 1 AND 100),
    max_renewals          smallint     NOT NULL CHECK (max_renewals BETWEEN 0 AND 20),
    max_holds             smallint     NOT NULL CHECK (max_holds BETWEEN 0 AND 50),
    hold_pickup_days      smallint     NOT NULL CHECK (hold_pickup_days BETWEEN 1 AND 30),
    fine_per_day_minor    integer      NOT NULL CHECK (fine_per_day_minor >= 0),
    fine_cap_minor        integer      NOT NULL CHECK (fine_cap_minor >= 0),
    block_threshold_minor integer      NOT NULL CHECK (block_threshold_minor >= 0),
    created_at            timestamptz  NOT NULL DEFAULT now(),
    updated_at            timestamptz  NOT NULL DEFAULT now()
);

ALTER TABLE users
    ADD COLUMN role           varchar(16) NOT NULL DEFAULT 'member'
        CHECK (role IN ('member', 'librarian', 'admin')),
    ADD COLUMN status         varchar(16) NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'suspended')),
    ADD COLUMN card_number    varchar(16) UNIQUE
        CHECK (card_number ~ '^[0-9]{8,16}$'),
    ADD COLUMN member_type_id bigint REFERENCES member_types (id) ON DELETE RESTRICT,
    ADD CONSTRAINT users_member_fields CHECK (
        (role = 'member' AND card_number IS NOT NULL AND member_type_id IS NOT NULL)
        OR (role <> 'member' AND member_type_id IS NULL)
    );

-- Days the library is closed: due dates and pickup deadlines skip them.
CREATE TABLE library_closures (
    closed_on  date         PRIMARY KEY,
    reason     varchar(120) NOT NULL,
    created_at timestamptz  NOT NULL DEFAULT now()
);

-- Catalogue ----------------------------------------------------------------

CREATE TABLE authors (
    id         bigserial PRIMARY KEY,
    name       varchar(160) NOT NULL,
    sort_name  varchar(160) NOT NULL,
    created_at timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (sort_name, name)
);

CREATE TABLE subjects (
    id   bigserial PRIMARY KEY,
    name varchar(120) NOT NULL UNIQUE
);

CREATE TABLE titles (
    id             bigserial PRIMARY KEY,
    isbn13         char(13) UNIQUE CHECK (isbn13 ~ '^97[89][0-9]{10}$'),
    title          varchar(300) NOT NULL CHECK (length(btrim(title)) > 0),
    subtitle       varchar(300),
    edition        varchar(60),
    publisher      varchar(160),
    published_year smallint CHECK (published_year BETWEEN 1450 AND 2100),
    call_number    varchar(40),
    language       char(2) NOT NULL DEFAULT 'en' CHECK (language ~ '^[a-z]{2}$'),
    summary        text,
    -- Maintained by trigger from title, subtitle, authors and subjects.
    search         tsvector NOT NULL DEFAULT ''::tsvector,
    created_at     timestamptz NOT NULL DEFAULT now(),
    updated_at     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX titles_search_idx ON titles USING gin (search);

CREATE TABLE author_title (
    title_id  bigint   NOT NULL REFERENCES titles (id) ON DELETE CASCADE,
    author_id bigint   NOT NULL REFERENCES authors (id) ON DELETE RESTRICT,
    position  smallint NOT NULL CHECK (position >= 1),
    PRIMARY KEY (title_id, author_id),
    UNIQUE (title_id, position)
);
CREATE INDEX author_title_author_idx ON author_title (author_id);

CREATE TABLE subject_title (
    title_id   bigint NOT NULL REFERENCES titles (id) ON DELETE CASCADE,
    subject_id bigint NOT NULL REFERENCES subjects (id) ON DELETE RESTRICT,
    PRIMARY KEY (title_id, subject_id)
);
CREATE INDEX subject_title_subject_idx ON subject_title (subject_id);

CREATE TABLE copies (
    id         bigserial PRIMARY KEY,
    title_id   bigint      NOT NULL REFERENCES titles (id) ON DELETE RESTRICT,
    barcode    varchar(20) NOT NULL UNIQUE CHECK (barcode ~ '^[A-Z0-9-]{4,20}$'),
    location   varchar(60) NOT NULL,
    status     varchar(16) NOT NULL DEFAULT 'available'
        CHECK (status IN ('available', 'on_loan', 'on_hold_shelf', 'in_repair', 'lost', 'withdrawn')),
    note       varchar(240),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX copies_title_status_idx ON copies (title_id, status);

-- Circulation --------------------------------------------------------------

CREATE TABLE loans (
    id                 bigserial PRIMARY KEY,
    copy_id            bigint      NOT NULL REFERENCES copies (id) ON DELETE RESTRICT,
    member_id          bigint      NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
    issued_by          bigint      NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
    loaned_at          timestamptz NOT NULL,
    due_on             date        NOT NULL,
    renewals           smallint    NOT NULL DEFAULT 0 CHECK (renewals >= 0),
    -- Fine rules are copied at checkout so later rule changes never rewrite history.
    fine_per_day_minor integer     NOT NULL CHECK (fine_per_day_minor >= 0),
    fine_cap_minor     integer     NOT NULL CHECK (fine_cap_minor >= 0),
    returned_at        timestamptz,
    returned_by        bigint      REFERENCES users (id) ON DELETE RESTRICT,
    override_reason    varchar(240),
    created_at         timestamptz NOT NULL DEFAULT now(),
    updated_at         timestamptz NOT NULL DEFAULT now(),
    CHECK (due_on >= (loaned_at AT TIME ZONE 'UTC')::date - 1),
    CHECK (returned_at IS NULL OR returned_at >= loaned_at),
    CHECK ((returned_at IS NULL) = (returned_by IS NULL))
);
-- At most one open loan per copy.
CREATE UNIQUE INDEX loans_one_open_per_copy ON loans (copy_id) WHERE returned_at IS NULL;
CREATE INDEX loans_member_open_idx ON loans (member_id) WHERE returned_at IS NULL;
CREATE INDEX loans_due_open_idx ON loans (due_on) WHERE returned_at IS NULL;
CREATE INDEX loans_member_idx ON loans (member_id, loaned_at DESC);

CREATE TABLE holds (
    id           bigserial PRIMARY KEY,
    title_id     bigint      NOT NULL REFERENCES titles (id) ON DELETE RESTRICT,
    member_id    bigint      NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
    status       varchar(16) NOT NULL DEFAULT 'waiting'
        CHECK (status IN ('waiting', 'ready', 'fulfilled', 'cancelled', 'expired')),
    placed_at    timestamptz NOT NULL DEFAULT now(),
    copy_id      bigint      REFERENCES copies (id) ON DELETE RESTRICT,
    ready_at     timestamptz,
    expires_at   timestamptz,
    loan_id      bigint      UNIQUE REFERENCES loans (id) ON DELETE RESTRICT,
    closed_at    timestamptz,
    created_at   timestamptz NOT NULL DEFAULT now(),
    updated_at   timestamptz NOT NULL DEFAULT now(),
    -- Each state carries exactly the fields that state needs.
    CHECK (status <> 'waiting'   OR (copy_id IS NULL AND ready_at IS NULL AND expires_at IS NULL AND closed_at IS NULL)),
    CHECK (status <> 'ready'     OR (copy_id IS NOT NULL AND ready_at IS NOT NULL AND expires_at > ready_at AND closed_at IS NULL)),
    CHECK (status <> 'fulfilled' OR (loan_id IS NOT NULL AND closed_at IS NOT NULL)),
    CHECK (status NOT IN ('cancelled', 'expired') OR closed_at IS NOT NULL)
);
-- One open hold per member and title.
CREATE UNIQUE INDEX holds_one_open_per_member_title ON holds (member_id, title_id)
    WHERE status IN ('waiting', 'ready');
-- A copy on the hold shelf belongs to exactly one hold.
CREATE UNIQUE INDEX holds_one_ready_per_copy ON holds (copy_id) WHERE status = 'ready';
-- Queue order: first come, first served.
CREATE INDEX holds_queue_idx ON holds (title_id, placed_at, id) WHERE status = 'waiting';
CREATE INDEX holds_ready_expiry_idx ON holds (expires_at) WHERE status = 'ready';

-- Money (Jordanian dinar, stored in fils: 1 JOD = 1000 fils) ----------------

CREATE TABLE fines (
    id           bigserial PRIMARY KEY,
    loan_id      bigint      NOT NULL UNIQUE REFERENCES loans (id) ON DELETE RESTRICT,
    member_id    bigint      NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
    amount_minor integer     NOT NULL CHECK (amount_minor > 0),
    days_overdue integer     NOT NULL CHECK (days_overdue > 0),
    assessed_at  timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX fines_member_idx ON fines (member_id);

-- Payments and waivers reduce a fine. Rows are never edited or deleted.
CREATE TABLE fine_settlements (
    id           bigserial PRIMARY KEY,
    fine_id      bigint      NOT NULL REFERENCES fines (id) ON DELETE RESTRICT,
    kind         varchar(8)  NOT NULL CHECK (kind IN ('payment', 'waiver')),
    amount_minor integer     NOT NULL CHECK (amount_minor > 0),
    recorded_by  bigint      NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
    note         varchar(240),
    recorded_at  timestamptz NOT NULL DEFAULT now(),
    CHECK (kind <> 'waiver' OR length(btrim(coalesce(note, ''))) > 0)
);
CREATE INDEX fine_settlements_fine_idx ON fine_settlements (fine_id);

-- Notices and audit --------------------------------------------------------

CREATE TABLE notices (
    id         bigserial PRIMARY KEY,
    user_id    bigint       NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    kind       varchar(24)  NOT NULL
        CHECK (kind IN ('due_soon', 'overdue', 'hold_ready', 'hold_expired', 'fine_assessed')),
    body       varchar(500) NOT NULL,
    -- Stable key so the scheduler can run any number of times without duplicates.
    dedupe_key varchar(120) NOT NULL,
    read_at    timestamptz,
    created_at timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (user_id, dedupe_key)
);
CREATE INDEX notices_unread_idx ON notices (user_id, created_at DESC) WHERE read_at IS NULL;

CREATE TABLE audit_events (
    id           bigserial PRIMARY KEY,
    actor_id     bigint      REFERENCES users (id) ON DELETE RESTRICT,
    action       varchar(48) NOT NULL,
    subject_type varchar(24) NOT NULL,
    subject_id   bigint,
    details      jsonb       NOT NULL DEFAULT '{}'::jsonb,
    occurred_at  timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX audit_events_subject_idx ON audit_events (subject_type, subject_id, occurred_at DESC);
CREATE INDEX audit_events_actor_idx ON audit_events (actor_id, occurred_at DESC);

-- Bookkeeping for scheduled maintenance (see ADR 0004).
CREATE TABLE maintenance_runs (
    task        varchar(48) PRIMARY KEY,
    last_run_at timestamptz NOT NULL
);

-- Triggers ------------------------------------------------------------------

-- Search vector: title and subtitle weigh most, then authors, then subjects.
CREATE OR REPLACE FUNCTION titles_refresh_search(p_title_id bigint) RETURNS void LANGUAGE sql AS $$
    UPDATE titles t SET search =
        setweight(to_tsvector('simple', coalesce(t.title, '') || ' ' || coalesce(t.subtitle, '')), 'A') ||
        setweight(to_tsvector('simple', coalesce((
            SELECT string_agg(a.name, ' ') FROM author_title at JOIN authors a ON a.id = at.author_id
            WHERE at.title_id = t.id), '')), 'B') ||
        setweight(to_tsvector('simple', coalesce(t.isbn13, '') || ' ' || coalesce(t.publisher, '')), 'C') ||
        setweight(to_tsvector('simple', coalesce((
            SELECT string_agg(s.name, ' ') FROM subject_title st JOIN subjects s ON s.id = st.subject_id
            WHERE st.title_id = t.id), '')), 'D')
    WHERE t.id = p_title_id;
$$;

CREATE OR REPLACE FUNCTION titles_search_trigger() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_TABLE_NAME = 'titles' THEN
        PERFORM titles_refresh_search(NEW.id);
    ELSIF TG_OP = 'DELETE' THEN
        PERFORM titles_refresh_search(OLD.title_id);
    ELSE
        PERFORM titles_refresh_search(NEW.title_id);
    END IF;
    RETURN NULL;
END;
$$;

CREATE TRIGGER titles_search_after_write AFTER INSERT OR UPDATE OF title, subtitle, isbn13, publisher ON titles
    FOR EACH ROW EXECUTE FUNCTION titles_search_trigger();
CREATE TRIGGER author_title_search AFTER INSERT OR UPDATE OR DELETE ON author_title
    FOR EACH ROW EXECUTE FUNCTION titles_search_trigger();
CREATE TRIGGER subject_title_search AFTER INSERT OR UPDATE OR DELETE ON subject_title
    FOR EACH ROW EXECUTE FUNCTION titles_search_trigger();

-- A copy's status must agree with the loans and holds that reference it.
-- Checked at commit, so a transaction may update the rows in any order.
CREATE OR REPLACE FUNCTION copies_check_consistency(p_copy_id bigint) RETURNS void LANGUAGE plpgsql AS $$
DECLARE
    v_status    text;
    v_open_loan boolean;
    v_ready     boolean;
BEGIN
    SELECT status INTO v_status FROM copies WHERE id = p_copy_id;
    IF NOT FOUND THEN
        RETURN;
    END IF;
    SELECT EXISTS (SELECT 1 FROM loans WHERE copy_id = p_copy_id AND returned_at IS NULL) INTO v_open_loan;
    SELECT EXISTS (SELECT 1 FROM holds WHERE copy_id = p_copy_id AND status = 'ready') INTO v_ready;

    IF (v_status = 'on_loan') <> v_open_loan THEN
        RAISE EXCEPTION 'copy % has status % but open loan = %', p_copy_id, v_status, v_open_loan
            USING ERRCODE = 'integrity_constraint_violation';
    END IF;
    IF (v_status = 'on_hold_shelf') <> v_ready THEN
        RAISE EXCEPTION 'copy % has status % but ready hold = %', p_copy_id, v_status, v_ready
            USING ERRCODE = 'integrity_constraint_violation';
    END IF;
END;
$$;

CREATE OR REPLACE FUNCTION copies_consistency_trigger() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_TABLE_NAME = 'copies' THEN
        PERFORM copies_check_consistency(NEW.id);
    ELSIF TG_TABLE_NAME = 'loans' THEN
        PERFORM copies_check_consistency(NEW.copy_id);
        IF TG_OP = 'UPDATE' AND OLD.copy_id <> NEW.copy_id THEN
            PERFORM copies_check_consistency(OLD.copy_id);
        END IF;
    ELSIF TG_TABLE_NAME = 'holds' THEN
        IF NEW.copy_id IS NOT NULL THEN
            PERFORM copies_check_consistency(NEW.copy_id);
        END IF;
        IF TG_OP = 'UPDATE' AND OLD.copy_id IS NOT NULL AND OLD.copy_id IS DISTINCT FROM NEW.copy_id THEN
            PERFORM copies_check_consistency(OLD.copy_id);
        END IF;
    END IF;
    RETURN NULL;
END;
$$;

CREATE CONSTRAINT TRIGGER copies_consistent AFTER INSERT OR UPDATE ON copies
    DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION copies_consistency_trigger();
CREATE CONSTRAINT TRIGGER loans_copy_consistent AFTER INSERT OR UPDATE ON loans
    DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION copies_consistency_trigger();
CREATE CONSTRAINT TRIGGER holds_copy_consistent AFTER INSERT OR UPDATE ON holds
    DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION copies_consistency_trigger();

-- A copy on loan or on the hold shelf cannot be moved to another title.
CREATE OR REPLACE FUNCTION copies_title_change_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.title_id <> OLD.title_id AND OLD.status IN ('on_loan', 'on_hold_shelf') THEN
        RAISE EXCEPTION 'copy % is in circulation and cannot change title', OLD.id
            USING ERRCODE = 'integrity_constraint_violation';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER copies_title_change BEFORE UPDATE OF title_id ON copies
    FOR EACH ROW EXECUTE FUNCTION copies_title_change_guard();

-- Settlements may never exceed the fine.
CREATE OR REPLACE FUNCTION fine_settlements_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
    v_amount  integer;
    v_settled bigint;
BEGIN
    SELECT amount_minor INTO v_amount FROM fines WHERE id = NEW.fine_id FOR UPDATE;
    SELECT coalesce(sum(amount_minor), 0) INTO v_settled FROM fine_settlements WHERE fine_id = NEW.fine_id;
    IF v_settled + NEW.amount_minor > v_amount THEN
        RAISE EXCEPTION 'settlement of % exceeds the % outstanding on fine %',
            NEW.amount_minor, v_amount - v_settled, NEW.fine_id
            USING ERRCODE = 'check_violation';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER fine_settlements_within_amount BEFORE INSERT ON fine_settlements
    FOR EACH ROW EXECUTE FUNCTION fine_settlements_guard();

-- Financial and audit history is append-only.
CREATE OR REPLACE FUNCTION reject_history_change() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION '% is append-only', TG_TABLE_NAME USING ERRCODE = 'insufficient_privilege';
END;
$$;
CREATE TRIGGER fines_append_only BEFORE UPDATE OR DELETE ON fines
    FOR EACH ROW EXECUTE FUNCTION reject_history_change();
CREATE TRIGGER fine_settlements_append_only BEFORE UPDATE OR DELETE ON fine_settlements
    FOR EACH ROW EXECUTE FUNCTION reject_history_change();
CREATE TRIGGER audit_events_append_only BEFORE UPDATE OR DELETE ON audit_events
    FOR EACH ROW EXECUTE FUNCTION reject_history_change();

-- There must always be at least one active administrator.
CREATE OR REPLACE FUNCTION users_keep_an_admin() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM users WHERE role = 'admin' AND status = 'active')
       AND EXISTS (SELECT 1 FROM users) THEN
        RAISE EXCEPTION 'at least one active administrator is required'
            USING ERRCODE = 'integrity_constraint_violation';
    END IF;
    RETURN NULL;
END;
$$;
CREATE CONSTRAINT TRIGGER users_admin_remains AFTER UPDATE OF role, status OR DELETE ON users
    DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION users_keep_an_admin();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS users_admin_remains ON users;
DROP FUNCTION IF EXISTS users_keep_an_admin();
DROP TABLE IF EXISTS maintenance_runs, audit_events, notices, fine_settlements, fines, holds, loans,
    copies, subject_title, author_title, titles, subjects, authors, library_closures CASCADE;
DROP FUNCTION IF EXISTS reject_history_change(), fine_settlements_guard(), copies_title_change_guard(),
    copies_consistency_trigger(), copies_check_consistency(bigint), titles_search_trigger(),
    titles_refresh_search(bigint);
ALTER TABLE users DROP CONSTRAINT IF EXISTS users_member_fields,
    DROP COLUMN IF EXISTS member_type_id, DROP COLUMN IF EXISTS card_number,
    DROP COLUMN IF EXISTS status, DROP COLUMN IF EXISTS role;
DROP TABLE IF EXISTS member_types;
SQL);
    }
};
