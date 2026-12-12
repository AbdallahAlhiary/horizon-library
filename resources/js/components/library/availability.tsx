import { StateText } from '@/components/library/state-text';
import { plural } from '@/lib/format';
import type { Availability } from '@/types';

export function availabilityText(a: Availability): string {
    if (a.state === 'available') {
        return a.total > 1
            ? `${a.available} of ${a.total} on the shelf`
            : 'On the shelf';
    }
    if (a.state === 'holdable') {
        return a.waiting > 0
            ? `All out, ${plural(a.waiting, 'person', 'people')} waiting`
            : 'All out, holds open';
    }

    return 'Not available to borrow';
}

export function AvailabilityText({
    availability,
    className,
}: {
    availability: Availability;
    className?: string;
}) {
    const tone =
        availability.state === 'available'
            ? 'ready'
            : availability.state === 'holdable'
              ? 'soon'
              : 'muted';

    return (
        <StateText tone={tone} className={className}>
            {availabilityText(availability)}
        </StateText>
    );
}
