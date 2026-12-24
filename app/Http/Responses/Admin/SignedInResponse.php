<?php

declare(strict_types=1);

namespace App\Http\Responses\Admin;

use App\Http\Resources\Admin\SuperAdminResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Auth\SuperAdminTokens;
use Illuminate\Http\JsonResponse;

/**
 * The answer that hands a super admin their tokens.
 *
 * @phpstan-import-type Issued from SuperAdminTokens
 */
final readonly class SignedInResponse
{
    /**
     * Make it.
     *
     * @param  array{admin: SuperAdmin, tokens: Issued}  $result
     * @param  array<string, mixed>  $extra
     */
    public static function make(array $result, string $message, array $extra = []): JsonResponse
    {
        $tokens = $result['tokens'];

        return ApiResponse::success([
            ...$extra,
            'admin' => SuperAdminResource::make($result['admin'])->resolve(),
            'tokens' => ['access_token' => $tokens['access_token'], 'refresh_token' => $tokens['refresh_token'], 'expires_in' => $tokens['expires_in'], 'token_type' => $tokens['token_type']],
        ], $message);
    }
}
