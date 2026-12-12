import { dueLabel, dueState, formatDay } from '@/lib/format';
import { cn } from '@/lib/utils';

const tone = {
    overdue: 'text-overdue',
    today: 'text-soon',
    soon: 'text-soon',
    later: 'text-muted-foreground',
} as const;

/** The due date, and how far off it is, in words and colour. */
export function DueDate({
    due,
    className,
}: {
    due: string;
    className?: string;
}) {
    const state = dueState(due);

    return (
        <span className={cn('inline-flex flex-col leading-tight', className)}>
            <span className="font-medium text-foreground figures">
                {formatDay(due)}
            </span>
            <span
                className={cn(
                    'text-xs',
                    tone[state],
                    state !== 'later' && 'font-medium',
                )}
            >
                {dueLabel(due)}
            </span>
        </span>
    );
}
