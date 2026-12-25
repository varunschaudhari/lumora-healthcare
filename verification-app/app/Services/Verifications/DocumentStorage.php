<?php

namespace App\Services\Verifications;

use App\Models\User;
use App\Models\VerificationDocument;
use App\Models\VerificationRecord;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Files attached to verifications. Each file is encrypted with the app key
 * before it is written, under a random name in a folder per practice, on a
 * disk that is never served directly. Downloads go through a
 * permission-checked route.
 */
final class DocumentStorage
{
    public const DISK = 'verification_documents';

    public function store(VerificationRecord $record, UploadedFile $file, User $actor): VerificationDocument
    {
        $contents = (string) $file->get();
        $path = $record->client_id.'/'.Str::ulid()->toBase32().Str::random(16).'.enc';

        if (! $this->disk()->put($path, Crypt::encryptString($contents))) {
            throw new RuntimeException('The file could not be stored.');
        }

        return VerificationDocument::create([
            'verification_id' => $record->id,
            'client_id' => $record->client_id,
            'original_name' => self::safeName($file->getClientOriginalName(), (string) $file->extension()),
            'storage_path' => $path,
            // From the file's content, not what the browser claimed.
            'mime_type' => (string) $file->getMimeType(),
            'size_bytes' => strlen($contents),
            'sha256' => hash('sha256', $contents),
            'uploaded_by' => $actor->getKey(),
        ]);
    }

    /**
     * The decrypted file, checked against the hash taken at upload.
     */
    public function contents(VerificationDocument $document): string
    {
        if ($document->storage_path === null) {
            throw new RuntimeException('This attachment was removed.');
        }

        $plain = Crypt::decryptString((string) $this->disk()->get($document->storage_path));

        if (! hash_equals($document->sha256, hash('sha256', $plain))) {
            throw new RuntimeException('The stored file does not match its checksum.');
        }

        return $plain;
    }

    /**
     * Deletes the file and keeps the row, so the history still shows what was attached.
     */
    public function remove(VerificationDocument $document, User $actor): void
    {
        if ($document->storage_path !== null) {
            $this->disk()->delete($document->storage_path);
        }

        $document->forceFill([
            'storage_path' => null,
            'removed_at' => now(),
            'removed_by' => $actor->getKey(),
        ])->save();
    }

    private function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    /**
     * A display name without path parts or control characters.
     */
    public static function safeName(string $name, string $extension): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = (string) preg_replace('/[\x00-\x1F\x7F"]+/u', '', $name);
        $name = trim($name);

        if ($name === '' || $name === '.' || $name === '..') {
            $name = 'attachment'.($extension !== '' ? '.'.$extension : '');
        }

        return Str::limit($name, 180, '');
    }
}
