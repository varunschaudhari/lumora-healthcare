<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Models\User;
use App\Services\Access\ClientAccess;
use App\Services\Verifications\PatientMatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * While staff type a patient's details, lists existing patients in the same
 * practice who might be the same person, so they can choose one or confirm
 * a new patient. A POST, so dates of birth never appear in URLs or logs, and
 * the search terms are not written to the audit log.
 */
class PatientMatchController extends Controller
{
    public function __invoke(Request $request, ClientAccess $access, PatientMatcher $matcher): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'client_id' => ['required', 'string', Rule::in($access->clients($user)->pluck('id')->all())],
            'first_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'dob' => ['nullable', 'date_format:Y-m-d'],
            'practice_patient_id' => ['nullable', 'string', 'max:50'],
            'except_patient_id' => ['nullable', 'string', 'size:26'],
        ]);

        $matches = $matcher->candidates(
            $data['client_id'],
            $data['first_name'] ?? null,
            $data['last_name'] ?? null,
            $data['dob'] ?? null,
            $data['practice_patient_id'] ?? null,
            $data['except_patient_id'] ?? null,
        );

        return response()->json([
            'matches' => $matches->map(fn (Patient $patient): array => [
                'id' => $patient->id,
                'firstName' => $patient->first_name,
                'lastName' => $patient->last_name,
                'practicePatientId' => $patient->practice_patient_id,
                'dob' => $patient->dob,
                'verificationCount' => (int) $patient->getAttribute('verifications_count'),
                'lastVerificationDate' => $patient->getAttribute('verifications_max_verification_date'),
            ])->values(),
        ]);
    }
}
