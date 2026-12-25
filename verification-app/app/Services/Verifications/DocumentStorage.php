<?php

namespace App\Services\Verifications;

use App\Models\User;
use App\Models\VerificationDocument;
use App\Models\VerificationRecord;
use App\Services\Crypto\EncryptedFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Files attached to verifications, stored encrypted (see EncryptedFiles).
 * Downloads go through a permission-checked route.
 */
final class DocumentStorage
{
    public const DISK = 'verification_documents';

    public function __construct(private readonly EncryptedFiles $files) {}

    public function store(VerificationRecord $record, UploadedFile $file, User $actor): VerificationDocument
    {
        $stored = $this->files->put(self::DISK, $record->client_id, (string) $file->get());

        return VerificationDocument::create([
            'verification_id' => $record->id,
            'client_id' => $record->client_id,
            'original_name' => self::safeName($file->getClientOriginalName(), (string) $file->extension()),
            'storage_path' => $stored['path'],
            // From the file's content, not what the browser claimed.
            'mime_type' => (string) $file->getMimeType(),
            'size_bytes' => $stored['size_bytes'],
            'sha256' => $stored['sha256'],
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

        return $this->files->get(self::DISK, $document->storage_path, $document->sha256);
    }

    /**
     * Deletes the file and keeps the row, so the history still shows what was attached.
     */
    public function remove(VerificationDocument $document, User $actor): void
    {
        if ($document->storage_path !== null) {
            $this->files->delete(self::DISK, $document->storage_path);
        }

        $document->forceFill([
            'storage_path' => null,
            'removed_at' => now(),
            'removed_by' => $actor->getKey(),
        ])->save();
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
