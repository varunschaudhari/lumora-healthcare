export type Role = 'admin' | 'employee';

/**
 * The signed-in user, as shared with every page (HandleInertiaRequests).
 */
export type User = {
    id: string;
    name: string;
    email: string;
    role: Role;
    roleLabel: string;
    isAdmin: boolean;
    twoFactorEnabled: boolean;
};

export type Auth = {
    user: User;
};

export type SessionSettings = {
    idleMinutes: number;
    warningMinutes: number;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
