import type { Auth } from '@/types/auth';
import type { CheckinFlash, RuleFlash } from '@/types/library';
import type { FlashToast } from '@/types/ui';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            staff_waiting: { hold_shelf: number; overdue: number } | null;
            library: {
                timezone: string;
                currency: string;
                minor_units: number;
                demo: boolean;
                password_hint: string;
            };
            rule: RuleFlash;
            [key: string]: unknown;
        };
        flashDataType: {
            toast?: FlashToast;
            checkin?: CheckinFlash;
        };
    }
}
