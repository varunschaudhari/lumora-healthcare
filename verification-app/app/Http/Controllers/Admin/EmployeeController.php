<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Users\InviteEmployee;
use App\Actions\Users\ManageEmployee;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployeeRequest;
use App\Models\Client;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admins only (route middleware can:admin): staff accounts and practice access.
 */
class EmployeeController extends Controller
{
    public function index(): Response
    {
        $employees = User::query()
            ->with(['clients' => fn ($q) => $q->orderBy('name')])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => $this->summary($user));

        return Inertia::render('employees/index', [
            'employees' => $employees,
            'practices' => $this->practiceOptions(),
        ]);
    }

    public function store(EmployeeRequest $request, InviteEmployee $invite): RedirectResponse
    {
        /** @var array{name: string, email: string, role: string, practices?: array<int, array{client_id: string, can_edit_completed?: bool}>} $data */
        $data = $request->validated();
        $user = $invite($request->user(), $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation sent to :email.', ['email' => $user->email])]);

        return to_route('employees.index');
    }

    public function edit(Request $request, User $user): Response
    {
        $user->load('clients');

        return Inertia::render('employees/edit', [
            'employee' => [
                ...$this->summary($user),
                'assignments' => $user->clients->map(fn (Client $client) => [
                    'client_id' => $client->id,
                    'can_edit_completed' => (bool) $client->pivot->can_edit_completed,
                ])->values(),
            ],
            'practices' => $this->practiceOptions(),
            'isSelf' => $user->is($request->user()),
        ]);
    }

    public function update(EmployeeRequest $request, User $user, ManageEmployee $manage): RedirectResponse
    {
        /** @var array{name: string, role: string, practices?: array<int, array{client_id: string, can_edit_completed?: bool}>} $data */
        $data = $request->validated();
        $manage->update($request->user(), $user, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Changes saved.')]);

        return to_route('employees.edit', $user);
    }

    public function deactivate(Request $request, User $user, ManageEmployee $manage): RedirectResponse
    {
        $manage->deactivate($request->user(), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name can no longer sign in.', ['name' => $user->name])]);

        return to_route('employees.edit', $user);
    }

    public function reactivate(Request $request, User $user, ManageEmployee $manage): RedirectResponse
    {
        $manage->reactivate($request->user(), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name can sign in again.', ['name' => $user->name])]);

        return to_route('employees.edit', $user);
    }

    public function resetMfa(Request $request, User $user, ManageEmployee $manage): RedirectResponse
    {
        $manage->resetMfa($request->user(), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name will set up two-factor authentication again at their next sign-in.', ['name' => $user->name])]);

        return to_route('employees.edit', $user);
    }

    public function resendInvitation(Request $request, User $user, ManageEmployee $manage): RedirectResponse
    {
        $manage->resendInvitation($request->user(), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('A new invitation was sent to :email.', ['email' => $user->email])]);

        return to_route('employees.edit', $user);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role_id->key(),
            'roleLabel' => $user->role_id->label(),
            'status' => match (true) {
                ! $user->is_active => 'deactivated',
                $user->hasPendingInvitation() => 'invited',
                default => 'active',
            },
            'mfaEnabled' => $user->hasConfirmedTwoFactor(),
            'practices' => $user->isAdmin() ? null : $user->clients->pluck('name')->values(),
            'lastLoginAt' => $user->last_login_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<int, array{id: string, name: string, code: string, is_active: bool}>
     */
    private function practiceOptions(): array
    {
        return Client::query()->orderBy('name')->get(['id', 'name', 'code', 'is_active'])->toArray();
    }
}
