<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\ReplaceAvatar;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Serve a member's picture to anyone with its link; names are random, so they can't be guessed. */
final class PublicAvatarController extends Controller
{
    /** Serve it. */
    public function show(string $file): StreamedResponse
    {
        $path = ReplaceAvatar::DIRECTORY.'/'.$file;
        abort_unless(Storage::exists($path), 404);

        return Storage::response($path, headers: ['Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'"]);
    }
}
