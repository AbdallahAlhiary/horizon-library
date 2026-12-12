/**
 * Dates, money and counts as the library writes them. Every date is shown in
 * the library's time zone, whatever the reader's device is set to.
 */

let libraryZone = 'Asia/Amman';
let currency = { code: 'JOD', minorUnits: 3 };

export function configureFormatting(
    zone: string,
    code: string,
    minorUnits: number,
): void {
    libraryZone = zone;
    currency = { code, minorUnits };
}

/** A calendar date like "2026-03-16" kept as a date, not a moment. */
function parseDay(day: string): Date {
    const [y, m, d] = day.split('-').map(Number);

    return new Date(Date.UTC(y, m - 1, d, 12));
}

export function todayInLibrary(now: Date = new Date()): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: libraryZone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(now);
}

/** Whole days from today to the given day; negative when it has passed. */
export function daysFromToday(day: string, now: Date = new Date()): number {
    return Math.round(
        (parseDay(day).getTime() - parseDay(todayInLibrary(now)).getTime()) /
            86_400_000,
    );
}

export function formatDay(day: string, withYear = false): string {
    return new Intl.DateTimeFormat('en-GB', {
        timeZone: 'UTC',
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        ...(withYear ? { year: 'numeric' } : {}),
    }).format(parseDay(day));
}

export function formatMoment(
    at: string,
    style: 'date' | 'datetime' | 'time' = 'datetime',
): string {
    const options: Intl.DateTimeFormatOptions =
        style === 'time'
            ? { hour: '2-digit', minute: '2-digit' }
            : style === 'date'
              ? { day: 'numeric', month: 'short', year: 'numeric' }
              : {
                    day: 'numeric',
                    month: 'short',
                    year: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit',
                };

    return new Intl.DateTimeFormat('en-GB', {
        timeZone: libraryZone,
        ...options,
    }).format(new Date(at));
}

/** The day part of a moment, in the library's zone, as YYYY-MM-DD. */
export function dayOf(at: string): string {
    return todayInLibrary(new Date(at));
}

export function money(minor: number): string {
    const value = (Math.abs(minor) / 10 ** currency.minorUnits).toFixed(
        currency.minorUnits,
    );

    return `${minor < 0 ? '-' : ''}${currency.code} ${value}`;
}

/** Minor units as the plain decimal a form field takes, e.g. 1600 -> "1.600". */
export function decimal(minor: number): string {
    return (minor / 10 ** currency.minorUnits).toFixed(currency.minorUnits);
}

export function plural(count: number, one: string, many = `${one}s`): string {
    return `${count} ${count === 1 ? one : many}`;
}

export function authorsLine(authors: string[]): string {
    if (authors.length <= 2) {
        return authors.join(' and ');
    }

    return `${authors.slice(0, -1).join(', ')} and ${authors.at(-1)}`;
}

export type DueState = 'overdue' | 'today' | 'soon' | 'later';

export function dueState(due: string, soonDays = 3): DueState {
    const days = daysFromToday(due);

    if (days < 0) return 'overdue';
    if (days === 0) return 'today';
    if (days <= soonDays) return 'soon';

    return 'later';
}

export function dueLabel(due: string): string {
    const days = daysFromToday(due);

    if (days < 0) return `${plural(-days, 'day')} overdue`;
    if (days === 0) return 'Due today';
    if (days === 1) return 'Due tomorrow';

    return `Due in ${days} days`;
}

/** A refused library rule comes back as the "rule" error on any form. */
export function ruleError(errors: object): string | undefined {
    return (errors as Record<string, string | undefined>).rule;
}
