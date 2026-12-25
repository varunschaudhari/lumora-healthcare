<?php

namespace App\Services\Backups;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Nightly backups: the database and the private files (attachments, PDFs,
 * uploaded spreadsheets, which are already encrypted) in one encrypted file
 * on the backup disk, which in production is off-site storage covered by a
 * BAA. Backups can be checked without restoring them, restored into a
 * separate database for the restore drill, and old ones are pruned.
 *
 * Restoring needs BACKUP_KEY for the file, and the same APP_KEY the data
 * was saved with, because dates of birth, member IDs and files are
 * encrypted with it inside the backup too.
 */
final class BackupService
{
    public const FORMAT = 1;

    public const PATTERN = '/^lumora-backup-(\d{4}-\d{2}-\d{2})-(\d{6})\.lbk$/';

    public function __construct(private readonly DatabaseDumper $dumper) {}

    /**
     * @return array{name: string, size: int, tables: int, statements: int, files: int}
     */
    public function run(): array
    {
        $key = BackupStream::key();
        $name = 'lumora-backup-'.now()->utc()->format('Y-m-d-His').'.lbk';
        $work = self::workPath();
        $out = fopen($work, 'wb');
        if ($out === false) {
            throw new RuntimeException('The backup work file could not be created.');
        }

        $db = DB::connection();
        $counts = ['statements' => 0, 'files' => 0, 'tables' => count(DatabaseDumper::tables($db))];
        $hash = hash_init('sha256');

        try {
            ['write' => $write, 'finish' => $finish] = BackupStream::writer($out, $key);
            $record = function (string $type, string $payload) use ($write, $hash): void {
                hash_update($hash, $type.$payload);
                $write($type, $payload);
            };

            $record(BackupStream::HEADER, (string) json_encode([
                'format' => self::FORMAT,
                'created_at' => now()->utc()->toIso8601String(),
                'app' => config('app.name'),
                'database' => $db->getDriverName(),
            ]));

            // One consistent snapshot of every table.
            $db->transaction(function () use ($db, $record, &$counts): void {
                foreach ($this->dumper->statements($db) as $statement) {
                    $record(BackupStream::STATEMENT, $statement);
                    $counts['statements']++;
                }
            });

            /** @var list<string> $disks */
            $disks = config('lumora.backups.file_disks');
            foreach ($disks as $diskName) {
                $disk = Storage::disk($diskName);
                foreach ($disk->allFiles() as $path) {
                    $stream = $disk->readStream($path);
                    if (! is_resource($stream)) {
                        throw new RuntimeException("A stored file could not be read: {$diskName}/{$path}");
                    }
                    $record(BackupStream::FILE_START, (string) json_encode(['disk' => $diskName, 'path' => $path, 'size' => $disk->size($path)]));
                    while (! feof($stream)) {
                        $chunk = (string) fread($stream, 65536);
                        if ($chunk !== '') {
                            $record(BackupStream::FILE_DATA, $chunk);
                        }
                    }
                    fclose($stream);
                    $record(BackupStream::FILE_END, '');
                    $counts['files']++;
                }
            }

            $write(BackupStream::MANIFEST, (string) json_encode([...$counts, 'sha256' => hash_final($hash)]));
            $finish();
            fclose($out);

            $in = fopen($work, 'rb');
            if ($in === false) {
                throw new RuntimeException('The backup work file could not be read back.');
            }
            $this->disk()->writeStream($name, $in);
            fclose($in);

            return ['name' => $name, 'size' => (int) filesize($work), ...$counts];
        } finally {
            if (is_resource($out)) {
                fclose($out);
            }
            @unlink($work);
        }
    }

    /**
     * Reads a whole backup without restoring it: decrypts every chunk and
     * checks the counts and checksum against its manifest.
     *
     * @return array{name: string, created_at: string, tables: int, statements: int, files: int}
     */
    public function verify(string $name): array
    {
        return $this->each($name, function (): void {});
    }

    /**
     * Restores a backup into another database (the restore drill), and its
     * files into a folder. Refuses the live database.
     *
     * @return array{name: string, created_at: string, tables: int, statements: int, files: int}
     */
    public function restore(string $name, Connection $target, ?string $filesTo): array
    {
        if ($target->getDatabaseName() === DB::connection()->getDatabaseName()) {
            throw new RuntimeException('Restoring over the live database is refused. Restore into another database.');
        }

        $file = null;
        try {
            return $this->each($name, function (string $type, string $payload) use ($target, $filesTo, &$file): void {
                match ($type) {
                    // Replays the backup's own statements: the file was decrypted and
                    // authenticated with BACKUP_KEY before any of it is run.
                    BackupStream::STATEMENT => $target->getPdo()->exec($payload),
                    BackupStream::FILE_START => $file = $filesTo !== null ? self::openTarget($filesTo, (array) json_decode($payload, true)) : null,
                    BackupStream::FILE_DATA => $file !== null ? fwrite($file, $payload) : null,
                    BackupStream::FILE_END => $file !== null ? fclose($file) : null,
                    default => null,
                };
            });
        } finally {
            if (is_resource($file)) {
                fclose($file);
            }
        }
    }

