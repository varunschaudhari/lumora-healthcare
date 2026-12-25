import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { auditLog, index as settingsIndex } from '@/routes/settings';

type Change = { old: unknown; new: unknown };

type Log = {
    id: number;
    occurredAt: string;
    user: string | null;
    practice: string | null;
    action: string;
    subject: string | null;
    meta: Record<string, unknown> | null;
    changes: Record<string, Change> | null;
    reason: string | null;
    ip: string | null;
};

type Paginated<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
};

type Props = {
    logs: Paginated<Log>;
    filters: {
        user: string | null;
        action: string | null;
        from: string | null;
        to: string | null;
    };
    users: { id: string; name: string }[];
    actionGroups: string[];
    timezone: string;
};

const groupLabels: Record<string, string> = {
    auth: 'Sign-in and security',
    user: 'Staff accounts',
    client: 'Practices',
    insurance_company: 'Insurance companies',
    verification: 'Verifications',
    patient: 'Patients',
    document: 'Attachments',
    pdf: 'PDFs',
    search: 'Searches',
    report: 'Report downloads',
    setting: 'Settings',
    import: 'Imports',
};

const selectClass =
    'h-11 w-full rounded-md border border-input bg-card px-3 text-sm shadow-xs';

function show(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    if (Array.isArray(value)) {
        return value.map((item) => show(item)).join(', ');
    }

    if (typeof value === 'object') {
        return JSON.stringify(value);
    }

    return String(value as string | number | boolean);
}

export default function AuditLog({
    logs,
    filters,
    users,
    actionGroups,
    timezone,
}: Props) {
    const [values, setValues] = useState({
        user: filters.user ?? '',
        action: filters.action ?? '',
        from: filters.from ?? '',
        to: filters.to ?? '',
    });

    const apply = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(
            auditLog().url,
            Object.fromEntries(
                Object.entries(values).filter(([, v]) => v !== ''),
            ),
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Audit log" />
            <p className="mb-4 max-w-2xl text-sm text-muted-foreground">
                Every sign-in, change and security event, newest first. Entries
                can&rsquo;t be edited or deleted. Times are shown in your
                browser&rsquo;s timezone; date filters use {timezone}.
            </p>

            <form
                onSubmit={apply}
                className="mb-4 grid grid-cols-[repeat(auto-fit,minmax(180px,1fr))] items-end gap-3 rounded-2xl border border-border bg-card p-4"
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="filter-user">Person</Label>
                    <select
                        id="filter-user"
                        className={selectClass}
                        value={values.user}
                        onChange={(e) =>
                            setValues({ ...values, user: e.target.value })
                        }
                    >
                        <option value="">Everyone</option>
                        {users.map((user) => (
                            <option key={user.id} value={user.id}>
                                {user.name}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="filter-action">Type</Label>
                    <select
                        id="filter-action"
                        className={selectClass}
                        value={values.action}
                        onChange={(e) =>
                            setValues({ ...values, action: e.target.value })
                        }
                    >
                        <option value="">Everything</option>
                        {actionGroups.map((group) => (
                            <option key={group} value={group}>
                                {groupLabels[group] ?? group}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="filter-from">From</Label>
                    <Input
                        id="filter-from"
                        type="date"
                        value={values.from}
                        onChange={(e) =>
                            setValues({ ...values, from: e.target.value })
                        }
                        className="h-11"
                    />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="filter-to">To</Label>
                    <Input
                        id="filter-to"
                        type="date"
                        value={values.to}
                        onChange={(e) =>
                            setValues({ ...values, to: e.target.value })
                        }
                        className="h-11"
                    />
                </div>
                <Button type="submit" className="h-11">
                    Apply filters
                </Button>
            </form>

            <div className="overflow-x-auto rounded-2xl border border-border bg-card">
                <table className="w-full min-w-[860px] border-separate border-spacing-0 text-sm">
                    <thead>
                        <tr className="bg-[#F8FAF9] text-left text-xs font-bold tracking-wide text-muted-foreground uppercase">
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                When
                            </th>
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                Who
                            </th>
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                What
                            </th>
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
                                Details
                            </th>
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                IP address
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {logs.data.length === 0 && (
                            <tr>
                                <td
                                    colSpan={6}
                                    className="px-4 py-8 text-center text-muted-foreground"
                                >
                                    Nothing matches these filters.
                                </td>
                            </tr>
                        )}
                        {logs.data.map((log) => (
                            <tr key={log.id} className="align-top">
                                <td className="border-b border-border px-4 py-3 whitespace-nowrap">
                                    {new Date(log.occurredAt).toLocaleString(
                                        'en-US',
                                        {
                                            dateStyle: 'medium',
                                            timeStyle: 'medium',
                                        },
                                    )}
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    {log.user ?? '—'}
                                </td>
                                <td className="border-b border-border px-4 py-3 font-mono text-xs">
                                    {log.action}
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    {log.practice ?? '—'}
                                </td>
                                <td className="border-b border-border px-4 py-3 text-xs">
                                    {log.reason && (
                                        <div>
                                            Reason:{' '}
                                            <strong>{log.reason}</strong>
                                        </div>
                                    )}
                                    {log.meta &&
                                        Object.entries(log.meta).map(
                                            ([key, value]) => (
                                                <div key={key}>
                                                    {key}:{' '}
                                                    <strong>
                                                        {show(value)}
                                                    </strong>
                                                </div>
                                            ),
                                        )}
                                    {log.changes &&
                                        Object.entries(log.changes).map(
                                            ([field, change]) => (
                                                <div key={field}>
                                                    {field}: {show(change.old)}{' '}
                                                    →{' '}
                                                    <strong>
                                                        {show(change.new)}
                                                    </strong>
                                                </div>
                                            ),
                                        )}
                                    {!log.meta && !log.changes && '—'}
                                </td>
                                <td className="border-b border-border px-4 py-3 font-mono text-xs">
                                    {log.ip ?? '—'}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {logs.links.length > 3 && (
                <nav aria-label="Pages" className="mt-4 flex flex-wrap gap-1">
                    {logs.links.map((link, i) =>
                        link.url ? (
                            <Link
                                key={i}
                                href={link.url}
                                preserveScroll
                                aria-current={link.active ? 'page' : undefined}
                                className={`inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg border px-3 text-sm font-semibold ${link.active ? 'border-primary bg-primary text-primary-foreground' : 'border-input bg-card'}`}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ) : (
                            <span
                                key={i}
                                className="inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg border border-input px-3 text-sm text-muted-foreground"
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ),
                    )}
                </nav>
            )}
        </>
    );
}

AuditLog.layout = {
    breadcrumbs: [{ title: 'Settings', href: settingsIndex() }],
};
