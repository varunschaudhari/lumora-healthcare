<?php

namespace App\Http\Controllers;

use App\Actions\Pdf\GenerateVerificationPdf;
use App\Actions\Verifications\SaveVerification;
use App\Enums\BenefitCategory;
use App\Enums\EligibilityStatus;
use App\Enums\FailureReason;
use App\Enums\FormType;
use App\Enums\FrequencyProcedure;
use App\Enums\MissingToothClause;
use App\Enums\Relationship;
use App\Enums\VerificationStatus;
use App\Http\Requests\Verifications\SaveVerificationRequest;
use App\Models\InsuranceCompany;
use App\Models\PdfVersion;
use App\Models\User;
use App\Models\VerificationDocument;
use App\Models\VerificationRecord;
use App\Models\VerificationStatusHistory;
use App\Services\Access\ClientAccess;
use App\Services\Audit\AuditLogger;
use App\Services\Verifications\VerificationData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * New verification (short or full form), the record page, editing and
 * re-verifying. Records from practices the user can't see are "not found".
 */
class VerificationController extends Controller
{
    public function __construct(
        private readonly ClientAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $filters = $request->validate([
            'practice' => ['nullable', 'string', 'size:26'],
            'status' => ['nullable', 'string', 'in:'.implode(',', array_column(VerificationStatus::cases(), 'value'))],
            'form' => ['nullable', 'string', 'in:short,full'],
            'q' => ['nullable', 'string', 'max:80'],
        ]);

        // Practices where this user may also change completed records.
        $editsCompleted = $user->isAdmin()
            ? null
            : DB::table('client_user')->where('user_id', $user->getKey())->where('can_edit_completed', true)->pluck('client_id')->all();

        $records = VerificationRecord::query()
            ->with(['client:id,name,code', 'patient:id,first_name,last_name', 'insuranceCompany:id,name', 'verifier:id,name'])
            ->when($filters['practice'] ?? null, fn (Builder $q, string $practice) => $q->where('client_id', $practice))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['form'] ?? null, fn (Builder $q, string $form) => $q->where('form_type', $form))
            ->when($filters['q'] ?? null, function (Builder $q, string $term): void {
                $term = trim($term);
                // A record number, or the start of the patient's first or last name.
                if (preg_match('/^VER-/i', $term) === 1) {
                    $q->where('record_number', 'like', strtoupper($term).'%');

                    return;
                }
                $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
                $q->whereHas('patient', fn (Builder $p) => $p->where('last_name', 'like', $like)->orWhere('first_name', 'like', $like));
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (VerificationRecord $record): array => [
                'id' => $record->id,
                'recordNumber' => $record->record_number,
                'practice' => $record->client->name,
                'patient' => $record->patient->full_name,
                'insuranceCompany' => $record->insuranceCompany?->name,
                'formType' => $record->form_type->value,
                'status' => $record->status->value,
                'eligibilityStatus' => $record->eligibility_status?->value,
                'verificationDate' => $record->verification_date?->format('Y-m-d'),
                'verifiedBy' => $record->verifier?->name,
                'updatedAt' => $record->updated_at?->toIso8601String(),
                'canEdit' => ! $record->isCompleted() || $editsCompleted === null || in_array($record->client_id, $editsCompleted, true),
                'canPdf' => $record->canHavePdf(),
            ]);

        return Inertia::render('verifications/index', [
            'records' => $records,
            'filters' => [
                'practice' => $filters['practice'] ?? null,
                'status' => $filters['status'] ?? null,
                'form' => $filters['form'] ?? null,
                'q' => $filters['q'] ?? null,
            ],
            'practices' => $this->access->clients($user)->orderBy('name')->get(['id', 'name', 'code']),
            'options' => self::options(),
        ]);
    }

