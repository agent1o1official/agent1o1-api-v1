<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Artifacts;

use App\Http\Controllers\Controller;
use App\Models\Artifacts\Artifact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Show a version in the browser from a short-lived signed link, sandboxed: an uploaded or made HTML page can't run scripts as this site.
 */
final class ArtifactPreviewController extends Controller
{
    /** Show it. */
    public function show(Request $request, Artifact $artifact): StreamedResponse
    {
        abort_unless($request->hasValidSignature(), 403, 'This preview link has expired.');
        abort_unless($artifact->isPreviewable(), 404);

        return Storage::disk($artifact->disk)->response($artifact->path, $artifact->filename, [
            'Content-Type' => $artifact->mime_type,
            'Content-Security-Policy' => 'sandbox',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
