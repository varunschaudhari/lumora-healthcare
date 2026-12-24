import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import InputError from '@/components/input-error';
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
import { index, store, update } from '@/routes/settings/practices';

type Practice = {
    id: string;
    name: string;
    code: string;
    legal_name: string | null;
    phone: string | null;
    email: string | null;
    address_line1: string | null;
    address_line2: string | null;
    city: string | null;
    state: string | null;
    zip: string | null;
    timezone: string;
};

const timezoneLabels: Record<string, string> = {
    'America/New_York': 'Eastern',
    'America/Chicago': 'Central',
    'America/Denver': 'Mountain',
    'America/Phoenix': 'Arizona',
    'America/Los_Angeles': 'Pacific',
    'America/Anchorage': 'Alaska',
    'Pacific/Honolulu': 'Hawaii',
};

type FieldName = Exclude<keyof Practice, 'id'>;

export default function PracticeForm({
    practice,
    timezones,
}: {
    practice: Practice | null;
    timezones: string[];
}) {
    const form = useForm<Record<FieldName, string>>({
        name: practice?.name ?? '',
        code: practice?.code ?? '',
        legal_name: practice?.legal_name ?? '',
        phone: practice?.phone ?? '',
        email: practice?.email ?? '',
        address_line1: practice?.address_line1 ?? '',
        address_line2: practice?.address_line2 ?? '',
        city: practice?.city ?? '',
        state: practice?.state ?? '',
        zip: practice?.zip ?? '',
        timezone: practice?.timezone ?? 'America/Chicago',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.submit(practice ? update(practice.id) : store());
    };

    const field = (
        name: FieldName,
        label: string,
        props: React.InputHTMLAttributes<HTMLInputElement> = {},
    ) => (
        <div className="grid gap-2">
            <Label htmlFor={name}>{label}</Label>
            <Input
                id={name}
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
                className="h-11"
                {...props}
            />
            <InputError message={form.errors[name]} />
        </div>
    );

    return (
        <>
            <Head title={practice ? `Edit ${practice.name}` : 'Add practice'} />
            <Link
                href={index()}
                className="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-[#14625F]"
            >
                <ArrowLeft className="size-4" /> All practices
            </Link>

            <form
                onSubmit={submit}
                className="max-w-3xl space-y-6 rounded-2xl border border-border bg-card p-6"
            >
                <h2 className="text-lg font-bold">
                    {practice ? `Edit ${practice.name}` : 'Add a practice'}
                </h2>
                <div className="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-5">
                    {field('name', 'Practice name', { required: true })}
                    {field('code', 'Short code (e.g. NS)', {
                        required: true,
                        maxLength: 10,
                        className: 'h-11 uppercase',
                    })}
                    {field('legal_name', 'Legal name (optional)')}
                    {field('phone', 'Phone (optional)', { type: 'tel' })}
                    {field('email', 'Email (optional)', { type: 'email' })}
                    <div className="grid gap-2">
                        <Label htmlFor="timezone">Timezone</Label>
                        <Select
                            value={form.data.timezone}
                            onValueChange={(value) =>
                                form.setData('timezone', value)
                            }
                        >
                            <SelectTrigger id="timezone" className="h-11">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {timezones.map((zone) => (
                                    <SelectItem key={zone} value={zone}>
                                        {timezoneLabels[zone] ?? zone}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.timezone} />
                    </div>
                    {field('address_line1', 'Address line 1 (optional)')}
                    {field('address_line2', 'Address line 2 (optional)')}
                    {field('city', 'City (optional)')}
                    {field('state', 'State (optional, e.g. TX)', {
                        maxLength: 2,
                        className: 'h-11 uppercase',
                    })}
                    {field('zip', 'ZIP (optional)', { inputMode: 'numeric' })}
                </div>
                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing}>
                        {practice ? 'Save changes' : 'Add practice'}
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={index()}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

PracticeForm.layout = {
    breadcrumbs: [{ title: 'Settings', href: index() }],
};
