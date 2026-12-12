import { CircleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * A library rule that refused the action, in the service's own words. It is
 * announced to screen readers when it appears.
 */
export function RuleNotice({
    message,
    children,
    className,
    tone = 'error',
}: {
    message?: string;
    children?: ReactNode;
    className?: string;
    tone?: 'error' | 'warning';
}) {
    if (!message) {
        return null;
    }

    return (
        <div
            role="alert"
            className={cn(
                'flex gap-3 rounded-md border px-4 py-3 text-sm',
                tone === 'error'
                    ? 'border-overdue/30 bg-overdue-soft text-foreground'
                    : 'border-soon/30 bg-soon-soft text-foreground',
                className,
            )}
        >
            <CircleAlert
                aria-hidden="true"
                className={cn(
                    'mt-0.5 size-4 shrink-0',
                    tone === 'error' ? 'text-overdue' : 'text-soon',
                )}
            />
            <div className="min-w-0 space-y-2">
                <p className="font-medium">{message}</p>
                {children}
            </div>
        </div>
    );
}
