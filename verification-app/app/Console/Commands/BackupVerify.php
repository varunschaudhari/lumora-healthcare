<?php

namespace App\Console\Commands;

use App\Services\Audit\AuditLogger;
use App\Services\Backups\BackupService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Reads a backup end to end (the newest, unless one is named) and checks it
 * against its manifest, without restoring anything. Runs nightly after the
 * backup; a failure is audited and exits with an error for monitoring.
 */
class BackupVerify extends Command
{
    protected $signature = 'backup:verify {name? : The backup file name; the newest if left out}';

    protected $description = 'Check that a backup decrypts and is complete';

    public function handle(BackupService $backups, AuditLogger $audit): int
    {
        $name = $this->argument('name') ?? $backups->latest();
        if (! is_string($name)) {
            $this->error('There is no backup to check.');

            return self::FAILURE;
        }

        try {
            $result = $backups->verify($name);
        } catch (Throwable $e) {
            $audit->record('backup.verify_failed', null, null, [], ['name' => $name, 'message' => mb_substr($e->getMessage(), 0, 200)]);
            $this->error("Backup {$name} failed its check: ".$e->getMessage());

            return self::FAILURE;
        }

        $audit->record('backup.verified', null, null, [], $result);
        $this->info(sprintf('Backup %s is complete: %d tables, %d statements, %d files (made %s).',
            $result['name'], $result['tables'], $result['statements'], $result['files'], $result['created_at']));

        return self::SUCCESS;
    }
}
