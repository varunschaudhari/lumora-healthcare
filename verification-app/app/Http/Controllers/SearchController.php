<?php

namespace App\Http\Controllers;

use App\Enums\SearchField;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\Access\ClientAccess;
use App\Services\Audit\AuditLogger;
use App\Services\Verifications\VerificationSearch;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The universal search (Patient Search in the sidebar): pick a field, type
 * a term, and narrow with filters. Only practices the user can see are
 * searched. The audit log records that a search was made and in which
 * field, never what was typed: search terms are often patient names.
 */
class SearchController extends Controller
{
    public function __construct(
        private readonly VerificationSearch $search,
        private readonly ClientAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate(VerificationSearch::rules());

        $field = SearchField::tryFrom((string) ($filters['field'] ?? '')) ?? SearchField::PatientName;
        $term = trim((string) ($filters['q'] ?? ''));
        $query = null;
        $results = null;
        $error = null;

        if ($term !== '') {
            try {
                $query = $this->search->search(VerificationRecord::query(), $field, $term);
            } catch (ValidationException $e) {
                // Shown under the search box, such as "Enter a date such as 12/24/2026."
                $error = $e->validator->errors()->first('q');
            }
        }

        if ($query !== null) {
            $query = $this->search->filter($query, $filters);
            $editsCompleted = VerificationSearch::editsCompleted($user);

            $results = $this->search->sort($query->with(VerificationSearch::rowRelations()), $filters['sort'] ?? null, $filters['direction'] ?? null, 'verification_date')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (VerificationRecord $record): array => VerificationSearch::row($record, $editsCompleted));

            $this->audit->record('search.performed', null, null, [], [
                'page' => 'search',
                'field' => $field->value,
                'filters' => VerificationSearch::filtersUsed($filters),
                'results' => $results->total(),
            ], $user);
        }

        return Inertia::render('search/index', [
            'results' => $results,
            'searchError' => $error,
            'filters' => [
                'field' => $field->value,
                'q' => $term !== '' ? $term : null,
                'practice' => $filters['practice'] ?? null,
                'status' => $filters['status'] ?? null,
                'form' => $filters['form'] ?? null,
                'employee' => $filters['employee'] ?? null,
                'from' => $filters['from'] ?? null,
                'to' => $filters['to'] ?? null,
                'sort' => $filters['sort'] ?? 'verification_date',
                'direction' => $filters['direction'] ?? 'desc',
            ],
            'fields' => SearchField::searchOptions(),
            'practices' => $this->access->clients($user)->orderBy('name')->get(['id', 'name', 'code']),
            'employees' => VerificationController::employeeOptions(),
            'options' => VerificationController::options(),
        ]);
    }
}
