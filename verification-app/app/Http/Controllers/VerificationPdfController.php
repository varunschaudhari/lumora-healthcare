<?php

namespace App\Http\Controllers;

use App\Actions\Pdf\GenerateVerificationPdf;
use App\Models\PdfVersion;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verification PDFs. Anyone who can see the practice can open them; a
 * record from another practice is "not found". Every PDF that is made,
 * previewed, opened to print or downloaded is written to the audit log.
 */
class VerificationPdfController extends Controller
{
    /** How the PDF is being opened, as given by ?as=. */
    private const PURPOSES = ['preview' => 'pdf.previewed', 'print' => 'pdf.printed', 'download' => 'pdf.downloaded'];

    public function __construct(
        private readonly GenerateVerificationPdf $pdfs,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The current PDF: makes a new version first if the record changed since
     * the last one, then opens that version.
     */
    public function latest(Request $request, VerificationRecord $verification): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $verification->canHavePdf()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('A PDF can be made once the verification is Completed or Failed.')]);

            return to_route('verifications.show', $verification);
        }

        $version = $this->pdfs->handle($user, $verification);

        return to_route('verifications.pdf.show', [
            'verification' => $verification,
            'pdfVersion' => $version,
            'as' => $this->purpose($request),
        ]);
    }

    /**
     * One stored version, exactly as it was made. Earlier versions stay
     * available even if the record has since changed or gone back to Pending.
     */
    public function show(Request $request, VerificationRecord $verification, PdfVersion $pdfVersion): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($pdfVersion->verification_id !== $verification->id, 404);

        $purpose = $this->purpose($request);
        $contents = $this->pdfs->contents($pdfVersion);

        $this->audit->record(self::PURPOSES[$purpose], $pdfVersion, $verification->client_id, [], [
            'record_number' => $verification->record_number,
            'version_no' => $pdfVersion->version_no,
        ], $user);

        $name = $pdfVersion->fileName($verification->record_number);

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) strlen($contents),
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $purpose === 'download' ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE,
                $name,
            ),
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function purpose(Request $request): string
    {
        $as = $request->query('as');

        return is_string($as) && array_key_exists($as, self::PURPOSES) ? $as : 'preview';
    }
}
