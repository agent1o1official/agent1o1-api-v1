<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Agents\ChatPages\ChatPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Open a password-protected chat page. */
final class PublicChatUnlockController extends Controller
{
    /** Trade the password for a token the visitor sends back. */
    public function store(Request $request, string $slug, ChatPages $pages): JsonResponse
    {
        $page = $pages->find($slug) ?? abort(404, 'This page doesn\'t exist or is switched off.');
        $request->validate(['password' => ['required', 'string', 'max:200']]);
        $token = $pages->unlock($page, $request->string('password')->toString());

        return $token === null
            ? ApiResponse::error('That password isn\'t right.', 422, ['password' => ['That password isn\'t right.']])
            : ApiResponse::success(['access_token' => $token]);
    }
}
