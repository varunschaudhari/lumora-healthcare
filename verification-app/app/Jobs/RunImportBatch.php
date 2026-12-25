<?php

namespace App\Jobs;

use App\Models\Import;
use App\Services\Imports\ImportProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Imports one batch of rows (one transaction), then queues the next. Safe
 * to run again: rows already imported are never imported twice, so a
 * failed or interrupted import is simply resumed.
 */
class RunImportBatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public string $importId) {}

    public function handle(ImportProcessor $processor): void
    {
        $import = Import::query()->withoutGlobalScope('client_access')->find($this->importId);
        if ($import === null) {
            return;
        }

        if ($processor->importBatch($import)) {
            self::dispatch($this->importId);
        }
    }
}
