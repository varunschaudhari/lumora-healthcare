<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ProfileUpdateRequest;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A staff member's own name. Email, role and practices are managed by admins.
 */
class ProfileController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('account/profile');
    }

    public function update(ProfileUpdateRequest $request, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->validated())->save();

        $changes = AuditLogger::changesOf($user);
        if ($changes !== []) {
            $audit->record('user.profile_updated', $user, changes: $changes);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('account.profile.edit');
    }
}