    /**
     * The newest backup's name, or null.
     */
    public function latest(): ?string
    {
        $names = $this->names();

        return $names === [] ? null : $names[array_key_last($names)];
    }

    /**
     * Keeps the newest daily backups and the first backup of each recent
     * month; deletes the rest.
     *
     * @return list<string> the names deleted
     */
    public function prune(): array
    {
        $names = $this->names();
        $keep = array_slice($names, -max(1, (int) config('lumora.backups.keep_daily')));

        $months = [];
        foreach ($names as $name) {
            $month = substr((string) self::date($name)?->format('Y-m'), 0, 7);
            $months[$month] ??= $name;
        }
        krsort($months);
        $keep = array_merge($keep, array_slice(array_values($months), 0, (int) config('lumora.backups.keep_monthly')));

        $deleted = [];
        foreach ($names as $name) {
            if (! in_array($name, $keep, true)) {
                $this->disk()->delete($name);
                $deleted[] = $name;
            }
        }

        return $deleted;
    }

    /**
     * @return list<string> backup names, oldest first
     */
    public function names(): array
    {
        $names = array_values(array_filter($this->disk()->files(), fn (string $path): bool => preg_match(self::PATTERN, basename($path)) === 1));
        sort($names);

        return $names;
    }

    public static function date(string $name): ?CarbonImmutable
    {
        if (preg_match(self::PATTERN, basename($name), $m) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('Y-m-d His', $m[1].' '.$m[2], 'UTC') ?: null;
    }

    /**
     * @param  callable(string, string): void  $handle
     * @return array{name: string, created_at: string, tables: int, statements: int, files: int}
     */
    private function each(string $name, callable $handle): array
    {
        $key = BackupStream::key();
        $in = $this->disk()->readStream($name);
        if (! is_resource($in)) {
            throw new RuntimeException("Backup {$name} was not found.");
        }

        $hash = hash_init('sha256');
        $header = null;
        $manifest = null;
        $statements = 0;
        $files = 0;

        try {
            foreach (BackupStream::read($in, $key) as [$type, $payload]) {
                if ($type === BackupStream::MANIFEST) {
                    $manifest = (array) json_decode($payload, true);

                    continue;
                }
                if ($manifest !== null) {
                    throw new RuntimeException('The backup has records after its manifest.');
                }
                hash_update($hash, $type.$payload);
                if ($type === BackupStream::HEADER) {
                    $header = (array) json_decode($payload, true);
                } elseif ($type === BackupStream::STATEMENT) {
                    $statements++;
                } elseif ($type === BackupStream::FILE_END) {
                    $files++;
                }
                $handle($type, $payload);
            }
        } finally {
            fclose($in);
        }

        if ($header === null || $manifest === null) {
            throw new RuntimeException('The backup is missing its header or manifest.');
        }
        if (($manifest['statements'] ?? null) !== $statements || ($manifest['files'] ?? null) !== $files
            || ! hash_equals((string) ($manifest['sha256'] ?? ''), hash_final($hash))) {
            throw new RuntimeException('The backup doesn’t match its manifest.');
        }

        return [
            'name' => $name,
            'created_at' => (string) ($header['created_at'] ?? ''),
            'tables' => (int) ($manifest['tables'] ?? 0),
            'statements' => $statements,
            'files' => $files,
        ];
    }

    /**
     * @param  array<string, mixed>  $file
     * @return resource
     */
    private static function openTarget(string $folder, array $file)
    {
        $relative = str_replace(['..', '\\'], ['', '/'], (string) ($file['disk'] ?? 'files').'/'.(string) ($file['path'] ?? ''));
        $path = rtrim($folder, '/').'/'.ltrim($relative, '/');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new RuntimeException('A restored file could not be written.');
        }

        return $handle;
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('lumora.backups.disk'));
    }

    private static function workPath(): string
    {
        $folder = storage_path('framework/cache/backup-work');
        if (! is_dir($folder)) {
            mkdir($folder, 0700, true);
        }

        return $folder.'/'.Str::random(32).'.lbk';
    }
}
