import { AlertTriangle, UserCheck } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { postJson } from '@/lib/http';
import { formatDate } from '@/lib/verification';
import { patientMatches } from '@/routes/verifications';
import type { PatientMatch } from '@/types/verification';

type Search = {
    client_id: string | null;
    first_name: string | null;
    last_name: string | null;
    dob: string | null;
    practice_patient_id: string | null;
    except_patient_id: string | null;
};

/**
 * Lists existing patients in the practice who might be the person being
 * entered. Staff choose one, or confirm it's a different person. Nothing is
 * ever merged automatically.
 */
export function PatientMatches({
    search,
    confirmedNew,
    onConfirmNew,
    onChoose,
    error,
}: {
    search: Search;
    confirmedNew: boolean;
    onConfirmNew: (value: boolean) => void;
    onChoose: (match: PatientMatch) => void;
    error?: string;
}) {
    const [matches, setMatches] = useState<PatientMatch[]>([]);
    const key = JSON.stringify(search);

    useEffect(() => {
        const params = JSON.parse(key) as Search;
        const hasEnough =
            params.client_id !== null &&
            (Boolean(params.practice_patient_id) ||
                Boolean(params.dob) ||
                (Boolean(params.first_name) && Boolean(params.last_name)));

        if (!hasEnough) {
            setMatches([]);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            postJson<{ matches: PatientMatch[] }>(
                patientMatches().url,
                params,
                controller.signal,
            )
                .then((reply) => setMatches(reply.matches))
                .catch(() => {
                    // A failed lookup only hides suggestions; the server still checks on save.
                });
        }, 400);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [key]);

    if (matches.length === 0) {
        return null;
    }

    return (
        <div
            className="rounded-xl border border-[#F0C36D] bg-[#FFF8EA] p-4"
            role="region"
            aria-label="Possible matching patients"
        >
            <div className="flex items-start gap-2">
                <AlertTriangle
                    className="mt-0.5 size-5 shrink-0 text-[#7A4E0B]"
                    aria-hidden="true"
                />
                <div>
                    <p className="font-bold text-[#5C3A06]">
                        {matches.length === 1
                            ? 'This may be a patient who is already in this practice'
                            : `${matches.length} patients in this practice may be this person`}
                    </p>
                    <p className="mt-0.5 text-sm text-[#5C3A06]">
                        Patients are never merged automatically. Choose the
                        right patient, or confirm this is a different person.
                    </p>
                </div>
            </div>
            <ul className="mt-3 divide-y divide-[#F0D9A8] rounded-lg border border-[#F0D9A8] bg-white">
                {matches.map((match) => (
                    <li
                        key={match.id}
                        className="flex flex-wrap items-center justify-between gap-3 px-3 py-2.5"
                    >
                        <div className="text-sm">
                            <p className="font-semibold">
                                {match.firstName} {match.lastName}
                            </p>
                            <p className="text-muted-foreground">
                                Born {formatDate(match.dob) ?? 'not recorded'}
                                {' · '}Patient ID{' '}
                                {match.practicePatientId ?? 'none'}
                                {' · '}
                                {match.verificationCount === 1
                                    ? '1 verification'
                                    : `${match.verificationCount} verifications`}
                                {match.lastVerificationDate &&
                                    `, last ${formatDate(match.lastVerificationDate)}`}
                            </p>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => onChoose(match)}
                        >
                            <UserCheck className="size-4" aria-hidden="true" />
                            Use this patient
                        </Button>
                    </li>
                ))}
            </ul>
            <label className="mt-3 flex min-h-10 items-center gap-2 text-sm font-semibold text-[#5C3A06]">
                <Checkbox
                    checked={confirmedNew}
                    onCheckedChange={(value) => onConfirmNew(value === true)}
                />
                None of these: this is a different person, create a new patient
            </label>
            {error && (
                <p className="mt-1 text-sm font-semibold text-red-700">
                    {error}
                </p>
            )}
        </div>
    );
}
