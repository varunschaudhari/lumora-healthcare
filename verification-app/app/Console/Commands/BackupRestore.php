<?php

namespace App\Console\Commands;

use App\Services\Audit\AuditLogger;
use App\Services\Backups\BackupService;
use App\Services\Backups\DatabaseDumper;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Restores a backup into another database on the same server (and its
 * files into a folder), for the quarterly restore drill or a recovery. It
 * never writes over the live database. The data inside is still encrypted
 * with APP_KEY, so the app reading it must use the same APP_KEY.
 *
 * Afterwards it prints, for the drill log, each table's rows in the live
 * database and in the copy, and whether the copy's encrypted values read
 * with this server's APP_KEY.
 */
class BackupRestore extends Command
{
    protected $signature = 'backup:restore
        {name : The backup file name}
        {--database= : The database to restore into (must exist, and not be the live one)}
        {--files-to= : A folder to restore the private files into}
        {--force : Run in production without asking}';

    protected $description = 'Restore a backup into another database (the restore drill)';

    public function handle(BackupService $backups, AuditLogger $audit): int
    {
        $database = (string) $this->option('database');
        if ($database === '') {
            $this->error('Choose the database to restore into with --database.');

            return self::FAILURE;
        }
        if (app()->isProduction() && ! $this->option('force') && ! $this->confirm("Restore {$this->argument('name')} into the database {$database}?")) {
            return self::FAILURE;
        }

        // The live connection's settings, pointed at the other database.
        $default = (string) config('database.default');
        config(['database.connections.restore' => [...(array) config("database.connections.{$default}"), 'database' => $database]]);
        DB::purge('restore');

        try {
            $result = $backups->restore((string) $this->argument('name'), DB::connection('restore'), $this->option('files-to') ?: null);
            $this->compareRowCounts(DB::connection('restore'));
            $keyMatches = $this->appKeyReads(DB::connection('restore'));
        } catch (Throwable $e) {
            $this->error('The restore failed: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            DB::purge('restore');
        }

        $audit->record('backup.restored', null, null, [], [...$result, 'into_database' => $database, 'app_key_matches' => $keyMatches]);
        $this->info(sprintf('Restored %s into %s: %d tables, %d statements, %d files.',
            $result['name'], $database, $result['tables'], $result['statements'], $result['files']));

        return $keyMatches === false ? self::FAILURE : self::SUCCESS;
    }

    private function compareRowCounts(Connection $restored): void
    {
        $live = DB::connection();
        /** @var list<string> $skip */
        $skip = config('lumora.backups.skip_data');
        $liveTables = DatabaseDumper::tables($live);
        $restoredTables = DatabaseDumper::tables($restored);
        $all = array_values(array_unique([...$liveTables, ...$restoredTables]));
        sort($all);

        $rows = [];
        foreach ($all as $table) {
            $rows[] = [
                $table,
                in_array($table, $liveTables, true) ? (string) $live->table($table)->count() : 'missing',
                match (true) {
                    ! in_array($table, $restoredTables, true) => 'missing',
                    in_array($table, $skip, true) => 'structure only',
                    default => (string) $restored->table($table)->count(),
                },
            ];
        }

        $this->table(['Table', 'Live rows now', 'Rows in the copy'], $rows);
        $this->line('Live rows can be higher by what was added since the backup was made. The copy should never have more.');
    }

    /**
     * Whether a member ID in the copy decrypts with this server's APP_KEY:
     * null when the copy has none to try.
     */
    private function appKeyReads(Connection $restored): ?bool
    {
        $sample = $restored->table('verification_records')->whereNotNull('member_id_enc')->value('member_id_enc');
        if ($sample === null) {
            $this->line('The copy has no encrypted member IDs to check APP_KEY against.');

            return null;
        }

        try {
            Crypt::decryptString((string) $sample);
        } catch (DecryptException) {
            $this->error('The copy restored, but its encrypted data does NOT read with this server\'s APP_KEY. Find the APP_KEY used when the backup was made.');

            return false;
        }
        $this->info('Encrypted data in the copy reads with this server\'s APP_KEY.');

        return true;
    }
}
