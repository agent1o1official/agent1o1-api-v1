<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AudiencePreviewRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Services\Notifications\Audiences;
use Illuminate\Http\JsonResponse;

/** Count who an audience reaches, with a few names, before it is saved. */
final readonly class AudiencePreviewController
{
    public function __construct(private Audiences $audiences) {}

    /** Count it. */
    public function store(AudiencePreviewRequest $request): JsonResponse
    {
        $query = $this->audiences->query($request->audience());

        return ApiResponse::success(['count' => (clone $query)->count(), 'sample' => array_values($query->limit(5)->get()->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email])->all())]);
    }
}
