<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Worklist\RecalculateDueDates;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Settings\AppSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admins only: the working days (for the "per working day" productivity
 * figure and for due dates) and how many working days before its date of
 * service a verification is due. Changing either recalculates open work's
 * due dates.
 */
class ReportSettingsController extends Controller
{
    public function __construct(private readonly AppSettings $settings) {}

    public function edit(): Response
    {
        return Inertia::render('settings/reports', [
            'workingDays' => $this->settings->workingDays(),
            'dueLeadDays' => $this->settings->dueLeadDays(),
            'maxDueLeadDays' => AppSettings::MAX_DUE_LEAD_DAYS,
            'timezone' => (string) config('lumora.report_timezone'),
        ]);
    }

    public function update(Request $request, RecalculateDueDates $recalculate): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'working_days' => ['required', 'array', 'min:1', 'max:7'],
            'working_days.*' => ['integer', 'between:1,7', 'distinct'],
            'due_lead_days' => ['sometimes', 'required', 'integer', 'between:0,'.AppSettings::MAX_DUE_LEAD_DAYS],
        ], [
            'working_days.required' => 'Choose at least one working day.',
            'working_days.min' => 'Choose at least one working day.',
            'due_lead_days.between' => 'Choose between 0 and '.AppSettings::MAX_DUE_LEAD_DAYS.' working days.',
        ]);

        $before = [$this->settings->workingDays(), $this->settings->dueLeadDays()];

        /** @var list<int> $days */
        $days = $data['working_days'];
        $this->settings->setWorkingDays($days, $user);
        if (array_key_exists('due_lead_days', $data)) {
            $this->settings->setDueLeadDays((int) $data['due_lead_days'], $user);
        }

        $moved = $before !== [$this->settings->workingDays(), $this->settings->dueLeadDays()] ? $recalculate() : 0;

        Inertia::flash('toast', ['type' => 'success', 'message' => $moved > 0
            ? trans_choice('Settings saved. :count open verification has a new due date.|Settings saved. :count open verifications have new due dates.', $moved, ['count' => $moved])
            : __('Settings saved.')]);

        return back();
    }
}
