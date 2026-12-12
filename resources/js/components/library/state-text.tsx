import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type Tone = 'neutral' | 'ready' | 'soon' | 'overdue' | 'info' | 'muted';

const dot: Record<Tone, string> = {
    neutral: 'bg-foreground/60',
    ready: 'bg-ready',
    soon: 'bg-soon',
    overdue: 'bg-overdue',
    info: 'bg-primary',
    muted: 'bg-muted-foreground/50',
};

const text: Record<Tone, string> = {
    neutral: 'text-foreground',
    ready: 'text-ready',
    soon: 'text-soon',
    overdue: 'text-overdue',
    info: 'text-primary',
    muted: 'text-muted-foreground',
};

/** A status in words with a small dot: colour supports the words, never replaces them. */
export function StateText({
    tone = 'neutral',
    children,
    className,
}: {
    tone?: Tone;
    children: ReactNode;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 text-sm font-medium',
                text[tone],
                className,
            )}
        >
            <span
                aria-hidden="true"
                className={cn('size-1.5 shrink-0 rounded-full', dot[tone])}
            />
            {children}
        </span>
    );
}

export const copyTone: Record<string, Tone> = {
    available: 'ready',
    on_loan: 'neutral',
    on_hold_shelf: 'info',
    in_repair: 'soon',
    lost: 'overdue',
    withdrawn: 'muted',
};
