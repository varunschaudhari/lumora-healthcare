<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Access\ClientAccess;
use App\Services\Reports\DashboardMetrics;
use App\Services\Reports\Summary;
use App\Services\Worklist\Worklist;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The dashboard: live figures for the chosen period, practice, employee
 * (admins only) and form, all from DashboardMetrics. Employees see their
 * assigned practices, and only their own row in the employee table.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, ClientAccess $access, DashboardMetrics $metrics, Worklist $worklist): Response
    {
        /** @var User $user */
        $user = $request->user();
        $filters = ReportRequest::filters($request, $access);

        $comparison = $metrics->comparison($filters);
        $byEmployee = $metrics->byEmployee($filters);
        if (! $user->isAdmin()) {
            $byEmployee = array_values(array_filter($byEmployee, fn (array $row): bool => $row['id'] === $user->id));
        }

        return Inertia::render('dashboard', [
            ...ReportRequest::filterProps($filters, $user, $access),
            'summary' => $comparison['current']->toArray(),
            'previous' => $comparison['previous']->toArray(),
            'change' => $comparison['current']->changeFrom($comparison['previous']),
            'previousLabel' => $filters->period->previous()->label(),
            'trend' => $metrics->trend($filters),
            'granularity' => $filters->period->granularity(),
            'failureReasons' => $metrics->failureReasons($filters),
            'eligibility' => $metrics->eligibility($filters),
            'byPractice' => self::table($metrics->byPractice($filters)),
            'byEmployee' => self::table($byEmployee),
            'byInsuranceCompany' => self::table(array_slice($metrics->byInsuranceCompany($filters), 0, 8)),
            // The signed-in person's own work, for the strip at the top.
            'worklist' => $worklist->summary($user),
            'admin' => $user->isAdmin() ? [
                'activeEmployees' => User::query()->where('is_active', true)->count(),
                'pendingInvitations' => User::query()->where('is_active', true)->whereNull('email_verified_at')->count(),
                'securityNotices' => $this->securityNotices(),
            ] : null,
        ]);
    }

    /**
     * @param  list<array{id: string, name: string, summary: Summary}>  $rows
     * @return list<array<string, mixed>>
     */
    public static function table(array $rows): array
    {
        return array_map(fn (array $row): array => ['id' => $row['id'], 'name' => $row['name'], ...$row['summary']->toArray()], $rows);
    }

    /**
     * Sign-in lockouts and failures in the last 24 hours, for admins.
     *
     * @return array{lockouts: array<int, array{email: string|null, at: string}>, failedSignIns: int}
     */
    private function securityNotices(): array
    {
        $since = now()->subDay();

        $lockouts = AuditLog::query()
            ->where('action', 'auth.lockout')
            ->where('occurred_at', '>=', $since)
            ->latest('occurred_at')
            ->limit(10)
            ->get(['meta', 'occurred_at'])
            ->map(fn (AuditLog $log) => [
                'email' => $log->meta['email'] ?? null,
                'at' => $log->occurred_at->toIso8601String(),
            ])
            ->all();

        return [
            'lockouts' => $lockouts,
            'failedSignIns' => AuditLog::query()
                ->where('action', 'auth.login_failed')
                ->where('occurred_at', '>=', $since)
                ->count(),
        ];
    }
}
