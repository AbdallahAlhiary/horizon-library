import type { Role } from './library';

export type User = {
    id: number;
    name: string;
    email: string;
    role: Role;
    role_label: string;
    card_number: string | null;
    two_factor_enabled: boolean;
    avatar?: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    unread_notices: number;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
