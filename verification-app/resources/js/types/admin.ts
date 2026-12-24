export type EmployeeStatus = 'active' | 'invited' | 'deactivated';

export type EmployeeSummary = {
    id: string;
    name: string;
    email: string;
    role: 'admin' | 'employee';
    roleLabel: string;
    status: EmployeeStatus;
    mfaEnabled: boolean;
    /** null for admins, who see every practice. */
    practices: string[] | null;
    lastLoginAt: string | null;
};
