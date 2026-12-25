import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type {
    Option,
    PracticeOption,
    VerificationOptions,
} from '@/types/verification';

export type FilterValues = {
    practice: string;
    status: string;
    form: string;
    employee: string;
    from: string;
    to: string;
    order: string;
};

export const selectClass =
    'h-11 w-full rounded-md border border-input bg-card px-3 text-sm shadow-xs';

/** Sort choices, as "column:direction". */
const ORDERS: Option[] = [
    { value: 'created_at:desc', label: 'Newest added first' },
    { value: 'created_at:asc', label: 'Oldest added first' },
    { value: 'verification_date:desc', label: 'Verification date, newest' },
    { value: 'verification_date:asc', label: 'Verification date, oldest' },
    { value: 'date_of_service:desc', label: 'Date of service, newest' },
    { value: 'date_of_service:asc', label: 'Date of service, oldest' },
    { value: 'patient:asc', label: 'Patient name, A to Z' },
    { value: 'patient:desc', label: 'Patient name, Z to A' },
    { value: 'record_number:desc', label: 'Verification ID, highest' },
    { value: 'updated_at:desc', label: 'Last changed' },
];

/**
 * The filter controls shared by the verification list and the search page:
 * practice, status, form, employee, verification date range and sort order.
 * The parent owns the values and submits them.
 */
export function ResultFilterFields({
    values,
    onChange,
    practices,
    employees,
    options,
    showStatus = true,
    idPrefix,
}: {
    values: FilterValues;
    onChange: (changes: Partial<FilterValues>) => void;
    practices: PracticeOption[];
    employees: Option[];
    options: VerificationOptions;
    showStatus?: boolean;
    idPrefix: string;
}) {
    const id = (name: string) => `${idPrefix}-${name}`;

    return (
        <>
            <div className="grid gap-1.5">
                <Label htmlFor={id('practice')}>Practice</Label>
                <select
                    id={id('practice')}
                    className={selectClass}
                    value={values.practice}
                    onChange={(e) => onChange({ practice: e.target.value })}
                >
                    <option value="">All practices</option>
                    {practices.map((practice) => (
                        <option key={practice.id} value={practice.id}>
                            {practice.name}
                        </option>
                    ))}
                </select>
            </div>
            {showStatus && (
                <div className="grid gap-1.5">
                    <Label htmlFor={id('status')}>Status</Label>
                    <select
                        id={id('status')}
                        className={selectClass}
                        value={values.status}
                        onChange={(e) => onChange({ status: e.target.value })}
                    >
                        <option value="">Any status</option>
                        {options.statuses.map((status) => (
                            <option key={status.value} value={status.value}>
                                {status.label}
                            </option>
                        ))}
                    </select>
                </div>
            )}
            <div className="grid gap-1.5">
                <Label htmlFor={id('form')}>Form</Label>
                <select
                    id={id('form')}
                    className={selectClass}
                    value={values.form}
                    onChange={(e) => onChange({ form: e.target.value })}
                >
                    <option value="">Both forms</option>
                    {options.formTypes.map((type) => (
                        <option key={type.value} value={type.value}>
                            {type.label}
                        </option>
                    ))}
                </select>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor={id('employee')}>Employee</Label>
                <select
                    id={id('employee')}
                    className={selectClass}
                    value={values.employee}
                    onChange={(e) => onChange({ employee: e.target.value })}
                >
                    <option value="">Anyone</option>
                    {employees.map((employee) => (
                        <option key={employee.value} value={employee.value}>
                            {employee.label}
                        </option>
                    ))}
                </select>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor={id('from')}>Verified from</Label>
                <Input
                    id={id('from')}
                    type="date"
                    value={values.from}
                    max={values.to || undefined}
                    onChange={(e) => onChange({ from: e.target.value })}
                    className="h-11"
                />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor={id('to')}>Verified to</Label>
                <Input
                    id={id('to')}
                    type="date"
                    value={values.to}
                    min={values.from || undefined}
                    onChange={(e) => onChange({ to: e.target.value })}
                    className="h-11"
                />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor={id('order')}>Sort by</Label>
                <select
                    id={id('order')}
                    className={selectClass}
                    value={values.order}
                    onChange={(e) => onChange({ order: e.target.value })}
                >
                    {ORDERS.map((order) => (
                        <option key={order.value} value={order.value}>
                            {order.label}
                        </option>
                    ))}
                </select>
            </div>
        </>
    );
}

/**
 * The query string for a visit: drops empty values and splits the sort
 * choice into sort and direction.
 */
export function filterQuery(
    values: FilterValues & Record<string, string>,
): Record<string, string> {
    const { order, ...rest } = values;
    const [sort, direction] = order.split(':');

    return Object.fromEntries(
        Object.entries({ ...rest, sort, direction }).filter(
            ([, value]) => value !== undefined && value !== '',
        ),
    );
}
