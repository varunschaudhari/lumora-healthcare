<?php

/*
|--------------------------------------------------------------------------
| Lumora Insurance Verification settings
|--------------------------------------------------------------------------
|
| Security settings shown read-only on Settings → Security. Changing them
| here (or in .env) changes the app's behaviour; the documented values are
| in docs/04-auth-and-permissions.md.
|
*/

return [

    'session' => [
        // Idle timeout comes from SESSION_LIFETIME (minutes) in config/session.php.
        'idle_minutes' => (int) env('SESSION_LIFETIME', 15),
        // The idle warning appears this many minutes before sign-out.
        'warning_minutes' => 2,
        // A session ends this long after sign-in, however active it is.
        'max_hours' => (int) env('LUMORA_SESSION_MAX_HOURS', 12),
    ],

    'login' => [
        // Failed sign-ins allowed per email + IP address...
        'max_attempts' => 5,
        // ...within this many minutes, after which they are locked out for the same time.
        'decay_minutes' => 15,
    ],

    'passwords' => [
        'min_length' => 12,
    ],

    'audit' => [
        // Kept at least this long (see open question 12).
        'retention_years' => 6,
    ],

    // Reports and "today" are calculated in this timezone.
    'report_timezone' => env('LUMORA_REPORT_TIMEZONE', 'America/Chicago'),

];
