<?php

namespace App\Http\Controllers;

use App\Actions\Worklist\AssignVerification;
use App\Models\User;
use App\Models\VerificationRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Claiming, handing back and assigning a verification (the worklist).
 * Records from practices the user can't see are "not found", as elsewhere.
 */
class VerificationAssignmentController extends Controller
{
    public function __construct(private readonly AssignVerification $assignments) {}

    public function claim(Request $request, VerificationRecord $verification): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('claim', $verification);

        $this->assignments->claim($user, $verification);
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':number is yours.', ['number' => $verification->record_number])]);

        return back();
    }

    public function release(Request $request, VerificationRecord $verification): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('release', $verification);

        $this->assignments->release($user, $verification);
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':number is unassigned.', ['number' => $verification->record_number])]);

        return back();
    }

    public function assign(Request $request, VerificationRecord $verification): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('assign', $verification);

        $data = $request->validate([
            'assignee' => ['present', 'nullable', 'string', Rule::exists('users', 'id')],
        ], [
            'assignee.exists' => 'Choose someone from the list.',
        ]);

        $to = $data['assignee'] !== null ? User::query()->whereKey((string) $data['assignee'])->firstOrFail() : null;
        $this->assignments->assign($user, $verification, $to);

        Inertia::flash('toast', ['type' => 'success', 'message' => $to !== null
            ? __(':number assigned to :name.', ['number' => $verification->record_number, 'name' => $to->name])
            : __(':number is unassigned.', ['number' => $verification->record_number])]);

        return back();
    }
}
