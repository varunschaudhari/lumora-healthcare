<?php

namespace App\Console\Commands;

use App\Enums\ImportStatus;
use App\Models\Import;
use App\Services\Imports\ImportProcessor;
use Illuminate\Console\Command;

/**
 * Deletes the uploaded file and each row's raw values from imports that
 * finished (or were cancelled or failed) more than 30 days ago. The import's
 * counts, mapping and error list stay. Runs daily from the scheduler.
 */
class PurgeImportRawData extends Command
{
    protected $signature = 'imports:purge-raw';

    protected $description = 'Delete the raw spreadsheet data of imports finished more than 30 days ago';

    public function handle(ImportProcessor $processor): int
    {
        $cutoff = now()->subDays((int) config('lumora.imports.keep_raw_days'));
        $count = 0;

        Import::query()
            ->withoutGlobalScope('client_access')
            ->whereNull('raw_purged_at')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('status', ImportStatus::Completed->value)->where('finished_at', '<', $cutoff))
                ->orWhere(fn ($q) => $q->whereIn('status', [ImportStatus::Cancelled->value, ImportStatus::Failed->value])->where('updated_at', '<', $cutoff)))
            ->each(function (Import $import) use ($processor, &$count): void {
                $processor->purgeRaw($import);
                $count++;
            });

        $this->info("Deleted the raw data of {$count} import(s).");

        return self::SUCCESS;
    }
}
