<?php

namespace App\Services\Imports;

use App\Models\Import;
use App\Services\Crypto\EncryptedFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Uploaded spreadsheets, stored encrypted like attachments. OpenSpout reads
 * from a file path, so a file is decrypted to a private working folder
 * inside the app (never the shared system temp folder) just for the read,
 * and deleted straight after.
 */
final class ImportFiles
{
    public const DISK = 'imports';

    public function __construct(private readonly EncryptedFiles $files) {}

    /**
     * @return array{path: string, sha256: string, size_bytes: int}
     */
    public function store(string $clientId, UploadedFile $file): array
    {
        return $this->files->put(self::DISK, $clientId, (string) $file->get());
    }

    /**
     * Runs $read with the path of a decrypted copy, then deletes the copy.
     *
     * @template T
     *
     * @param  callable(string $path, string $type): T  $read
     * @return T
     */
    public function withDecrypted(Import $import, callable $read): mixed
    {
        $folder = storage_path('framework/cache/import-work');
        if (! is_dir($folder)) {
            mkdir($folder, 0700, true);
        }

        $type = self::type($import->original_filename);
        $path = $folder.'/'.Str::random(32).'.'.$type;
        file_put_contents($path, $this->files->get(self::DISK, (string) $import->storage_path, $import->file_sha256));
        chmod($path, 0600);

        try {
            return $read($path, $type);
        } finally {
            @unlink($path);
        }
    }

    /**
     * Runs $read on an uploaded file before it is stored (to read its sheets and headers).
     *
     * @template T
     *
     * @param  callable(string $path, string $type): T  $read
     * @return T
     */
    public function withUpload(UploadedFile $file, callable $read): mixed
    {
        return $read((string) $file->getRealPath(), self::type($file->getClientOriginalName()));
    }

    public function delete(Import $import): void
    {
        if ($import->storage_path !== null) {
            $this->files->delete(self::DISK, $import->storage_path);
        }
    }

    public static function type(string $fileName): string
    {
        return strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) === 'csv' ? 'csv' : 'xlsx';
    }
}
