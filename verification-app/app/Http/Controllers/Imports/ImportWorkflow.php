<?php

namespace App\Http\Controllers\Imports;

use App\Enums\FormType;
use App\Enums\ImportField;
use App\Enums\ImportKind;
use App\Enums\ImportResolution;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Http\Controllers\Controller;
use App\Jobs\CheckImportRows;
use App\Jobs\RunImportBatch;
use App\Models\Client;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\InsuranceCompany;
use App\Models\Patient;
use App\Models\User;
use App\Services\Access\ClientAccess;
use App\Services\Audit\AuditLogger;
use App\Services\Imports\ImportFiles;
use App\Services\Imports\ImportProcessor;
use App\Services\Imports\RowParser;
use App\Services\Imports\SpreadsheetReader;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The steps of a spreadsheet import, shared by both kinds: upload, match the
 * columns, check the rows, match unknown insurance company names, decide any
 * possible duplicate patients (never merged automatically), then import.
 * Every step is audited.
 *
 * Each kind has its own controller, routes and pages, and only ever opens
 * its own kind of import: verification history (admins, under Settings) and
 * appointment schedules (admins, and staff for their own practices).
 */
abstract class ImportWorkflow extends Controller
{
    public function __construct(
        protected readonly ImportFiles $files,
        protected readonly SpreadsheetReader $reader,
        protected readonly ImportProcessor $processor,
        protected readonly AuditLogger $audit,
        protected readonly ClientAccess $access,
    ) {}

    /** The kind of import this controller handles. */
    abstract protected function kind(): ImportKind;

    /** Route name prefix, for example the Settings one. */
    abstract protected function routes(): string;

    /** Page name prefix, for example the Settings one. */
    abstract protected function pages(): string;

    /**
     * The practices this user can import for.
     *
     * @return Builder<Client>
     */
    protected function practices(User $user): Builder
    {
        return $this->access->clients($user)->where('is_active', true);
    }

    /**
     * An import of another kind is "not found" here.
     */
    protected function authorizeImport(Import $import): void
    {
        abort_unless($import->kind === $this->kind(), 404);
    }

    public function index(): Response
    {
        $imports = Import::query()
            ->where('kind', $this->kind()->value)
            ->with(['client:id,name', 'uploader:id,name'])
            ->latest()
            ->paginate(20)
            ->through(fn (Import $import): array => [
                'id' => $import->id,
                'fileName' => $import->original_filename,
                'practice' => $import->client->name,
                'formType' => $import->form_type->value,
                'kind' => $import->kind->value,
                'status' => $import->status->value,
                'statusLabel' => $import->status->label(),
                'totalRows' => $import->total_rows,
                'importedRows' => $import->imported_rows,
                'errorRows' => $import->error_rows,
                'uploadedBy' => $import->uploader->name,
                'createdAt' => $import->created_at?->toIso8601String(),
            ]);

        return Inertia::render($this->pages().'/index', ['imports' => $imports]);
    }

