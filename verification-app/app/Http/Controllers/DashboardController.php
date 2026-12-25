<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Access\ClientAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The dashboard frame. Verification figures arrive with the reports in
 * Phase 5 and are always counted from saved records; nothing here is made up.
 */
class DashboardController extends Controller
{
    private const PERIODS = ['day', 'week', 'month', 'year'];

    public function __invoke(Request $request, ClientAccess $access): Response
    {
        /** @var User $user */
        $user = $request->user();

        $practiceId = $request->string('practice')->toString();
        // A practice the user can't see is "not found" (404).
        $selected = $practiceId !== '' ? $access->findOrFail($user, $practiceId) : null;

        $period = in_array($request->query('period'), self::PERIODS, true) ? $request->query('period') : 'month';

        $practices = $access->clients($user)->active()->orderBy('name')->get(['id', 'name', 'code']);

        return Inertia::render('dashboard', [
            'period' => $period,
            'practices' => $practices,
            'selectedPractice' => $selected?->only(['id', 'name', 'code']),
            'counts' => [
                'practices' => $practices->count(),
                'activeEmployees' => $user->isAdmin() ? User::query()->where('is_active', true)->count() : null,
                'pendingInvitations' => $user->isAdmin()
                    ? User::query()->where('is_active', true)->whereNull('email_verified_at')->count()
                    : null,
            ],
            'securityNotices' => $user->isAdmin() ? $this->securityNotices() : null,
        ]);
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
