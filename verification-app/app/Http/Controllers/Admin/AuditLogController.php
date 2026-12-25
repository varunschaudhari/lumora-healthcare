<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admins only: browse the audit log by person, action and date.
 */
class AuditLogController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $filters = $request->validate([
            'user' => ['nullable', 'string', 'size:26'],
            'action' => ['nullable', 'string', 'max:60', 'regex:/^[a-z_.]+$/'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $timezone = (string) config('lumora.report_timezone');

        $logs = AuditLog::query()
            ->with(['user:id,name', 'client:id,name'])
            ->when($filters['user'] ?? null, fn ($q, $user) => $q->where('user_id', $user))
            // "auth" matches auth.login, auth.logout…; "auth.login" matches exactly that action.
            ->when($filters['action'] ?? null, fn ($q, $action) => str_contains($action, '.')
                ? $q->where('action', $action)
                : $q->where('action', 'like', $action.'.%'))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('occurred_at', '>=', Carbon::parse($from, $timezone)->startOfDay()->utc()))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('occurred_at', '<=', Carbon::parse($to, $timezone)->endOfDay()->utc()))
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'occurredAt' => $log->occurred_at->toIso8601String(),
                'user' => $log->user?->name,
                'practice' => $log->client?->name,
                'action' => $log->action,
                'subject' => $log->subject_type !== null ? $log->subject_type.' '.$log->subject_id : null,
                'meta' => $log->meta,
                'changes' => $log->changes,
                'reason' => $log->reason,
                'ip' => $log->ip_address,
            ]);

        return Inertia::render('settings/audit-log', [
            'logs' => $logs,
            'filters' => [
                'user' => $filters['user'] ?? null,
                'action' => $filters['action'] ?? null,
                'from' => $filters['from'] ?? null,
                'to' => $filters['to'] ?? null,
            ],
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'actionGroups' => ['auth', 'user', 'client', 'insurance_company', 'verification', 'patient', 'document', 'pdf', 'search', 'report', 'setting', 'import'],
            'timezone' => $timezone,
        ]);
    }
}
