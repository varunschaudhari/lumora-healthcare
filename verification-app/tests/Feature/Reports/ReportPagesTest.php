<?php

namespace Tests\Feature\Reports;

use App\Models\AuditLog;
use Inertia\Testing\AssertableInertia as Assert;
use Smalot\PdfParser\Parser;

/**
 * The dashboard and report pages show the hand-counted figures, agree with
 * each other and with the downloads, and follow who may see what.
 */
class ReportPagesTest extends ReportTestCase
{
    private const DECEMBER = ['period' => 'month', 'date' => '2026-12-01'];

    public function test_the_dashboard_shows_the_figures_for_the_employees_practices(): void
    {
        $this->actingAs($this->employee)->get(route('dashboard', self::DECEMBER))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('summary.total', 7)
                ->where('summary.successRate', 50)
                ->where('previous.total', 2)
                ->where('change.total', 250)
                ->where('previousLabel', 'November 2026')
                ->has('trend', 24)
                ->where('failureReasons.0.count', 2)
                ->where('eligibility.0.label', 'Active')
                ->has('byPractice', 2)
                // Only their own row in the employee table.
                ->has('byEmployee', 1)
                ->where('byEmployee.0.name', 'Employee One')
                ->where('byEmployee.0.total', 4)
                ->has('employees', 0)
                ->where('admin', null));
    }

    public function test_an_admin_sees_every_practice_and_employee_and_can_filter_by_employee(): void
    {
        $this->actingAs($this->admin)->get(route('dashboard', self::DECEMBER))
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total', 8)
                ->has('byPractice', 3)
                ->has('byEmployee', 2)
                ->where('admin.activeEmployees', 3));

        $this->get(route('dashboard', [...self::DECEMBER, 'employee' => $this->colleague->id]))
            ->assertInertia(fn (Assert $page) => $page->where('summary.total', 4)->where('filters.employee', $this->colleague->id));
    }

    public function test_an_employee_cant_filter_by_another_employee(): void
    {
        // The employee filter is ignored for employees: the figures are their practices' as a whole.
        $this->actingAs($this->employee)->get(route('dashboard', [...self::DECEMBER, 'employee' => $this->colleague->id]))
            ->assertInertia(fn (Assert $page) => $page->where('summary.total', 7)->where('filters.employee', null));
    }

    public function test_the_dashboard_report_and_csv_agree(): void
    {
        $this->actingAs($this->admin);
        $dashboard = $this->get(route('dashboard', self::DECEMBER))->viewData('page')['props']['summary'];

        $monthly = $this->get(route('reports.monthly', ['year' => 2026]))->viewData('page')['props'];
        $december = collect($monthly['months'])->firstWhere('month', '2026-12');
        $this->assertSame($dashboard, collect($december)->except(['month', 'label'])->all());

        $csv = $this->get(route('reports.download', ['report' => 'monthly', 'format' => 'csv', 'year' => 2026]))->streamedContent();
        $rows = array_map(str_getcsv(...), explode("\n", trim(substr($csv, 3))));
        $this->assertSame(['Month', 'Total', 'Short', 'Full', 'Completed', 'Failed', 'Pending', 'Success rate (%)', 'Failure rate (%)'], $rows[0]);
        $decemberRow = collect($rows)->firstWhere(0, 'December 2026');
        $this->assertSame(['December 2026', '8', '6', '2', '4', '3', '1', '57.1', '42.9'], $decemberRow);
        // The year: records 12 (January, full), 10 and 11 (November) and December's eight.
        $this->assertSame(['Total 2026', '11', '8', '3', '6', '4', '1', '60.0', '40.0'], end($rows));

        // The productivity page and its download match too.
        $page = $this->get(route('reports.productivity', self::DECEMBER))->viewData('page')['props']['rows'];
        $productivity = $this->get(route('reports.download', ['report' => 'productivity', 'format' => 'csv', ...self::DECEMBER]))->streamedContent();
        $lines = array_map(str_getcsv(...), explode("\n", trim(substr($productivity, 3))));
        $this->assertSame(['Employee One', '4', '4', '0', '2', '2', '1', '0.2', '66.7'], $lines[1]);
        $this->assertSame([$page[0]['name'], (string) $page[0]['total'], (string) $page[0]['failedAttempts']], [$lines[1][0], $lines[1][1], $lines[1][5]]);
    }

    public function test_an_employee_sees_only_their_own_productivity(): void
    {
        $this->actingAs($this->employee)->get(route('reports.productivity', [...self::DECEMBER, 'employee' => $this->colleague->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/productivity')
                ->has('rows', 1)
                ->where('rows.0.name', 'Employee One')
                ->where('rows.0.failedAttempts', 2)
                ->where('rows.0.perWorkingDay', 0.2)
                ->where('workingDays', 21)
                ->where('chartFor', 'Employee One')
                ->where('canDownload', false)
                ->has('employees', 0));
    }

    public function test_employees_cant_open_the_other_reports_or_download(): void
    {
        $this->actingAs($this->employee);

        $this->get(route('reports.monthly'))->assertForbidden();
        $this->get(route('reports.insurance-companies'))->assertForbidden();
        $this->get(route('reports.failure-reasons'))->assertForbidden();
        $this->get(route('reports.download', ['report' => 'productivity', 'format' => 'csv']))->assertForbidden();
        $this->assertSame(0, AuditLog::query()->where('action', 'report.downloaded')->count());
    }

    public function test_the_insurance_company_and_failure_reason_reports(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('reports.insurance-companies', self::DECEMBER))
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows.0.name', 'Payer One (Demo)')
                ->where('rows.0.total', 5)
                ->where('rows.0.failureRate', 40)
                ->where('rows.0.topFailureReason', 'Insurance company unavailable'));

        // Drill down: the failed records with one reason.
        $this->get(route('reports.failure-reasons', [...self::DECEMBER, 'reason' => 'payer_unavailable']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('reasons.0.count', 2)
                ->where('records.total', 2)
                ->where('records.data', fn ($rows): bool => collect($rows)->pluck('id')->sort()->values()->all()
                    === collect([$this->records[4]->id, $this->records[6]->id])->sort()->values()->all()));
    }

    public function test_downloads_are_audited_and_hold_no_patient_details(): void
    {
        $this->actingAs($this->admin);
        $response = $this->get(route('reports.download', ['report' => 'insurance-companies', 'format' => 'csv', ...self::DECEMBER, 'practice' => $this->practice->id]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('insurance-companies-2026-12-01-to-2026-12-31.csv', (string) $response->headers->get('Content-Disposition'));

        $log = AuditLog::query()->where('action', 'report.downloaded')->sole();
        // MySQL stores JSON keys re-sorted, so compare without depending on key order.
        $meta = $log->meta ?? [];
        ksort($meta);
        $this->assertSame(['filters' => ['practice'], 'format' => 'csv', 'period' => 'December 2026', 'report' => 'insurance-companies'], $meta);
        $this->assertSame($this->practice->id, $log->client_id);
    }

    public function test_spreadsheet_formulas_in_names_are_neutralised(): void
    {
        $this->employee->forceFill(['name' => '=HYPERLINK("http://example.test")'])->save();

        $csv = $this->actingAs($this->admin)
            ->get(route('reports.download', ['report' => 'productivity', 'format' => 'csv', ...self::DECEMBER]))
            ->streamedContent();

        $this->assertStringContainsString("\"'=HYPERLINK(\"\"http://example.test\"\")\"", $csv);
    }

    public function test_the_pdf_download_shows_the_same_figures(): void
    {
        $response = $this->actingAs($this->admin)->get(route('reports.download', ['report' => 'monthly', 'format' => 'pdf', 'year' => 2026]));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $text = (string) preg_replace('/\s+/', ' ', (new Parser)->parseContent((string) $response->getContent())->getText());
        $this->assertStringContainsString('Monthly summary', $text);
        $this->assertStringContainsString('December 2026 8 6 2 4 3 1 57.1 42.9', $text);
        $this->assertStringContainsString('Total 2026 11', $text);
        $this->assertStringContainsString('Page 1 of 1', $text);
    }

    public function test_admins_set_the_working_days(): void
    {
        $this->actingAs($this->employee)->put(route('settings.reports.update'), ['working_days' => [1]])->assertForbidden();

        $this->actingAs($this->admin)->put(route('settings.reports.update'), ['working_days' => [1, 2, 3, 4, 5]])
            ->assertSessionHasNoErrors();
        $this->put(route('settings.reports.update'), ['working_days' => []])->assertSessionHasErrors('working_days');

        // Dec 1-24, Monday to Friday: 24 days less 3 Saturdays and 3 Sundays.
        $this->get(route('reports.productivity', self::DECEMBER))
            ->assertInertia(fn (Assert $page) => $page->where('workingDays', 18)->where('workingDayNames', ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday']));

        $log = AuditLog::query()->where('action', 'setting.changed')->sole();
        $this->assertSame(['old' => [1, 2, 3, 4, 5, 6], 'new' => [1, 2, 3, 4, 5]], $log->changes['reports.working_days'] ?? null);
    }

    public function test_bad_filters(): void
    {
        $this->actingAs($this->employee);

        $this->get(route('dashboard', ['practice' => $this->practiceC->id]))->assertNotFound();
        $this->get(route('dashboard', ['period' => 'custom', 'from' => '2026-12-10', 'to' => '2026-12-01']))->assertSessionHasErrors('to');
        $this->get(route('dashboard', ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-10']))
            ->assertInertia(fn (Assert $page) => $page->where('filters.period.label', 'Dec 1 to Dec 10, 2026')->where('summary.total', 4));
    }
}
