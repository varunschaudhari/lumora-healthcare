<?php

namespace App\Services\Verifications;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds existing patients in one practice that might be the person being
 * entered, so staff can choose. It never decides on its own: a similar name
 * alone is not a match, and nothing is ever merged.
 *
 * A patient is a possible match when, in the same practice, it has:
 * - the same practice patient ID, or
 * - the same date of birth and the same first or last name, or
 * - exactly the same first and last name (shown so staff can check).
 */
final class PatientMatcher
{
    public const LIMIT = 10;

    /**
     * @return Collection<int, Patient>
     */
    public function candidates(
        string $clientId,
        ?string $firstName,
        ?string $lastName,
        ?string $dob,
        ?string $practicePatientId,
        ?string $exceptPatientId = null,
    ): Collection {
        $firstName = self::clean($firstName);
        $lastName = self::clean($lastName);
        $practicePatientId = self::clean($practicePatientId);
        $dobIndex = Patient::dobIndex(self::clean($dob));

        if ($practicePatientId === null && $dobIndex === null && ($firstName === null || $lastName === null)) {
            return new Collection;
        }

        return Patient::query()
            ->where('client_id', $clientId)
            ->when($exceptPatientId !== null, fn (Builder $query) => $query->whereKeyNot($exceptPatientId))
            ->where(function (Builder $query) use ($firstName, $lastName, $dobIndex, $practicePatientId): void {
                if ($practicePatientId !== null) {
                    $query->orWhere('practice_patient_id', $practicePatientId);
                }

                if ($dobIndex !== null && ($firstName !== null || $lastName !== null)) {
                    $query->orWhere(function (Builder $query) use ($firstName, $lastName, $dobIndex): void {
                        $query->where('dob_bidx', $dobIndex)->where(function (Builder $query) use ($firstName, $lastName): void {
                            if ($firstName !== null) {
                                $query->orWhere('first_name', $firstName);
                            }
                            if ($lastName !== null) {
                                $query->orWhere('last_name', $lastName);
                            }
                        });
                    });
                }

                if ($firstName !== null && $lastName !== null) {
                    $query->orWhere(fn (Builder $query) => $query->where('first_name', $firstName)->where('last_name', $lastName));
                }
            })
            ->withCount('verifications')
            ->withMax('verifications', 'verification_date')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(self::LIMIT)
            ->get();
    }

    private static function clean(?string $value): ?string
    {
        $value = $value !== null ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
