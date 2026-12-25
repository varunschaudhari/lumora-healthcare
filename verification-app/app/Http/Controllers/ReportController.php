<?php

namespace App\Http\Controllers;

use App\Enums\FailureReason;
use App\Models\Client;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\Access\ClientAccess;
use App\Services\Audit\AuditLogger;
use App\Services\Reports\DashboardMetrics;
use App\Services\Reports\ReportExporter;
use App\Services\Reports\ReportFilters;
use App\Services\Reports\ReportPeriod;
use App\Services\Reports\ReportTables;
use App\Services\Settings\AppSettings;
use App\Services\Verifications\VerificationSearch;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The reports. Employees see only their own productivity; admins see every
 * report and are the only ones who can download them (CSV or PDF). Every
 * figure comes from DashboardMetrics, the same source as the dashboard.
 */
class ReportController extends Controller
{
    private const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public function __construct(
        private readonly ClientAccess $access,
        private readonly DashboardMetrics $metrics,
        private readonly AuditLogger $audit,
    ) {}

    public function productivity(Request $request, AppSettings $settings): Response
    {
        /** @var User $user */
        $user = $request->user();
        $filters = ReportRequest::filters($request, $this->access);

        // Employees only ever see their own row and chart.
        $only = $user->isAdmin() ? $filters->employeeId : (string) $user->id;
        $data = $this->metrics->productivity($filters, $only);

        return Inertia::render('reports/productivity', [
            ...$this->pageProps($filters, $user),
            'rows' => array_map(fn (array $row): array => [
                'id' => $row['id'],
                'name' => $row['name'],
                ...$row['summary']->toArray(),
                'failedAttempts' => $row['failedAttempts'],
                'perWorkingDay' => $row['perWorkingDay'],
            ], $data['rows']),
            'workingDays' => $data['workingDays'],
            'workingDayNames' => array_map(fn (int $day): string => self::WEEKDAYS[$day], $settings->workingDays()),
            'daily' => $data['daily'],
            'chartFor' => $only !== null ? (string) (User::query()->whereKey($only)->value('name') ?? 'Unknown') : null,
        ]);
    }

    public function monthly(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isAdmin(), 403);
        $filters = ReportRequest::filters($request, $this->access);
        $year = $this->year($request);

        $months = $this->metrics->monthly($filters, $year);
        $total = $this->metrics->summary($filters->withPeriod(ReportPeriod::of('year', ReportPeriod::today()->setDate($year, 1, 1))));

        return Inertia::render('reports/monthly', [
            ...$this->pageProps($filters, $user),
            'year' => $year,
            'years' => range(ReportPeriod::today()->year, 2024),
            'months' => array_map(fn (array $month): array => ['month' => $month['month'], 'label' => $month['label'], ...$month['summary']->toArray()], $months),
            'total' => $total->toArray(),
        ]);
    }

    public function insuranceCompanies(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isAdmin(), 403);
        $filters = ReportRequest::filters($request, $this->access);

        return Inertia::render('reports/insurance-companies', [
            ...$this->pageProps($filters, $user),
            'rows' => array_map(fn (array $row): array => [
                'id' => $row['id'],
                'name' => $row['name'],
                ...$row['summary']->toArray(),
                'topFailureReason' => $row['topFailureReason'],
            ], $this->metrics->byInsuranceCompany($filters)),
        ]);
    }

    /**
     * The failure-reasons breakdown, and the failed verifications behind it.
     */
    public function failureReasons(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isAdmin(), 403);
        $filters = ReportRequest::filters($request, $this->access);
        $reason = $request->validate(['reason' => ['nullable', Rule::enum(FailureReason::class)]])['reason'] ?? null;

        $records = $this->metrics->failedRecords($filters, $reason)
            ->with(VerificationSearch::rowRelations())
            ->orderByDesc('verification_date')->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (VerificationRecord $record): array => VerificationSearch::row($record, null));

        return Inertia::render('reports/failure-reasons', [
            ...$this->pageProps($filters, $user),
            'reasons' => $this->metrics->failureReasons($filters),
            'reason' => $reason,
            'records' => $records,
        ]);
    }

    /**
     * A report as CSV or PDF. Admins only; every download is audited.
     */
    public function download(Request $request, string $report, ReportTables $tables, ReportExporter $exporter): HttpResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isAdmin(), 403);
        abort_unless(array_key_exists($report, ReportTables::REPORTS), 404);
        $format = $request->validate(['format' => ['required', 'in:csv,pdf']])['format'];
        $filters = ReportRequest::filters($request, $this->access);
        $year = $this->year($request);

        $table = $tables->build($report, $filters, $year);
        $stamp = $report === 'monthly' ? (string) $year : $filters->period->start->format('Y-m-d').'-to-'.$filters->period->end->format('Y-m-d');
        $fileName = "{$report}-{$stamp}.{$format}";

        $this->audit->record('report.downloaded', null, $filters->practiceId, [], [
            'report' => $report,
            'format' => $format,
            'period' => $report === 'monthly' ? (string) $year : $filters->period->label(),
            'filters' => array_keys(array_filter(['practice' => $filters->practiceId, 'employee' => $filters->employeeId, 'form' => $filters->formType])),
        ], $user);

        return $format === 'csv'
            ? $exporter->csv($table, $fileName)
            : $exporter->pdf($table, $this->scope($filters), $user, $fileName);
    }

    /**
     * The filter row, and whether downloads are offered.
     *
     * @return array<string, mixed>
     */
    private function pageProps(ReportFilters $filters, User $user): array
    {
        return [
            ...ReportRequest::filterProps($filters, $user, $this->access),
            'isAdmin' => $user->isAdmin(),
            'canDownload' => $user->isAdmin(),
        ];
    }

    private function year(Request $request): int
    {
        $current = ReportPeriod::today()->year;

        return (int) ($request->validate(['year' => ['nullable', 'integer', 'min:2000', 'max:'.$current]])['year'] ?? $current);
    }

    /**
     * The filters in force, in words, for the PDF's subtitle.
     *
     * @return list<string>
     */
    private function scope(ReportFilters $filters): array
    {
        return array_values(array_filter([
            $filters->practiceId !== null ? 'Practice: '.Client::query()->whereKey($filters->practiceId)->value('name') : 'All practices',
            $filters->employeeId !== null ? 'Employee: '.User::query()->whereKey($filters->employeeId)->value('name') : null,
            $filters->formType !== null ? ($filters->formType === 'full' ? 'Full forms' : 'Short forms') : null,
        ]));
    }
}
