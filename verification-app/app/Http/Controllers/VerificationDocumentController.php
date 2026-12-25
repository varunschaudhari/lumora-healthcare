<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\VerificationDocument;
use App\Models\VerificationRecord;
use App\Services\Audit\AuditLogger;
use App\Services\Verifications\DocumentStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Files attached to a verification. Only staff who can see the practice can
 * download them; attaching and removing follows the edit rule.
 */
class VerificationDocumentController extends Controller
{
    public function __construct(
        private readonly DocumentStorage $storage,
        private readonly AuditLogger $audit,
    ) {}

    public function store(Request $request, VerificationRecord $verification): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('manageDocuments', $verification);

        /** @var list<string> $types */
        $types = config('lumora.attachments.types');
        $request->validate([
            'file' => [
                'required', 'file',
                // Both the file's real content and its name must be an allowed type.
                'mimes:'.implode(',', $types),
                'extensions:'.implode(',', $types),
                'max:'.(int) config('lumora.attachments.max_kb'),
            ],
        ], [
            'file.mimes' => 'Attach a PDF or an image ('.strtoupper(implode(', ', $types)).').',
            'file.extensions' => 'Attach a PDF or an image ('.strtoupper(implode(', ', $types)).').',
            'file.max' => 'The file is too large. The limit is '.round((int) config('lumora.attachments.max_kb') / 1024).' MB.',
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $document = $this->storage->store($verification, $file, $user);

        $this->audit->record('document.uploaded', $document, $verification->client_id, [
            'original_name' => ['old' => null, 'new' => $document->original_name],
        ], [
            'record_number' => $verification->record_number,
            'mime_type' => $document->mime_type,
            'size_bytes' => $document->size_bytes,
        ], $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('File attached.')]);

        return back();
    }

    public function show(Request $request, VerificationRecord $verification, VerificationDocument $document): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($document->verification_id !== $verification->id || $document->isRemoved(), 404);

        $contents = $this->storage->contents($document);

        $this->audit->record('document.downloaded', $document, $verification->client_id, [], [
            'record_number' => $verification->record_number,
        ], $user);

        $fallback = Str::ascii($document->original_name);
        $fallback = (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $fallback);

        return response($contents, 200, [
            'Content-Type' => $document->mime_type,
            'Content-Length' => (string) strlen($contents),
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_ATTACHMENT,
                $document->original_name,
                $fallback !== '' ? $fallback : 'attachment',
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function destroy(Request $request, VerificationRecord $verification, VerificationDocument $document): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($document->verification_id !== $verification->id || $document->isRemoved(), 404);
        Gate::forUser($user)->authorize('manageDocuments', $verification);

        $this->storage->remove($document, $user);

        $this->audit->record('document.removed', $document, $verification->client_id, [
            'original_name' => ['old' => $document->original_name, 'new' => null],
        ], [
            'record_number' => $verification->record_number,
        ], $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Attachment removed.')]);

        return back();
    }
}
