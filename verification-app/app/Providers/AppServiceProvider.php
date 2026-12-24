<?php

namespace App\Providers;

use App\Listeners\AuthenticationAuditSubscriber;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();

        Event::subscribe(AuthenticationAuditSubscriber::class);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // At least 12 characters. In production also checked against known
        // breached passwords (only the first 5 characters of a hash leave the server).
        Password::defaults(function (): Password {
            $rule = Password::min((int) config('lumora.passwords.min_length'))->max(128);

            return app()->isProduction() ? $rule->uncompromised() : $rule;
        });
    }

    /**
     * "admin" guards the Employees and Settings areas. Practice-level access is
     * decided by App\Services\Access\ClientAccess.
     */
    protected function configureAuthorization(): void
    {
        Gate::define('admin', fn (User $user): bool => $user->isAdmin());
    }
}