    /**
     * A blank form, or with ?from= a new verification that starts from an
     * earlier one (Re-verify). Re-verifying copies who the patient is and
     * their insurance; eligibility and benefits start blank so they are
     * confirmed again.
     */
    public function create(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $data = VerificationData::blank();
        $previous = null;

        $fromId = $request->query('from');
        if (is_string($fromId) && $fromId !== '') {
            $previous = VerificationRecord::query()->findOrFail($fromId);
            $copy = VerificationData::form($previous);

            foreach ([
                'client_id', 'form_type', 'patient_id', 'patient_first_name', 'patient_last_name', 'practice_patient_id',
                'patient_dob', 'relationship_to_subscriber', 'subscriber_first_name', 'subscriber_last_name',
                'subscriber_dob', 'insurance_company_id', 'plan_name', 'member_id', 'group_name', 'group_number', 'payer_id',
            ] as $field) {
                $data[$field] = $copy[$field];
            }

            $data['previous_verification_id'] = $previous->id;
        } else {
            $practice = $request->query('practice');
            if (is_string($practice) && $this->access->canAccess($user, $practice)) {
                $data['client_id'] = $practice;
            }
            if ($request->query('form') === 'full') {
                $data['form_type'] = 'full';
            }
        }

        $data['verification_date'] = now((string) config('lumora.report_timezone'))->toDateString();

        return Inertia::render('verifications/form', [
            ...$this->formProps($user, null),
            'verification' => $data,
            'previous' => $previous !== null ? [
                'id' => $previous->id,
                'recordNumber' => $previous->record_number,
                'verificationDate' => $previous->verification_date?->format('Y-m-d'),
            ] : null,
        ]);
    }

