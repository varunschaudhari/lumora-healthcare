import { Form, Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import type {
    Assignment,
    PracticeOption,
} from '@/components/practice-access-picker';
import { PracticeAccessPicker } from '@/components/practice-access-picker';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    deactivate,
    index,
    reactivate,
    resendInvitation,
    resetMfa,
    update,
} from '@/routes/employees';
import { formatDateTime } from '@/lib/format';
import type { EmployeeSummary } from '@/types/admin';

type Props = {
    employee: EmployeeSummary & { assignments: Assignment[] };
    practices: PracticeOption[];
    isSelf: boolean;
};

function ActionButton({
    form,
    label,
    confirmText,
    tone = 'default',
}: {
    form: ReturnType<typeof deactivate.form>;
    label: string;
    confirmText: string;
    tone?: 'default' | 'danger';
}) {
    return (
        <Form
            {...form}
            onBefore={() => window.confirm(confirmText)}
            options={{ preserveScroll: true }}
        >
            {({ processing }) => (
                <Button
                    type="submit"
                    variant="outline"
                    disabled={processing}
                    className={
                        tone === 'danger'
                            ? 'border-[#E5B4AE] text-[#A52A1E] hover:bg-[#FDF1EF] hover:text-[#A52A1E]'
                            : undefined
                    }
                >
                    {label}
                </Button>
            )}
        </Form>
    );
}

export default function EmployeeEdit({ employee, practices, isSelf }: Props) {
    const form = useForm<{
        name: string;
        role: 'admin' | 'employee';
        practices: Assignment[];
    }>({
        name: employee.name,
        role: employee.role,
        practices: employee.assignments,
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.submit(update(employee.id), { preserveScroll: true });
    };

    const errors = form.errors as Record<string, string | undefined>;

    return (
        <>
            <Head title={`Edit ${employee.name}`} />

            <Link
                href={index()}
                className="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-[#14625F]"
            >
                <ArrowLeft className="size-4" /> All employees
            </Link>

            <PageHeader
                eyebrow="Admins only"
                title={employee.name}
                description={
                    <>
                        {employee.email} · last sign-in{' '}
                        {formatDateTime(employee.lastLoginAt)}
                    </>
                }
                actions={
                    <StatusBadge tone={employee.status}>
                        {employee.status === 'active'
                            ? 'Active'
                            : employee.status === 'invited'
                              ? 'Invitation not accepted'
                              : 'Deactivated'}
                    </StatusBadge>
                }
            />

            <div className="flex flex-wrap items-start gap-6">
                <form
                    onSubmit={submit}
                    className="flex-[3_1_480px] space-y-6 rounded-2xl border border-border bg-card p-6"
                >
                    <div className="grid gap-2">
                        <Label htmlFor="name">Name</Label>
                        <Input
                            id="name"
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
                        <Label htmlFor="role">Role</Label>
                        <Select
                            value={form.data.role}
                            disabled={isSelf}
                            onValueChange={(value) =>
                                form.setData(
                                    'role',
                                    value as 'admin' | 'employee',
                                )
                            }
                        >
                            <SelectTrigger id="role" className="h-11">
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
                        {isSelf && (
                            <p className="text-xs text-muted-foreground">
                                You can&rsquo;t change your own role.
                            </p>
                        )}
                        <InputError message={form.errors.role} />
                    </div>

                    {form.data.role === 'employee' ? (
                        <PracticeAccessPicker
                            practices={practices}
                            value={form.data.practices}
                            onChange={(next) => form.setData('practices', next)}
                            error={errors.practices}
                        />
                    ) : (
                        <p className="rounded-xl bg-secondary p-3 text-sm text-secondary-foreground">
                            Admins see every practice, so no practice access is
                            needed.
                        </p>
                    )}

                    <Button type="submit" disabled={form.processing}>
                        Save changes
                    </Button>
                </form>

                <aside className="flex-[2_1_300px] space-y-4 rounded-2xl border border-border bg-card p-6">
                    <h2 className="text-base font-bold">Account actions</h2>
                    <InputError message={errors.employee} />

                    {employee.status === 'invited' && (
                        <div className="space-y-2">
                            <p className="text-sm text-muted-foreground">
                                Their invitation hasn&rsquo;t been accepted yet.
                                A new link replaces the old one.
                            </p>
                            <ActionButton
                                form={resendInvitation.form(employee.id)}
                                label="Send a new invitation"
                                confirmText={`Send a new invitation to ${employee.email}?`}
                            />
                        </div>
                    )}

                    {employee.mfaEnabled && (
                        <div className="space-y-2">
                            <p className="text-sm text-muted-foreground">
                                Lost or replaced phone? Resetting signs them out
                                and makes them set up an authenticator again.
                            </p>
                            <ActionButton
                                form={resetMfa.form(employee.id)}
                                label="Reset two-factor sign-in"
                                confirmText={`Reset two-factor sign-in for ${employee.name}? They will be signed out.`}
                            />
                        </div>
                    )}

                    {!isSelf &&
                        (employee.status === 'deactivated' ? (
                            <ActionButton
                                form={reactivate.form(employee.id)}
                                label="Reactivate account"
                                confirmText={`Let ${employee.name} sign in again?`}
                            />
                        ) : (
                            <div className="space-y-2">
                                <p className="text-sm text-muted-foreground">
                                    Deactivating signs them out at once. Their
                                    work and history are kept.
                                </p>
                                <ActionButton
                                    form={deactivate.form(employee.id)}
                                    label="Deactivate account"
                                    confirmText={`Deactivate ${employee.name}? They will be signed out and can no longer sign in.`}
                                    tone="danger"
                                />
                            </div>
                        ))}
                </aside>
            </div>
        </>
    );
}

EmployeeEdit.layout = {
    breadcrumbs: [{ title: 'Employees', href: index() }],
};
