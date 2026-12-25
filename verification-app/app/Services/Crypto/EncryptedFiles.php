<?php

namespace App\Services\Crypto;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Files encrypted with the app key before they are written, under a random
 * name in a folder per practice, on a disk that is never served directly.
 * Used for attachments and generated PDFs.
 */
final class EncryptedFiles
{
    /**
     * Encrypts and writes the contents.
     *
     * @return array{path: string, sha256: string, size_bytes: int}
     */
    public function put(string $disk, string $folder, string $contents): array
    {
        $path = $folder.'/'.Str::ulid()->toBase32().Str::random(16).'.enc';

        if (! Storage::disk($disk)->put($path, Crypt::encryptString($contents))) {
            throw new RuntimeException('The file could not be stored.');
        }

        return ['path' => $path, 'sha256' => hash('sha256', $contents), 'size_bytes' => strlen($contents)];
    }

    /**
     * The decrypted file, checked against the hash taken when it was written.
     */
    public function get(string $disk, string $path, string $sha256): string
    {
        $plain = Crypt::decryptString((string) Storage::disk($disk)->get($path));

        if (! hash_equals($sha256, hash('sha256', $plain))) {
            throw new RuntimeException('The stored file does not match its checksum.');
        }

        return $plain;
    }

    public function delete(string $disk, string $path): void
    {
        Storage::disk($disk)->delete($path);
    }
}
