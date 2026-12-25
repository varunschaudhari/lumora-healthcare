<?php

namespace App\Jobs;

use App\Enums\ImportStatus;
use App\Models\Import;
use App\Models\User;
use App\Services\Imports\ImportProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Checks an import's rows a batch at a time (reading the file into rows
 * first), then queues the next batch. On shared hosting the queue runs from
 * cron each minute, so each job stays short.
 */
class CheckImportRows implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public string $importId,
        public int $afterRow = 0,
        public ?string $actorId = null,
    ) {}

    public function handle(ImportProcessor $processor): void
    {
        $import = Import::query()->withoutGlobalScope('client_access')->find($this->importId);
        if ($import === null || $import->status !== ImportStatus::Checking) {
            return;
        }

        if ($this->afterRow === 0) {
            $processor->stage($import);
        }

        $last = $processor->checkBatch($import, $this->afterRow);
        if ($last === null) {
            $processor->finishCheck($import, User::query()->find($this->actorId));

            return;
        }

        self::dispatch($this->importId, $last, $this->actorId);
    }

    public function failed(?Throwable $exception): void
    {
        Import::query()->withoutGlobalScope('client_access')->whereKey($this->importId)->update([
            'status' => ImportStatus::Failed->value,
            'problem' => 'The rows couldn’t be read. Save the sheet again as .xlsx or .csv and upload it again.',
        ]);
    }
}
