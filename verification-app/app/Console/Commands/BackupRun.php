<?php

namespace App\Console\Commands;

use App\Services\Audit\AuditLogger;
use App\Services\Backups\BackupService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Makes an encrypted backup of the database and the private files, then
 * deletes backups past the keep period. Runs nightly from the scheduler.
 */
class BackupRun extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Make an encrypted backup of the database and private files';

    public function handle(BackupService $backups, AuditLogger $audit): int
    {
        try {
            $result = $backups->run();
        } catch (Throwable $e) {
            $audit->record('backup.failed', null, null, [], ['message' => mb_substr($e->getMessage(), 0, 200)]);
            $this->error('The backup failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $deleted = $backups->prune();
        $audit->record('backup.created', null, null, [], [...$result, 'pruned' => count($deleted)]);
        $this->info(sprintf('Backup %s: %d tables, %d files, %s KB. %d old backup(s) deleted.',
            $result['name'], $result['tables'], $result['files'], number_format($result['size'] / 1024), count($deleted)));

        return self::SUCCESS;
    }
}
