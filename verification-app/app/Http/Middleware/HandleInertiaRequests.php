<?php

namespace App\Http\Middleware;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Data every page receives. The user is sent as an explicit list of
     * fields, never the whole model.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // Every non-production system shows a "fake data only" banner.
            'isProduction' => app()->isProduction(),
            'auth' => [
                'user' => $user instanceof User ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role_id->key(),
                    'roleLabel' => $user->role_id->label(),
                    'isAdmin' => $user->isAdmin(),
                    'twoFactorEnabled' => $user->hasConfirmedTwoFactor(),
                ] : null,
            ],
            'session' => [
                'idleMinutes' => (int) config('session.lifetime'),
                'warningMinutes' => (int) config('lumora.session.warning_minutes'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
