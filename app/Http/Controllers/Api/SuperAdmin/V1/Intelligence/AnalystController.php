<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Intelligence\AdminAnalyst;
use Illuminate\Http\JsonResponse;

/** Ask the analyst a question about the business. */
final readonly class AnalystController
{
    public function __construct(private AdminAnalyst $analyst) {}

    /** Ask it. */
    public function store(AdminRequest $request): JsonResponse
    {
        $request->validate(['question' => ['required', 'string', 'min:5', 'max:2000']]);

        return ApiResponse::success($this->analyst->ask($request->admin(), $request->string('question')->toString()));
    }
}
