import { Form, Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    create,
    deactivate,
    edit,
    reactivate,
} from '@/routes/settings/insurance-companies';
import { index as settingsIndex } from '@/routes/settings';

type Company = {
    id: string;
    name: string;
    default_payer_id: string | null;
    phone: string | null;
    is_active: boolean;
    aliases_count: number;
};

export default function InsuranceCompaniesIndex({
    companies,
}: {
    companies: Company[];
}) {
    return (
        <>
            <Head title="Insurance companies" />

            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <p className="max-w-2xl text-sm text-muted-foreground">
                    One shared list for all practices, so reports group the same
                    payer together. Aliases catch other spellings used in old
                    spreadsheets.
                </p>
                <Button asChild>
                    <Link href={create()}>
                        <Plus /> Add insurance company
                    </Link>
                </Button>
            </div>

            <div className="overflow-x-auto rounded-2xl border border-border bg-card">
                <table className="w-full min-w-[640px] border-separate border-spacing-0 text-sm">
                    <thead>
                        <tr className="bg-[#F8FAF9] text-left text-xs font-bold tracking-wide text-muted-foreground uppercase">
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                Insurance company
                            </th>
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                Payer ID
                            </th>
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                Phone
                            </th>
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3 text-right"
                            >
                                Aliases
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
                        {companies.length === 0 && (
                            <tr>
                                <td
                                    colSpan={6}
                                    className="px-4 py-8 text-center text-muted-foreground"
                                >
                                    No insurance companies yet.
                                </td>
                            </tr>
                        )}
                        {companies.map((company) => (
                            <tr key={company.id}>
                                <td className="border-b border-border px-4 py-3 font-semibold">
                                    {company.name}
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    {company.default_payer_id ?? '—'}
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    {company.phone ?? '—'}
                                </td>
                                <td className="border-b border-border px-4 py-3 text-right tabular-nums">
                                    {company.aliases_count}
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    <StatusBadge
                                        tone={
                                            company.is_active
                                                ? 'active'
                                                : 'inactive'
                                        }
                                    >
                                        {company.is_active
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
                                            <Link href={edit(company.id)}>
                                                Edit
                                                <span className="sr-only">
                                                    {' '}
                                                    {company.name}
                                                </span>
                                            </Link>
                                        </Button>
                                        <Form
                                            {...(company.is_active
                                                ? deactivate.form(company.id)
                                                : reactivate.form(company.id))}
                                            onBefore={() =>
                                                window.confirm(
                                                    company.is_active
                                                        ? `Deactivate ${company.name}? It stays on existing records but can't be chosen for new ones.`
                                                        : `Reactivate ${company.name}?`,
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
                                                    {company.is_active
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

InsuranceCompaniesIndex.layout = {
    breadcrumbs: [{ title: 'Settings', href: settingsIndex() }],
};
