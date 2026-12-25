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

    // Whether everyone must set up an authenticator app before using the app.
    // Keep it on wherever real patient data is stored; turning it off makes
    // two-factor sign-in optional (anyone who sets it up is still asked for codes).
    'mfa_required' => (bool) env('LUMORA_MFA_REQUIRED', true),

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

    // Secret for the searchable hashes of encrypted fields (date of birth, member ID).
    // Generate once per environment and never change it, or exact-match search stops working.
    'blind_index_key' => env('BLIND_INDEX_KEY'),

    'attachments' => [
        // Largest file, in kilobytes.
        'max_kb' => 10240,
        'types' => ['pdf', 'png', 'jpg', 'jpeg', 'webp'],
    ],

    'pdf' => [
        // Every PDF made outside production is stamped SAMPLE DATA, so a test or
        // demo PDF can't be mistaken for a real one.
        'sample_stamp' => env('APP_ENV', 'production') !== 'production',
        // mPDF's working folder (font cache). It holds no patient data.
        'temp_dir' => storage_path('framework/cache/mpdf'),
    ],

    'imports' => [
        // Largest spreadsheet upload, in kilobytes.
        'max_kb' => 10240,
        'types' => ['xlsx', 'csv'],
        // Rows checked or imported per queued job; each import batch is one transaction.
        'batch_size' => 200,
        // The uploaded file and each row's raw values are deleted this many days after an import finishes.
        'keep_raw_days' => 30,
    ],

    'backups' => [
        // Where backups go. In production: off-site storage covered by a BAA
        // (configure the disk, then set BACKUP_DISK). Locally: storage/app/backups.
        'disk' => env('BACKUP_DISK', 'backups'),
        // A separate secret from APP_KEY, kept in Lumora's password manager.
        'key' => env('BACKUP_KEY'),
        'keep_daily' => 35,
        'keep_monthly' => 12,
        // The private files to include (already encrypted with APP_KEY).
        'file_disks' => ['verification_documents', 'verification_pdfs', 'imports'],
        // Tables saved without their rows: nothing in them needs restoring.
        'skip_data' => ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'],
    ],

    'worklist' => [
        // A verification is due this many working days before its date of
        // service. Admins can change it in Settings; this is the starting value.
        'due_lead_days' => 2,
    ],

    'reports' => [
        // Days that count as working days for "per working day" figures, as ISO
        // weekday numbers (1 = Monday … 7 = Sunday). Admins can change this in
        // Settings; this is the starting value.
        'working_days' => [1, 2, 3, 4, 5, 6],
    ],

    // Reports and "today" are calculated in this timezone.
    'report_timezone' => env('LUMORA_REPORT_TIMEZONE', 'America/Chicago'),

    // Who is emailed when a nightly job (backup, backup check, purge) fails.
    // The email holds only the job's error message, never patient information.
    'ops_email' => env('LUMORA_OPS_EMAIL'),

];
