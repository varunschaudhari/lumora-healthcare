import { Checkbox } from '@/components/ui/checkbox';

export type PracticeOption = {
    id: string;
    name: string;
    code: string;
    is_active: boolean;
};

export type Assignment = {
    client_id: string;
    can_edit_completed: boolean;
};

/**
 * Choose which practices an employee can see, and where they may edit
 * verifications after they're marked Completed.
 */
export function PracticeAccessPicker({
    practices,
    value,
    onChange,
    error,
}: {
    practices: PracticeOption[];
    value: Assignment[];
    onChange: (next: Assignment[]) => void;
    error?: string;
}) {
    const find = (id: string) => value.find((a) => a.client_id === id);

    const toggleSee = (id: string, checked: boolean) =>
        onChange(
            checked
                ? [...value, { client_id: id, can_edit_completed: false }]
                : value.filter((a) => a.client_id !== id),
        );

    const toggleEdit = (id: string, checked: boolean) =>
        onChange(
            value.map((a) =>
                a.client_id === id ? { ...a, can_edit_completed: checked } : a,
            ),
        );

    if (practices.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                No practices yet. Add one under Settings → Practices first.
            </p>
        );
    }

    return (
        <fieldset className="space-y-2">
            <legend className="mb-2 text-sm font-semibold">
                Practice access
            </legend>
            {practices.map((practice) => {
                const assigned = find(practice.id);
                const seeId = `see-${practice.id}`;
                const editId = `edit-${practice.id}`;

                return (
                    <div
                        key={practice.id}
                        className="rounded-xl border border-border p-3"
                    >
                        <div className="flex min-h-7 items-center gap-3">
                            <Checkbox
                                id={seeId}
                                checked={assigned !== undefined}
                                onCheckedChange={(checked) =>
                                    toggleSee(practice.id, checked === true)
                                }
                            />
                            <label
                                htmlFor={seeId}
                                className="text-sm font-semibold"
                            >
                                {practice.name}
                                {!practice.is_active && (
                                    <span className="ml-2 text-xs font-normal text-muted-foreground">
                                        (deactivated)
                                    </span>
                                )}
                            </label>
                        </div>
                        {assigned && (
                            <div className="mt-2 flex min-h-7 items-center gap-3 pl-7">
                                <Checkbox
                                    id={editId}
                                    checked={assigned.can_edit_completed}
                                    onCheckedChange={(checked) =>
                                        toggleEdit(
                                            practice.id,
                                            checked === true,
                                        )
                                    }
                                />
                                <label
                                    htmlFor={editId}
                                    className="text-sm text-muted-foreground"
                                >
                                    Can edit completed verifications
                                </label>
                            </div>
                        )}
                    </div>
                );
            })}
            {error && <p className="text-sm text-red-600">{error}</p>}
        </fieldset>
    );
}
