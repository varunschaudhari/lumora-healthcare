<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\Audit\AuditLogger;
use App\Services\Verifications\VerificationSearch;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A patient's verification history: who the patient is and every
 * verification recorded for them, newest first. Each verification is its
 * own record; none is ever overwritten by a later one. A patient from a
 * practice the user can't see is "not found".
 */
class PatientController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function show(Request $request, Patient $patient): Response
    {
        /** @var User $user */
        $user = $request->user();
        $patient->load('client:id,name');

        $editsCompleted = VerificationSearch::editsCompleted($user);
        $records = $patient->verifications()
            ->with(VerificationSearch::rowRelations())
            ->orderByDesc('verification_date')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->through(fn (VerificationRecord $record): array => VerificationSearch::row($record, $editsCompleted));

        $this->audit->record('patient.viewed', $patient, $patient->client_id, [], [
            'verifications' => $records->total(),
        ], $user);

        $latest = $patient->verifications()->latest('created_at')->latest('id')->first(['id', 'record_number']);

        return Inertia::render('patients/show', [
            'patient' => [
                'id' => $patient->id,
                'name' => $patient->full_name,
                'dob' => $patient->dob,
                'practicePatientId' => $patient->practice_patient_id,
                'practice' => $patient->client->name,
            ],
            'latest' => $latest !== null ? ['id' => $latest->id, 'recordNumber' => $latest->record_number] : null,
            'records' => $records,
        ]);
    }
}
