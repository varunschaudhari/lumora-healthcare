import { Form, Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    create,
    deactivate,
    edit,
    index,
    reactivate,
} from '@/routes/settings/practices';

type Practice = {
    id: string;
    name: string;
    code: string;
    city: string | null;
    state: string | null;
    timezone: string;
    is_active: boolean;
    employees_count: number;
};

export default function PracticesIndex({
    practices,
}: {
    practices: Practice[];
}) {
    return (
        <>
            <Head title="Practices" />

            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <p className="max-w-2xl text-sm text-muted-foreground">
                    The dental practices Lumora verifies insurance for. Each
                    practice&rsquo;s records are kept separate. Practices are
                    deactivated, never deleted.
                </p>
                <Button asChild>
                    <Link href={create()}>
                        <Plus /> Add practice
                    </Link>
                </Button>
            </div>

            <div className="overflow-x-auto rounded-2xl border border-border bg-card">
                <table className="w-full min-w-[680px] border-separate border-spacing-0 text-sm">
                    <thead>
                        <tr className="bg-[#F8FAF9] text-left text-xs font-bold tracking-wide text-muted-foreground uppercase">
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                Practice
                            </th>
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                Code
                            </th>
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                Location
                            </th>
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3 text-right"
                            >
                                Staff with access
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
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {practices.length === 0 && (
                            <tr>
                                <td
                                    colSpan={6}
                                    className="px-4 py-8 text-center text-muted-foreground"
                                >
                                    No practices yet.
                                </td>
                            </tr>
                        )}
                        {practices.map((practice) => (
                            <tr key={practice.id}>
                                <td className="border-b border-border px-4 py-3 font-semibold">
                                    {practice.name}
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    {practice.code}
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    {[practice.city, practice.state]
                                        .filter(Boolean)
                                        .join(', ') || '—'}
                                </td>
                                <td className="border-b border-border px-4 py-3 text-right tabular-nums">
                                    {practice.employees_count}
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    <StatusBadge
                                        tone={
                                            practice.is_active
                                                ? 'active'
                                                : 'inactive'
                                        }
                                    >
                                        {practice.is_active
                                            ? 'Active'
                                            : 'Deactivated'}
                                    </StatusBadge>
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    <div className="flex justify-end gap-2">
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                        >
                                            <Link href={edit(practice.id)}>
                                                Edit
                                                <span className="sr-only">
                                                    {' '}
                                                    {practice.name}
                                                </span>
                                            </Link>
                                        </Button>
                                        <Form
                                            {...(practice.is_active
                                                ? deactivate.form(practice.id)
                                                : reactivate.form(practice.id))}
                                            onBefore={() =>
                                                window.confirm(
                                                    practice.is_active
                                                        ? `Deactivate ${practice.name}? Its records are kept, but no new work can be added.`
                                                        : `Reactivate ${practice.name}?`,
                                                )
                                            }
                                            options={{ preserveScroll: true }}
                                        >
                                            {({ processing }) => (
                                                <Button
                                                    type="submit"
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={processing}
                                                >
                                                    {practice.is_active
                                                        ? 'Deactivate'
                                                        : 'Reactivate'}
                                                </Button>
                                            )}
                                        </Form>
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </>
    );
}

PracticesIndex.layout = {
    breadcrumbs: [{ title: 'Settings', href: index() }],
};
