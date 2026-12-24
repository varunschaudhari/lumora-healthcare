import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index as settingsIndex } from '@/routes/settings';
import { index, store, update } from '@/routes/settings/insurance-companies';

type Company = {
    id: string;
    name: string;
    default_payer_id: string | null;
    phone: string | null;
    website: string | null;
    claims_address: string | null;
    notes: string | null;
    aliases: string[];
};

const textareaClass =
    'min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';

export default function InsuranceCompanyForm({
    company,
}: {
    company: Company | null;
}) {
    const form = useForm({
        name: company?.name ?? '',
        default_payer_id: company?.default_payer_id ?? '',
        phone: company?.phone ?? '',
        website: company?.website ?? '',
        claims_address: company?.claims_address ?? '',
        notes: company?.notes ?? '',
        aliases_text: (company?.aliases ?? []).join('\n'),
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.submit(company ? update(company.id) : store());
    };

    const errors = form.errors as Record<string, string | undefined>;
    const aliasErrors = Object.entries(errors)
        .filter(([key]) => key.startsWith('aliases'))
        .map(([, message]) => message);

    return (
        <>
            <Head
                title={
                    company ? `Edit ${company.name}` : 'Add insurance company'
                }
            />
            <Link
                href={index()}
                className="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-[#14625F]"
            >
                <ArrowLeft className="size-4" /> All insurance companies
            </Link>

            <form
                onSubmit={submit}
                className="max-w-3xl space-y-6 rounded-2xl border border-border bg-card p-6"
            >
                <h2 className="text-lg font-bold">
                    {company
                        ? `Edit ${company.name}`
                        : 'Add an insurance company'}
                </h2>
                <div className="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-5">
                    <div className="grid gap-2">
                        <Label htmlFor="name">Name</Label>
                        <Input
                            id="name"
                            required
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            className="h-11"
                        />
                        <InputError message={errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="default_payer_id">
                            Payer ID (optional)
                        </Label>
                        <Input
                            id="default_payer_id"
                            value={form.data.default_payer_id}
                            onChange={(e) =>
                                form.setData('default_payer_id', e.target.value)
                            }
                            className="h-11"
                        />
                        <InputError message={errors.default_payer_id} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="phone">Provider phone (optional)</Label>
                        <Input
                            id="phone"
                            type="tel"
                            value={form.data.phone}
                            onChange={(e) =>
                                form.setData('phone', e.target.value)
                            }
                            className="h-11"
                        />
                        <InputError message={errors.phone} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="website">
                            Provider portal (optional)
                        </Label>
                        <Input
                            id="website"
                            type="url"
                            placeholder="https://"
                            value={form.data.website}
                            onChange={(e) =>
                                form.setData('website', e.target.value)
                            }
                            className="h-11"
                        />
                        <InputError message={errors.website} />
                    </div>
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="claims_address">
                        Claim submission address (optional)
                    </Label>
                    <textarea
                        id="claims_address"
                        className={textareaClass}
                        value={form.data.claims_address}
                        onChange={(e) =>
                            form.setData('claims_address', e.target.value)
                        }
                    />
                    <InputError message={errors.claims_address} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="aliases_text">
                        Other names (one per line)
                    </Label>
                    <textarea
                        id="aliases_text"
                        aria-describedby="aliases-help"
                        className={textareaClass}
                        value={form.data.aliases_text}
                        onChange={(e) =>
                            form.setData('aliases_text', e.target.value)
                        }
                    />
                    <p
                        id="aliases-help"
                        className="text-xs text-muted-foreground"
                    >
                        Spellings found in old spreadsheets, e.g. &ldquo;Delta
                        Dental of ST&rdquo;. Used to match payers during import.
                    </p>
                    {aliasErrors.map((message) => (
                        <InputError key={message} message={message} />
                    ))}
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="notes">Notes (optional)</Label>
                    <textarea
                        id="notes"
                        className={textareaClass}
                        value={form.data.notes}
                        onChange={(e) => form.setData('notes', e.target.value)}
                    />
                    <InputError message={errors.notes} />
                </div>
                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing}>
                        {company ? 'Save changes' : 'Add insurance company'}
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={index()}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

InsuranceCompanyForm.layout = {
    breadcrumbs: [{ title: 'Settings', href: settingsIndex() }],
};
