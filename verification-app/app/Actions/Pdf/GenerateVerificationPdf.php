<?php

namespace App\Actions\Pdf;

use App\Enums\PdfReason;
use App\Models\PdfVersion;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\Audit\AuditLogger;
use App\Services\Crypto\EncryptedFiles;
use App\Services\Pdf\PdfRenderer;
use App\Services\Pdf\VerificationPdfData;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

/**
 * The verification's current PDF. If nothing the PDF prints has changed
 * since the latest version, that version is returned as it is. Otherwise a
 * new version is rendered from the database (never from an open form),
 * stored encrypted with the exact data it shows, and audited.
 *
 * "Changed" compares the printed data itself, not only the record's
 * lock_version, so a corrected patient name or a renamed practice or payer
 * also makes a new version. Earlier versions are never changed.
 */
final class GenerateVerificationPdf
{
    public const DISK = 'verification_pdfs';

    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly EncryptedFiles $files,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, VerificationRecord $record): PdfVersion
    {
        return DB::transaction(function () use ($actor, $record): PdfVersion {
            // Two people opening the PDF at the same moment wait for each other
            // here, so they get the same new version instead of two.
            $locked = VerificationRecord::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->canHavePdf()) {
                throw new LogicException('PDFs are made only for Completed or Failed verifications.');
            }

            $data = VerificationPdfData::for($locked);
            $latest = $locked->pdfVersions()->first();

            if ($latest !== null && $latest->data_snapshot_enc === $data) {
                return $latest;
            }

            $versionNo = ($latest->version_no ?? 0) + 1;
            $generatedAt = now();
            $pdf = $this->renderer->render($data, $versionNo, $generatedAt, $actor->name);
            $stored = $this->files->put(self::DISK, $locked->client_id, $pdf);

            try {
                $version = PdfVersion::create([
                    'verification_id' => $locked->id,
                    'client_id' => $locked->client_id,
                    'version_no' => $versionNo,
                    'record_lock_version' => $locked->lock_version,
                    'form_type' => $locked->form_type,
                    'storage_path' => $stored['path'],
                    'sha256' => $stored['sha256'],
                    'size_bytes' => $stored['size_bytes'],
                    'data_snapshot_enc' => $data,
                    'reason' => $latest === null ? PdfReason::First : PdfReason::Changed,
                    'generated_by' => $actor->getKey(),
                    'generated_at' => $generatedAt,
                ]);

                $this->audit->record('pdf.generated', $version, $locked->client_id, [], [
                    'record_number' => $locked->record_number,
                    'version_no' => $versionNo,
                    'reason' => $version->reason->value,
                ], $actor);
            } catch (Throwable $e) {
                // Don't leave a file behind that no row points to.
                $this->files->delete(self::DISK, $stored['path']);

                throw $e;
            }

            return $version;
        });
    }

    /**
     * Whether the latest version still shows what the record holds now
     * (null when there is no PDF yet). Used by the record page.
     */
    public static function latestIsCurrent(VerificationRecord $record, ?PdfVersion $latest): ?bool
    {
        return $latest === null ? null : $latest->data_snapshot_enc === VerificationPdfData::for($record);
    }

    public function contents(PdfVersion $version): string
    {
        return $this->files->get(self::DISK, $version->storage_path, $version->sha256);
    }
}