    public function store(SaveVerificationRequest $request, SaveVerification $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $record = $save->handle($user, $request->verificationData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':number saved.', ['number' => $record->record_number])]);

        return to_route('verifications.show', $record);
    }

    public function show(Request $request, VerificationRecord $verification): Response
    {
        /** @var User $user */
        $user = $request->user();
        $verification->load([
            'client:id,name,code', 'insuranceCompany:id,name', 'verifier:id,name', 'creator:id,name', 'updater:id,name',
            'previousVerification:id,record_number', 'statusHistory.changer:id,name', 'documents.uploader:id,name',
            'pdfVersions.generator:id,name',
        ]);

        $this->audit->record('verification.viewed', $verification, $verification->client_id, [], [
            'record_number' => $verification->record_number,
        ], $user);

        $others = VerificationRecord::query()
            ->where('client_id', $verification->client_id)
            ->where('patient_id', $verification->patient_id)
            ->whereKeyNot($verification->id)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['id', 'record_number', 'form_type', 'status', 'eligibility_status', 'verification_date', 'created_at']);

        return Inertia::render('verifications/show', [
            'verification' => VerificationData::form($verification),
            'meta' => [
                'id' => $verification->id,
                'recordNumber' => $verification->record_number,
                'practice' => $verification->client->name,
                'insuranceCompany' => $verification->insuranceCompany?->name,
                'verifiedBy' => $verification->verifier?->name,
                'createdBy' => $verification->creator?->name,
                'updatedBy' => $verification->updater?->name,
                'createdAt' => $verification->created_at?->toIso8601String(),
                'updatedAt' => $verification->updated_at?->toIso8601String(),
                'completedAt' => $verification->completed_at?->toIso8601String(),
                'previous' => $verification->previousVerification !== null ? [
                    'id' => $verification->previousVerification->id,
                    'recordNumber' => $verification->previousVerification->record_number,
                ] : null,
            ],
            'history' => $verification->statusHistory->map(fn (VerificationStatusHistory $row): array => [
                'id' => $row->id,
                'from' => $row->from_status?->value,
                'to' => $row->to_status->value,
                'failureReason' => $row->failure_reason?->value,
                'comment' => $row->comment,
                'by' => $row->changer?->name,
                'at' => $row->changed_at->toIso8601String(),
            ]),
            'documents' => $verification->documents->map(fn (VerificationDocument $document): array => [
                'id' => $document->id,
                'name' => $document->original_name,
                'sizeBytes' => $document->size_bytes,
                'uploadedBy' => $document->uploader?->name,
                'uploadedAt' => $document->created_at?->toIso8601String(),
                'removedAt' => $document->removed_at?->toIso8601String(),
            ]),
            'otherVerifications' => $others->map(fn (VerificationRecord $record): array => [
                'id' => $record->id,
                'recordNumber' => $record->record_number,
                'formType' => $record->form_type->value,
                'status' => $record->status->value,
                'eligibilityStatus' => $record->eligibility_status?->value,
                'verificationDate' => $record->verification_date?->format('Y-m-d'),
            ]),
            'pdf' => [
                'available' => $verification->canHavePdf(),
                'latestIsCurrent' => GenerateVerificationPdf::latestIsCurrent($verification, $verification->pdfVersions->first()),
                'versions' => $verification->pdfVersions->map(fn (PdfVersion $version): array => [
                    'id' => $version->id,
                    'versionNo' => $version->version_no,
                    'reason' => $version->reason->label(),
                    'generatedBy' => $version->generator->name,
                    'generatedAt' => $version->generated_at->toIso8601String(),
                    'sizeBytes' => $version->size_bytes,
                ]),
            ],
            'can' => [
                'edit' => Gate::forUser($user)->allows('update', $verification),
                'manageDocuments' => Gate::forUser($user)->allows('manageDocuments', $verification),
            ],
            'attachments' => self::attachmentRules(),
            'options' => self::options(),
        ]);
    }

    public function edit(Request $request, VerificationRecord $verification): Response
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $verification);

        return Inertia::render('verifications/form', [
            ...$this->formProps($user, $verification),
            'verification' => VerificationData::form($verification),
            'record' => [
                'id' => $verification->id,
                'recordNumber' => $verification->record_number,
                'status' => $verification->status->value,
                'requiresReason' => $verification->isCompleted(),
            ],
            'previous' => null,
        ]);
    }

    public function update(SaveVerificationRequest $request, VerificationRecord $verification, SaveVerification $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $verification);

        $record = $save->handle($user, $request->verificationData(), $verification);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':number updated.', ['number' => $record->record_number])]);

        return to_route('verifications.show', $record);
    }

    /**
     * What the form needs besides the record: the practices and insurance
     * companies to choose from, and the option lists.
     *
     * @return array<string, mixed>
     */
    private function formProps(User $user, ?VerificationRecord $record): array
    {
        $companies = InsuranceCompany::query()
            ->with('aliases:id,insurance_company_id,alias')
            ->where(fn (Builder $q) => $q->where('is_active', true)->when(
                $record?->insurance_company_id !== null,
                fn (Builder $q) => $q->orWhere('id', $record?->insurance_company_id),
            ))
            ->orderBy('name')
            ->get()
            ->map(fn (InsuranceCompany $company): array => [
                'id' => $company->id,
                'name' => $company->name,
                'defaultPayerId' => $company->default_payer_id,
                'aliases' => $company->aliases->pluck('alias')->all(),
                'isActive' => $company->is_active,
            ]);

        $practices = $record !== null
            ? $this->access->clients($user)->whereKey($record->client_id)->get(['id', 'name', 'code'])
            : $this->access->clients($user)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);

        return [
            'practices' => $practices,
            'insuranceCompanies' => $companies,
            'options' => self::options(),
            'today' => now((string) config('lumora.report_timezone'))->toDateString(),
            'record' => null,
        ];
    }

    /**
     * @return array<string, array<int, array{value: string, label: string}>>
     */
    public static function options(): array
    {
        return [
            'formTypes' => FormType::options(),
            'statuses' => VerificationStatus::options(),
            'eligibilityStatuses' => EligibilityStatus::options(),
            'failureReasons' => FailureReason::options(),
            'relationships' => Relationship::options(),
            'benefitCategories' => BenefitCategory::options(),
            'frequencyProcedures' => FrequencyProcedure::options(),
            'missingToothClauses' => MissingToothClause::options(),
        ];
    }

    /**
     * @return array{maxKb: int, types: list<string>}
     */
    public static function attachmentRules(): array
    {
        /** @var list<string> $types */
        $types = config('lumora.attachments.types');

        return ['maxKb' => (int) config('lumora.attachments.max_kb'), 'types' => $types];
    }
}