    public function create(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render($this->pages().'/create', [
            'practices' => $this->practices($user)->orderBy('name')->get(['id', 'name', 'code']),
            'limits' => ['maxKb' => (int) config('lumora.imports.max_kb'), 'types' => config('lumora.imports.types')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var list<string> $types */
        $types = config('lumora.imports.types');

        $data = $request->validate([
            'client_id' => ['required', 'string', Rule::in($this->practices($user)->pluck('id')->all())],
            'form_type' => ['required', Rule::enum(FormType::class)],
            'file' => ['required', 'file', 'extensions:'.implode(',', $types), 'mimes:xlsx,csv,txt', 'max:'.(int) config('lumora.imports.max_kb')],
            'upload_anyway' => ['boolean'],
        ], [
            'client_id.in' => 'Choose one of your practices.',
            'file.extensions' => 'Upload the sheet as .xlsx or .csv (in Google Sheets: File → Download).',
            'file.mimes' => 'Upload the sheet as .xlsx or .csv (in Google Sheets: File → Download).',
            'file.max' => 'The file is too large. The limit is '.round((int) config('lumora.imports.max_kb') / 1024).' MB.',
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $hash = hash('sha256', (string) $file->get());

        // The same file uploaded before.
        $earlier = Import::query()->with('uploader:id,name')->where('file_sha256', $hash)
            ->where('status', '!=', ImportStatus::Cancelled->value)->latest()->first();
        if ($earlier !== null && ! $request->boolean('upload_anyway')) {
            throw ValidationException::withMessages([
                'file' => 'This exact file was uploaded on '.$earlier->created_at?->timezone((string) config('lumora.report_timezone'))->format('M j, Y')
                    .' by '.$earlier->uploader->name.' (import '.strtolower($earlier->status->label()).'). Tick “Upload it anyway” only if you mean to import it again.',
                'upload_anyway' => 'duplicate',
            ]);
        }

        try {
            $sheets = $this->files->withUpload($file, fn (string $path, string $type): array => $this->reader->sheetNames($path, $type));
            $sheet = count($sheets) === 1 ? $sheets[0] : null;
            $headers = $sheet !== null
                ? $this->files->withUpload($file, fn (string $path, string $type): array => $this->reader->headers($path, $type, $type === 'csv' ? null : $sheet))
                : null;
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => 'The file couldn’t be read. Save it again as .xlsx or .csv and upload it.']);
        }

        if ($headers === []) {
            throw ValidationException::withMessages(['file' => 'The file has no rows. Check you downloaded the right sheet.']);
        }

        $stored = $this->files->store((string) $data['client_id'], $file);
        $import = Import::create([
            'client_id' => $data['client_id'],
            'kind' => $this->kind(),
            'uploaded_by' => $user->id,
            'original_filename' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 190),
            'storage_path' => $stored['path'],
            'file_sha256' => $hash,
            'sheets' => $sheets,
            'sheet_name' => ImportFiles::type($file->getClientOriginalName()) === 'csv' ? null : $sheet,
            'form_type' => $data['form_type'],
            'status' => ImportStatus::Uploaded,
            'headers' => $headers,
            'column_mapping' => $headers !== null ? RowParser::suggest($headers, (string) $data['form_type'], $this->kind()) : null,
        ]);

        $this->audit->record('import.uploaded', $import, $import->client_id, [
            'original_filename' => ['old' => null, 'new' => $import->original_filename],
        ], ['kind' => $this->kind()->value, 'form_type' => $import->form_type->value, 'repeat_of_earlier_file' => $earlier !== null], $user);

        return to_route($this->routes().'.show', $import);
    }

    public function show(Import $import): Response
    {
        $this->authorizeImport($import);
        $import->load(['client:id,name', 'uploader:id,name']);
        $open = $import->status->isOpen();

        return Inertia::render($this->pages().'/show', [
            'import' => [
                'id' => $import->id,
                'kind' => $import->kind->value,
                'fileName' => $import->original_filename,
                'practice' => $import->client->name,
                'formType' => $import->form_type->value,
                'status' => $import->status->value,
                'statusLabel' => $import->status->label(),
                'problem' => $import->problem,
                'sheets' => $import->sheets ?? [],
                'sheetName' => $import->sheet_name,
                'headers' => $import->headers ?? [],
                'mapping' => array_values($import->column_mapping ?? []),
                'findings' => [
                    'unknownEmployees' => $import->findings['unknown_employees'] ?? [],
                    'unknownPayers' => $import->findings['unknown_payers'] ?? [],
                ],
                'counts' => [
                    'total' => $import->total_rows,
                    'valid' => $import->valid_rows,
                    'duplicates' => $import->duplicate_rows,
                    'errors' => $import->error_rows,
                    'imported' => $import->imported_rows,
                    'skipped' => $import->skipped_rows,
                    'alreadyRequested' => $import->kind === ImportKind::Schedule ? $this->processor->alreadyRequested($import) : 0,
                ],
                'unresolved' => $this->processor->unresolvedKeys($import),
                'uploadedBy' => $import->uploader->name,
                'createdAt' => $import->created_at?->toIso8601String(),
                'finishedAt' => $import->finished_at?->toIso8601String(),
                'rawPurged' => $import->raw_purged_at !== null,
                'stalled' => $import->status === ImportStatus::Importing && $import->updated_at?->lessThan(now()->subMinutes(2)) === true,
            ],
            'fields' => ImportField::optionsFor($import->form_type->value, $import->kind),
            'mappingProblems' => $import->column_mapping !== null ? RowParser::mappingProblems($import->column_mapping, $import->kind) : [],
            'payers' => $open ? InsuranceCompany::query()->orderBy('name')->get(['id', 'name']) : [],
            'duplicates' => $import->status === ImportStatus::Checked ? $this->duplicateGroups($import) : [],
            'errors' => in_array($import->status, [ImportStatus::Checked, ImportStatus::Importing, ImportStatus::Completed], true) ? $this->errorRows($import) : [],
            'resolutions' => ImportResolution::options(),
        ]);
    }

    /**
     * Chooses the sheet of a workbook with several, and reads its headers.
     */
    public function sheet(Request $request, Import $import): RedirectResponse
    {
        $this->authorizeImport($import);
        abort_unless($import->status === ImportStatus::Uploaded, 409);
        $data = $request->validate(['sheet' => ['required', 'string', Rule::in($import->sheets ?? [])]]);

        $headers = $this->files->withDecrypted($import, fn (string $path, string $type): array => $this->reader->headers($path, $type, (string) $data['sheet']));
        ImportRow::query()->where('import_id', $import->id)->delete();
        $import->forceFill([
            'sheet_name' => $data['sheet'],
            'headers' => $headers,
            'column_mapping' => RowParser::suggest($headers, $import->form_type->value, $import->kind),
            'total_rows' => 0,
        ])->save();

        return back();
    }

    /**
     * Saves the column mapping and checks every row.
     */
    public function mapping(Request $request, Import $import): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeImport($import);
        abort_unless($import->status->isOpen() && $import->headers !== null, 409);

        $allowed = array_column(ImportField::optionsFor($import->form_type->value, $import->kind), 'value');
        $data = $request->validate([
            'mapping' => ['required', 'array', 'size:'.count($import->headers)],
            'mapping.*' => ['nullable', 'string', Rule::in($allowed)],
        ]);
        /** @var list<string|null> $mapping */
        $mapping = array_map(fn ($field): ?string => $field === '' ? null : $field, array_values($data['mapping']));

        $problems = RowParser::mappingProblems($mapping, $import->kind);
        if ($problems !== []) {
            throw ValidationException::withMessages(['mapping' => $problems]);
        }

        $import->forceFill(['column_mapping' => $mapping])->save();
        $this->audit->record('import.mapping_confirmed', $import, $import->client_id, [], [
            'columns' => count($mapping),
            'mapped' => count(array_filter($mapping)),
        ], $user);

        $this->check($import, $user);

        return back();
    }

    /**
     * Matches insurance company names the check didn't know to companies (saved
     * as other names, used from now on), then checks the rows again.
     */
    public function payers(Request $request, Import $import): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeImport($import);
        abort_unless($import->status === ImportStatus::Checked, 409);

        $unknown = array_keys($import->findings['unknown_payers'] ?? []);
        $data = $request->validate([
            'payers' => ['required', 'array'],
            'payers.*.name' => ['required', 'string', Rule::in($unknown)],
            'payers.*.insurance_company_id' => ['nullable', 'string', Rule::exists('insurance_companies', 'id')],
        ]);

        $added = 0;
        DB::transaction(function () use ($data, &$added): void {
            foreach ($data['payers'] as $choice) {
                if (empty($choice['insurance_company_id'])) {
                    continue;
                }
                $company = InsuranceCompany::query()->whereKey((string) $choice['insurance_company_id'])->firstOrFail();
                $company->aliases()->firstOrCreate(
                    ['normalized_alias' => InsuranceCompany::normalize((string) $choice['name'])],
                    ['alias' => mb_substr((string) $choice['name'], 0, 150)],
                );
                $added++;
            }
        });

        $this->audit->record('import.payers_matched', $import, $import->client_id, [], ['names' => $added], $user);
        $this->check($import, $user);

        return back();
    }

