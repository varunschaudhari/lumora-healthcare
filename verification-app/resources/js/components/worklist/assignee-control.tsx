import { router } from '@inertiajs/react';
import { HandHelping, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { assign, claim, release } from '@/routes/verifications';
import type { StaffOption } from '@/types/worklist';

const UNASSIGNED = 'unassigned';

/**
 * Who has a verification, and the buttons to change it: Claim (unassigned
 * work), Hand back (your own), or for admins a list of everyone who can see
 * the practice. Assigning never changes the record itself.
 */
export function AssigneeControl({
    recordId,
    recordNumber,
    practiceId,
    assignee,
    can,
    staff,
}: {
    recordId: string;
    recordNumber: string;
    practiceId: string;
    assignee: { id: string; name: string } | null;
    can: { claim: boolean; release: boolean; assign: boolean };
    staff: StaffOption[];
}) {
    const [busy, setBusy] = useState(false);
    const options = { preserveScroll: true, onFinish: () => setBusy(false) };

    if (can.assign) {
        const eligible = staff.filter(
            (person) =>
                person.isAdmin || person.practiceIds.includes(practiceId),
        );

        return (
            <Select
                value={assignee?.id ?? UNASSIGNED}
                disabled={busy}
                onValueChange={(value) => {
                    setBusy(true);
                    router.put(
                        assign(recordId).url,
                        { assignee: value === UNASSIGNED ? null : value },
                        options,
                    );
                }}
            >
                <SelectTrigger
                    className="h-10 w-full min-w-44"
                    aria-label={`Assigned to, for ${recordNumber}`}
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={UNASSIGNED}>Unassigned</SelectItem>
                    {eligible.map((person) => (
                        <SelectItem key={person.id} value={person.id}>
                            {person.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        );
    }

    return (
        <div className="flex flex-wrap items-center gap-2">
            <span className={assignee ? '' : 'text-muted-foreground'}>
                {assignee?.name ?? 'Unassigned'}
            </span>
            {can.claim && (
                <Button
                    size="sm"
                    variant="outline"
                    disabled={busy}
                    onClick={() => {
                        setBusy(true);
                        router.post(claim(recordId).url, {}, options);
                    }}
                >
                    <HandHelping className="size-4" aria-hidden="true" />
                    Claim<span className="sr-only"> {recordNumber}</span>
                </Button>
            )}
            {can.release && (
                <Button
                    size="sm"
                    variant="ghost"
                    disabled={busy}
                    onClick={() => {
                        setBusy(true);
                        router.post(release(recordId).url, {}, options);
                    }}
                >
                    <Undo2 className="size-4" aria-hidden="true" />
                    Hand back<span className="sr-only"> {recordNumber}</span>
                </Button>
            )}
        </div>
    );
}
