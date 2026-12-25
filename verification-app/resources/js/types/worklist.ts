/** When open work is due, relative to today (the next working day is "next"). */
export type DueBucket = 'overdue' | 'today' | 'next' | 'later';

export type StaffOption = {
    id: string;
    name: string;
    isAdmin: boolean;
    /** Practices an employee is assigned to (admins see every practice). */
    practiceIds: string[];
};

export type WorklistRow = {
    id: string;
    recordNumber: string;
    status: string;
    formType: string;
    practice: string;
    practiceId: string;
    patient: { id: string; name: string; dob: string | null };
    insuranceCompany: string | null;
    dateOfService: string | null;
    /** Due date for open work, or the retry date for a failed verification. */
    due: string | null;
    bucket: DueBucket | null;
    attempt: number;
    failureReason: string | null;
    assignee: { id: string; name: string } | null;
    can: { claim: boolean; release: boolean; assign: boolean };
};

export type WorklistSummary = {
    overdue: number;
    today: number;
    next: number;
    mine: number;
    unassigned: number;
    waiting: number;
    /** The next working day (Y-m-d). */
    nextDay: string;
};
