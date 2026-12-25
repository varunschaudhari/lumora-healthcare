<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Access\ClientAccess;
use App\Services\Reports\ReportFilters;
use App\Services\Reports\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Reads the dashboard and report filters from a request: the period, and an
 * optional practice, employee and form. A practice the user can't see is
 * "not found" (404). Only admins may pick an employee.
 */
final class ReportRequest
{
    public static function filters(Request $request, ClientAccess $access): ReportFilters
    {
        /** @var User $user */
        $user = $request->user();

        $input = $request->validate([
            'period' => ['nullable', Rule::in(ReportPeriod::KINDS)],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'from' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d', 'after_or_equal:from'],
            // Any value: a practice that doesn't exist or can't be seen is "not found" below.
            'practice' => ['nullable', 'string', 'max:60'],
            'employee' => ['nullable', 'string', 'size:26'],
            'form' => ['nullable', 'in:short,full'],
        ]);

        try {
            $period = ReportPeriod::fromInput($input);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['to' => 'Choose a date range of up to three years.']);
        }

        $practice = ! empty($input['practice']) ? $access->findOrFail($user, (string) $input['practice']) : null;

        return new ReportFilters(
            $period,
            $practice?->getKey() !== null ? (string) $practice->getKey() : null,
            $user->isAdmin() && ! empty($input['employee']) ? (string) $input['employee'] : null,
            $input['form'] ?? null,
        );
    }

    /**
     * The filters and their choices, for the page's filter row.
     *
     * @return array<string, mixed>
     */
    public static function filterProps(ReportFilters $filters, User $user, ClientAccess $access): array
    {
        return [
            'filters' => [
                'period' => $filters->period->toArray(),
                'practice' => $filters->practiceId,
                'employee' => $filters->employeeId,
                'form' => $filters->formType,
            ],
            // Active practices, plus the chosen one if it has been deactivated, so its history can still be read.
            'practices' => $access->clients($user)
                ->where(fn ($q) => $q->where('is_active', true)->when($filters->practiceId, fn ($q, string $id) => $q->orWhere('id', $id)))
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
            'employees' => $user->isAdmin() ? VerificationController::employeeOptions() : [],
        ];
    }
}