    /**
     * Decisions for possible duplicate patients: one patient at a time, or
     * in bulk (link every exact match, or keep every remaining one as new).
     */
    public function duplicates(Request $request, Import $import): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeImport($import);
        abort_unless($import->status === ImportStatus::Checked, 409);

        $data = $request->validate([
            'action' => ['required', 'in:one,link_exact,create_remaining'],
            'patient_key' => ['required_if:action,one', 'nullable', 'string', 'size:64'],
            'resolution' => ['required_if:action,one', 'nullable', Rule::enum(ImportResolution::class)],
            'patient_id' => ['nullable', 'string', 'size:26'],
        ]);

        $rows = 0;
        if ($data['action'] === 'one') {
            $rows = $this->processor->resolve($import, (string) $data['patient_key'], ImportResolution::from((string) $data['resolution']), $data['patient_id'] ?? null, $user);
        } else {
            foreach ($this->unresolvedFirstRows($import) as $row) {
                $person = ImportProcessor::patientOf($row, $import);
                if ($data['action'] === 'create_remaining') {
                    $rows += $this->processor->resolve($import, (string) $row->patient_key, ImportResolution::CreateNew, null, $user);

                    continue;
                }
                $exact = Patient::query()->whereIn('id', $row->candidate_patient_ids ?? [])->get()
                    ->filter(fn (Patient $patient): bool => ImportProcessor::isExactMatch($person, $patient));
                if ($exact->count() === 1) {
                    $rows += $this->processor->resolve($import, (string) $row->patient_key, ImportResolution::LinkExisting, (string) $exact->first()?->id, $user);
                }
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count row decided.|:count rows decided.', $rows, ['count' => $rows])]);

        return back();
    }

    public function start(Request $request, Import $import): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeImport($import);
        abort_unless($import->status === ImportStatus::Checked, 409);

        if ($this->processor->unresolvedKeys($import) > 0) {
            throw ValidationException::withMessages(['start' => 'Decide every possible duplicate patient first.']);
        }
        if ($import->valid_rows + $import->duplicate_rows === 0) {
            throw ValidationException::withMessages(['start' => 'There are no rows ready to import.']);
        }

        $import->forceFill(['status' => ImportStatus::Importing, 'started_at' => now(), 'started_by' => $user->id])->save();
        $this->audit->record('import.started', $import, $import->client_id, [], [
            'rows' => $import->valid_rows + $import->duplicate_rows,
        ], $user);

        RunImportBatch::dispatch($import->id);

        return back();
    }

