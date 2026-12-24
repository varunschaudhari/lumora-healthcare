import { Head, Link, useForm } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import type {
    Assignment,
    PracticeOption,
} from '@/components/practice-access-picker';
import { PracticeAccessPicker } from '@/components/practice-access-picker';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDateTime } from '@/lib/format';
import { edit, index, store } from '@/routes/employees';
import type { EmployeeSummary } from '@/types/admin';

const statusLabel = {
    active: 'Active',
    invited: 'Invited',
    deactivated: 'Deactivated',
} as const;

function InviteDialog({ practices }: { practices: PracticeOption[] }) {
    const [open, setOpen] = useState(false);
    const form = useForm<{
        name: string;
        email: string;
        role: 'admin' | 'employee';
        practices: Assignment[];
    }>({ name: '', email: '', role: 'employee', practices: [] });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.submit(store(), {
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <Button onClick={() => setOpen(true)}>
                <UserPlus />
                Invite employee
            </Button>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Invite a staff member</DialogTitle>
                    <DialogDescription>
                        They get an email link, valid for 48 hours, to choose a
                        password. At their first sign-in they set up an
                        authenticator app.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-5">
                    <div className="grid gap-2">
                        <Label htmlFor="invite-name">Name</Label>
                        <Input
                            id="invite-name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            required
                            className="h-11"
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="invite-email">Work email</Label>
                        <Input
                            id="invite-email"
                            type="email"
                            value={form.data.email}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                            required
                            className="h-11"
                        />
                        <InputError message={form.errors.email} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="invite-role">Role</Label>
                        <Select
                            value={form.data.role}
                            onValueChange={(value) =>
                                form.setData(
                                    'role',
                                    value as 'admin' | 'employee',
                                )
                            }
                        >
                            <SelectTrigger id="invite-role" className="h-11">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="employee">
                                    Employee: sees assigned practices only
                                </SelectItem>
                                <SelectItem value="admin">
                                    Admin: sees everything, manages staff
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.role} />
                    </div>
                    {form.data.role === 'employee' && (
                        <PracticeAccessPicker
                            practices={practices.filter((p) => p.is_active)}
                            value={form.data.practices}
                            onChange={(next) => form.setData('practices', next)}
                            error={form.errors.practices}
                        />
                    )}
                    <div className="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Send invitation
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function EmployeesIndex({
    employees,
    practices,
}: {
    employees: EmployeeSummary[];
    practices: PracticeOption[];
}) {
    return (
        <>
            <Head title="Employees" />
            <PageHeader
                eyebrow="Admins only"
                title="Employees"
                description="Invite staff, choose which practices each person can see, and deactivate people who leave."
                actions={<InviteDialog practices={practices} />}
            />

            <div className="overflow-x-auto rounded-2xl border border-border bg-card">
                <table className="w-full min-w-[760px] border-separate border-spacing-0 text-sm">
                    <thead>
                        <tr className="bg-[#F8FAF9] text-left text-xs font-bold tracking-wide text-muted-foreground uppercase">
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                Employee
                            </th>
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                Role
                            </th>
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                Practices
                            </th>
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                Status
                            </th>
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                Last sign-in
                            </th>
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {employees.map((employee) => (
                            <tr key={employee.id} className="align-top">
                                <td className="border-b border-border px-4 py-3">
                                    <div className="font-semibold">
                                        {employee.name}
                                    </div>
                                    <div className="text-xs text-muted-foreground">
                                        {employee.email}
                                    </div>
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    {employee.roleLabel}
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    {employee.practices === null
                                        ? 'All practices'
                                        : employee.practices.length > 0
                                          ? employee.practices.join(', ')
                                          : 'None'}
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    <div className="flex flex-col items-start gap-1">
                                        <StatusBadge tone={employee.status}>
                                            {statusLabel[employee.status]}
                                        </StatusBadge>
                                        <span className="text-xs text-muted-foreground">
                                            {employee.mfaEnabled
                                                ? 'Two-factor on'
                                                : 'Two-factor not set up'}
                                        </span>
                                    </div>
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    {formatDateTime(employee.lastLoginAt)}
                                </td>
                                <td className="border-b border-border px-4 py-3 text-right">
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={edit(employee.id)}>
                                            Edit
                                            <span className="sr-only">
                                                {' '}
                                                {employee.name}
                                            </span>
                                        </Link>
                                    </Button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </>
    );
}

EmployeesIndex.layout = {
    breadcrumbs: [{ title: 'Employees', href: index() }],
};
