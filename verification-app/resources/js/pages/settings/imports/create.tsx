import { Head, useForm } from '@inertiajs/react';
import { FileUp } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { SegmentedChoice } from '@/components/verification/segmented-choice';
import { selectClass } from '@/components/verification/result-filters';
import { index as settingsIndex } from '@/routes/settings';
import { store } from '@/routes/settings/imports';
import type { PracticeOption } from '@/types/verification';

type Props = {
    practices: PracticeOption[];
    limits: { maxKb: number; types: string[] };
};

/**
 * Step 1 of an import: the practice, the form the rows fill, and the file.
 */
export default function ImportCreate({ practices, limits }: Props) {
    const form = useForm<{
        client_id: string;
        form_type: string;
        file: File | null;
        upload_anyway: boolean;
    }>({
        client_id: practices.length === 1 ? practices[0].id : '',
        form_type: 'short',
        file: null,
        upload_anyway: false,
    });
    const repeated =
        form.errors.upload_anyway !== undefined || form.data.upload_anyway;

    return (
        <>
            <Head title="New import" />
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(store(), { forceFormData: true });
                }}
                className="max-w-2xl space-y-5 rounded-2xl border border-border bg-card p-5 md:p-6"
            >
                <div>
                    <h2 className="text-lg font-bold">New import</h2>
                    <p className="text-sm text-muted-foreground">
                        Step 1 of 3. Next you&rsquo;ll match the columns, then
                        check the rows before anything is imported.
                    </p>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="import-practice">Practice</Label>
                    <select
                        id="import-practice"
                        className={selectClass}
                        value={form.data.client_id}
                        required
                        onChange={(e) =>
                            form.setData('client_id', e.target.value)
                        }
                    >
                        <option value="">
                            Choose the practice these verifications belong to
                        </option>
                        {practices.map((practice) => (
                            <option key={practice.id} value={practice.id}>
                                {practice.name}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.client_id} />
                </div>
                <div className="grid gap-1.5">
                    <span className="text-sm font-medium">Form</span>
                    <SegmentedChoice
                        label="Form"
                        id="import-form"
                        value={form.data.form_type}
                        options={[
                            { value: 'short', label: 'Short form' },
                            { value: 'full', label: 'Full form' },
                        ]}
                        onChange={(value) => form.setData('form_type', value)}
                    />
                    <InputError message={form.errors.form_type} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="import-file">Spreadsheet</Label>
                    <input
                        id="import-file"
                        type="file"
                        required
                        accept={limits.types
                            .map((type) => `.${type}`)
                            .join(',')}
                        onChange={(e) =>
                            form.setData('file', e.target.files?.[0] ?? null)
                        }
                        className="block w-full text-sm file:mr-3 file:min-h-10 file:rounded-md file:border-0 file:bg-secondary file:px-3 file:font-semibold"
                    />
                    <p className="text-xs text-muted-foreground">
                        {limits.types.map((type) => `.${type}`).join(' or ')},
                        up to {Math.round(limits.maxKb / 1024)} MB. Stored
                        encrypted; the file and its raw rows are deleted 30 days
                        after the import finishes.
                    </p>
                    <InputError message={form.errors.file} />
                </div>
                {repeated && (
                    <div className="flex items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 p-3">
                        <Checkbox
                            id="upload-anyway"
                            checked={form.data.upload_anyway}
                            onCheckedChange={(checked) =>
                                form.setData('upload_anyway', checked === true)
                            }
                        />
                        <Label
                            htmlFor="upload-anyway"
                            className="text-sm font-normal"
                        >
                            Upload it anyway. I know this file was uploaded
                            before, and any patients already in the practice
                            will be shown as possible duplicates for me to
                            decide.
                        </Label>
                    </div>
                )}
                <Button type="submit" disabled={form.processing}>
                    <FileUp className="size-4" aria-hidden="true" />
                    Upload
                </Button>
            </form>
        </>
    );
}

ImportCreate.layout = {
    breadcrumbs: [{ title: 'Settings', href: settingsIndex() }],
};