    /**
     * Carries on an import that stopped part way. Rows already imported are skipped.
     */
    public function resume(Request $request, Import $import): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeImport($import);
        abort_unless($import->status === ImportStatus::Importing, 409);

        $this->audit->record('import.resumed', $import, $import->client_id, [], ['imported_so_far' => $import->imported_rows], $user);
        $import->touch();
        RunImportBatch::dispatch($import->id);

        return back();
    }

    public function cancel(Request $request, Import $import): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeImport($import);
        abort_unless(in_array($import->status, [ImportStatus::Uploaded, ImportStatus::Checked, ImportStatus::Failed], true), 409);

        $import->forceFill(['status' => ImportStatus::Cancelled])->save();
        $this->audit->record('import.cancelled', $import, $import->client_id, [], [], $user);

        return to_route($this->routes().'.index');
    }

    /**
     * The rows with errors: row number, field and problem. No patient details.
     */
    public function errorReport(Request $request, Import $import): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeImport($import);
        $this->audit->record('import.errors_downloaded', $import, $import->client_id, [], ['rows' => $import->error_rows], $user);

        return response()->streamDownload(function () use ($import): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Row', 'Field', 'Problem'], escape: '');
            ImportRow::query()->where('import_id', $import->id)->where('status', ImportRowStatus::Error->value)
                ->orderBy('row_number')->select(['id', 'row_number', 'errors', 'client_id'])
                ->chunk(500, function ($rows) use ($out): void {
                    foreach ($rows as $row) {
                        foreach ($row->errors ?? [] as $error) {
                            $field = ImportField::tryFrom($error['field'])?->label() ?? $error['field'];
                            fputcsv($out, [$row->row_number, $field, $error['message']], escape: '');
                        }
                    }
                });
            fclose($out);
        }, 'import-errors-'.$import->created_at?->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function check(Import $import, User $user): void
    {
        $this->processor->resetCheck($import);
        CheckImportRows::dispatch($import->id, 0, $user->id);
    }

    /**
     * The first row of each possible duplicate patient still waiting for a decision.
     *
     * @return Collection<int, ImportRow>
     */
    private function unresolvedFirstRows(Import $import)
    {
        $firstRows = ImportRow::query()
            ->where('import_id', $import->id)
            ->where('status', ImportRowStatus::PossibleDuplicate->value)
            ->whereNull('resolution')
            ->toBase()
            // row_number is a reserved word in MySQL 8, so it's quoted (MySQL and MariaDB both take backticks).
            ->selectRaw('patient_key, MIN(`row_number`) as first_row, COUNT(*) as n')
            ->groupBy('patient_key')
            ->orderBy('first_row')
            ->get();

        return ImportRow::query()
            ->where('import_id', $import->id)
            ->whereIn('row_number', $firstRows->pluck('first_row'))
            ->orderBy('row_number')
            ->get()
            ->each(fn (ImportRow $row) => $row->setAttribute('rows_for_person', (int) ($firstRows->firstWhere('patient_key', $row->patient_key)->n ?? 1)));
    }

    /**
     * Possible duplicates waiting for a decision, up to 25 at a time: the
     * person on the sheet and the patients in the practice they may be.
     *
     * @return list<array<string, mixed>>
     */
    private function duplicateGroups(Import $import): array
    {
        $items = [];
        foreach ($this->unresolvedFirstRows($import)->take(25) as $row) {
            $person = ImportProcessor::patientOf($row, $import);
            $candidates = Patient::query()
                ->whereIn('id', $row->candidate_patient_ids ?? [])
                ->withCount('verifications')
                ->withMax('verifications', 'verification_date')
                ->get();

            $items[] = [
                'patientKey' => $row->patient_key,
                'rowNumber' => $row->row_number,
                'rows' => (int) $row->getAttribute('rows_for_person'),
                'person' => $person,
                'candidates' => $candidates->map(fn (Patient $patient): array => [
                    'id' => $patient->id,
                    'firstName' => $patient->first_name,
                    'lastName' => $patient->last_name,
                    'dob' => $patient->dob,
                    'practicePatientId' => $patient->practice_patient_id,
                    'verifications' => (int) $patient->getAttribute('verifications_count'),
                    'lastVerification' => $patient->getAttribute('verifications_max_verification_date'),
                    'exact' => ImportProcessor::isExactMatch($person, $patient),
                ])->values()->all(),
            ];
        }

        return $items;
    }

    /**
     * The first 50 rows with errors, for the page (the full list is the download).
     *
     * @return list<array{row: int, messages: list<string>}>
     */
    private function errorRows(Import $import): array
    {
        $rows = [];
        foreach (ImportRow::query()->where('import_id', $import->id)->where('status', ImportRowStatus::Error->value)
            ->orderBy('row_number')->limit(50)->get(['id', 'row_number', 'errors', 'client_id']) as $row) {
            $rows[] = [
                'row' => $row->row_number,
                'messages' => array_map(fn (array $error): string => $error['message'], $row->errors ?? []),
            ];
        }

        return $rows;
    }
}
