<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Settings\AppSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admins only: report settings, which are the working days used for the
 * "per working day" productivity figure.
 */
class ReportSettingsController extends Controller
{
    public function __construct(private readonly AppSettings $settings) {}

    public function edit(): Response
    {
        return Inertia::render('settings/reports', [
            'workingDays' => $this->settings->workingDays(),
            'timezone' => (string) config('lumora.report_timezone'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'working_days' => ['required', 'array', 'min:1', 'max:7'],
            'working_days.*' => ['integer', 'between:1,7', 'distinct'],
        ], [
            'working_days.required' => 'Choose at least one working day.',
            'working_days.min' => 'Choose at least one working day.',
        ]);

        /** @var list<int> $days */
        $days = $data['working_days'];
        $this->settings->setWorkingDays($days, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Working days saved.')]);

        return back();
    }
}
